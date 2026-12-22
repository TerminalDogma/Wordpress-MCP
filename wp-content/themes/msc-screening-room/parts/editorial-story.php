<?php
use MSC\{ArticleTypes, TestSiteSections};

$story = $args['story'];
$position = $args['position'];
$lead = 'lead' === $position;
$primary = TestSiteSections::primary( $story );
$label = ArticleTypes::headline_label( $story, $primary ) ?? match ( ArticleTypes::assigned( $story->ID ) ) {
	'trailers' => 'Trailer',
	'reviews' => 'Review',
	'guides' => 'Guide',
	default => $primary->name ?? '',
};
$sizes = match ( $position ) {
	'lead' => '(max-width: 969px) 100vw, 800px',
	'pick' => '(max-width: 720px) 33vw, 180px',
	default => '(max-width: 600px) 100vw, 450px',
};
$title = get_the_title( $story ) ?: 'Untitled';
$summary = 'latest' === $position && has_excerpt( $story ) && ! post_password_required( $story )
	&& ! get_post_meta( $story->ID, '_msc_network_demo_slug', true ) ? wp_strip_all_tags( get_the_excerpt( $story ) ) : '';
?>
<article class="section-story section-story--<?php echo esc_attr( $position ); ?>">
	<a href="<?php echo esc_url( get_permalink( $story ) ); ?>">
		<div class="section-photo">
			<?php
			if ( has_post_thumbnail( $story ) || get_post_meta( $story->ID, '_msc_cs_d_sample_slug', true ) ) {
				require_once get_template_directory() . '/inc/comingsoon-preview.php';
				msc_cs_preview_art( $story, $lead, $sizes );
			} elseif ( get_post_meta( $story->ID, '_msc_network_demo_slug', true ) ) {
				msc_news_art( $story, 'section-demo-art', $sizes, $lead );
			} else {
				?>
				<img class="section-wordmark" src="<?php echo esc_url( get_template_directory_uri() . '/assets/network/logo-' . msc_network_homepage_identity() . '.svg' ); ?>" alt="">
				<?php
			}
			?>
		</div>
		<div class="section-copy">
			<?php if ( $label ) : ?><span class="section-label"><?php echo esc_html( $label ); ?></span><?php endif; ?>
			<h2><?php echo esc_html( $title ); ?></h2>
			<?php if ( $summary ) : ?><p><?php echo esc_html( $summary ); ?></p><?php endif; ?>
			<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $story ) ); ?>"><?php echo esc_html( get_the_date( 'M j, Y', $story ) ); ?></time>
		</div>
	</a>
</article>
