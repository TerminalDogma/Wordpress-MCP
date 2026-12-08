<?php
use MSC\{EditorialCoverage, Presentation};

$page = $args['page'];
$coverage = $args['coverage'];
if ( ! $coverage || ( ! $coverage->posts && 1 === $page ) ) {
	return;
}

$link = get_permalink();
$page_url = static fn( int $number ): string => ( $number > 1 ? add_query_arg( 'coverage_page', $number, $link ) : $link ) . '#more-coverage';
$hub_art = get_post_thumbnail_id();
$lead_art = $coverage->posts ? get_post_thumbnail_id( $coverage->posts[0] ) : 0;
$has_lead = 4 === count( $coverage->posts ) && $lead_art && $lead_art !== $hub_art;
$seen_art = array();
?>
<section id="more-coverage" class="msc-coverage-hub-stories" aria-labelledby="more-coverage-heading">
	<h2 id="more-coverage-heading">More coverage</h2>
	<?php if ( $coverage->posts ) { ?>
		<ul class="msc-coverage-hub-list<?php echo $has_lead ? ' has-lead' : ''; ?>" role="list">
			<?php foreach ( $coverage->posts as $story ) {
				// Avoid putting the same artwork on consecutive cards when articles reuse the hub image.
				$art = get_post_thumbnail_id( $story );
				$show_art = $art && $art !== $hub_art && ! isset( $seen_art[ $art ] );
				if ( $show_art ) {
					$seen_art[ $art ] = true;
					EditorialCoverage::collect_archive_art( $story );
				}
				?>
				<li>
					<a href="<?php echo esc_url( get_permalink( $story ) ); ?>">
						<?php if ( $show_art ) { ?><div class="msc-hub-story-art"><?php echo get_the_post_thumbnail( $story, 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) ); ?></div><?php } ?>
						<div class="msc-hub-story-copy">
							<time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $story ) ); ?>"><?php echo esc_html( get_the_date( 'M j, Y', $story ) ); ?></time>
							<h3><?php echo esc_html( Presentation::text( $story->post_title ) ); ?></h3>
							<?php if ( $story->post_excerpt ) { ?><p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $story->post_excerpt ), 24 ) ); ?></p><?php } ?>
						</div>
					</a>
				</li>
			<?php } ?>
		</ul>
	<?php } else { ?>
		<p>No stories on this page.</p>
	<?php } ?>
	<?php if ( $page > 1 || $coverage->max_num_pages > 1 ) { ?>
		<nav class="msc-coverage-hub-pages" aria-label="Coverage pages">
			<?php if ( $page > 1 ) { ?>
				<a href="<?php echo esc_url( $page_url( $coverage->posts ? $page - 1 : 1 ) ); ?>" rel="prev">Newer stories</a>
			<?php } ?>
			<?php if ( $page < $coverage->max_num_pages ) { ?>
				<a href="<?php echo esc_url( $page_url( $page + 1 ) ); ?>" rel="next">Older stories</a>
			<?php } ?>
		</nav>
	<?php } ?>
</section>
