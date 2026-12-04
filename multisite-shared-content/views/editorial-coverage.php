<?php
/** @var \WP_Post $topic Published editorial coverage. */
namespace MSC;

$full = 'full' === $context;
$tea = 'tea' === $context;
$heading = $full ? 'Timeline updates' : Presentation::text( $title );
$heading_id = wp_unique_id( 'msc-coverage-heading-' );
?>
<section class="msc-coverage msc-coverage--<?php echo esc_attr( $context ); ?>" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
	<div class="msc-coverage-inner<?php echo 'home' === $context ? ' csd-frame' : ''; ?>">
		<?php if ( ! $full ) { ?>
			<div class="msc-coverage-lead<?php echo $art && 'embed' !== $context ? ' has-art' : ''; ?>">
				<?php if ( $art && 'embed' !== $context ) { ?><div class="msc-coverage-art"><?php echo $art; ?></div><?php } ?>
				<div class="msc-coverage-intro">
					<p class="msc-coverage-label">Coverage timeline</p>
					<h2 id="<?php echo esc_attr( $heading_id ); ?>"><a href="<?php echo esc_url( $destination ); ?>"><?php echo esc_html( $heading ); ?></a></h2>
					<?php if ( $topic->post_excerpt ) { ?><p class="msc-coverage-summary"><?php echo esc_html( wp_strip_all_tags( $topic->post_excerpt ) ); ?></p><?php } ?>
					<?php if ( $tea && $destination !== $link ) { ?>
						<a class="msc-coverage-link" href="<?php echo esc_url( $link ); ?>">View coverage timeline <span aria-hidden="true">→</span></a>
					<?php } elseif ( ! $tea ) { ?>
						<a class="msc-coverage-link" href="<?php echo esc_url( $link ); ?>">Full timeline <span aria-hidden="true">→</span></a>
					<?php } ?>
				</div>
			</div>
		<?php } else { ?>
			<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $heading ); ?></h2>
		<?php } ?>
		<?php if ( $items ) { ?><ol class="msc-coverage-updates">
			<?php foreach ( $items as $story ) { ?>
				<li>
					<time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $story ) ); ?>"><?php echo esc_html( get_the_date( '', $story ) ); ?></time>
					<a href="<?php echo esc_url( get_permalink( $story ) ); ?>"><?php echo esc_html( Presentation::text( $story->post_title ) ); ?></a>
				</li>
			<?php } ?>
		</ol><?php } ?>
		<?php if ( $full && $subject ) { ?>
			<p class="msc-coverage-subject">Related database entry <a href="<?php echo esc_url( get_permalink( $subject ) ); ?>"><?php echo esc_html( Presentation::text( $subject->post_title ) ); ?></a></p>
		<?php } ?>
	</div>
</section>
