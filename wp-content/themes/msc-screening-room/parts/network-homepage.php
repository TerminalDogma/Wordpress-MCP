<?php
use MSC\{Attribution, EditorialCoverage, HomepageLayout, HomepageModules, NetworkSites, Presentation, Reviews, TopicSpotlight};

require_once get_template_directory() . '/inc/comingsoon-preview.php';

$preview = ! empty( $args['preview'] );
$spotlight_preview = $args['spotlight_preview'] ?? null;
$identity = $preview ? 'a' : msc_network_homepage_identity();
$is_realitytea = 'f' === $identity;
$profile = NetworkSites::profiles()[ $identity ];
$settings = msc_network_homepage_sections( $identity );
$stored_homepage = $preview ? array( 'spotlights' => array() ) : (array) get_option( HomepageLayout::OPTION, array() );
if ( $spotlight_preview ) {
	$stored_homepage = array( 'rows' => array( array_keys( $spotlight_preview['weights'] ) ), 'spotlights' => $spotlight_preview['recipes'] );
}
$homepage = HomepageLayout::settings( $identity, $stored_homepage );
$rows = $homepage['rows'];
$layout = array_merge( array(), ...$rows );
$modules = HomepageModules::available( $identity );
if ( TopicSpotlight::supports_site( $identity ) ) {
	foreach ( TopicSpotlight::profiles( $stored_homepage ) as $key => $recipe ) {
		$modules[ $key ] = array( 'settings' => $recipe );
	}
}
$modules = array_intersect_key( $modules, array_flip( $layout ) );
$brand = $profile['name'];
// A removed section does not need to build its feed.
$trending = in_array( 'trending', $layout, true )
	? msc_cs_d_trending( $preview ? get_queried_object_id() : 0, get_option( 'msc_cs_d_sample_posts', array() ) )
	: array( 'posts' => array() );
$featured = in_array( 'featured', $layout, true ) ? msc_cs_d_posts( msc_cs_d_featured_ids(), array( 'post' ), 6 ) : array();
$latest = in_array( 'latest', $layout, true ) ? get_posts( array(
	'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
	'numberposts' => 15, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
	'msc_cs_d_include_samples' => true,
) ) : array();
$release_type = $settings['type'];
$releases = in_array( 'releases', $layout, true ) ? array_slice( msc_cs_releases( $release_type ), 0, 5 ) : array();
$week = in_array( 'weekly', $layout, true ) ? msc_cs_d_week( $release_type ) : array( 'date' => wp_date( 'Y-m-d' ) );
$calendar = NetworkSites::calendar_url();
$week_url = add_query_arg( array( 'calendar_view' => 'week', 'calendar_date' => $week['date'] ), $calendar );
$catalog = array_filter( array( $settings['catalog'] => get_post_type_archive_link( $release_type ) ) );
if ( $catalog && 'msc_game' === $release_type ) { $week_url = add_query_arg( 'release_type', $release_type, $week_url ); }
if ( $is_realitytea && ( $people = get_post_type_archive_link( 'msc_person' ) ) ) { $catalog['People'] = $people; }
$nav = array( 'News' => $latest ? '#latest' : msc_news_category_url( 'News' ) );
foreach ( $settings['nav'] as $label ) {
	$nav[ $label ] = match ( true ) {
		'Reviews' === $label && Reviews::enabled() => get_post_type_archive_link( 'msc_review' ),
		'a' === $identity && 'Features' === $label && (bool) $featured => '#featured',
		default => msc_news_category_url( $label ),
	};
}
if ( 'b' === $identity && ( $comics = get_post_type_archive_link( 'msc_comic' ) ) ) { $nav['Comics'] = $comics; }
$asset = '/assets/comingsoon/homepage-d.css';
wp_enqueue_style( 'cs-homepage-d', get_template_directory_uri() . $asset, array( 'network-presentation' ), (string) filemtime( get_template_directory() . $asset ) );
// The homepage controls its own head, so load timeline styles only for layouts that use them.
if ( array_filter( $layout, static fn( string $section ): bool => str_starts_with( $section, 'coverage:' ) ) ) {
	wp_enqueue_style( EditorialCoverage::STYLESHEET );
}
if ( $preview ) {
	add_filter( 'wp_robots', static function ( array $robots ): array {
		unset( $robots['index'] );
		$robots['noindex'] = true;
		return $robots;
	} );
}

