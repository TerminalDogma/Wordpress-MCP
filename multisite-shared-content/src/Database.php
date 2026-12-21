<?php
namespace MSC;

final class Database {
	public const VERSION = 6;
	private static int $transaction_depth = 0;
	private static bool $rollback_only = false;
	private static array $after_commit = array();
	private static array $after_rollback = array();
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->base_prefix . 'msc_' . get_current_network_id() . '_' . $name;
	}
	public static function check( $result ) {
		if ( false === $result ) { throw new DatabaseFailure( 'A shared-content database operation failed.' ); }
		return $result;
	}
	public static function transaction( callable $callback ) {
		global $wpdb;
		$depth = self::$transaction_depth; $savepoint = 'msc_transaction_' . $depth;
		$commit_checkpoint = count( self::$after_commit );
		$rollback_checkpoint = count( self::$after_rollback );
		self::check( ! self::$rollback_only );
		// A read before a row lock must not freeze the view of a later, serialized edit.
		if ( ! $depth ) { self::check( $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ); }
		self::check( $wpdb->query( $depth ? 'SAVEPOINT ' . $savepoint : 'START TRANSACTION' ) );
		++self::$transaction_depth;
		try {
			$result = $callback();
			self::check( ! self::$rollback_only );
			self::check( $wpdb->query( $depth ? 'RELEASE SAVEPOINT ' . $savepoint : 'COMMIT' ) );
			return $result;
		}
		catch ( \Throwable $e ) {
			self::$after_commit = array_slice( self::$after_commit, 0, $commit_checkpoint );
			$rolled_back = array_slice( self::$after_rollback, $rollback_checkpoint );
			self::$after_rollback = array_slice( self::$after_rollback, 0, $rollback_checkpoint );
			$rollback = $wpdb->query( $depth ? 'ROLLBACK TO SAVEPOINT ' . $savepoint : 'ROLLBACK' );
			if ( $depth && ( false === $rollback || false === $wpdb->query( 'RELEASE SAVEPOINT ' . $savepoint ) ) ) {
				self::$rollback_only = true;
			}
			foreach ( $rolled_back as $action ) {
				try { $action(); }
				catch ( \Throwable $error ) { error_log( 'Shared Content: a callback failed after rollback (' . get_class( $error ) . ').' ); }
			}
			throw $e;
		} finally {
			--self::$transaction_depth;
			if ( ! $depth ) {
				self::$rollback_only = false;
				$committed = self::$after_commit;
				self::$after_commit = array();
				self::$after_rollback = array();
				foreach ( $committed as $action ) {
					try { $action(); }
					catch ( \Throwable $error ) { error_log( 'Shared Content: a callback failed after commit (' . get_class( $error ) . ').' ); }
				}
			}
		}
	}
	/** Lock shared records before taking site, post, index, or cron row locks. */
	public static function lock_records( array $ids ): void {
		global $wpdb;
		self::assert_transaction();
		sort( $ids, SORT_NUMERIC );
		$table = self::table( 'records' );
		foreach ( array_unique( $ids ) as $id ) {
			$wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE id=%d FOR UPDATE", $id ) );
			self::check( '' === $wpdb->last_error );
		}
	}
	public static function assert_transaction(): void {
		self::check( self::in_transaction() && ! self::$rollback_only );
	}
	public static function record( int $id, callable $callback ) {
		return self::transaction( static function () use ( $id, $callback ) {
			self::lock_records( array( $id ) );
			return $callback();
		} );
	}
	public static function in_transaction(): bool { return self::$transaction_depth > 0; }
	public static function after_rollback( callable $callback ): void {
		if ( self::in_transaction() ) { self::$after_rollback[] = $callback; }
	}
	public static function after_commit( callable $callback ): void {
		if ( self::$transaction_depth ) { self::$after_commit[] = $callback; }
		else { $callback(); }
	}
	public static function lock( string $name, callable $callback, bool $skip_if_busy = false ) {
		global $wpdb;
		// GET_LOCK is server-wide. Separate installations can share a prefix and network ID.
		$key = 'msc:' . md5( DB_NAME . ':' . self::table( $name ) );
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $key, $skip_if_busy ? 0 : 5 ) );
		// Only a timeout means another worker owns the lock. SQL errors must still surface.
		if ( $skip_if_busy && '0' === (string) $acquired ) { return null; }
		if ( '1' !== (string) $acquired ) {
			throw new DatabaseFailure( 'This record is busy. Try again shortly.' );
		}
		try { return $callback(); } finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
	}
	public static function upgrade(): void {
		$network = get_current_network_id();
		if ( (int) get_network_option( $network, 'msc_db_version' ) >= self::VERSION ) { return; }
		self::lock( 'database-upgrade', static function () use ( $network ) {
			wp_cache_delete( $network . ':msc_db_version', 'site-options' );
			wp_cache_delete( $network . ':notoptions', 'site-options' );
			if ( (int) get_network_option( $network, 'msc_db_version' ) < self::VERSION ) { self::migrate(); }
		} );
	}
	public static function migrate(): void {
		global $wpdb;
		$network = get_current_network_id();
		$installed = (int) get_network_option( $network, 'msc_db_version' );
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$r = self::table( 'records' ); $o = self::table( 'overrides' ); $m = self::table( 'maps' );
		$v = self::table( 'revisions' ); $j = self::table( 'jobs' ); $i = self::table( 'lookup' );
		$b = self::table( 'bulk_publications' );
		$history = self::table( 'publication_history' );
		$sql = array(
			"CREATE TABLE $r (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 uuid char(36) NOT NULL,
 type varchar(20) NOT NULL,
 data longtext NOT NULL,
 state varchar(12) NOT NULL DEFAULT 'active',
 version bigint unsigned NOT NULL DEFAULT 1,
 author bigint unsigned NOT NULL,
 updated_at datetime NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY uuid (uuid),
 KEY type_state (type,state,id)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $o (
 record_id bigint unsigned NOT NULL,
 site_id bigint unsigned NOT NULL,
 field varchar(64) NOT NULL,
 value longtext NOT NULL,
 PRIMARY KEY  (record_id,site_id,field),
 KEY site (site_id,record_id)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $m (
 record_id bigint unsigned NOT NULL,
 site_id bigint unsigned NOT NULL,
 post_id bigint unsigned DEFAULT NULL,
 version bigint unsigned NOT NULL DEFAULT 0,
 local_version bigint unsigned NOT NULL DEFAULT 1,
 status varchar(12) NOT NULL DEFAULT 'draft',
 suppressed tinyint NOT NULL DEFAULT 0,
 PRIMARY KEY  (record_id,site_id),
 UNIQUE KEY local_post (site_id,post_id)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $v (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 record_id bigint unsigned NOT NULL,
 version bigint unsigned NOT NULL,
 actor bigint unsigned NOT NULL,
 site_id bigint unsigned NOT NULL,
 snapshot longtext NOT NULL,
 created_at datetime NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY revision (record_id,version)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $j (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 job_key varchar(100) NOT NULL,
 kind varchar(12) NOT NULL,
 record_id bigint unsigned NOT NULL DEFAULT 0,
 site_id bigint unsigned NOT NULL DEFAULT 0,
 type varchar(20) NOT NULL DEFAULT '',
 scan_after bigint unsigned NOT NULL DEFAULT 0,
 generation bigint unsigned NOT NULL DEFAULT 1,
 attempts int NOT NULL DEFAULT 0,
 state varchar(12) NOT NULL DEFAULT 'pending',
 available_at datetime NOT NULL,
 last_error text NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY job_key (job_key),
 KEY runnable (state,available_at,id)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $i (
 record_id bigint unsigned NOT NULL,
 site_id bigint unsigned NOT NULL,
 field varchar(64) NOT NULL,
 text_value varchar(191) NOT NULL DEFAULT '',
 full_text_value longtext DEFAULT NULL,
 number_value double DEFAULT NULL,
 integer_value bigint DEFAULT NULL,
 PRIMARY KEY  (record_id,site_id,field),
 KEY text_query (site_id,field,text_value,record_id),
 KEY number_query (site_id,field,number_value,record_id),
 KEY integer_query (site_id,field,integer_value,record_id)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $b (
 token char(36) NOT NULL,
 payload longtext NOT NULL,
 expires_at datetime NOT NULL,
 PRIMARY KEY  (token),
 KEY expires (expires_at)
) ENGINE=InnoDB $c;",
			"CREATE TABLE $history (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 site_id bigint unsigned NOT NULL,
 post_id bigint unsigned NOT NULL,
 actor bigint unsigned NOT NULL,
 actor_name varchar(250) NOT NULL,
 occurred_gmt datetime NOT NULL,
 action varchar(32) NOT NULL,
 previous_status varchar(20) NOT NULL,
 status varchar(20) NOT NULL,
 prior_revision bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY  (id),
 KEY article (site_id,post_id,id)
) ENGINE=InnoDB $c;",
		);
		foreach ( $sql as $statement ) { dbDelta( $statement ); }
		foreach ( array( $r, $o, $m, $v, $j, $i, $b, $history ) as $table ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				throw new \RuntimeException( 'Could not initialize MSC tables.' );
			}
		}
		if ( 'full_text_value' !== $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM $i LIKE %s", $wpdb->esc_like( 'full_text_value' ) ) ) ) {
			throw new \RuntimeException( 'Could not extend the shared-content lookup table.' );
		}
		$number = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM $i LIKE %s", $wpdb->esc_like( 'number_value' ) ), ARRAY_A );
		$integer = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM $i LIKE %s", $wpdb->esc_like( 'integer_value' ) ), ARRAY_A );
		if ( 'double' !== ( $number['Type'] ?? '' ) || ! str_starts_with( $integer['Type'] ?? '', 'bigint' ) ) {
			throw new \RuntimeException( 'Could not upgrade the numeric lookup columns.' );
		}
		if ( $installed > 0 && $installed < 5 ) { Queue::backfill_schedules(); }
		update_network_option( $network, 'msc_db_version', self::VERSION );
	}
}
