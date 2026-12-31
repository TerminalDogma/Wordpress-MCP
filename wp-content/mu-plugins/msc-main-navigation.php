<?php
/** Plugin Name: Local main site navigation list markup */
defined( 'ABSPATH' ) || exit;

// The default Page List produces its own <ul> inside the navigation list.
add_filter( 'block_core_navigation_listable_blocks', static function ( array $blocks ): array {
    if ( 'local' === wp_get_environment_type() && is_multisite() && is_main_site()
        && in_array( get_stylesheet(), array( 'ipsum', 'twentytwentyfive' ), true ) ) {
        $blocks[] = 'core/page-list';
    }
    return $blocks;
} );

// Allow long links in the main site's article tag list to wrap within the reading column.
add_action( 'wp_enqueue_scripts', static function (): void {
    if ( 'local' === wp_get_environment_type() && is_multisite() && is_main_site() && is_singular( 'post' ) ) {
        wp_add_inline_style( 'wp-block-post-terms', '
            .single-post .wp-block-post-terms.taxonomy-post_tag a {
                box-sizing: border-box;
                max-width: 100%;
                white-space: normal;
                overflow-wrap: anywhere;
            }
            .single-post .taxonomy-post_tag.is-style-post-terms-1 a {
                display: inline-block;
                margin-block: .3em;
                line-height: 1.35;
            }' );
    }
}, 20 );

// The network root uses the stock block theme, separate from the publication footers.
add_filter( 'render_block_core/template-part', static function ( string $html, array $block ): string {
    if ( 'local' === wp_get_environment_type() && is_multisite() && is_main_site()
        && 'footer' === ( $block['attrs']['slug'] ?? '' ) && ( $policy = get_privacy_policy_url() )
        && ! str_contains( $html, esc_url( $policy ) ) ) {
        $link = '<p style="text-align:center">' . get_the_privacy_policy_link() . '</p>';
        return str_replace( '</footer>', $link . '</footer>', $html );
    }
    return $html;
}, 10, 2 );
