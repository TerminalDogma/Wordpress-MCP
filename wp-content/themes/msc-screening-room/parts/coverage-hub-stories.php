<?php
use MSC\{EditorialCoverage, Presentation};

$requested = $_GET['coverage_page'] ?? '';
$page = is_string( $requested ) && preg_match( '/^[1-9][0-9]{0,5}$/D', $requested ) ? (int) $requested : 1;
$coverage = EditorialCoverage::tagged_stories( get_the_ID(), $page );
if ( ! $coverage || ( ! $coverage->posts && 1 === $page ) ) {
	return;
}

$link = get_permalink();
$page_url = static fn( int $number ): string => ( $number > 1 ? add_query_arg( 'coverage_page', $number, $link ) : $link ) . '#more-coverage';
?>
<section id="more-coverage" class="msc-coverage-hub-stories" aria-labelledby="more-coverage-heading">
	<h2 id="more-coverage-heading">More coverage</h2>
	<?php if ( $coverage->posts ) { ?>
		<ul class="msc-coverage-hub-list" role="list">
			<?php foreach ( $coverage->posts as $story ) { ?>
				<li>
					<a href="<?php echo esc_url( get_permalink( $story ) ); ?>"><?php echo esc_html( Presentation::text( $story->post_title ) ); ?></a>
					<time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $story ) ); ?>"><?php echo esc_html( get_the_date( 'M j, Y', $story ) ); ?></time>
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
