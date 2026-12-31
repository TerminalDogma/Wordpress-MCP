<?php
add_action( 'after_setup_theme', static function (): void {
    add_theme_support( 'title-tag' );
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
} );

if ( ! is_multisite() || ! class_exists( \MSC\Plugin::class ) ) {
    add_action( 'wp_enqueue_scripts', static function (): void {
        wp_enqueue_style( 'screening-room', get_stylesheet_uri(), array(), (string) filemtime( get_stylesheet_directory() . '/style.css' ) );
    } );
    add_filter( 'template_include', static fn(): string => __DIR__ . '/parts/standalone.php' );
    return;
}

require_once __DIR__ . '/inc/catalog-archive.php';
require_once __DIR__ . '/inc/baby-names.php';
require_once __DIR__ . '/inc/catalog-fragments.php';
require_once __DIR__ . '/inc/dogtime.php';
require_once __DIR__ . '/inc/comingsoon-releases.php';
require_once __DIR__ . '/inc/comingsoon-homepage-d.php';
require_once __DIR__ . '/inc/across-the-network.php';
add_action( 'wp_enqueue_scripts', static function (): void {
    if ( is_privacy_policy() ) {
        $asset = '/assets/privacy-policy.css';
        wp_enqueue_style( 'msc-privacy-policy', get_template_directory_uri() . $asset, array(), (string) filemtime( get_template_directory() . $asset ) );
    }
}, 30 );

function msc_network_privacy_link(): void {
    if ( $url = get_privacy_policy_url() ) {
        printf( '<a rel="privacy-policy" href="%s">%s</a>', esc_url( $url ),
            'mamaslatinas' === msc_network_homepage_identity() ? 'Política de privacidad' : 'Privacy Policy' );
    }
}

