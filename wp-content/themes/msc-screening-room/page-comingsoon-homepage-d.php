<?php
/** Template Name: ComingSoon Homepage Preview D */

use MSC\{Attribution, NetworkSites, Presentation, Reviews};

require_once __DIR__ . '/inc/comingsoon-preview.php';

$page_id = get_queried_object_id();
$samples = get_option( 'msc_cs_d_sample_posts', array() );
$trending = msc_cs_d_trending( $page_id, $samples );
$featured = msc_cs_d_posts( msc_cs_d_featured_ids(), array( 'post' ), 6 );
$latest = get_posts( array(
	'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
	'numberposts' => 15, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
	'msc_cs_d_include_samples' => true,
) );
$movies = array_slice( msc_cs_releases(), 0, 5 );
$week = msc_cs_d_week( $samples );
$movie_archive = get_post_type_archive_link( 'msc_movie' );
$calendar = NetworkSites::calendar_url();
$week_url = add_query_arg( array( 'calendar_view' => 'week', 'calendar_date' => $week['date'] ), $calendar );
$asset = '/assets/comingsoon/homepage-d.css';
wp_enqueue_style( 'cs-homepage-d', get_template_directory_uri() . $asset, array( 'network-presentation' ), (string) filemtime( get_template_directory() . $asset ) );
add_filter( 'wp_robots', static function ( array $robots ): array {
	unset( $robots['index'] );
	$robots['noindex'] = true;
	return $robots;
} );

$label_for = static function ( WP_Post $post ): string {
	return msc_cs_preview_meta( $post, 'label' ) ?: ( get_the_category( $post->ID )[0]->name ?? '' );
};
$story_card = static function ( WP_Post $post, string $layout, int $rank = 0 ) use ( $label_for ): void {
	$label = $label_for( $post );
	$lead = 'trending' === $layout && 1 === $rank;
	$byline = $lead ? msc_cs_preview_meta( $post, 'byline' ) ?: get_the_author_meta( 'display_name', $post->post_author ) : '';
	?>
	<article class="csd-story csd-story--<?php echo esc_attr( $layout ); ?>">
		<a href="<?php echo esc_url( get_permalink( $post ) ); ?>">
			<div class="csd-story-art">
				<?php msc_cs_preview_art( $post, $lead ); ?>
				<?php if ( $rank ) { ?><span class="csd-rank">#<?php echo esc_html( $rank ); ?></span><?php } ?>
				<?php if ( 'grid' === $layout && $label ) { ?><span class="csd-story-label"><?php echo esc_html( $label ); ?></span><?php } ?>
			</div>
			<div class="csd-story-copy">
				<?php if ( 'grid' !== $layout && $label ) { ?><span class="csd-story-label"><?php echo esc_html( $label ); ?></span><?php } ?>
				<h3><?php echo esc_html( get_the_title( $post ) ); ?></h3>
				<?php if ( $byline ) { ?><span class="csd-byline">By <?php echo esc_html( $byline ); ?></span><?php } ?>
			</div>
		</a>
	</article>
	<?php
};
$release_card = static function ( array $item, bool $weekly = false ): void {
	$record = $item['record'] ?? null;
	$poster = 'msc_movie' === ( $record['type'] ?? '' );
	$review = $record ? ( $weekly ? Reviews::own( $record ) : msc_cs_d_movie_score( $record ) ) : null;
	$service = $item['service'] ?? null;
	$date = new DateTimeImmutable( $item['date'], wp_timezone() );
	?>
	<li class="csd-release">
		<a href="<?php echo esc_url( $item['url'] ); ?>">
			<div class="csd-release-art<?php echo $poster ? ' csd-poster' : ''; ?>">
				<?php if ( $record ) { echo Presentation::image( $record, 'csd-poster-image', 'medium_large' ); Attribution::collect_image( $record ); }
				elseif ( ! empty( $item['post'] ) ) { msc_cs_preview_art( $item['post'] ); } ?>
				<?php if ( $service ) { ?><span class="csd-service"><?php if ( $service['logo'] ) { ?><img src="<?php echo esc_url( $service['logo'] ); ?>" alt="" loading="lazy"><?php } ?><?php echo esc_html( $service['title'] ); ?></span><?php } ?>
				<?php if ( $review ) { ?><span class="csd-score<?php echo $review['award'] ? ' award-' . esc_attr( $review['award'] ) : ''; ?>"><strong><?php echo esc_html( Reviews::number( $review['score'] ) ); ?><small>/10</small></strong><span><?php echo empty( $review['sample'] ) ? 'Review' : 'Sample'; ?><br>score</span></span><?php } ?>
			</div>
			<time datetime="<?php echo esc_attr( $item['date'] ); ?>"><?php echo esc_html( wp_date( $weekly ? 'D · M j' : 'M j', $date->getTimestamp() ) ); ?></time>
			<h3><?php echo esc_html( $item['title'] ); ?></h3>
			<span class="csd-release-kind"><?php echo esc_html( $item['kind'] ); ?></span>
		</a>
	</li>
	<?php
};

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'csd-home' ); ?> data-identity="a">
<?php wp_body_open(); ?>
<a class="skip-link" href="#main">Skip to content</a>
<header class="csd-masthead">
	<div class="csd-frame csd-masthead-inner">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="csd-brand">
			<img src="<?php echo esc_url( get_template_directory_uri() . '/assets/network/logo-a.svg' ); ?>" alt="ComingSoon.net" width="160" height="45">
		</a>
		<nav aria-label="Editorial">
			<a href="#latest" class="csd-nav-news">News</a>
			<a href="<?php echo esc_url( get_post_type_archive_link( 'msc_review' ) ?: msc_news_category_url( 'Reviews' ) ); ?>">Reviews</a>
			<a href="<?php echo esc_url( $featured ? '#featured' : msc_news_category_url( 'Features' ) ); ?>">Features</a>
		</nav>
		<div class="csd-masthead-actions">
			<?php if ( $movie_archive ) { ?><a class="csd-button csd-button--accent" href="<?php echo esc_url( $movie_archive ); ?>">Entertainment Database</a><?php } ?>
			<a class="csd-button csd-button--outline" href="<?php echo esc_url( $calendar ); ?>">Release Calendar</a>
		</div>
	</div>
