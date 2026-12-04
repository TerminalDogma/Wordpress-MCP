<?php
get_header();
while ( have_posts() ) {
	the_post(); ?>
	<article class="reading-width msc-coverage-page">
		<header>
			<h1><?php the_title(); ?></h1>
			<?php if ( ! post_password_required() && has_excerpt() ) { ?><p class="msc-coverage-summary"><?php echo esc_html( wp_strip_all_tags( get_the_excerpt() ) ); ?></p><?php } ?>
		</header>
		<div class="prose"><?php the_content(); ?></div>
		<?php if ( ! post_password_required() ) { echo \MSC\EditorialCoverage::render( get_the_ID(), 'full' ); } ?>
	</article>
<?php }
get_footer();