function msc_screen_movie_view(): bool {
    return is_singular( 'msc_movie' ) || ( is_page() && ( is_page_template( 'template-comingsoon-detail-preview.php' ) || ( is_page_template( 'template-comingsoon-studio.php' ) && 'movie-page' === get_post_meta( get_queried_object_id(), '_msc_studio_kind', true ) ) ) );
}
add_action( 'pre_get_posts', static function ( WP_Query $query ): void {
    if ( is_admin() || $query->is_singular() || $query->get( 'post__in' ) ) { return; }
    $previews = get_option( 'msc_comingsoon_detail_previews', array() ) + get_option( 'msc_comingsoon_studio_previews', array() );
    if ( ! $query->get( 'msc_cs_d_include_samples' ) ) { $previews += get_option( 'msc_cs_d_sample_posts', array() ); }
    $section = $query->is_main_query() && ( $query->is_category() || $query->is_tax( 'article_type' ) );
    // Posts imported together often share a timestamp. Keep page boundaries stable.
    if ( $section && ! $query->is_feed() && ! $query->get( 'orderby' ) && msc_network_homepage_identity() ) {
        $query->set( 'orderby', 'date ID' );
    }
    // Limit the optional local examples to editorial sections and their sidebars.
    if ( ( ! $section && ! $query->get( 'msc_section_more' ) ) || $query->is_feed() ) {
        $previews += get_option( 'msc_section_samples', array() );
    }
    if ( $previews ) { $query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), array_values( $previews ) ) ); }
} );
add_filter( 'wp_robots', static function ( array $robots ): array {
    if ( is_singular( 'post' ) && get_post_meta( get_queried_object_id(), '_msc_cs_d_sample_slug', true ) ) {
        unset( $robots['index'] );
        $robots['noindex'] = true;
    }
    return $robots;
} );
add_action( 'wp_enqueue_scripts', static function () { if ( msc_screen_movie_view() || is_singular( array( 'msc_franchise', 'msc_show' ) ) ) { wp_enqueue_style( 'msc-franchises', get_template_directory_uri() . '/assets/franchises.css', array( 'network-presentation' ), filemtime( __DIR__ . '/assets/franchises.css' ) ); } }, 30 );
add_action( 'wp_enqueue_scripts', static function () {
    if ( msc_screen_movie_view() || is_singular( array_merge( array_keys( \MSC\Schema::all() ), array( 'msc_review' ) ) ) ) {
        $stylesheet = '/assets/collections.css';
        wp_enqueue_style( 'msc-collections', get_template_directory_uri() . $stylesheet, array( 'network-presentation' ), (string) filemtime( get_template_directory() . $stylesheet ) );
        wp_enqueue_script( 'msc-collections', get_template_directory_uri() . '/assets/collections.js', array(), MSC_VERSION, true );
    }
} );
function msc_linked_titles_pager( string $section, string $key, int $page, bool $more ): void {
    if ( 1 === $page && ! $more ) { return; }
    echo '<nav class="archive-pagination" aria-label="Related title pages">';
    if ( $page > 1 ) {
        echo '<a href="' . esc_url( add_query_arg( $key, $page - 1 ) . '#' . $section ) . '">Previous titles</a>';
    }
    if ( $more ) {
        echo '<a href="' . esc_url( add_query_arg( $key, $page + 1 ) . '#' . $section ) . '">Next titles</a>';
    }
    echo '</nav>';
}
function msc_collection_page( string $key ): int {
    $value = $_GET[ $key ] ?? '';
    return is_string( $value ) && preg_match( '/^[1-9][0-9]{0,6}$/D', $value ) ? (int) $value : 1;
}
add_action( 'wp_enqueue_scripts', static function () { if ( is_singular( \MSC\Comics::TYPES ) ) { wp_enqueue_style( 'msc-comics', get_template_directory_uri() . '/assets/comics.css', array( 'network-presentation' ), MSC_VERSION ); wp_enqueue_script( 'msc-comics', get_template_directory_uri() . '/assets/comics.js', array(), MSC_VERSION, true ); } }, 30 );
add_action( 'wp_enqueue_scripts', static function () {
    if ( ! is_singular( 'msc_timeline' ) ) { return; }
    wp_enqueue_style( 'msc-timelines', get_template_directory_uri() . '/assets/timelines.css', array( 'network-presentation' ), MSC_VERSION );
    wp_enqueue_script( 'msc-timelines', get_template_directory_uri() . '/assets/timelines.js', array(), MSC_VERSION, true );
}, 30 );
add_action( 'wp_enqueue_scripts', static function () {
    if ( is_singular( 'msc_person' ) ) {
        wp_enqueue_style( 'msc-filmography', get_template_directory_uri() . '/assets/filmography.css', array( 'msc-reviews' ), MSC_VERSION );
    }
}, 30 );
add_action( 'wp_enqueue_scripts', static function () {
    if ( msc_screen_movie_view() || is_singular( 'msc_show' ) ) {
        $asset = '/assets/title-details.css';
        wp_enqueue_style( 'msc-title-details', get_template_directory_uri() . $asset, array( 'msc-reviews' ), (string) filemtime( get_template_directory() . $asset ) );
    }
}, 30 );
add_action( 'wp_enqueue_scripts', static function () {
    $screen_title = msc_screen_movie_view() || is_singular( 'msc_show' );
    if ( ! $screen_title && ! is_singular( 'post' ) ) { return; }
    $stylesheet = '/assets/movies.css';
    wp_enqueue_style( 'msc-movies', get_template_directory_uri() . $stylesheet, array( $screen_title ? 'msc-title-details' : 'network-presentation' ), (string) filemtime( get_template_directory() . $stylesheet ) );
    if ( $screen_title ) { wp_enqueue_script( 'msc-movies', get_template_directory_uri() . '/assets/movies.js', array(), MSC_VERSION, true ); }
}, 35 );
add_action( 'wp_enqueue_scripts', static function () {
    if ( msc_dogtime_site() ) { return; }
    $stylesheet = '/assets/network.css';
    wp_enqueue_style( 'screening-room', get_stylesheet_uri(), array(), (string) filemtime( get_stylesheet_directory() . '/style.css' ) );
    wp_enqueue_style( 'network-presentation', get_template_directory_uri() . $stylesheet, array( 'screening-room' ), (string) filemtime( get_template_directory() . $stylesheet ) );
} );
add_filter( 'body_class', static function ( array $classes ): array {
    if ( \MSC\Publications::has( msc_network_homepage_identity() ) ) { $classes[] = 'publication'; }
    return $classes;
} );
add_action( 'wp_enqueue_scripts', static function () {
    if ( ! \MSC\Publications::has( msc_network_homepage_identity() ) ) { return; }
    $asset = '/assets/publications.css';
    wp_enqueue_style( 'msc-publications', get_template_directory_uri() . $asset, array( 'cs-masthead' ), (string) filemtime( __DIR__ . $asset ) );
}, 60 );
function msc_screen_identity(): array { return class_exists( '\MSC\Presentation' ) ? \MSC\Presentation::identity() : array( 'name' => get_bloginfo( 'name' ), 'label' => 'Catalog', 'tagline' => get_bloginfo( 'description' ) ); }
function msc_screen_record(): ?array { $r = function_exists( 'msc_from_post' ) ? msc_from_post( get_the_ID() ) : null; return $r ? \MSC\Presentation::record( $r['id'] ) : null; }
function msc_screen_genre( string $genre, string $type ): string {
    $suffix = array( 'msc_movie' => 'film', 'msc_show' => '(?:television|TV) (?:series|show)', 'msc_game' => 'video game' )[ $type ] ?? '';
    if ( $suffix ) { $genre = preg_replace( '/\s+' . $suffix . '$/iu', '', trim( $genre ) ); }
    return preg_replace_callback( '/(?<![\pL\pN\x{2019}\x{27}])\p{Ll}/u', static fn( $match ) => mb_strtoupper( $match[0], 'UTF-8' ), $genre );
}
function msc_screen_chips( array $r ): void {
    $taxonomies = get_object_taxonomies( $r['type'] );
    foreach ( $taxonomies as $taxonomy ) {
        if ( ! in_array( $taxonomy, array( 'msc_genre', 'msc_profession' ), true ) ) { continue; }
        $terms = get_the_terms( (int) $r['mapping']['post_id'], $taxonomy );
        if ( ! $terms || is_wp_error( $terms ) ) { continue; }
        foreach ( $terms as $term ) {
            $url = get_term_link( $term );
            $label = 'msc_genre' === $taxonomy ? msc_screen_genre( $term->name, $r['type'] ) : $term->name;
            if ( ! is_wp_error( $url ) ) { echo '<a class="chip" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>'; }
        }
    }
}
function msc_screen_facts( array $r, array $fields ): void {
    $rows = array();
    $legacy = \MSC\EntityCatalog::legacy_fields( $r['type'] );
    foreach ( $fields as $key => $label ) {
        if ( in_array( $key, $legacy, true ) ) { continue; }
        $value = $r['data'][ $key ] ?? '';
        if ( '' === $value || ! is_scalar( $value ) ) { continue; }
        if ( str_ends_with( $key, '_date' ) ) {
            $timestamp = strtotime( $value . ' 12:00:00 UTC' );
            if ( false === $timestamp ) { continue; }
            $value = wp_date( 'M j, Y', $timestamp, new DateTimeZone( 'UTC' ) );
        }
        if ( 'runtime' === $key ) { $value .= ' min'; }
        $rows[] = '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
    }
    if ( $rows ) { echo '<dl class="facts">' . implode( '', $rows ) . '</dl>'; }
}
function msc_screen_grid( string $type, int $limit = 6 ): void {
    $posts = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => $limit, 'orderby' => 'modified', 'order' => 'DESC' ) );
    echo '<div class="catalog-grid">'; $count = 0;
    foreach ( $posts as $post ) { $global = function_exists( 'msc_from_post' ) ? msc_from_post( $post->ID ) : null; $r = $global ? \MSC\Presentation::record( $global['id'] ) : null; if ( $r ) { \MSC\Presentation::card( $r ); ++$count; } }
    if ( ! $count ) { echo '<p class="empty-state">No published entries in this section.</p>'; }
    echo '</div>';
}
function msc_network_switcher(): void {
    if ( ! is_multisite() ) { return; }
    $profiles = \MSC\NetworkSites::profiles();
    foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 100, 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) ) as $site ) {
        $key = \MSC\NetworkSites::key( $site->path );
        if ( ! $key ) { continue; }
        echo '<a href="' . esc_url( get_home_url( (int) $site->blog_id, '/' ) ) . '"' . ( (int) $site->blog_id === get_current_blog_id() ? ' aria-current="page"' : '' ) . '>' . esc_html( $profiles[ $key ]['name'] ) . '</a>';
    }
}
function msc_news_category_url( string $name ): string {
    $term = \MSC\TestSiteSections::menu_term( $name );
    $url = $term ? get_term_link( $term ) : false;
    return $url && ! is_wp_error( $url ) ? $url : add_query_arg( 's', $name, home_url( '/' ) );
}

