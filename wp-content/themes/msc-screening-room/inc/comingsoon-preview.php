<?php
/** Shared rendering for the ComingSoon preview and its sample story pages. */
function msc_cs_preview_meta( WP_Post $post, string $key ): string {
	$value = (string) get_post_meta( $post->ID, '_msc_comingsoon_' . $key, true );
	if ( '' === $value && 'label' === $key && 'article' === get_post_meta( $post->ID, '_msc_studio_kind', true ) ) { return 'Movie News'; }
	return $value;
}

function msc_cs_home_variant( int $id ): string {
	return match ( get_post_field( 'post_name', $id ) ) {
		'homepage-preview', 'homepage-preview-a' => 'a',
		'homepage-preview-b' => 'b',
		'homepage-preview-c' => 'c',
		default => '',
	};
}

function msc_cs_preview_home( string $variant ): int {
	if ( ! in_array( $variant, array( 'a', 'b', 'c', 'research' ), true ) ) { return 0; }
	$slugs = 'a' === $variant ? array( 'homepage-preview-a', 'homepage-preview' ) : array( 'homepage-preview-' . $variant );
	foreach ( $slugs as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status && ! $page->post_password && 'home' === msc_cs_preview_meta( $page, 'preview' ) ) {
			return $page->ID;
		}
	}
	return 0;
}

function msc_cs_detail_styles( string $variant ): void {
	$dependencies = array( 'a' => 'cs-editorial-preview', 'b' => 'cs-editorial-preview-b', 'c' => 'cs-editorial-preview-c', 'research' => 'cs-research-preview' );
	$asset = '/assets/comingsoon/detail-preview.css';
	wp_enqueue_style( 'cs-detail-preview', get_template_directory_uri() . $asset, array( $dependencies[ $variant ] ), (string) filemtime( get_template_directory() . $asset ) );
}

function msc_cs_preview_stories( int $source ): array {
	return get_posts( array(
		'post_type' => 'page',
		'post_parent' => $source,
		'post_status' => 'publish',
		'has_password' => false,
		'posts_per_page' => -1,
		'meta_key' => '_msc_comingsoon_preview',
		'meta_value' => 'story',
		'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
	) );
}

function msc_cs_preview_format( WP_Post $story ): string {
	return match ( msc_cs_preview_meta( $story, 'label' ) ) {
		'TV Recap' => 'recaps',
		'Movie Review', 'TV Review', 'Criticism' => 'criticism',
		'Interview', 'Feature', 'Behind the Scenes' => 'features',
		'Streaming', 'Streaming Guide', 'What to Stream' => 'streaming',
		'Trailers', 'Trailer Breakdown', 'Teaser Breakdown', 'First Look' => 'trailers',
		default => 'news',
	};
}

function msc_cs_preview_art( WP_Post $story, bool $priority = false, string $sizes = '' ): void {
	if ( has_post_thumbnail( $story ) ) {
		$attributes = array( 'class' => 'cs-art', 'alt' => '', 'loading' => $priority ? 'eager' : 'lazy' );
		if ( $priority ) { $attributes['fetchpriority'] = 'high'; }
		if ( '' !== $sizes ) { $attributes['sizes'] = $sizes; }
		echo get_the_post_thumbnail( $story, 'large', $attributes );
		return;
	}
	$art = msc_cs_preview_meta( $story, 'art' );
	$url = msc_cs_preview_art_url( $art );
	if ( ! $url ) { return; }
	$attrs = ' width="508" height="508"';
	if ( 'meridian' === $art ) {
		$sizes = $sizes ?: '(max-width: 680px) 94vw, (max-width: 1200px) 70vw, 900px';
		$attrs = ' width="1440" height="960" srcset="' . esc_attr( dirname( $url ) . '/meridian-small.webp 760w, ' . $url . ' 1440w' ) . '" sizes="' . esc_attr( $sizes ) . '"';
	}
	echo '<img class="cs-art cs-art--' . esc_attr( $art ) . '" src="' . esc_url( $url ) . '" alt="" decoding="async" ' . ( $priority ? 'fetchpriority="high"' : 'loading="lazy"' ) . $attrs . '>';
}

