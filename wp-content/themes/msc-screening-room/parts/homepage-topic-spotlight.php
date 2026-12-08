<?php
use MSC\{Attribution, Presentation, TopicSpotlight};

$key = $args['key'] ?? TopicSpotlight::KEY;
$heading_id = 'csd-spotlight-title' . ( TopicSpotlight::KEY === $key ? '' : '-' . sanitize_html_class( str_replace( TopicSpotlight::KEY . ':', '', $key ) ) );
$background = $args['image'];
$has_art = $background && wp_get_attachment_image_url( $background['attachment_id'] );
if ( $has_art ) {
	Attribution::collect_html( $args['title'] . ' — background', Attribution::media_html( $background ) );
}
?>
<section class="csd-frame csd-spotlight<?php echo $has_art ? ' has-background' : ''; ?>" data-home-module="topic-spotlight" data-spotlight-instance="<?php echo esc_attr( $key ); ?>" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>" style="<?php echo esc_attr( $args['style'] ); ?>">
	<?php if ( $has_art ) { ?>
		<div class="csd-spotlight-background" aria-hidden="true">
			<div class="csd-spotlight-crop">
				<?php echo wp_get_attachment_image( $background['attachment_id'], 'large', false, array( 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(max-width: 1168px) 100vw, 1120px' ) ); ?>
			</div>
		</div>
	<?php } ?>
	<header class="csd-spotlight-header">
		<div class="csd-spotlight-copy">
			<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( Presentation::text( $args['title'] ) ); ?></h2>
			<?php if ( $args['intro'] ) { ?><p><?php echo esc_html( $args['intro'] ); ?></p><?php } ?>
			<?php if ( $args['url'] ) { ?><a href="<?php echo esc_url( $args['url'] ); ?>"><?php echo esc_html( $args['link_label'] ); ?> <span aria-hidden="true">→</span></a><?php } ?>
		</div>
	</header>
	<ul class="csd-spotlight-articles" role="list">
		<?php foreach ( $args['items'] as $article ) {
			$art = get_the_post_thumbnail( $article, 'medium_large', array( 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async' ) );
			if ( ! $art && ( $url = msc_cs_preview_art_url( msc_cs_preview_meta( $article, 'art' ) ) ) ) {
				$art = '<img src="' . esc_url( $url ) . '" alt="" loading="lazy" decoding="async">';
			}
			?>
			<li><a href="<?php echo esc_url( get_permalink( $article ) ); ?>">
				<?php if ( $art ) { ?><span class="csd-spotlight-thumbnail"><?php echo $art; ?></span><?php } ?>
				<h3><?php echo esc_html( Presentation::text( $article->post_title ) ); ?></h3>
			</a></li>
		<?php } ?>
	</ul>
</section>