function msc_news_art( WP_Post $post, string $class = '', string $sizes = '', bool $priority = false ): void {
    $art = min( 7, max( 0, (int) get_post_meta( $post->ID, '_msc_demo_art', true ) ) );
    if ( '' === $sizes ) {
        echo '<span class="news-art art-' . $art . ' ' . esc_attr( $class ) . '" role="img" aria-label="Original artwork for ' . esc_attr( $post->post_title ) . '"></span>';
        return;
    }

    // The individual tiles keep small cards from downloading both full editorial sprites.
    $base = get_template_directory_uri() . '/assets/network/editorial-card-' . $art . '-';
    $srcset = array_map( static fn( int $width ): string => $base . $width . '.webp ' . $width . 'w', array( 240, 480, 800 ) );
    printf( '<img class="%s" src="%s" srcset="%s" sizes="%s" width="800" height="450" alt="" decoding="async" %s>',
        esc_attr( $class ), esc_url( $base . '480.webp' ), esc_attr( implode( ', ', $srcset ) ),
        esc_attr( $priority ? $sizes : 'auto, ' . $sizes ), $priority ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"'
    );
}
function msc_news_card( WP_Post $post, string $class = '', bool $score = false ): void {
    $label = get_post_meta( $post->ID, '_msc_release_page_key', true ) ? 'Release guide' : ( \MSC\TestSiteSections::primary( $post )->name ?? 'News' );
    echo '<article class="news-card ' . esc_attr( $class ) . '"><a href="' . esc_url( get_permalink( $post ) ) . '"><div class="news-art-wrap">';
    $art = min( 7, max( 0, (int) get_post_meta( $post->ID, '_msc_demo_art', true ) ) ); echo '<span class="news-art art-' . $art . '" role="img" aria-label="Original artwork for ' . esc_attr( $post->post_title ) . '">'; if ( $score ) { echo '<span class="review-score" aria-label="Demo review score ' . esc_attr( get_post_meta( $post->ID, '_msc_review_score', true ) ?: '8' ) . ' out of 10">' . esc_html( get_post_meta( $post->ID, '_msc_review_score', true ) ?: '8' ) . '</span>'; } echo '</span></div><div class="news-copy"><span class="news-category">' . esc_html( $label ) . '</span><h3>' . esc_html( $post->post_title ) . '</h3>';
    echo '<p class="news-byline">Network demo editorial · ' . esc_html( get_the_date( 'M j', $post ) ) . '</p></div></a></article>';
}

