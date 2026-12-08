<?php
use MSC\{Attribution, HomepageModules, Presentation, TopicSpotlight};

$key = $args['key'];
$module = $args['module'];
$model = HomepageModules::read( $key, $module );
if ( ! $model['items'] ) { return; }
if ( TopicSpotlight::is_key( $key ) ) {
	get_template_part( 'parts/homepage-topic-spotlight', null, $model + array( 'key' => $key ) );
	return;
}
$heading_id = 'csd-module-' . $key;
?>
<section class="csd-frame csd-module" data-home-module="<?php echo esc_attr( $key ); ?>" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
	<header class="csd-module-heading">
		<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $module['title'] ); ?></h2>
		<?php if ( $model['url'] ) { ?><a href="<?php echo esc_url( $model['url'] ); ?>" aria-label="<?php echo esc_attr( 'Browse ' . $module['title'] ); ?>">Browse <span aria-hidden="true">→</span></a><?php } ?>
	</header>
	<ul class="csd-module-grid" role="list">
		<?php foreach ( $model['items'] as $item ) {
			$art = '';
			$record = $item['record'] ?? null;
			if ( $record ) {
				$image = Presentation::artwork( $record, 'medium' );
				if ( $image ) {
					$art = '<img src="' . esc_url( $image['url'] ) . '" alt="" loading="lazy" decoding="async">';
					Attribution::collect_media( $image['reference'], $record['data']['title'] );
				}
			} else {
				$post = $item['post'];
				$art = get_the_post_thumbnail( $post, 'medium', array( 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async' ) );
				if ( ! $art && ( $url = msc_cs_preview_art_url( msc_cs_preview_meta( $post, 'art' ) ) ) ) {
					$art = '<img src="' . esc_url( $url ) . '" alt="" loading="lazy" decoding="async">';
				}
			}
			?>
			<li>
				<a class="csd-module-card" href="<?php echo esc_url( $item['url'] ); ?>">
					<?php if ( $art ) { ?><span class="csd-module-art<?php echo $record ? ' csd-module-poster' : ''; ?>"><?php echo $art; ?></span><?php } ?>
					<span class="csd-module-copy">
						<?php if ( ! empty( $item['date'] ) ) {
							$date = new DateTimeImmutable( $item['date'], wp_timezone() );
							?><time datetime="<?php echo esc_attr( $item['date'] ); ?>"><?php echo esc_html( wp_date( 'M j', $date->getTimestamp() ) ); ?></time><?php
						} ?>
						<span class="csd-module-title"><?php echo esc_html( Presentation::text( $item['title'] ) ); ?></span>
						<?php if ( $item['detail'] ) { ?><span class="csd-module-detail"><?php echo esc_html( $item['detail'] ); ?></span><?php } ?>
					</span>
				</a>
			</li>
		<?php } ?>
	</ul>
</section>
