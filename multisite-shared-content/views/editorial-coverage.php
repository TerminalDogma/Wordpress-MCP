<?php
/** @var \WP_Post[] $items Published milestones in display order. */
namespace MSC;

$full = 'full' === $context;
$tea = 'tea' === $context;
$heading = $full ? 'Timeline updates' : Presentation::text( $title );
$heading_id = wp_unique_id( 'msc-coverage-heading-' );
$show_action = ! $full && ( ! $tea || $destination !== $link );
$date_format = 'M j, Y';
if ( ! $full ) {
	$year = wp_date( 'Y' );
	$date_format = 'M j';
	foreach ( $items as $story ) {
		if ( $year !== get_the_date( 'Y', $story ) ) { $date_format = 'M j, Y'; break; }
	}
}
?>
<section class="msc-coverage msc-coverage--<?php echo esc_attr( $context ); ?>" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
	<div class="msc-coverage-inner<?php echo 'home' === $context ? ' csd-frame' : ''; ?>">
		<?php if ( ! $full ) { ?>
			<div class="msc-coverage-lead<?php echo $art ? ' has-art' : ''; ?>">
				<?php if ( $art ) { ?><div class="msc-coverage-art"><?php echo $art; ?></div><?php } ?>
				<div class="msc-coverage-intro">
					<span class="msc-coverage-label">Coverage timeline</span>
					<h2 id="<?php echo esc_attr( $heading_id ); ?>"><a href="<?php echo esc_url( $destination ); ?>"><?php echo esc_html( $heading ); ?></a></h2>
				</div>
				<?php if ( $show_action ) { ?><a class="msc-coverage-link" href="<?php echo esc_url( $link ); ?>">Full timeline</a><?php } ?>
			</div>
		<?php } else { ?>
			<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $heading ); ?></h2>
		<?php } ?>
		<?php if ( $items ) { ?><ol class="msc-coverage-updates" role="list">
			<?php foreach ( $items as $story ) { ?>
				<li>
					<time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $story ) ); ?>"><?php echo esc_html( get_the_date( $date_format, $story ) ); ?></time>
					<span class="msc-coverage-marker" aria-hidden="true"></span>
					<a href="<?php echo esc_url( get_permalink( $story ) ); ?>"><?php echo esc_html( Presentation::text( $story->post_title ) ); ?></a>
				</li>
			<?php } ?>
		</ol><?php } ?>
		<?php if ( $full && $subject ) { ?>
			<p class="msc-coverage-subject">Related database entry <a href="<?php echo esc_url( get_permalink( $subject ) ); ?>"><?php echo esc_html( Presentation::text( $subject->post_title ) ); ?></a></p>
		<?php } ?>
	</div>
</section>