function msc_cs_preview_art_url( string $art ): string {
	if ( ! in_array( $art, array( 'meridian', 'harbor', 'interview', 'diner', 'apartment', 'signal', 'station', 'switchboard', 'hollis', 'cinematographer', 'western', 'projectionist', 'breakwater' ), true ) ) { return ''; }
	return get_template_directory_uri() . '/assets/comingsoon/' . $art . '.webp';
}

function msc_cs_preview_card( WP_Post $story, string $style, bool $hidden = false ): void {
	$deck = get_post_field( 'post_excerpt', $story );
	$byline = msc_cs_preview_meta( $story, 'byline' );
	$feed = 'feed' === $style;
	$url = get_permalink( $story );
	$design = is_page_template( 'page-comingsoon-preview.php' ) ? msc_cs_home_variant( get_queried_object_id() ) : '';
	if ( $design && 'story' === msc_cs_preview_meta( $story, 'preview' ) ) {
		$url = add_query_arg( 'design', $design, $url );
	}
	?>
	<article class="cs-card cs-card--<?php echo esc_attr( $style ); ?>"<?php if ( $feed ) { ?> data-cs-format="<?php echo esc_attr( msc_cs_preview_format( $story ) ); ?>"<?php } ?><?php if ( $hidden ) { ?> hidden<?php } ?>>
		<a class="cs-card-link" href="<?php echo esc_url( $url ); ?>">
			<?php if ( ! in_array( $style, array( 'brief', 'desk-brief', 'grid-brief', 'feed' ), true ) ) { msc_cs_preview_art( $story, in_array( $style, array( 'lead', 'grid-lead' ), true ) ); } ?>
			<div class="cs-card-copy">
				<p class="cs-label"><?php echo esc_html( msc_cs_preview_meta( $story, 'label' ) ); ?>
					<?php if ( 'brief' === $style || $feed ) { ?><time datetime="<?php echo esc_attr( get_post_time( DATE_W3C, true, $story ) ); ?>"><?php echo esc_html( get_the_time( $feed ? 'M j · g:i a' : 'g:i a', $story ) ); ?></time><?php } ?>
				</p>
				<h3><?php echo esc_html( get_the_title( $story ) ); ?></h3>
				<?php if ( $deck && in_array( $style, array( 'lead', 'movie-feature', 'tv-feature', 'recap-feature', 'recap-item', 'watch-feature', 'interview-feature', 'trailer-feature', 'grid-lead', 'grid-guide', 'grid-review', 'feed' ), true ) ) { ?><p class="cs-deck"><?php echo esc_html( $deck ); ?></p><?php } ?>
				<?php if ( $byline && in_array( $style, array( 'lead', 'movie-feature', 'tv-feature', 'interview-feature', 'grid-lead', 'grid-review' ), true ) ) { ?><p class="cs-byline">By <?php echo esc_html( $byline ); ?></p><?php } ?>
			</div>
		</a>
	</article>
	<?php
}

function msc_cs_preview_desk( string $id, string $title, array $stories ): void {
	if ( ! $stories ) { return; }
	?>
	<section id="<?php echo esc_attr( $id ); ?>" class="cs-desk cs-desk--<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id . '-title' ); ?>">
		<h2 id="<?php echo esc_attr( $id . '-title' ); ?>" class="cs-desk-title"><?php echo esc_html( $title ); ?></h2>
		<div class="cs-desk-grid">
			<?php foreach ( $stories as $index => $story ) {
				$style = 'interviews-features' === $id
					? ( 0 === $index ? 'interview-feature' : 'desk-brief' )
					: ( 0 === $index ? 'trailer-feature' : 'trailer-item' );
				msc_cs_preview_card( $story, $style );
			} ?>
		</div>
	</section>
	<?php
}
