<?php
/** Keep the WordPress archive query and pagination, including the topic and article type filters. */
use MSC\{AdPlacements, TestSiteSections};

global $wp_query;
$term = get_queried_object();
$topic = TestSiteSections::hub( $term->slug )[0] ?? $term->slug;
$sections = is_category() ? TestSiteSections::related_hubs( $term ) : array();
$heading = single_term_title( '', false );
$short = match ( $topic ) {
	'ps4', 'ps5' => strtoupper( $topic ),
	'psvr' => 'PlayStation VR',
	default => $heading,
};
$asset = '/assets/editorial-section.css';
wp_enqueue_style( 'msc-editorial-section', get_template_directory_uri() . $asset, array( 'network-presentation' ), (string) filemtime( get_template_directory() . $asset ) );
$layout = array( 'section_layout' => true );
get_header( null, $layout );

$stories = $wp_query->posts;
update_post_thumbnail_cache( $wp_query );
$lead = ! is_paged() && $stories ? array_shift( $stories ) : null;
$support = $lead && count( $stories ) >= 7 ? array_splice( $stories, 0, 3 ) : array();
$rail = AdPlacements::has_sidebar();
$card = static function ( WP_Post $story, string $position ): void {
	get_template_part( 'parts/editorial-story', null, compact( 'story', 'position' ) );
};
?>
<div class="editorial-section">
	<div class="archive-heading">
		<h1>
			<?php if ( in_array( $topic, array( 'movies', 'film' ), true ) ) : ?>
				<svg aria-hidden="true" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round">
					<path fill="var(--csd-accent)" d="M5 20h38v20a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3Z"/>
					<path fill="currentColor" d="M5 20 3 11 40 3l2 9Z"/><path stroke="white" d="m11 10 5 6m6-8 5 6m6-9 5 6"/>
					<path d="M5 28h38m-26-8-5 8m17-8-5 8m17-8-5 8"/>
				</svg>
			<?php elseif ( 'tv' === $topic ) : ?>
				<svg aria-hidden="true" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round">
					<path d="m15 4 9 9 9-9M12 38l-3 5m27-5 3 5"/><rect fill="var(--csd-accent)" x="3" y="13" width="42" height="26" rx="5"/>
					<rect fill="white" x="9" y="19" width="21" height="14" rx="2"/><path d="M37 22v1m0 6v1"/>
				</svg>
			<?php else : ?>
				<span class="section-mark" aria-hidden="true"></span>
			<?php endif; ?>
			<?php echo esc_html( $heading ); ?>
		</h1>
		<?php if ( $sections ) : ?>
			<nav class="article-sections" aria-label="Related sections">
				<?php foreach ( $sections as $label => $section ) : ?>
					<a href="<?php echo esc_url( get_category_link( $section ) ); ?>"<?php if ( $term->term_id === $section->term_id ) { ?> aria-current="page"<?php } ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
	</div>
	<div class="section-feed<?php if ( $rail ) { echo ' cs-news-layout'; } ?>">
		<div class="archive-grid">
			<?php if ( $support ) : ?>
				<div class="section-cover">
					<?php $card( $lead, 'lead' ); ?>
					<div class="section-picks">
						<?php foreach ( $support as $story ) { $card( $story, 'pick' ); } ?>
					</div>
				</div>
			<?php endif; ?>
			<div class="cs-news-body">
				<?php if ( $lead && ! $support ) { $card( $lead, 'lead' ); } ?>
				<?php if ( ! $wp_query->post_count ) : ?>
					<p>There are no published stories in this section yet.</p>
				<?php endif; ?>
				<?php if ( $stories ) : ?>
					<?php if ( $lead ) : ?>
						<h2 class="section-heading-more">More in <?php echo esc_html( $short ); ?></h2>
					<?php endif; ?>
					<div class="section-latest">
						<?php foreach ( $stories as $story ) { $card( $story, 'latest' ); } ?>
					</div>
				<?php endif; ?>
				<?php the_posts_pagination( array( 'prev_text' => 'Previous', 'next_text' => 'Next' ) ); ?>
			</div>
		</div>
		<?php if ( $rail ) { AdPlacements::sidebar( wp_list_pluck( $wp_query->posts, 'ID' ) ); } ?>
	</div>
</div>
<?php get_footer( null, $layout ); ?>
