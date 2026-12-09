<?php
use MSC\NetworkSites;

$stories = msc_cs_d_network_stories( $args['identity'] );
if ( ! $stories ) { return; }
$profiles = NetworkSites::profiles();
$logo_base = get_template_directory_uri() . '/assets/network/logo-';
?>
<section class="csd-frame csd-network" aria-labelledby="csd-network-title">
	<h2 id="csd-network-title">Across the Network</h2>
	<ul class="csd-network-grid">
		<?php foreach ( $stories as $story ) {
			$post_record = $story['post'];
			$source = $story['source'];
			switch_to_blog( (int) $story['site_id'] );
			try {
				$thumbnail = get_the_post_thumbnail( $post_record, 'medium', array( 'alt' => '', 'loading' => 'lazy' ) );
				$demo_art = ! $thumbnail && get_post_meta( $post_record->ID, '_msc_network_demo_slug', true );
				$preview_art = ! $thumbnail && ! $demo_art ? msc_cs_preview_art_url( msc_cs_preview_meta( $post_record, 'art' ) ) : '';
				?>
				<li><a class="csd-network-story" href="<?php echo esc_url( get_permalink( $post_record ) ); ?>" rel="external">
					<?php if ( $thumbnail || $demo_art || $preview_art ) { ?>
						<span class="csd-story-art csd-network-art" aria-hidden="true">
							<?php if ( $thumbnail ) { echo $thumbnail; } elseif ( $demo_art ) { msc_news_art( $post_record, 'csd-demo-art', '80px' ); } else { ?>
								<img src="<?php echo esc_url( $preview_art ); ?>" alt="" loading="lazy" decoding="async">
							<?php } ?>
						</span>
					<?php } ?>
					<span class="csd-network-copy">
						<span class="csd-network-source source-<?php echo esc_attr( $source ); ?>"><img src="<?php echo esc_url( $logo_base . $source . '.svg' ); ?>" alt="<?php echo esc_attr( $profiles[ $source ]['name'] ); ?>" loading="lazy"></span>
						<span class="csd-network-headline"><?php echo esc_html( get_the_title( $post_record ) ); ?></span>
					</span>
				</a></li>
				<?php
			} finally {
				restore_current_blog();
			}
		} ?>
	</ul>
</section>
