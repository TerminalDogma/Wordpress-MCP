<?php
namespace MSC;

/** Persistent jobs that keep the native WordPress posts in step with network records. */
final class Queue {
	private static function put( string $key, string $kind, int $record, int $site, string $type = '', ?int $at = null ): void {
		global $wpdb;
		Database::check( $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Database::table( 'jobs' ) . ' (job_key,kind,record_id,site_id,type,available_at,last_error) VALUES (%s,%s,%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE generation=generation+1,scan_after=0,attempts=0,state=%s,available_at=VALUES(available_at),last_error=%s', $key, $kind, $record, $site, $type, gmdate( 'Y-m-d H:i:s', $at ?? time() ), '', 'pending', '' ) ) );
	}
	public static function fanout( int $record ): void { self::put( 'fanout:' . $record, 'fanout', $record, 0 ); }
	public static function sync( int $record, int $site ): void { self::put( "sync:$record:$site", 'sync', $record, $site ); }
	public static function seed( int $site, string $type ): void { self::put( "seed:$site:$type", 'seed', 0, $site, $type ); }
	public static function schedule( int $post, int $site, int $at ): void { self::put( "publish:$post:$site", 'publish', $post, $site, '', $at ); }
	public static function backfill_schedules(): void { self::put( 'schedule_sites', 'schedule_net', 0, 0 ); }
	public static function cancel_schedule( int $post, int $site ): void {
		global $wpdb;
		Database::check( $wpdb->delete( Database::table( 'jobs' ), array( 'job_key' => "publish:$post:$site" ) ) );
	}
	public static function run( int $limit = 20, bool $skip_if_busy = false ): array {
		return Database::lock( 'worker', static function () use ( $limit ) {
			global $wpdb; $ok = 0; $failed = 0; $table = Database::table( 'jobs' ); $start = microtime( true );
			$after = 0;
			for ( $n = 0; $n < min( 5000, $limit ) && microtime( true ) - $start < 20; ++$n ) {
				$j = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE state='pending' AND available_at<=UTC_TIMESTAMP() AND id>%d ORDER BY id LIMIT 1", $after ), ARRAY_A );
				Database::check( '' === $wpdb->last_error );
				if ( ! $j ) { break; }
				try {
					$scan_after = self::execute( $j );
					// An edit can requeue this job while it runs. Leave the newer generation for the worker.
					if ( null === $scan_after ) { Database::check( $wpdb->delete( $table, array( 'id' => $j['id'], 'generation' => $j['generation'] ) ) ); }
					else { Database::check( $wpdb->query( $wpdb->prepare( "UPDATE $table SET scan_after=%d WHERE id=%d AND generation=%d", $scan_after, $j['id'], $j['generation'] ) ) ); }
					++$ok;
				} catch ( \Throwable $e ) {
					$a = (int) $j['attempts'] + 1;
					$checkpoint = $wpdb->query( $wpdb->prepare( "UPDATE $table SET attempts=%d,state=%s,available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL %d SECOND),last_error=%s WHERE id=%d AND generation=%d", $a, $a >= 5 ? 'failed' : 'pending', min( 3600, 30 * ( 2 ** $a ) ), substr( sanitize_text_field( $e->getMessage() ), 0, 1000 ), $j['id'], $j['generation'] ) );
					// Leave a failed checkpoint eligible for the next run without blocking younger jobs.
					if ( false === $checkpoint ) { $after = (int) $j['id']; }
					++$failed;
				}
			}
			return array( 'processed' => $ok, 'errors' => $failed, 'status' => self::status() );
		}, $skip_if_busy ) ?? array( 'processed' => 0, 'errors' => 0, 'busy' => true, 'status' => self::status() );
	}
	private static function execute( array $j ): ?int {
		global $wpdb;
		if ( 'sync' === $j['kind'] ) { Plugin::materializer()->sync( (int) $j['record_id'], (int) $j['site_id'] ); return null; }
		if ( 'publish' === $j['kind'] ) {
			$site = get_site( (int) $j['site_id'] );
			if ( ! $site || (int) $site->network_id !== get_current_network_id() || $site->deleted || $site->spam || $site->archived ) { return null; }
			switch_to_blog( (int) $site->blog_id );
			try { Materializer::publish_scheduled( (int) $j['record_id'], true ); }
			finally { restore_current_blog(); }
			return null;
		}
		if ( 'schedule_net' === $j['kind'] ) {
			$sites = $wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM {$wpdb->blogs} WHERE site_id=%d AND blog_id>%d AND deleted=0 AND archived=0 AND spam=0 ORDER BY blog_id LIMIT 100", get_current_network_id(), $j['scan_after'] ) );
			Database::check( '' === $wpdb->last_error );
			foreach ( $sites as $site ) { self::put( 'schedule_site:' . $site, 'schedule', 0, (int) $site ); }
			return count( $sites ) === 100 ? (int) end( $sites ) : null;
		}
		if ( 'schedule' === $j['kind'] ) {
			$site = (int) $j['site_id'];
			$blog = get_site( $site );
			if ( ! $blog || (int) $blog->network_id !== get_current_network_id() || $blog->deleted || $blog->spam || $blog->archived ) { return null; }
			$maps = Database::table( 'maps' );
			$jobs = Database::table( 'jobs' );
			$posts = $wpdb->get_blog_prefix( $site ) . 'posts';
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM $maps m JOIN $posts p ON p.ID=m.post_id WHERE m.site_id=%d AND m.status='future' AND m.suppressed=0 AND p.post_status='future' AND m.post_id>%d ORDER BY m.post_id LIMIT 100", $site, $j['scan_after'] ) );
			Database::check( '' === $wpdb->last_error );
			foreach ( $ids as $post ) {
				// A normal save may already have scheduled or cancelled the post since this scan started.
				Database::check( $wpdb->query( $wpdb->prepare( "INSERT INTO $jobs (job_key,kind,record_id,site_id,available_at,last_error)
					SELECT %s,'publish',p.ID,%d,p.post_date_gmt,'' FROM $maps m JOIN $posts p ON p.ID=m.post_id
					WHERE m.site_id=%d AND m.post_id=%d AND m.status='future' AND m.suppressed=0 AND p.post_status='future'
					ON DUPLICATE KEY UPDATE job_key=VALUES(job_key)", "publish:$post:$site", $site, $site, $post ) ) );
			}
			return count( $ids ) === 100 ? (int) end( $ids ) : null;
		}
		if ( 'fanout' === $j['kind'] ) {
			$sites = $wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM {$wpdb->blogs} WHERE site_id=%d AND blog_id>%d AND deleted=0 AND archived=0 AND spam=0 ORDER BY blog_id LIMIT 100", get_current_network_id(), $j['scan_after'] ) );
			Database::check( '' === $wpdb->last_error );
			foreach ( $sites as $site ) { self::sync( (int) $j['record_id'], (int) $site ); }
			return count( $sites ) === 100 ? (int) end( $sites ) : null;
		}
		if ( 'seed' === $j['kind'] ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'records' ) . ' WHERE type=%s AND id>%d ORDER BY id LIMIT 100', $j['type'], $j['scan_after'] ) );
			Database::check( '' === $wpdb->last_error );
			foreach ( $ids as $id ) {
				if ( (int) $j['site_id'] ) { self::sync( (int) $id, (int) $j['site_id'] ); }
				else { Plugin::store()->reindex_global( (int) $id ); }
			}
			return count( $ids ) === 100 ? (int) end( $ids ) : null;
		}
		throw new \RuntimeException( 'Unknown job kind.' );
	}
	public static function status(): array {
		global $wpdb; $t = Database::table( 'jobs' );
		return array( 'pending' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE state='pending' AND (kind<>'publish' OR available_at<=UTC_TIMESTAMP())" ), 'failed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE state='failed'" ) );
	}
	public static function retry(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) { throw new \RuntimeException( 'Network permission required.' ); }
		global $wpdb;
		Database::check( $wpdb->query( 'UPDATE ' . Database::table( 'jobs' ) . " SET state='pending',attempts=0,available_at=UTC_TIMESTAMP() WHERE state='failed'" ) );
	}
}
