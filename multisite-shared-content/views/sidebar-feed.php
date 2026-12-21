<?php
namespace MSC;
defined( 'ABSPATH' ) || exit;
$cards = 'cards' === $section['style'];
?>
<section class="msc-side-feed" data-sidebar-feed="<?php echo esc_attr( $section['type'] ); ?>">
	<h2><?php echo esc_html( $section['title'] ); ?></h2>
	<ul>
	<?php foreach ( $section['items'] as $item ) {
		$post = $item['post'] ?? null;
		$detail = $item['detail'];
		if ( $post && ! $detail ) { $detail = TestSiteSections::primary( $post )->name ?? ''; }
		?>
		<li>
			<a href="<?php echo esc_url( $item['url'] ); ?>">
				<?php if ( $cards ) {
					if ( ! $post ) {
						$image = Presentation::artwork( $item['record'], 'medium' );
						if ( $image ) {
							Attribution::collect_media( $image['reference'], $item['title'] );
							echo '<img class="msc-side-poster" src="' . esc_url( $image['url'] ) . '" alt="" loading="lazy">';
						}
					} elseif ( function_exists( 'msc_dogtime_site' ) && msc_dogtime_site() ) {
						echo msc_dogtime_photo( $post, 'medium', false, true, '120px' );
					} elseif ( has_post_thumbnail( $post ) ) {
						echo get_the_post_thumbnail( $post, 'medium', array( 'alt' => '', 'sizes' => '120px', 'loading' => 'lazy' ) );
					} elseif ( function_exists( 'msc_news_art' ) && get_post_meta( $post->ID, '_msc_cs_d_sample_slug', true ) ) {
						require_once get_template_directory() . '/inc/comingsoon-preview.php';
						msc_cs_preview_art( $post, false, '120px' );
					} elseif ( function_exists( 'msc_news_art' ) && ( get_post_meta( $post->ID, '_msc_network_demo_slug', true ) || metadata_exists( 'post', $post->ID, '_msc_demo_art' ) ) ) {
						msc_news_art( $post, '', '120px' );
					}
				} ?>
				<span><?php echo esc_html( Presentation::text( $item['title'] ) ); ?></span>
			</a>
			<?php if ( $cards ) { ?>
				<div class="msc-side-meta">
					<?php if ( $detail ) { ?><span><?php echo esc_html( $detail ); ?></span><?php } ?>
					<?php if ( ! empty( $item['date'] ) ) { ?>
						<time datetime="<?php echo esc_attr( $item['date'] ); ?>"><?php echo esc_html( mysql2date( 'M j, Y', $item['date'] ) ); ?></time>
					<?php } ?>
				</div>
			<?php } ?>
		</li>
	<?php } ?>
	</ul>
</section>
