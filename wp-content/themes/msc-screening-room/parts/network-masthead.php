<?php
$identity = $args['identity'];
$brand = \MSC\NetworkSites::profiles()[ $identity ]['name'];
$nav = $args['nav'];
$catalog = $args['catalog'];
$calendar = \MSC\NetworkSites::calendar_url();
?>
<div class="csd-frame csd-masthead-inner">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="csd-brand">
		<img src="<?php echo esc_url( get_template_directory_uri() . '/assets/network/logo-' . $identity . '.svg' ); ?>" alt="<?php echo esc_attr( $brand ); ?>">
	</a>
	<nav aria-label="Editorial">
		<?php if ( empty( $args['preview'] ) && \MSC\TopMenu::custom() ) : ?>
			<?php \MSC\TopMenu::render(); ?>
		<?php else : ?>
			<?php foreach ( array_filter( $nav ) as $label => $url ) : ?>
				<a href="<?php echo esc_url( $url ); ?>"<?php if ( 'News' === $label ) { ?> class="csd-nav-news"<?php } ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		<?php endif; ?>
	</nav>
	<div class="csd-masthead-actions">
		<?php if ( \MSC\Publications::has( $identity ) ) : ?>
			<?php get_template_part( 'parts/header-search' ); ?>
		<?php else : ?>
		<?php $primary = true; foreach ( $catalog as $label => $url ) { ?>
			<a class="csd-button csd-button--<?php echo $primary ? 'accent' : 'outline'; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php $primary = false; } ?>
		<a class="csd-button csd-button--outline" href="<?php echo esc_url( $calendar ); ?>">Release Calendar</a>
		<?php endif; ?>
	</div>
</div>
