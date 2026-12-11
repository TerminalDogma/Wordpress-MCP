<?php
get_header();
while ( have_posts() ) :
	the_post();
	?>
	<article class="news-article">
		<nav class="breadcrumbs" aria-label="Breadcrumb">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a><span>/</span>
			<a href="<?php echo esc_url( get_post_type_archive_link( \MSC\AffiliateLists::TYPE ) ); ?>">Affiliate Posts</a>
		</nav>
		<h1><?php the_title(); ?></h1>
		<p class="article-byline"><?php echo esc_html( get_the_date() ); ?> · <?php the_author(); ?></p>
		<?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'large', array( 'class' => 'article-art' ) ); } ?>
		<div class="prose"><?php the_content(); ?></div>
	</article>
	<?php
endwhile;
get_footer();
