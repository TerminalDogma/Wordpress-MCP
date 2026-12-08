<?php
/** @var \WP_Post[] $items Published milestones in display order. */
namespace MSC;

$full = 'full' === $context;
$heading = $full ? 'Timeline updates' : $title;
$heading_id = wp_unique_id( 'msc-coverage-heading-' );
$rail_id = $heading_id . '-rail';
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
			<div class="msc-coverage-lead">
				<div class="msc-coverage-intro">
					<span class="msc-coverage-label">Coverage timeline</span>
					<h2 id="<?php echo esc_attr( $heading_id ); ?>"><a href="<?php echo esc_url( $destination ); ?>"><?php echo esc_html( $heading ); ?></a></h2>
				</div>
				<div class="msc-coverage-actions">
					<a class="msc-coverage-link" href="<?php echo esc_url( $link ); ?>">Full timeline</a>
					<?php if ( count( $items ) > 1 ) { ?>
						<div class="msc-coverage-controls" data-coverage-controls hidden>
							<button type="button" data-coverage-step="-1" aria-controls="<?php echo esc_attr( $rail_id ); ?>" aria-label="Show newer updates"></button>
							<button type="button" data-coverage-step="1" aria-controls="<?php echo esc_attr( $rail_id ); ?>" aria-label="Show earlier updates"></button>
						</div>
					<?php } ?>
				</div>
			</div>
		<?php } else { ?>
			<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $heading ); ?></h2>
		<?php } ?>
		<?php if ( $items ) { ?><ol class="msc-coverage-updates" role="list"<?php if ( ! $full ) { ?>
			id="<?php echo esc_attr( $rail_id ); ?>" data-coverage-rail style="--coverage-count: <?php echo count( $items ); ?>"
			<?php if ( count( $items ) > 1 ) { ?>tabindex="0"<?php } ?>
		<?php } ?>>
			<?php foreach ( $items as $story ) { ?>
				<li>
					<div class="msc-coverage-event">
						<time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $story ) ); ?>"><?php echo esc_html( get_the_date( $date_format, $story ) ); ?></time>
						<a href="<?php echo esc_url( get_permalink( $story ) ); ?>"><?php echo esc_html( Presentation::text( $story->post_title ) ); ?></a>
						<?php if ( $full && $story->post_excerpt ) { ?><p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $story->post_excerpt ), 26 ) ); ?></p><?php } ?>
					</div>
					<span class="msc-coverage-marker" aria-hidden="true"></span>
				</li>
			<?php } ?>
		</ol><?php } ?>
		<?php if ( $full && $subject ) { ?>
			<p class="msc-coverage-subject">Related database entry <a href="<?php echo esc_url( get_permalink( $subject ) ); ?>"><?php echo esc_html( Presentation::text( $subject->post_title ) ); ?></a></p>
		<?php } ?>
	</div>
</section>
