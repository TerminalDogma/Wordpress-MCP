<?php
use MSC\{EditorialCoverage, Presentation};

$style = '/assets/coverage-hub.css';
wp_enqueue_style( 'msc-coverage-hub', get_template_directory_uri() . $style, array( EditorialCoverage::STYLESHEET ), (string) filemtime( get_template_directory() . $style ) );

get_header();
while ( have_posts() ) {
	the_post();
	if ( post_password_required() ) { ?>
		<article class="reading-width">
			<h1><?php the_title(); ?></h1>
			<?php the_content(); ?>
		</article>
		<?php continue;
	}

	$topic_id = get_the_ID();
	$public = EditorialCoverage::public_post( $topic_id, 'topic' );
	$milestones = $public ? EditorialCoverage::milestones( $topic_id ) : array();
	$requested = $_GET['coverage_page'] ?? '';
	$page = is_string( $requested ) && preg_match( '/^[1-9][0-9]{0,5}$/D', $requested ) ? (int) $requested : 1;
	$coverage = EditorialCoverage::tagged_stories( $topic_id, $page, $milestones );

	// Compare the newest tagged follow-up with the curated milestones by publication date.
	$first_page = 1 === $page ? $coverage : EditorialCoverage::tagged_stories( $topic_id, 1, $milestones );
	$latest = $first_page->posts[0] ?? null;
	foreach ( $milestones as $story ) {
		if ( ! $latest || array( $story->post_date, $story->ID ) > array( $latest->post_date, $latest->ID ) ) {
			$latest = $story;
		}
	}
	list( $kind, $status ) = EditorialCoverage::story_labels( $topic_id );
	$has_art = has_post_thumbnail();
	$has_more = $coverage && ( $coverage->posts || $page > 1 );
	?>
	<article class="msc-coverage-page">
		<header class="msc-hub-hero<?php echo $has_art ? ' has-art' : ''; ?>">
			<?php if ( $has_art ) { ?>
				<div class="msc-hub-hero-art">
					<?php the_post_thumbnail( 'large', array( 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high' ) ); ?>
				</div>
			<?php } ?>
			<div class="msc-hub-hero-copy">
				<?php if ( $kind ) { ?><p class="msc-hub-kind"><?php echo esc_html( $kind ); ?></p><?php } ?>
				<h1><?php the_title(); ?></h1>
				<?php if ( has_excerpt() ) { ?><p class="msc-hub-deck"><?php echo esc_html( wp_strip_all_tags( get_the_excerpt() ) ); ?></p><?php } ?>
				<?php if ( $status ) { ?><p class="msc-hub-status"><?php echo esc_html( $status ); ?></p><?php } ?>
			</div>
		</header>

		<?php if ( $milestones || $has_more ) { ?>
			<nav class="msc-hub-jump" aria-label="Coverage on this page">
				<?php if ( $latest ) { ?><a href="#coverage-latest">Latest development</a><?php } ?>
				<?php if ( $milestones ) { ?><a href="#coverage-timeline">Timeline</a><?php } ?>
				<?php if ( $has_more ) { ?><a href="#more-coverage">More coverage</a><?php } ?>
			</nav>
		<?php } ?>

		<div class="msc-hub-briefing<?php echo $latest ? ' has-latest' : ''; ?>">
			<?php if ( $latest ) { ?>
				<aside class="msc-hub-latest" id="coverage-latest" aria-labelledby="coverage-latest-title">
					<h2 id="coverage-latest-title">Latest development</h2>
					<time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $latest ) ); ?>"><?php echo esc_html( get_the_date( 'M j, Y', $latest ) ); ?></time>
					<h3><a href="<?php echo esc_url( get_permalink( $latest ) ); ?>"><?php echo esc_html( Presentation::text( $latest->post_title ) ); ?></a></h3>
					<?php if ( $latest->post_excerpt ) { ?><p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $latest->post_excerpt ), 33 ) ); ?></p><?php } ?>
				</aside>
			<?php } ?>
			<?php if ( trim( get_post_field( 'post_content', $topic_id, 'raw' ) ) ) { ?>
				<div class="prose msc-hub-overview">
					<h2>Where things stand</h2>
					<?php the_content(); ?>
				</div>
			<?php } ?>
		</div>
		<?php if ( $milestones ) { ?>
			<div id="coverage-timeline"><?php echo EditorialCoverage::render( $topic_id, 'full', $milestones ); ?></div>
		<?php } ?>
		<?php get_template_part( 'parts/coverage-hub-stories', null, array( 'coverage' => $coverage, 'page' => $page ) ); ?>
	</article>
	<?php
}
get_footer();
