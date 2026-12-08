<?php
use MSC\EditorialCoverage;

$topics = msc_cs_d_posts( (array) get_option( EditorialCoverage::TEA_OPTION, array() ), array( EditorialCoverage::TYPE ), 6 );
if ( ! $topics ) {
	return;
}
?>
<section id="get-the-tea" class="csd-tea" aria-labelledby="csd-tea-title">
	<div class="csd-frame">
		<div class="csd-section-heading">
			<h2 id="csd-tea-title">Get the Tea</h2>
		</div>
		<ul class="csd-tea-grid" role="list">
			<?php foreach ( $topics as $topic ) { ?>
				<li>
					<a href="<?php echo esc_url( get_permalink( $topic ) ); ?>">
						<?php if ( has_post_thumbnail( $topic ) ) { ?>
							<div class="csd-tea-art">
								<?php echo get_the_post_thumbnail( $topic, 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) ); ?>
							</div>
						<?php } ?>
						<div class="csd-tea-copy">
							<h3><?php echo esc_html( EditorialCoverage::headline( $topic ) ); ?></h3>
							<?php if ( $topic->post_excerpt ) { ?><p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $topic->post_excerpt ), 22 ) ); ?></p><?php } ?>
							<span class="csd-tea-action">Follow the story <span aria-hidden="true">→</span></span>
						</div>
					</a>
				</li>
			<?php } ?>
		</ul>
	</div>
</section>
