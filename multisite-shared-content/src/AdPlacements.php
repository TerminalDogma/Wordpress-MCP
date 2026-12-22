<?php
namespace MSC;

/** Each site owns its ad code. Preserve the original option name for existing installs. */
defined( 'ABSPATH' ) || exit;

final class AdPlacements {
    private const OPTION = 'msc_comingsoon_ads';
    private const PAGE = 'msc-ad-placements';
    private const SLOTS = array(
        'top'    => array( 'Top banner', 'Below the navigation on every page. Use a responsive tag for 970 × 250 on desktop and 320 × 150 on smaller screens.' ),
        'rail_a' => array( 'Right rail A', 'Homepage, archive and catalog sidebars. Set article positions in Layouts → Article Sidebar.' ),
        'rail_b' => array( 'Right rail B', 'Below archive headlines or title facts. Set article positions in Layouts → Article Sidebar.' ),
        'bottom' => array( 'Homepage bottom banner', '970 × 250 above the footer on desktop.' ),
        'skin'   => array( 'Page skin', 'Optional desktop vendor tag. Use Site Takeovers for scheduled artwork. An active takeover takes priority.' ),
    );

    public static function boot(): void {
        add_action( 'admin_post_msc_save_ad_placements', array( self::class, 'save' ) );
        add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ), 100 );
        add_action( 'wp_head', array( self::class, 'head' ), 20 );
        add_action( 'msc_screening_room_after_header', array( self::class, 'header' ), 20 );
        add_filter( 'render_block_core/group', array( self::class, 'block_main' ), 10, 2 );
    }

    private static function can_edit(): bool {
        return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
    }

    public static function menu( string $parent ): void {
        if ( self::can_edit() ) {
            add_submenu_page( $parent, 'Ads', 'Ads', 'unfiltered_html', self::PAGE, array( self::class, 'settings' ) );
        }
    }

    private static function slot( string $key ): array {
        $saved = get_option( self::OPTION, array() );
        return ( $saved[ $key ] ?? array() ) + array(
            'mode' => 'skin' === $key ? 'off' : 'placeholder',
            'code' => '',
            'size' => 'rail_b' === $key ? '300x600' : '300x250',
        );
    }

    public static function settings(): void {
        if ( ! self::can_edit() ) { wp_die( 'Access denied.', 403 ); }
        $saved = get_option( self::OPTION, array() );
        ?>
        <div class="wrap" style="max-width: 860px">
            <h1>Ads</h1>
            <?php if ( isset( $_GET['saved'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Ad placements saved.</p></div>'; } ?>
            <p>These settings apply only to <strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>. Rail ads use 300 × 250 on small screens and hide on narrow catalogs and title pages. Placeholders show the reserved dimensions without requesting ads.
                Only paste trusted HTML and JavaScript. Code runs on public pages when you select Ad code and save.</p>
            <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                <input type="hidden" name="action" value="msc_save_ad_placements">
                <?php wp_nonce_field( self::OPTION ); ?>
                <div class="postbox"><div class="inside">
                <h2><label for="cs-ad-head">Shared provider code</label></h2>
                <p class="description">Optional. Loaded once in the page head when an ad code placement is active. Leave blank for self-contained tags.</p>
                <textarea id="cs-ad-head" name="head" rows="4" class="large-text code" spellcheck="false"><?php echo esc_textarea( $saved['head'] ?? '' ); ?></textarea>
                </div></div>
                <?php foreach ( self::SLOTS as $key => [ $label, $note ] ) {
                    $slot = self::slot( $key );
                    $name = 'slots[' . $key . ']';
                    ?>
                    <div class="postbox"><div class="inside">
                    <h2><?php echo esc_html( $label ); ?></h2>
                    <p><?php echo esc_html( $note ); ?></p>
                    <p><label>Display
                        <select name="<?php echo esc_attr( $name ); ?>[mode]" aria-label="<?php echo esc_attr( $label . ' display' ); ?>">
                            <?php foreach ( array( 'placeholder' => 'Dimension placeholder', 'code' => 'Ad code', 'off' => 'Off' ) as $value => $text ) {
                                if ( 'skin' === $key && 'placeholder' === $value ) { continue; }
                                echo '<option value="' . esc_attr( $value ) . '"' . selected( $slot['mode'], $value, false ) . '>' . esc_html( $text ) . '</option>';
                            } ?>
                        </select></label>
                        <?php if ( str_starts_with( $key, 'rail_' ) ) { ?>
                            <label>Desktop size
                                <select name="<?php echo esc_attr( $name ); ?>[size]" aria-label="<?php echo esc_attr( $label . ' desktop size' ); ?>">
                                    <?php foreach ( array( '300x250', '300x600' ) as $size ) { ?>
                                        <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $slot['size'], $size ); ?>><?php echo esc_html( str_replace( 'x', ' × ', $size ) ); ?></option>
                                    <?php } ?>
                                </select>
                            </label>
                        <?php } ?>
                    </p>
                    <label for="cs-ad-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?> code</label>
                    <textarea id="cs-ad-<?php echo esc_attr( $key ); ?>" class="large-text code" rows="4" spellcheck="false" name="<?php echo esc_attr( $name ); ?>[code]"><?php echo esc_textarea( $slot['code'] ); ?></textarea>
                    </div></div>
                <?php } ?>
                <?php submit_button( 'Save ad placements' ); ?>
            </form>
        </div>
        <?php
    }

    public static function save(): void {
        if ( ! self::can_edit() ) { wp_die( 'Access denied.', 403 ); }
        check_admin_referer( self::OPTION );
        $slots = wp_unslash( $_POST['slots'] ?? array() );
        $head = wp_unslash( $_POST['head'] ?? '' );
        if ( ! is_array( $slots ) || ! is_string( $head ) ) { wp_die( 'Invalid placement settings.', 400 ); }
        $settings = array( 'head' => $head );
        foreach ( self::SLOTS as $key => [ $label ] ) {
            $slot = $slots[ $key ] ?? array();
            $mode = $slot['mode'] ?? '';
            $code = $slot['code'] ?? null;
            $size = $slot['size'] ?? '300x250';
            if ( ! in_array( $mode, array( 'placeholder', 'code', 'off' ), true ) || ( 'skin' === $key && 'placeholder' === $mode )
                || ! is_string( $code ) || ! in_array( $size, array( '300x250', '300x600' ), true ) ) {
                wp_die( 'Invalid placement settings.', 400 );
            }
            if ( 'code' === $mode && '' === trim( $code ) ) {
                wp_die( esc_html( "Enter code for $label or select another display mode." ), 400, array( 'back_link' => true ) );
            }
            $settings[ $key ] = compact( 'mode', 'code', 'size' );
        }
        if ( ! update_option( self::OPTION, $settings, false ) && get_option( self::OPTION ) !== $settings ) {
            wp_die( 'Could not save the ad placements.', 500 );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&saved=1' ) );
        exit;
    }

    private static function layout(): string {
        if ( is_admin() || is_feed() || is_embed() || is_404() || is_preview() ||
            ( is_singular() && post_password_required() ) ) { return ''; }
        if ( is_front_page() ) { return 'home'; }
        if ( is_singular( array( 'msc_movie', 'msc_show' ) ) ) { return 'title'; }
        if ( \MSC\CatalogArchive::current() ) { return 'catalog'; }
        if ( is_singular( array( 'post', 'msc_review', AutoListicals::TYPE ) ) ) { return 'article'; }
        if ( is_search() || is_archive() || is_home() ) { return 'news'; }
        return 'page';
    }

    public static function enabled( string $key ): bool {
        $layout = self::layout();
        if ( ! $layout || 'off' === self::slot( $key )['mode'] ) { return false; }
        if ( 'skin' === $key || 'top' === $key ) {
            $takeover = class_exists( '\SiteTakeovers\Plugin' ) ? \SiteTakeovers\Plugin::active() : null;
            return 'skin' === $key ? ! $takeover : empty( $takeover['art']['banner'] );
        }
        if ( 'bottom' === $key ) { return 'home' === $layout; }
        if ( 'article' === $layout ) { return in_array( $key, array_column( ArticleSidebar::modules(), 'type' ), true ); }
        if ( 'rail_a' === $key ) { return 'page' !== $layout; }
        return in_array( $layout, array( 'news', 'title' ), true );
    }

    public static function assets(): void {
        if ( ! self::layout() ) { return; }
        $asset = 'assets/placements.css';
        wp_enqueue_style( 'msc-placements', plugins_url( $asset, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ) );
    }

    public static function head(): void {
        $head = get_option( self::OPTION, array() )['head'] ?? '';
        if ( '' === trim( $head ) ) { return; }
        foreach ( array_keys( self::SLOTS ) as $key ) {
            if ( 'code' === self::slot( $key )['mode'] && self::enabled( $key ) ) {
                // Raw provider markup is deliberately restricted to users with unfiltered_html.
                echo $head . "\n";
                return;
            }
        }
    }

    public static function header(): void {
        self::render( 'top' );
        self::render( 'skin' );
    }

    public static function render( string $key ): void {
        if ( ! self::enabled( $key ) ) { return; }
        $slot = self::slot( $key );
        $rail = str_starts_with( $key, 'rail_' );
        $size = $rail ? $slot['size'] : '970x250';
        $small = $rail ? '300x250' : '320x150';
        $wide_only = in_array( $key, array( 'bottom', 'skin' ), true ) || ( $rail && in_array( self::layout(), array( 'title', 'catalog' ), true ) );
        $classes = 'cs-placement cs-placement--' . $key . ' cs-size-' . $size . ( $wide_only ? ' cs-wide-only' : '' );
        echo '<div class="' . esc_attr( $classes ) . '" data-placement="' . esc_attr( $key ) . '">';
        if ( 'skin' !== $key ) { echo '<span class="cs-placement-label">Advertisement</span>'; }
        if ( 'code' === $slot['mode'] ) {
            // Keep desktop-only tags inert until their placement is visible.
            if ( $wide_only ) {
                $asset = 'assets/placements.js';
                wp_enqueue_script( 'msc-placements', plugins_url( $asset, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
                echo '<template data-placement-code>';
            }
            echo $slot['code'];
            if ( $wide_only ) { echo '</template>'; }
        } else {
            $base = plugins_url( 'assets/placements/', MSC_FILE );
            [ $width, $height ] = explode( 'x', $size );
            echo '<picture>';
            if ( ! $wide_only && $small !== $size ) {
                [ $small_width, $small_height ] = explode( 'x', $small );
                echo '<source media="(max-width: 969px)" width="' . esc_attr( $small_width ) . '" height="' . esc_attr( $small_height ) . '" srcset="' . esc_url( $base . $small . '.svg' ) . '">';
            }
            echo '<img src="' . esc_url( $base . $size . '.svg' ) . '" width="' . esc_attr( $width ) . '" height="' . esc_attr( $height ) . '" alt="">';
            echo '</picture>';
        }
        echo '</div>';
    }

    /** The network main site uses a block theme without the screening room template hooks. */
    public static function block_main( string $html, array $block ): string {
        if ( 'main' !== ( $block['attrs']['tagName'] ?? '' ) || ! wp_is_block_theme() || ! self::layout() ) { return $html; }
        ob_start();
        self::header();
        $home_rail = 'home' === self::layout() && self::enabled( 'rail_a' );
        if ( $home_rail || self::has_sidebar() ) {
            echo '<div class="cs-news-layout cs-block-layout"><div class="cs-news-body">' . $html . '</div>';
            if ( $home_rail ) { self::render( 'rail_a' ); }
            else { self::sidebar(); }
            echo '</div>';
        } else {
            echo $html;
        }
        self::render( 'bottom' );
        return ob_get_clean();
    }

    public static function has_sidebar(): bool {
        if ( 'article' === self::layout() ) { return (bool) ArticleSidebar::sections(); }
        return 'news' === self::layout() && ( self::enabled( 'rail_a' ) || self::enabled( 'rail_b' ) );
    }

    public static function sidebar( ?array $section_ids = null ): void {
        if ( 'article' === self::layout() ) { ArticleSidebar::render(); return; }
        echo '<aside class="cs-news-rail" aria-label="Article sidebar">';
        self::render( 'rail_a' );
        if ( self::enabled( 'rail_a' ) && self::enabled( 'rail_b' ) ) {
            $uncategorized = null !== $section_ids ? get_category_by_slug( 'uncategorized' ) : false;
            $stories = get_posts( array(
                'numberposts' => 5, 'post_status' => 'publish', 'has_password' => false,
                'exclude' => $section_ids ?? ( is_singular() ? array( get_queried_object_id() ) : array() ),
                'category__not_in' => $uncategorized ? array( $uncategorized->term_id ) : array(),
                'msc_section_more' => null !== $section_ids,
                'suppress_filters' => false,
            ) );
            if ( $stories ) {
                echo '<section class="cs-rail-news"><h2>' . ( null === $section_ids ? 'Latest news' : 'More stories' ) . '</h2>';
                foreach ( $stories as $story ) {
                    echo '<a href="' . esc_url( get_permalink( $story ) ) . '">' . esc_html( get_the_title( $story ) ) . '</a>';
                }
                echo '</section>';
            }
        }
        self::render( 'rail_b' );
        echo '</aside>';
    }
}
