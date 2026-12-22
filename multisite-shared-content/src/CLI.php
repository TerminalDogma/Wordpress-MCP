<?php
namespace MSC;
final class CLI {
	/** Configure the installed network presentation sites and their default content types once. */
	public function sites(): void { NetworkSites::setup(); \WP_CLI::success( 'Configured the installed site profiles and their content types.' ); }
	/** One-time Site A catch-up. Promotes source overrides and resets conflicting destination overrides. */
	public function reconcile(): void { \WP_CLI::success( 'Site A catch-up: ' . wp_json_encode( SiteAUpdate::run() ) ); }
	/**
	 * Copy legacy catalog descriptions into empty Overview and Biography fields.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Count changes without writing records.
	 *
	 * @subcommand migrate-overviews
	 */
	public function migrate_overviews( $args, $assoc ): void {
		$preview = isset( $assoc['dry-run'] );
		$totals = OverviewMigration::run( $preview );
		\WP_CLI::success( sprintf( '%s %d shared descriptions and %d site-specific descriptions.', $preview ? 'Would transfer' : 'Transferred', $totals['shared'], $totals['local'] ) );
	}
	/** Process durable jobs. ## OPTIONS
	 * [--limit=<number>]
	 * : Maximum jobs; runtime is capped at 20 seconds.
	 */
	public function queue( $args, $assoc ): void { \WP_CLI::log( wp_json_encode( Queue::run( (int) ( $assoc['limit'] ?? 100 ) ) ) ); }
	/**
	 * Import GameRevolution's published game catalog into shared Video Games drafts.
	 *
	 * ## OPTIONS
	 *
	 * [--game=<game>]
	 * : Import one GameRevolution game URL, slug or numeric post ID.
	 *
	 * [--input=<file>]
	 * : Import a GameRevolution JSON export. Use - to read from standard input.
	 *
	 * [--target=<uuid>]
	 * : Connect the selected game to an existing shared record after reviewing its identity.
	 *
	 * [--page=<number>]
	 * : Start with this catalog page. Defaults to 1.
	 *
	 * [--all]
	 * : Continue from the starting page through the end of the catalog.
	 *
	 * [--dry-run]
	 * : Show proposed changes without saving fields or downloading artwork.
	 *
	 * [--metadata-only]
	 * : Import fields only.
	 *
	 * [--with-screenshots]
	 * : Download available screenshots as well as the cover.
	 */
	public function gamerevolution( $args, $assoc ): void {
		$game = $assoc['game'] ?? '';
		$input = $assoc['input'] ?? '';
		$target = $assoc['target'] ?? '';
		$page = $assoc['page'] ?? '1';
		$all = ! empty( $assoc['all'] );
		if ( ! preg_match( '/^[1-9][0-9]{0,7}$/D', $page ) || ( $game && $input ) || ( ( $game || $input ) && ( $all || isset( $assoc['page'] ) ) ) || ( $target && ( ! ( $game || $input ) || ! wp_is_uuid( $target ) ) ) || isset( $assoc['metadata-only'], $assoc['with-screenshots'] ) ) {
			\WP_CLI::error( 'Choose --game, --input, or live catalog pagination. Use --target with one game and choose one media option.' );
		}
		$media = ! isset( $assoc['metadata-only'] );
		$screenshots = ! empty( $assoc['with-screenshots'] );
		$dry_run = ! empty( $assoc['dry-run'] );
		$failures = 0;
		$read = 0;
		$page = (int) $page;
		try {
			GameRevolutionImport::allowed();
			$export = $input ? GameRevolutionSource::read_export( $input ) : null;
			if ( $target && $export && 1 !== count( $export['games'] ) ) { throw new SourceError( 'Use --target only with an export containing a single game.' ); }
			do {
				$batch = $export ?? ( $game ? array( 'games' => array( GameRevolutionSource::game( $game ) ), 'next' => null ) : GameRevolutionSource::page( $page ) );
				if ( ! $game && ! $export ) { \WP_CLI::log( 'Catalog page ' . $page . ' (' . count( $batch['games'] ) . ' games)' ); }
				foreach ( $batch['games'] as $row ) {
					++$read;
					$id = $row['id'] ?? '?';
					try {
						$result = GameRevolutionImport::save( $row, $dry_run, $media, $screenshots, $target, $export['media'] ?? null );
						$record = $result['record'];
						if ( ! $dry_run && $record ) {
							$local = Plugin::store()->mapping( (int) $record['id'] );
							if ( ! $local || (int) $local['version'] !== (int) $record['version'] ) {
								Plugin::materializer()->sync( (int) $record['id'], get_current_blog_id() );
							}
						}
						\WP_CLI::log( $id . ' ' . $result['title'] . ' — ' . $result['status'] . ( $record ? ' · ' . $record['uuid'] : '' ) );
						if ( $dry_run ) { \WP_CLI::log( '  ' . implode( ', ', $result['fields'] ) . ( $result['cover'] ? ' · cover' : '' ) . ( $result['screenshots'] ? ' · ' . $result['screenshots'] . ' screenshots' : '' ) ); }
						foreach ( $result['warnings'] as $warning ) { \WP_CLI::warning( $id . ': ' . $warning ); }
					} catch ( \Throwable $error ) {
						++$failures;
						\WP_CLI::warning( $id . ': ' . $error->getMessage() );
					}
				}
				$page = $batch['next'];
				if ( $all && $page ) { sleep( 1 ); }
			} while ( $all && $page );
		} catch ( \Throwable $error ) {
			\WP_CLI::error( $error->getMessage() . ( $game || $input ? '' : ' Resume the live import with --page=' . $page . '.' ) );
		}
		if ( $failures ) {
			$retry = $input ? ' Review the reported records and retry the export.' : ' Retry the reported IDs individually with --game.';
			\WP_CLI::error( $failures . ' game records need review.' . $retry );
		}
		if ( $page ) { \WP_CLI::log( 'Next catalog page: --page=' . $page ); }
		\WP_CLI::success( $read . ( $dry_run ? ' game records checked.' : ' game records processed. Review imported drafts under Video Games.' ) );
	}
    /** Rebuild complete training drafts, replacing untouched old stubs. ## OPTIONS
     * [--resume=<token>]
     * : Resume an interrupted import token printed by this command.
     */
    public function training( $args, $assoc ): void {
        $token = $assoc['resume'] ?? TrainingCatalog::start(); TrainingCatalog::job( $token );
        \WP_CLI::log( 'Import token: ' . $token . ' (resume with wp --user=1 msc training --resume=' . $token . ')' );
        do { $job = TrainingCatalog::step( $token ); \WP_CLI::log( $job['index'] . ' / 500 processed' ); if ( ! empty( $job['retry_after'] ) ) { \WP_CLI::log( 'Waiting for the source request window.' ); sleep( min( 60, (int) $job['retry_after'] ) ); } } while ( $job['index'] < 500 );
        $counts = array_count_values( array_column( $job['results'], 'status' ) ); \WP_CLI::log( wp_json_encode( $counts ) ); $failures = 0;
        foreach ( $job['results'] as $result ) { if ( str_starts_with( $result['status'], 'Needs review:' ) ) { ++$failures; \WP_CLI::warning( $result['title'] . ': ' . $result['status'] ); } }
        if ( $failures ) { \WP_CLI::error( $failures . ' titles remain incomplete. Run the command again to retry; completed and editorial records will be retained.' ); }
        \WP_CLI::success( 'Complete training records are ready for editorial review. Publish from the Movies and TV Shows post lists.' );
    }

    /** Create and publish the MCU in-universe timeline example once. */
    public function timeline(): void {
        $record = TimelineDemo::seed();
        if ( ! $record ) { \WP_CLI::warning( 'No site has Timelines enabled or the original example was deleted.' ); return; }
        \WP_CLI::success( 'MCU In-Universe Timeline example record: ' . $record['uuid'] . '. Find it under Timelines.' );
    }

	/** Print queue totals. */
	public function status(): void { \WP_CLI::log( wp_json_encode( Queue::status() ) ); }
	/** Retry failed jobs (run as a network administrator). */
	public function retry(): void { Queue::retry(); \WP_CLI::success( 'Failed jobs requeued.' ); }
}
