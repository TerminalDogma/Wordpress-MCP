<?php
use MSC\EditorialCoverage;

$topics = msc_cs_d_posts( (array) get_option( EditorialCoverage::TEA_OPTION, array() ), array( EditorialCoverage::TYPE ), 6 );
if ( ! $topics ) {
	return;
}
?>
<section id="get-the-tea" class="csd-tea" aria-labelledby="csd-tea-title">
	<div class="csd-frame">
		<h2 id="csd-tea-title"><?php echo esc_html( EditorialCoverage::tea_heading() ); ?></h2>
		<ul class="csd-tea-grid" role="list">
			<?php foreach ( $topics as $topic ) { ?>
				<li class="csd-tea-card">
					<a href="<?php echo esc_url( get_permalink( $topic ) ); ?>">
						<?php if ( has_post_thumbnail( $topic ) ) { ?>
							<?php EditorialCoverage::collect_archive_art( $topic ); ?>
							<div class="csd-tea-art">
								<?php echo get_the_post_thumbnail( $topic, 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) ); ?>
							</div>
						<?php } ?>
						<h3><?php echo esc_html( EditorialCoverage::headline( $topic ) ); ?></h3>
					</a>
				</li>
			<?php } ?>
		</ul>
	</div>
</section>
