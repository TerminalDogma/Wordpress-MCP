<?php
namespace MSC;

/** Shared card layout for an editor's preview and the published feature. */
final class AutoListicalCards {
	public static function headline( array $c, int $count ): string {
		$subject = AutoListicalCatalog::types()[ $c['type'] ];
		$head = ( $count > 1 ? $count . ' ' : '' ) . ( 'worst' === ( $c['ranking'] ?? 'best' ) ? 'Worst ' : 'Best ' );
		if ( 'all' !== $c['window'] && 'custom' !== $c['window'] ) { $head .= 'New '; }
		if ( $c['genre'] ) { $head .= $c['genre'] . ' '; }
		if ( 'streaming' === $c['release'] ) { $head .= 'Streaming '; }
		$head .= $subject;
		if ( $c['person'] ) {
			$head .= ( array( 'actors' => ' Starring ', 'directors' => ' Directed by ', 'creators' => ' Created by ', 'screenwriters' => ' Written by ', 'producers' => ' Produced by ' )[ $c['role'] ] ?? ' With ' ) . $c['person'];
		}
		if ( $c['year'] ) { $head .= ' of ' . $c['year']; }
		if ( $c['decade'] ) { $head .= ' of the ' . $c['decade'] . 's'; }
		if ( $c['service'] || $c['platform'] ) { $head .= ' on ' . ( $c['service'] ?: $c['platform'] ); }
		$source = 'editorial' === $c['source'] ? get_bloginfo( 'name' ) : AutoListicalCatalog::sources( $c['type'] )[ $c['source'] ];
		return $head . ', Ranked by ' . $source;
	}

	private static function visible( array $entry ): bool {
		$r = Presentation::record( $entry['uuid'] );
		return $r && $entry['type'] === $r['type'] && (int) $r['mapping']['post_id'] === $entry['post']
			&& '' === get_post_field( 'post_password', $entry['post'], 'raw' )
			&& ( empty( $entry['score']['platform'] ) || 'msc_game' !== $entry['type'] || GamePolicy::platform_allowed( 0, $entry['score']['platform'] ) );
	}

	public static function render( array $snapshot, bool $admin = false ): string {
		$c = $snapshot['criteria'];
		$entries = array_filter( $snapshot['entries'], array( self::class, 'visible' ) );
		if ( ! $entries ) { return '<p>No ranked titles are currently available.</p>'; }
		$stamp = $snapshot['generated'] ?? current_time( 'mysql' );
		$source = 'editorial' === $c['source'] ? 'our reviews' : $entries[ array_key_first( $entries ) ]['score']['name'];
		ob_start();
		?>
		<div class="msc-ranked">
			<div class="msc-ranked-summary">
				<span><?php echo 'worst' === ( $c['ranking'] ?? 'best' ) ? 'Lowest rated by ' : 'Ranked by '; ?><?php echo esc_html( $source ); ?></span>
				<span><?php echo esc_html( mysql2date( 'M j, Y', $stamp ) ); ?></span>
			</div>
			<?php foreach ( $entries as $entry ) { self::card( $entry, $c, $admin ); } ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function card( array $entry, array $c, bool $admin ): void {
		$score = $entry['score'];
		$score_url = $score['url'];
		if ( isset( $score['review_id'] ) ) {
			$review = get_post( $score['review_id'] );
			$score_url = $review && 'publish' === $review->post_status && ! $review->post_password && Reviews::enabled() ? get_permalink( $review ) : '';
		}
		$type = array( 'msc_movie' => 'Movie', 'msc_show' => 'TV Show', 'msc_game' => 'Game' )[ $entry['type'] ];
		$info = array_filter( array( $type, $entry['year'], $entry['rating'] ) );
		if ( $entry['minutes'] ) { $info[] = $entry['minutes'] . ( 'msc_show' === $entry['type'] ? ' min / episode' : ' min' ); }
		if ( $entry['seasons'] ) { $info[] = sprintf( _n( '%d season', '%d seasons', $entry['seasons'] ), $entry['seasons'] ); }
		$image = Media::url( $entry['art'], 'medium' );
		$url = get_permalink( $entry['post'] );
		$details = $entry['credit'];
		if ( 'streaming' === $c['release'] || 'all' !== $c['window'] ) {
			$details = implode( ' · ', array_filter( array( $details, ( 'streaming' === $c['release'] ? 'Streaming ' : 'Released ' ) . mysql2date( 'M j, Y', $entry['date'] ) ) ) );
		}
		$available = $entry['platforms'] ?: $entry['services'];
		if ( $available ) {
			$details = implode( ' · ', array_filter( array( $details, implode( ', ', $available ) ) ) );
		}
		?>
		<section class="msc-ranked-entry" data-rank="<?php echo (int) $entry['rank']; ?>">
			<div class="msc-ranked-panel">
				<div class="msc-ranked-art" aria-hidden="true">
					<?php if ( $image ) { ?><img src="<?php echo esc_url( $image ); ?>" loading="lazy" alt=""><?php }
					else { ?><span><?php echo esc_html( mb_substr( $entry['title'], 0, 1 ) ); ?></span><?php } ?>
				</div>
				<div class="msc-ranked-main">
					<div class="msc-ranked-facts"><?php echo esc_html( implode( ' · ', $info ) ); ?></div>
					<h2><span class="msc-ranked-position">#<?php echo (int) $entry['rank']; ?></span>
						<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $entry['title'] ); ?></a>
					</h2>
					<?php if ( $entry['genres'] ) { ?><div class="msc-ranked-genres"><?php echo esc_html( implode( ' / ', $entry['genres'] ) ); ?></div><?php } ?>
					<?php if ( $details ) { ?><div class="msc-ranked-details"><?php echo esc_html( $details ); ?></div><?php } ?>
				</div>
				<div class="msc-ranked-score">
					<strong><?php echo esc_html( Reviews::number( $score['score'] ) ); ?><small><?php echo 'rotten_tomatoes' === $score['provider'] ? '%' : '/' . (int) $score['max']; ?></small></strong>
					<?php if ( $score_url ) { ?><a href="<?php echo esc_url( $score_url ); ?>"><?php } ?>
					<?php echo esc_html( 'editorial' === $score['provider'] ? 'Our review' : $score['name'] ); ?>
					<?php if ( $score_url ) { ?></a><?php } ?>
					<?php if ( ! empty( $score['platform'] ) ) { ?><div><?php echo esc_html( $score['platform'] ); ?></div><?php } ?>
				</div>
			</div>
			<div class="msc-ranked-blurb"><?php echo AutoListicalCatalog::blurb( $entry['blurb'] ); ?></div>
			<?php if ( $admin ) { ?>
				<a class="msc-ranked-edit" target="_blank" rel="noopener" href="<?php echo esc_url( self::edit_url( $entry['uuid'] ) ); ?>">Edit catalog entry</a>
			<?php } else {
				Attribution::collect_html( $entry['title'], wp_kses_post( $entry['attribution'] ) );
				if ( $image ) { Attribution::collect_media( $entry['art'], $entry['title'] ); }
			} ?>
		</section>
		<?php
	}

	public static function edit_url( string $uuid ): string {
		return add_query_arg( array( 'page' => 'msc', 'record' => $uuid, 'mode' => 'local' ), admin_url( 'admin.php' ) );
	}
}
