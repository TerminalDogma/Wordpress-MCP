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
		<ul class="csd-tea-grid" role="list" data-count="<?php echo esc_attr( count( $topics ) ); ?>">
			<?php foreach ( $topics as $index => $topic ) {
				list( $kind, $status ) = EditorialCoverage::story_labels( $topic->ID );
				$lead = $index < 2;
				?>
				<li class="<?php echo $lead ? 'csd-tea-lead' : 'csd-tea-brief'; ?>">
					<a href="<?php echo esc_url( get_permalink( $topic ) ); ?>">
						<?php if ( has_post_thumbnail( $topic ) ) { ?>
							<?php EditorialCoverage::collect_archive_art( $topic ); ?>
							<div class="csd-tea-art">
								<?php echo get_the_post_thumbnail( $topic, 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) ); ?>
							</div>
						<?php } ?>
						<div class="csd-tea-copy">
							<?php if ( $kind ) { ?><span class="csd-tea-kind"><?php echo esc_html( $kind ); ?></span><?php } ?>
							<h3><?php echo esc_html( EditorialCoverage::headline( $topic ) ); ?></h3>
							<?php if ( $status ) { ?><p class="csd-tea-status"><?php echo esc_html( $status ); ?></p><?php } ?>
						</div>
					</a>
				</li>
			<?php } ?>
		</ul>
	</div>
</section>
