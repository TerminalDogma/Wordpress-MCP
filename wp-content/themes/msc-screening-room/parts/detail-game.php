<?php $r = $args['record']; $d = $r['data']; get_template_part( 'parts/hero', null, array( 'record' => $r, 'label' => 'Video Game', 'facts' => array( 'release_date' => 'First exact release date' ) ) ); ?>
<section class="story-section">
	<div class="story-copy">
		<h2>Game Overview</h2>
		<div class="prose catalog-description"><?php echo msc_screen_overview( $r ); ?></div>
		<h2 class="release-table-title">Release Dates</h2>
		<div class="release-table-wrap">
			<table class="release-table">
				<thead><tr><th>Platform</th><th>Region</th><th>Release date</th></tr></thead>
				<tbody>
					<?php foreach ( (array) ( $d['release_dates'] ?? array() ) as $row ) {
						if ( ! is_array( $row ) ) { continue; }
						$date = \MSC\ReleaseCalendar::date( $row['date'] ?? '' );
						$display = 'day' === ( $row['precision'] ?? '' ) && $date ? wp_date( 'M j, Y', strtotime( $date . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) ) : ( $row['display'] ?? 'TBD' );
						echo '<tr><td>' . esc_html( ( $row['platform'] ?? '' ) ?: 'Not specified' ) . '</td><td>' . esc_html( ( $row['region'] ?? '' ) ?: 'Not specified' ) . '</td><td>' . esc_html( $display ) . '</td></tr>';
					} ?>
				</tbody>
			</table>
		</div>
		<a class="text-link" href="<?php echo esc_url( \MSC\NetworkSites::calendar_url() ); ?>">Browse the release calendar →</a>
	</div>
	<section class="details-panel" aria-labelledby="game-details-heading">
		<h2 id="game-details-heading">Game Details</h2>
		<dl class="facts">
			<?php
			$legacy = \MSC\EntityCatalog::legacy_fields( $r['type'] );
			$facts = array( 'platforms' => 'Platforms', 'developers' => 'Developers', 'publishers' => 'Publishers', 'genres' => 'Genres', 'game_modes' => 'Game modes', 'player_count' => 'Players', 'content_rating' => 'ESRB rating' );
			foreach ( $facts as $field => $label ) {
				if ( in_array( $field, $legacy, true ) || empty( $d[ $field ] ) ) { continue; }
				$values = (array) $d[ $field ];
				if ( 'genres' === $field ) { $values = array_map( static fn( $genre ) => msc_screen_genre( $genre, $r['type'] ), $values ); }
				echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( implode( ', ', $values ) ) . '</dd></div>';
			}
			?>
		</dl>
		<?php echo \MSC\EntityCatalog::sidebar( $r ); ?>
	</section>
</section>

<?php get_template_part( 'parts/gallery', null, $args ); ?>
<?php \MSC\Trailers::render( $r ); ?>

<?php \MSC\ReviewScores::render( $r ); ?>
<?php get_template_part( 'parts/recent-articles', null, $args ); ?>