/** Legacy overviews can contain line breaks without any source metadata. */
function msc_screen_overview_breaks( string $html ): string {
    $output = ''; $protected = 0; $previous_break = false;
    foreach ( wp_html_split( $html ) as $token ) {
        if ( preg_match( '~^<(\/?)(?:pre|code|textarea|script|style|table|ul|ol|blockquote)\b~i', $token, $match ) ) {
            $protected = max( 0, $protected + ( '/' === $match[1] ? -1 : 1 ) );
            $output .= $token; $previous_break = false; continue;
        }
        if ( ! $protected && preg_match( '~^<br\b[^>]*>$~i', $token ) ) {
            if ( ! $previous_break ) { $output .= '<span class="catalog-paragraph-break" aria-hidden="true"></span>' . "\n"; }
            $previous_break = true; continue;
        }
        if ( ! $protected && $previous_break && '' === trim( $token ) ) { continue; }
        $output .= $token; $previous_break = false;
    }
    return $output;
}
function msc_screen_overview( array $record ): string {
    $data = $record['data'];
    $field = \MSC\Overview::source( $record['type'] ?? '', $data ); $value = (string) ( $data[ $field ] ?? '' );
    $source = $data['additional_metadata']['open_import']['fields'][ $field ] ?? array();
    if ( 'wikipedia' === ( $source['source']['provider'] ?? '' ) && ( $source['hash'] ?? '' ) === \MSC\OpenImport::hash( $value ) ) {
        // Older imports wrapped Wikipedia's paragraph newlines in one <p> with <br>s.
        $value = preg_replace( '~<br\s*/?>\s*~i', "</p>\n<p>", $value );
    }
    return wp_kses_post( msc_screen_overview_breaks( apply_filters( 'the_content', $value ) ) );
}
add_action( 'wp_enqueue_scripts', static function () {
    if ( ! is_singular( 'msc_show' ) ) { return; }
    $script = '/assets/episodes.js';
    wp_enqueue_script( 'msc-episode-seasons', get_template_directory_uri() . $script, array(), (string) filemtime( get_template_directory() . $script ), true );
} );
add_action( 'wp_enqueue_scripts', static function () { if ( \MSC\CatalogArchive::current() ) { wp_enqueue_style( 'msc-catalog-archives', get_template_directory_uri() . '/assets/archives.css', array( 'network-presentation' ), '2.10.4' ); wp_enqueue_script( 'msc-catalog-archives', get_template_directory_uri() . '/assets/archives.js', array(), (string) filemtime( get_template_directory() . '/assets/archives.js' ), true ); } } );

add_action( 'wp_enqueue_scripts', static function () { if ( msc_screen_movie_view() || is_singular( array( 'msc_show', 'msc_game' ) ) ) { wp_enqueue_script( 'msc-trailers', get_template_directory_uri() . '/assets/trailers.js', array(), MSC_VERSION, true ); } } );

add_action( 'wp_enqueue_scripts', static function () {
    $dogtime = msc_dogtime_site();
    if ( $dogtime && ! \MSC\Reviews::enabled() ) { return; }
    $stylesheet = '/assets/reviews.css';
    wp_enqueue_style( 'msc-reviews', get_template_directory_uri() . $stylesheet, array( $dogtime ? 'dogtime' : 'network-presentation' ), (string) filemtime( get_template_directory() . $stylesheet ) );
} );