</header>
<main id="main">
	<h1 class="screen-reader-text">ComingSoon homepage</h1>
	<?php if ( $trending['posts'] ) { ?>
	<section class="csd-trending" aria-labelledby="csd-trending-title">
		<div class="csd-frame">
			<div class="csd-trending-heading">
				<h2 id="csd-trending-title">Trending</h2>
				<span><?php echo esc_html( $trending['sample'] ? 'Sample ranking' : 'Most read' ); ?></span>
			</div>
			<div class="csd-trending-grid" data-count="<?php echo esc_attr( count( $trending['posts'] ) ); ?>">
				<?php foreach ( $trending['posts'] as $index => $post ) { $story_card( $post, 'trending', $index + 1 ); } ?>
			</div>
		</div>
	</section>
	<?php } ?>
	<?php if ( $movies ) { ?>
	<section class="csd-movies" aria-labelledby="csd-movies-title">
		<div class="csd-frame">
			<div class="csd-section-heading">
				<div><span class="csd-kicker">Movie database</span><h2 id="csd-movies-title">Latest &amp; Upcoming Movies</h2></div>
				<a class="csd-button csd-button--dark" href="<?php echo esc_url( add_query_arg( 'release_type', 'msc_movie', $week_url ) ); ?>">Movie releases this week</a>
			</div>
			<ul class="csd-releases" aria-label="Movie releases" tabindex="0">
				<?php foreach ( $movies as $movie ) { $release_card( $movie ); } ?>
			</ul>
		</div>
	</section>
	<?php } ?>
	<?php if ( $featured ) { ?>
	<section id="featured" class="csd-frame csd-editorial" aria-labelledby="csd-featured-title">
		<h2 id="csd-featured-title">Featured</h2>
		<div class="csd-story-grid csd-featured-grid" data-count="<?php echo esc_attr( count( $featured ) ); ?>">
			<?php foreach ( $featured as $post ) { $story_card( $post, 'grid' ); } ?>
		</div>
	</section>
	<?php } ?>
	<?php if ( $week['items'] ) { ?>
	<section class="csd-week" aria-labelledby="csd-week-title">
		<div class="csd-frame">
			<div class="csd-section-heading">
				<div>
					<span class="csd-kicker"><?php
						$start = new DateTimeImmutable( $week['start'], wp_timezone() );
						$last = ( new DateTimeImmutable( $week['end'], wp_timezone() ) )->modify( '-1 day' );
						echo esc_html( ( $week['sample'] ? 'Sample schedule · ' : '' ) . wp_date( 'M j', $start->getTimestamp() ) . ' – ' . wp_date( 'M j', $last->getTimestamp() ) );
					?></span>
					<h2 id="csd-week-title">What’s On This Week</h2>
				</div>
				<a class="csd-button csd-button--light" href="<?php echo esc_url( $week_url ); ?>">All releases this week</a>
			</div>
			<ul class="csd-releases" aria-label="TV and streaming releases" tabindex="0">
				<?php foreach ( $week['items'] as $item ) { $release_card( $item, true ); } ?>
			</ul>
		</div>
	</section>
	<?php } ?>
	<section id="latest" class="csd-frame csd-editorial" aria-labelledby="csd-latest-title">
		<h2 id="csd-latest-title">Latest</h2>
		<div class="csd-story-grid">
			<?php foreach ( array_slice( $latest, 0, 6 ) as $post ) { $story_card( $post, 'grid' ); } ?>
		</div>
		<?php if ( count( $latest ) > 6 ) { ?>
		<section class="csd-more" aria-labelledby="csd-more-title">
			<h2 id="csd-more-title">More</h2>
			<?php foreach ( array_slice( $latest, 6 ) as $post ) { $story_card( $post, 'list' ); } ?>
		</section>
		<?php } ?>
	</section>
</main>
<footer class="csd-footer">
	<div class="csd-frame">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">ComingSoon.net</a><span>Movies &amp; TV</span>
		<?php echo Attribution::footer(); ?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