$label_for = static function ( WP_Post $post ): string {
	return msc_cs_preview_meta( $post, 'label' ) ?: ( get_the_category( $post->ID )[0]->name ?? '' );
};
$grid_sizes = '(max-width: 360px) calc(100vw - 30px), (max-width: 650px) calc(50vw - 22px), (max-width: 1168px) calc(33.33vw - 27px), 363px';
$list_sizes = '(max-width: 650px) 30vw, 192px';
$story_card = static function ( WP_Post $post, string $layout, string $sizes, int $rank = 0, bool $priority = false ) use ( $label_for ): void {
	$label = $label_for( $post );
	$lead = 'trending' === $layout && 1 === $rank;
	$byline = $lead ? msc_cs_preview_meta( $post, 'byline' ) ?: get_the_author_meta( 'display_name', $post->post_author ) : '';
	?>
	<article class="csd-story csd-story--<?php echo esc_attr( $layout ); ?>">
		<a href="<?php echo esc_url( get_permalink( $post ) ); ?>">
			<div class="csd-story-art">
				<?php
				if ( ! has_post_thumbnail( $post ) && get_post_meta( $post->ID, '_msc_network_demo_slug', true ) ) {
					msc_news_art( $post, 'csd-demo-art', $sizes, $priority );
				} else {
					msc_cs_preview_art( $post, $priority, $sizes );
				}
				?>
				<?php if ( $rank ) { ?><span class="csd-rank">#<?php echo esc_html( $rank ); ?></span><?php } ?>
				<?php if ( 'grid' === $layout && $label ) { ?><span class="csd-story-label"><?php echo esc_html( $label ); ?></span><?php } ?>
			</div>
			<div class="csd-story-copy">
				<?php if ( 'grid' !== $layout && $label ) { ?><span class="csd-story-label"><?php echo esc_html( $label ); ?></span><?php } ?>
				<h3><?php echo esc_html( get_the_title( $post ) ); ?></h3>
				<?php if ( $byline ) { ?><span class="csd-byline">By <?php echo esc_html( $byline ); ?></span><?php } ?>
			</div>
		</a>
	</article>
	<?php
};
$service_badge = static function ( ?array $service ): void {
	if ( ! $service ) { return; }
	?><span class="csd-service"><?php if ( $service['logo'] ) { ?><img src="<?php echo esc_url( $service['logo'] ); ?>" alt="" loading="lazy"><?php } ?><?php echo esc_html( $service['title'] ); ?></span><?php
};
$release_card = static function ( array $item, bool $weekly = false ) use ( $identity, $is_realitytea, $service_badge ): void {
	$record = $item['record'];
	$review = 'a' === $identity && ! $weekly ? msc_cs_d_movie_score( $record ) : Reviews::own( $record );
	$platforms = array_slice( $item['platforms'] ?? array(), 0, 3 );
	$kind = $platforms && 'msc_game' === $record['type'] ? implode( ' · ', $platforms ) : $item['kind'];
	$service = $item['service'] ?? null;
	$realitytea_week = $weekly && $is_realitytea;
	$portrait = $item['portrait'] ?? array();
	$airtime = $item['airtime'] ?? array();
	$date = isset( $item['date'] ) ? new DateTimeImmutable( $item['date'], wp_timezone() ) : null;
	?>
	<li class="csd-release">
		<a href="<?php echo esc_url( $item['url'] ); ?>">
			<div class="csd-poster<?php echo $realitytea_week && ! $portrait ? ' csd-poster--fallback' : ''; ?>">
				<?php if ( $portrait ) { ?>
					<img class="csd-poster-image" src="<?php echo esc_url( $portrait['url'] ); ?>" alt="" loading="lazy" decoding="async">
					<?php Attribution::collect_html( $item['title'] . ' — image', Attribution::media_html( $portrait['reference'] ) ); ?>
				<?php } else {
					echo Presentation::image( $record, 'csd-poster-image', 'medium_large' );
					Attribution::collect_image( $record );
				} ?>
				<?php if ( $review ) { ?><span class="csd-score<?php echo $review['award'] ? ' award-' . esc_attr( $review['award'] ) : ''; ?>"><strong><?php echo esc_html( Reviews::number( $review['score'] ) ); ?><small>/10</small></strong><span><?php echo empty( $review['sample'] ) ? 'Review score' : 'Sample score'; ?></span></span><?php } ?>
				<?php if ( ! $realitytea_week ) { $service_badge( $service ); } ?>
			</div>
			<?php if ( $date ) { ?>
				<div class="csd-release-when">
					<time datetime="<?php echo esc_attr( $item['date'] ); ?>"><?php echo esc_html( wp_date( $weekly ? 'D · M j' : 'M j', $date->getTimestamp() ) ); ?></time>
					<?php if ( $airtime ) { ?><time datetime="<?php echo esc_attr( $airtime['html_time'] ); ?>"><?php echo esc_html( $airtime['label'] ); ?></time><?php } ?>
				</div>
			<?php } ?>
			<h3><?php echo esc_html( $item['title'] ); ?></h3>
			<span class="csd-release-kind"><?php echo esc_html( $kind ); ?></span>
			<?php if ( $realitytea_week ) { $service_badge( $service ); } ?>
		</a>
	</li>
	<?php
};

$weekly_section = static function () use ( $week, $preview, $settings, $week_url, $release_card, $is_realitytea ): void {
?>
	<?php if ( ! $preview || $week['items'] ) { ?>
	<section class="csd-week<?php echo $is_realitytea ? ' csd-week--lead' : ''; ?>" aria-labelledby="csd-week-title">
		<div class="csd-frame">
			<div class="csd-section-heading">
				<div>
					<span class="csd-kicker"><?php
						$start = new DateTimeImmutable( $week['start'], wp_timezone() );
						$last = ( new DateTimeImmutable( $week['end'], wp_timezone() ) )->modify( '-1 day' );
						echo esc_html( wp_date( 'M j', $start->getTimestamp() ) . ' – ' . wp_date( 'M j', $last->getTimestamp() ) );
					?></span>
					<h2 id="csd-week-title"><?php echo esc_html( $settings['week'] ); ?></h2>
				</div>
				<a class="csd-button csd-button--light" href="<?php echo esc_url( $week_url ); ?>">All releases this week</a>
			</div>
			<?php if ( $week['nearby'] ) { ?>
				<p class="csd-week-note">No releases are scheduled this week. Recent and upcoming releases are shown below.</p>
			<?php } ?>
			<?php if ( $week['items'] ) { ?>
				<ul class="csd-releases" aria-labelledby="csd-week-title" tabindex="0">
					<?php foreach ( $week['items'] as $item ) { $release_card( $item, true ); } ?>
				</ul>
			<?php } else { ?><p class="csd-empty">No releases are scheduled for this week.</p><?php } ?>
		</div>
	</section>
	<?php } ?>
<?php
};

$sections = array(
	'weekly' => $weekly_section,
	'tea' => static fn() => get_template_part( 'parts/realitytea-get-the-tea' ),
	'network' => static function () use ( $identity, $preview ): void {
		if ( ! $preview ) { get_template_part( 'parts/across-the-network', null, array( 'identity' => $identity ) ); }
	},
);
$sections['trending'] = static function () use ( $trending, $story_card ): void {
	$count = count( $trending['posts'] );
	if ( $count ) {
		$lead_sizes = match ( $count ) {
			1 => '(max-width: 650px) calc(100vw - 30px), (max-width: 1168px) calc(100vw - 48px), 1120px',
			2 => '(max-width: 650px) calc(100vw - 30px), (max-width: 1168px) calc(50vw - 29px), 555px',
			default => '(max-width: 650px) calc(100vw - 30px), (max-width: 850px) calc(100vw - 48px), (max-width: 1168px) calc(66.67vw - 38px), 747px',
		};
		$other_sizes = '(max-width: 650px) calc(100vw - 30px), (max-width: 850px) calc(50vw - 29px), (max-width: 1168px) calc(33.33vw - 21px), 368px';
		?>
	<section class="csd-trending" aria-labelledby="csd-trending-title">
		<div class="csd-frame">
			<div class="csd-trending-heading">
				<h2 id="csd-trending-title"><?php echo esc_html( $trending['title'] ); ?></h2>
				<?php if ( $trending['label'] ) { ?><span><?php echo esc_html( $trending['label'] ); ?></span><?php } ?>
			</div>
			<div class="csd-trending-grid" data-count="<?php echo esc_attr( $count ); ?>">
				<?php foreach ( $trending['posts'] as $index => $post ) {
					$first = 0 === $index;
					$sizes = $first || 2 === $count ? $lead_sizes : $other_sizes;
					$story_card( $post, 'trending', $sizes, $trending['label'] ? $index + 1 : 0, $first );
				} ?>
			</div>
		</div>
	</section>
	<?php }
};
$sections['releases'] = static function () use ( $releases, $settings, $release_type, $week_url, $release_card ): void {
	if ( $releases ) { ?>
	<section class="csd-movies" aria-labelledby="csd-movies-title">
		<div class="csd-frame">
			<div class="csd-section-heading">
				<div><span class="csd-kicker"><?php echo esc_html( $settings['kicker'] ); ?></span><h2 id="csd-movies-title"><?php echo esc_html( $settings['releases'] ); ?></h2></div>
				<a class="csd-button csd-button--dark" href="<?php echo esc_url( add_query_arg( 'release_type', $release_type, $week_url ) ); ?>"><?php echo esc_html( $settings['release_link'] ); ?></a>
			</div>
			<ul class="csd-releases" aria-labelledby="csd-movies-title" tabindex="0">
				<?php foreach ( $releases as $release ) { $release_card( $release ); } ?>
			</ul>
		</div>
	</section>
	<?php }
};
$sections['featured'] = static function () use ( $featured, $story_card, $grid_sizes ): void {
	if ( $featured ) { ?>
	<section id="featured" class="csd-frame csd-editorial" aria-labelledby="csd-featured-title">
		<h2 id="csd-featured-title">Featured</h2>
		<div class="csd-story-grid csd-featured-grid" data-count="<?php echo esc_attr( count( $featured ) ); ?>">
			<?php foreach ( $featured as $post ) { $story_card( $post, 'grid', $grid_sizes ); } ?>
		</div>
	</section>
	<?php }
};
$sections['latest'] = static function () use ( $latest, $story_card, $grid_sizes, $list_sizes ): void {
	if ( ! $latest ) {
		return;
	}
	?>
	<section id="latest" class="csd-frame csd-editorial" aria-labelledby="csd-latest-title">
		<?php if ( \MSC\AdPlacements::enabled( 'rail_a' ) ) { ?><div class="cs-latest-layout"><div><?php } ?>
		<h2 id="csd-latest-title">Latest</h2>
		<div class="csd-story-grid">
			<?php foreach ( array_slice( $latest, 0, 6 ) as $post ) { $story_card( $post, 'grid', $grid_sizes ); } ?>
		</div>
		<?php if ( count( $latest ) > 6 ) { ?>
		<section class="csd-more" aria-labelledby="csd-more-title">
			<h2 id="csd-more-title">More</h2>
			<?php foreach ( array_slice( $latest, 6 ) as $post ) { $story_card( $post, 'list', $list_sizes ); } ?>
		</section>
		<?php } ?>
		<?php if ( \MSC\AdPlacements::enabled( 'rail_a' ) ) { ?></div><?php \MSC\AdPlacements::render( 'rail_a' ); ?></div><?php } ?>
	</section>
	<?php
};

$render_section = static function ( string $section ) use ( $sections, $modules ): void {
	if ( isset( $sections[ $section ] ) ) {
		$sections[ $section ]();
	} elseif ( str_starts_with( $section, 'coverage:' ) ) {
		echo EditorialCoverage::render( (int) substr( $section, 9 ), 'home' );
	} elseif ( isset( $modules[ $section ] ) ) {
		get_template_part( 'parts/homepage-module', null, array( 'key' => $section, 'module' => $modules[ $section ] ) );
	}
};
$render_rows = static function ( ?array $focus = null ) use ( $rows, $homepage, $render_section ): void {
	foreach ( $rows as $index => $row ) {
		if ( 1 === count( $row ) ) {
			$render_section( $row[0] );
			continue;
		}
		// Empty modules leave no panel. The editor previews the selected panel in the same visible tracks.
		$panels = array();
		$tracks = array();
		$widths = $homepage['widths'][ $index ];
		foreach ( $row as $column => $section ) {
			if ( '' === $section ) { continue; }
			ob_start();
			$render_section( $section );
			$html = trim( (string) ob_get_clean() );
			if ( $html ) {
				$panels[ $section ] = $html;
				$width = $focus ? $focus['weights'][ $section ] : ( $widths[ $column ] ?? null );
				if ( $width ) { $tracks[] = sprintf( 'minmax(0, %dfr)', $width ); }
			}
		}
		if ( $focus && ! isset( $panels[ $focus['key'] ] ) ) { continue; }
		if ( count( $panels ) <= 1 ) {
			echo reset( $panels ) ?: '';
			continue;
		}
		?>
		<div class="csd-frame csd-home-row" data-columns="<?php echo esc_attr( count( $panels ) ); ?>"<?php if ( $tracks ) { ?> style="--home-tracks: <?php echo esc_attr( implode( ' ', $tracks ) ); ?>"<?php } ?>>
			<?php
			$column = 0;
			foreach ( $panels as $section => $panel ) {
				++$column;
				if ( $focus && $section !== $focus['key'] ) { continue; }
				?>
				<div class="csd-home-panel"<?php if ( $focus && $focus['desktop'] ) { ?> style="grid-column:<?php echo (int) $column; ?>"<?php } ?>><?php echo $panel; ?></div>
			<?php } ?>
		</div>
	<?php }
};
if ( $spotlight_preview ) {
	$render_rows( $spotlight_preview );
	return;
}

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'csd-home' ); ?> data-identity="<?php echo esc_attr( $identity ); ?>">
<?php wp_body_open(); ?>
<a class="skip-link" href="#main">Skip to content</a>
<header class="csd-masthead">
	<div class="csd-frame csd-masthead-inner">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="csd-brand">
			<img src="<?php echo esc_url( get_template_directory_uri() . '/assets/network/logo-' . $identity . '.svg' ); ?>" alt="<?php echo esc_attr( $brand ); ?>">
		</a>
		<nav aria-label="Editorial">
			<?php if ( ! $preview && \MSC\TopMenu::custom() ) { \MSC\TopMenu::render(); } else { ?>
			<?php foreach ( array_filter( $nav ) as $label => $url ) { ?>
				<a href="<?php echo esc_url( $url ); ?>"<?php if ( 'News' === $label ) { ?> class="csd-nav-news"<?php } ?>><?php echo esc_html( $label ); ?></a>
			<?php } } ?>
		</nav>
		<div class="csd-masthead-actions">
			<?php $primary = true; foreach ( $catalog as $label => $url ) { ?>
				<a class="csd-button csd-button--<?php echo $primary ? 'accent' : 'outline'; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php $primary = false; } ?>
			<a class="csd-button csd-button--outline" href="<?php echo esc_url( $calendar ); ?>">Release Calendar</a>
		</div>
	</div>
</header>
<?php do_action( 'msc_screening_room_after_header' ); ?>
<main id="main">
	<h1 class="screen-reader-text"><?php echo esc_html( $brand ); ?></h1>
	<?php
	$render_rows();
	\MSC\AdPlacements::render( 'bottom' );
	?>
</main>
<footer class="csd-footer">
	<div class="csd-frame">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $brand ); ?></a><span><?php echo esc_html( $settings['desk'] ); ?></span>
		<?php if ( ! $preview ) { ?><nav aria-label="Prototype sites"><?php msc_network_switcher(); ?></nav><?php } ?>
		<?php echo Attribution::footer(); ?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
