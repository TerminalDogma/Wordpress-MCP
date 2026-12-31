<?php
use MSC\BabyNames;

require_once __DIR__ . '/baby-name-links.php';
require_once __DIR__ . '/baby-name-mail.php';

function msc_names_text( string $en, string $es ): string {
    return 'mamaslatinas' === msc_network_homepage_identity() ? $es : $en;
}

function msc_names_privacy_url(): string {
    // CafeMom’s Evolve notice also covers MamásLatinas.
    return get_privacy_policy_url() ?: ( 'momtastic' === msc_network_homepage_identity()
        ? 'https://www.momtastic.com/privacy-policy/' : 'https://cafemom.com/privacy-policy' );
}

function msc_names_privacy_link(): void {
    printf( '<a class="bn-link" href="%s" target="_blank" rel="noopener noreferrer">%s ↗</a>',
        esc_url( msc_names_privacy_url() ), esc_html( msc_names_text( 'Privacy policy', 'Política de privacidad' ) ) );
}

add_action( 'template_redirect', static function (): void {
    if ( is_singular( BabyNames::TYPE ) || is_post_type_archive( BabyNames::TYPE ) ) {
        nocache_headers();
        header( 'Referrer-Policy: no-referrer' );
    }
} );

function msc_names_sources(): array {
    return get_network_option( get_current_network_id(), BabyNames::SOURCES, array() );
}

/** List recommendations belong to one publication. Research citations retain their sources. */
function msc_names_site_lists(): array {
    $site = msc_network_homepage_identity();
    return array_filter( msc_names_sources(), static fn( $source ) => $source['site'] === $site );
}

function msc_names_article_ref( int $post ): string {
    if ( ! post_type_exists( BabyNames::TYPE ) || ! ( $source = get_post_meta( $post, '_msc_original_url', true ) ) ) { return ''; }
    foreach ( msc_names_sources() as $ref => $row ) {
        if ( $row['site'] === msc_network_homepage_identity() && $row['url'] === $source ) { return $ref; }
    }
    return '';
}

add_action( 'wp_enqueue_scripts', static function () {
    if ( ! post_type_exists( BabyNames::TYPE ) ) { return; }
    $directory = is_post_type_archive( BabyNames::TYPE ) || is_singular( BabyNames::TYPE );
    if ( ! $directory && ! ( is_singular( 'post' ) && msc_names_article_ref( get_queried_object_id() ) ) ) { return; }
    $base = '/assets/baby-names';
    wp_enqueue_style( 'msc-baby-names', get_template_directory_uri() . $base . '.css', array( 'screening-room' ), filemtime( get_template_directory() . $base . '.css' ) );
    if ( $directory ) {
        wp_enqueue_script( 'msc-baby-names', get_template_directory_uri() . $base . '.js', array(), filemtime( get_template_directory() . $base . '.js' ), true );
    }
}, 70 );

function msc_names_param( string $key ): string {
    $value = $_GET[ 'bn_' . $key ] ?? '';
    return is_string( $value ) ? mb_substr( sanitize_text_field( wp_unslash( $value ) ), 0, 80 ) : '';
}

/** Display translations never replace the shared text or a local editor's custom wording. */
function msc_names_spanish(): array {
    static $translations;
    if ( 'mamaslatinas' !== msc_network_homepage_identity() ) { return array(); }
    return $translations ??= json_decode( file_get_contents( __DIR__ . '/baby-names-es.json' ), true, 8, JSON_THROW_ON_ERROR );
}

function msc_names_origin_parts( string $value ): array {
    return array_values( array_unique( preg_split( '/\s*[,;\/]\s*/u', trim( $value ), -1, PREG_SPLIT_NO_EMPTY ) ) );
}

/** The options reflect public local values, including overrides and newly added origins. */
function msc_names_origins(): array {
    global $wpdb;
    $values = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT o.meta_value FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} o ON o.post_id=p.ID AND o.meta_key='msc_origin'
         WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password='' AND o.meta_value <> ''",
        BabyNames::TYPE
    ) );
    $labels = msc_names_spanish()['origins'] ?? array();
    $options = array();
    foreach ( $values as $value ) {
        foreach ( msc_names_origin_parts( (string) $value ) as $origin ) {
            $options[ $origin ] = $labels[ $origin ] ?? $origin;
        }
    }
    uasort( $options, static fn( $a, $b ) => strcasecmp( remove_accents( $a ), remove_accents( $b ) ) );
    return $options;
}

function msc_names_fold( string $value ): string {
    return mb_strtolower( remove_accents( $value ) );
}

/** Read only the public site's projections, so drafts, private entries and other sites' overrides never leak. */
function msc_names_find( array $filters, int $page, int $size = 18 ): array {
    global $wpdb;
    $sql = "SELECT p.ID, p.post_title,
        o.meta_value AS origin, m.meta_value AS meaning
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} c ON c.post_id=p.ID AND c.meta_key='msc_name_collections'
        LEFT JOIN {$wpdb->postmeta} o ON o.post_id=p.ID AND o.meta_key='msc_origin'
        LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='msc_meaning'
        WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password=''";
    $args = array( BabyNames::TYPE );
    if ( ! empty( $filters['bn_list'] ) ) {
        $sql .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} l
            WHERE l.post_id=p.ID AND l.meta_key='msc_name_lists' AND l.meta_value LIKE %s)";
        $args[] = '%"' . $wpdb->esc_like( $filters['bn_list'] ) . '"%';
    }
    foreach ( $filters['bn_in'] ?? array() as $collection ) {
        $sql .= ' AND c.meta_value LIKE %s';
        $args[] = '%"' . $wpdb->esc_like( $collection ) . '"%';
    }
    $sql .= ' ORDER BY p.post_title, p.ID';
    $matches = array();
    $needle = msc_names_fold( $filters['bn_q'] ?? '' );
    $origin = $filters['bn_origin'] ?? '';
    $meaning = msc_names_fold( $filters['bn_meaning'] ?? '' );
    $translations = msc_names_spanish()['meanings'] ?? array();
    $letter = $filters['bn_first'] ?? '';
    $length = $filters['bn_length'] ?? '';
    $marks = $filters['bn_marks'] ?? '';
    foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) as $row ) {
        $plain = remove_accents( $row->post_title );
        if ( $letter && ! str_starts_with( mb_strtoupper( $plain ), $letter ) ) { continue; }
        if ( '' !== $needle && ! str_contains( mb_strtolower( $plain ), $needle ) ) { continue; }
        if ( $marks && ( 'yes' === $marks ) !== ( $plain !== $row->post_title ) ) { continue; }
        $row->letters = preg_match_all( '/\p{L}/u', $row->post_title );
        if ( $length && ( '8+' === $length ? $row->letters < 8 : $row->letters !== (int) $length ) ) { continue; }
        if ( '' !== $origin && ! in_array( $origin, msc_names_origin_parts( (string) $row->origin ), true ) ) { continue; }
        $original = (string) $row->meaning;
        $row->meaning = $translations[ $original ] ?? $original;
        if ( '' !== $meaning && ! str_contains( msc_names_fold( $row->meaning ), $meaning )
            && ! str_contains( msc_names_fold( $original ), $meaning ) ) { continue; }
        $matches[] = $row;
    }
    $sort = $filters['bn_sort'] ?? 'az';
    if ( 'za' === $sort ) {
        $matches = array_reverse( $matches );
    } elseif ( 'random' === $sort ) {
        // Shuffle before slicing and reuse the same order for every page of this search.
        $random = new Random\Randomizer( new Random\Engine\Mt19937( $filters['bn_seed'] ?? null ) );
        $matches = $random->shuffleArray( $matches );
    }
    $total = count( $matches );
    $pages = max( 1, (int) ceil( $total / $size ) );
    $page = max( 1, min( $pages, $page ) );
    $rows = array_slice( $matches, ( $page - 1 ) * $size, $size );
    _prime_post_caches( array_column( $rows, 'ID' ), false, false );
    return compact( 'rows', 'total', 'pages', 'page' );
}

/** Check the original URL as well as the ID before linking to a local copy. */
function msc_names_local_stories( array $sources ): array {
    global $wpdb;
    $site = msc_network_homepage_identity();
    $posts = $wpdb->get_results( "SELECT p.ID, m.meta_value AS source FROM {$wpdb->posts} p
        JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_msc_original_url'
        WHERE p.post_type='post' AND p.post_status='publish' AND p.post_password='' ORDER BY p.post_date DESC" );
    $by_url = array_flip( array_map( static fn( $row ) => $row['url'], $sources ) );
    $stories = array();
    foreach ( $posts as $post ) {
        $ref = $by_url[ $post->source ] ?? '';
        if ( $ref && $site === $sources[ $ref ]['site'] ) { $stories[ $ref ] = (int) $post->ID; }
    }
    return $stories;
}

function msc_names_public_profiles( array $slugs ): array {
    return get_posts( array(
        'post_type' => BabyNames::TYPE, 'post_status' => 'publish', 'has_password' => false,
        'post_name__in' => $slugs, 'orderby' => 'post_name__in', 'numberposts' => count( $slugs ),
        'cache_results' => false, 'update_post_term_cache' => false, 'update_post_meta_cache' => false,
    ) );
}

/** Resolve only this publication's public profiles. No lists or user records are saved. */
add_action( 'rest_api_init', static function () {
    if ( ! post_type_exists( BabyNames::TYPE ) || ! in_array( msc_network_homepage_identity(), BabyNames::SITES, true ) ) { return; }
    register_rest_route( 'msc/v1', '/baby-names/email', array(
        'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'msc_names_email',
    ) );
    register_rest_route( 'msc/v1', '/baby-names/resolve', array(
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => static function ( WP_REST_Request $request ) {
            $slugs = $request->get_json_params()['slugs'] ?? null;
            if ( ! is_array( $slugs ) || ! array_is_list( $slugs ) || ! $slugs || count( $slugs ) > 100
                || array_filter( $slugs, static fn( $s ) => ! is_string( $s ) || ! preg_match( '/^[a-z0-9_%~-]{1,200}$/iD', $s ) ) ) {
                return new WP_Error( 'invalid_names', 'Invalid name list.', array( 'status' => 400 ) );
            }
            $posts = msc_names_public_profiles( $slugs );
            $names = array();
            foreach ( $posts as $post ) {
                if ( in_array( $post->post_name, $slugs, true ) ) {
                    $names[] = array( 'name' => $post->post_title, 'link' => get_permalink( $post ) );
                }
            }
            return $names;
        },
    ) );
} );

function msc_names_shared_list(): void {
    ?>
    <section hidden data-only="compare" class="bn-shared" aria-labelledby="bn-shared-heading"
        data-title="<?php echo esc_attr( msc_names_text( 'Names shared with you', 'Nombres que compartieron contigo' ) ); ?>"
        data-alpha="<?php echo esc_attr( msc_names_text( 'Shared names from A to Z', 'Nombres compartidos de la A a la Z' ) ); ?>"
        data-combined="<?php echo esc_attr( msc_names_text( 'Your combined ranking', 'Clasificación conjunta' ) ); ?>"
        data-resolve="<?php echo esc_url( rest_url( 'msc/v1/baby-names/resolve' ) ); ?>"
        data-missing="<?php echo esc_attr( msc_names_text( 'Some names are no longer available.', 'Algunos nombres ya no están disponibles.' ) ); ?>"
        data-error="<?php echo esc_attr( msc_names_text( 'This list could not be opened. Check the link or try again.', 'No se pudo abrir la lista. Comprueba el enlace o vuelve a intentarlo.' ) ); ?>">
        <h2 id="bn-shared-heading" tabindex="-1"><?php echo esc_html( msc_names_text( 'Names shared with you', 'Nombres que compartieron contigo' ) ); ?></h2>
        <p role="status"></p>
        <?php msc_names_view_switch(); ?>
        <p class="bn-comparison" aria-live="polite"
            data-empty="<?php echo esc_attr( msc_names_text( 'Use the hearts to save names you like.', 'Usa los corazones para guardar los nombres que te gustan.' ) ); ?>"
            data-none="<?php echo esc_attr( msc_names_text( 'No names in common yet.', 'Aún no tienen nombres en común.' ) ); ?>"
            data-one="<?php echo esc_attr( msc_names_text( 'You have one name in common.', 'Tienen un nombre en común.' ) ); ?>"
            data-many="<?php echo esc_attr( msc_names_text( 'You have %d names in common.', 'Tienen %d nombres en común.' ) ); ?>"></p>
        <p hidden class="bn-rank-note"><?php echo esc_html( msc_names_text(
            'The combined ranking adds both positions. Lower totals come first, with ties in alphabetical order.',
            'La clasificación conjunta suma las dos posiciones. Los totales más bajos van primero y los empates se ordenan alfabéticamente.'
        ) ); ?></p>
        <div class="bn-share-matches" hidden>
            <button type="button" class="bn-button"><?php echo esc_html( msc_names_text( 'Email matches only', 'Enviar solo coincidencias por correo' ) ); ?></button>
            <a class="bn-preview" hidden><?php echo esc_html( msc_names_text( 'View combined ranking', 'Ver clasificación conjunta' ) ); ?></a>
        </div>
        <div class="bn-grid"></div>
        <button class="bn-quit-copy bn-text" type="button"><?php echo esc_html( msc_names_text( 'Close shared list', 'Cerrar lista compartida' ) ); ?></button>
        <template>
            <div class="bn-result">
                <div>
                    <h3><span class="bn-sender-rank"></span> <a></a></h3>
                    <span class="bn-match-label" hidden><?php echo esc_html( msc_names_text( 'You both like this', 'Les gusta a ambos' ) ); ?></span>
                </div>
                <?php msc_names_heart( '', '' ); ?>
                <dl class="bn-ranks" hidden>
                    <div><dt><?php echo esc_html( msc_names_text( 'Your rank', 'Tu posición' ) ); ?></dt><dd class="bn-yours"></dd></div>
                    <div><dt><?php echo esc_html( msc_names_text( 'Partner’s rank', 'Posición de tu pareja' ) ); ?></dt><dd class="bn-partner"></dd></div>
                </dl>
            </div>
        </template>
    </section>
    <?php
}

function msc_names_save( int $id ): void {
    msc_names_heart( get_post_field( 'post_title', $id, 'raw' ), get_permalink( $id ) );
}

function msc_names_icon( string $icon ): void {
    $path = match ( $icon ) {
        'heart'   => 'M12 21 3.8 13C-3 6 6-2 12 5.3 18-2 27 6 20.2 13Z',
        'search'  => 'M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-2 6 6 6',
        'filters' => 'M3 6h5m4 0h9M3 18h10m4 0h4M10 4a2 2 0 1 0 .01 4A2 2 0 0 0 10 4Zm5 12a2 2 0 1 0 .01 4A2 2 0 0 0 15 16Z',
        'down'    => 'm6 9 6 6 6-6',
        'mail'    => 'M4 4.5h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-11a2 2 0 0 1 2-2Zm-1 2 9 7 9-7',
        'privacy' => 'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3m-4 4v3',
        'partner' => 'M6 4a3 3 0 1 0 .01 6A3 3 0 0 0 6 4Zm12 0a3 3 0 1 0 .01 6A3 3 0 0 0 18 4ZM1 19v-2a5 5 0 0 1 9-3m4 0a5 5 0 0 1 9 3v2m-7-1-4 4-4-4c-2-2 1-5 4-2 3-3 6 0 4 2Z',
    };
    ?>
    <svg class="bn-icon" aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?php echo esc_attr( $path ); ?>"/></svg>
    <?php
}

function msc_names_heart( string $name, string $link ): void {
    ?>
    <button type="button" hidden class="bn-heart" aria-pressed="false" data-name="<?php echo esc_attr( $name ); ?>"
        data-link="<?php echo esc_url( $link ); ?>"
        aria-label="<?php echo esc_attr( msc_names_text( 'Save ', 'Guardar ' ) . $name ); ?>">
        <?php msc_names_icon( 'heart' ); ?>
    </button>
    <?php
}

function msc_names_view_switch(): void {
    ?>
    <div class="bn-view-switch" role="group" aria-label="<?php echo esc_attr( msc_names_text( 'Show', 'Mostrar' ) ); ?>" hidden>
        <button type="button" data-show="all" aria-pressed="true"><?php echo esc_html( msc_names_text( 'All names', 'Todos' ) ); ?> <span></span></button>
        <button type="button" data-show="matches" aria-pressed="false"><?php echo esc_html( msc_names_text( 'Matches only', 'Solo coincidencias' ) ); ?> <span></span></button>
    </div>
    <?php
}

function msc_names_shortlist(): void {
    $profile = is_singular( BabyNames::TYPE );
    ?>
    <nav class="bn-switch" hidden aria-label="<?php echo esc_attr( msc_names_text( 'Baby names', 'Nombres para bebés' ) ); ?>">
        <button type="button" data-view="browse" aria-current="page">
            <?php msc_names_icon( 'search' ); echo esc_html( $profile ? msc_names_text( 'Details', 'Detalles' ) : msc_names_text( 'Find names', 'Buscar' ) ); ?>
        </button>
        <button type="button" data-view="list" class="bn-open-list">
            <?php msc_names_icon( 'heart' ); echo esc_html( msc_names_text( 'My list', 'Mi lista' ) ); ?> <span class="bn-count">0</span>
        </button>
        <button type="button" data-view="compare">
            <?php msc_names_icon( 'partner' ); echo esc_html( msc_names_text( 'Compare', 'Comparar' ) ); ?>
        </button>
    </nav>
    <?php if ( ! $profile ) { msc_names_shared_list(); } ?>
    <div hidden class="bn-saved" id="bn-saved" data-directory="<?php echo esc_url( get_post_type_archive_link( BabyNames::TYPE ) ); ?>" data-remove="<?php echo esc_attr( msc_names_text( 'Remove', 'Quitar' ) ); ?>">
        <div data-only="list" class="bn-personal">
            <h2><?php echo esc_html( msc_names_text( 'My favorites', 'Mis favoritos' ) ); ?></h2>
            <p class="bn-start-note"><?php echo esc_html( msc_names_text( 'Tap the heart next to a name to save it here.', 'Toca el corazón junto a un nombre para guardarlo aquí.' ) ); ?></p>
            <p hidden id="bn-rank-help" class="bn-rank-help" data-rank="<?php echo esc_attr( msc_names_text( 'Rank', 'Posición' ) ); ?>"><?php echo esc_html( msc_names_text(
                'Drag a number or tap it, then tap its new spot. Arrow keys work too.',
                'Arrastra un número o tócalo y luego toca su nueva posición. También puedes usar las flechas.'
            ) ); ?></p>
            <ul aria-live="polite"></ul>
            <p class="bn-auto-note" hidden><?php echo esc_html( msc_names_text( 'Changes save automatically. Tap × to remove a name.', 'Se guarda automáticamente. Toca × para quitar un nombre.' ) ); ?></p>
            <button type="button" class="bn-resume bn-text" data-view="browse">
                <?php echo esc_html( $profile ? sprintf( msc_names_text( 'Back to %s', 'Volver a %s' ), get_the_title() ) : msc_names_text( 'Find more names', 'Buscar más nombres' ) ); ?> →
            </button>
        </div>
        <p class="bn-join-note" hidden><?php echo esc_html( msc_names_text(
            'Your partner invited you. Tap a heart to start comparing.',
            'Tu pareja te invitó. Toca un corazón para empezar a comparar.'
        ) ); ?></p>
        <div class="bn-before-pair" data-only="compare" hidden>
            <h2><?php echo esc_html( msc_names_text( 'Compare with a partner', 'Comparar con tu pareja' ) ); ?></h2>
            <p><?php echo esc_html( msc_names_text( 'Save a name first. Then you can invite your partner.', 'Guarda un nombre para poder invitar a tu pareja.' ) ); ?></p>
            <button class="bn-button" type="button" data-view="browse"><?php echo esc_html( msc_names_text( 'Find a name', 'Buscar un nombre' ) ); ?></button>
        </div>
        <div class="bn-permanent" hidden data-api="<?php echo esc_url( rest_url( 'msc/v1/baby-names/lists' ) ); ?>"
            data-error="<?php echo esc_attr( msc_names_text( 'Could not open or save this list. Check your link and connection.', 'No se pudo abrir o guardar la lista. Revisa el enlace y la conexión.' ) ); ?>"
            data-secure="<?php echo esc_attr( msc_names_text( 'Private links require HTTPS or localhost and a current browser.', 'Los enlaces privados requieren HTTPS o localhost y un navegador actualizado.' ) ); ?>"
            data-conflict="<?php echo esc_attr( msc_names_text( 'The list changed elsewhere. Reopen your edit link to see the latest version before editing again.', 'La lista cambió en otro dispositivo. Vuelve a abrir tu enlace de edición para ver la última versión.' ) ); ?>"
            data-live-confirm="<?php echo esc_attr( msc_names_text(
                'Replace the live matches link for both of you? The old link will stop working immediately. You’ll stay connected and both private edit links will still work.',
                '¿Reemplazar el enlace de coincidencias en vivo para ambos? El anterior dejará de funcionar de inmediato. Seguirán conectados y ambos enlaces privados de edición seguirán funcionando.'
            ) ); ?>"
            data-live-updated="<?php echo esc_attr( msc_names_text( 'The live matches link has changed. You can now email the new link.', 'El enlace de coincidencias en vivo cambió. Ya puedes enviar el nuevo enlace por correo.' ) ); ?>"
            data-rotate-confirm="<?php echo esc_attr( msc_names_text(
                'Replace your private edit link? The old link will stop working immediately. Your saved names, rankings and partner connection will stay the same. Email yourself the new link after confirming.',
                '¿Reemplazar tu enlace privado de edición? El enlace anterior dejará de funcionar de inmediato. Conservarás tus nombres, el orden y la conexión con tu pareja. Envíate el nuevo enlace después de confirmar.'
            ) ); ?>"
            data-rotated="<?php echo esc_attr( msc_names_text( 'Email yourself the new edit link. The old link no longer works.', 'Envíate el nuevo enlace privado de edición. El anterior ya no funciona.' ) ); ?>"
            data-uncertain="<?php echo esc_attr( msc_names_text(
                'Keep this tab open. We’ll check your new edit link when the connection returns.',
                'Mantén esta pestaña abierta. Comprobaremos tu nuevo enlace cuando vuelva la conexión.'
            ) ); ?>"
            data-delete-confirm="<?php echo esc_attr( msc_names_text(
                'Permanently delete your list? This cannot be undone. Your edit link, any pending invitation and live matches will stop working. Your partner keeps their list. Copies you shared and names saved separately on this device will remain.',
                '¿Eliminar tu lista para siempre? No se puede deshacer. Tu enlace de edición, las invitaciones pendientes y las coincidencias en vivo dejarán de funcionar. Tu pareja conservará su lista. Los favoritos del dispositivo y las copias compartidas se mantendrán.'
            ) ); ?>"
            data-deleted="<?php echo esc_attr( msc_names_text( 'Your list was deleted. Names saved separately on this device are still here.', 'Se eliminó tu lista permanente. Estás viendo los favoritos del dispositivo.' ) ); ?>"
            data-inactive="<?php echo esc_attr( msc_names_text( 'This link no longer works. Check your email for a newer private link.', 'Este enlace ya no funciona. Busca un enlace privado más reciente en tu correo.' ) ); ?>"
            data-confirm="<?php echo esc_attr( msc_names_text(
                'Disconnect your partner? Both of you will keep your names, rankings and private edit links. The live matches link will stop working permanently. Copies already shared will stay available.',
                '¿Desconectar a tu pareja? Cada persona conservará sus nombres, su orden y su enlace privado de edición. El enlace de coincidencias en vivo dejará de funcionar para siempre. Las copias ya compartidas seguirán disponibles.'
            ) ); ?>"
            data-disconnected="<?php echo esc_attr( msc_names_text( 'Partner disconnected. Both lists are saved separately.', 'Pareja desconectada. Las dos listas se conservan por separado.' ) ); ?>"
            data-revoked="<?php echo esc_attr( msc_names_text( 'This live matches link is no longer active.', 'Este enlace de coincidencias en vivo ya no está activo.' ) ); ?>"
            data-sign-out="<?php echo esc_attr( msc_names_text( 'Sign out', 'Cerrar sesión' ) ); ?>"
            data-signed-out="<?php echo esc_attr( msc_names_text( 'Signed out of this browser. Use your emailed link to open your list again.', 'Cerraste sesión en este navegador. Usa el enlace de tu correo para abrir la lista de nuevo.' ) ); ?>"
            data-leave-invite="<?php echo esc_attr( msc_names_text( 'Leave invitation', 'Salir de la invitación' ) ); ?>"
            data-storage="<?php echo esc_attr( msc_names_text( 'This browser cannot remember access. Keep your emailed link.', 'Este navegador no puede recordar el acceso. Guarda el enlace de tu correo.' ) ); ?>"
            data-discard="<?php echo esc_attr( msc_names_text( 'Leave without saving your changes?', '¿Salir sin guardar los cambios?' ) ); ?>"
            data-cancel-confirm="<?php echo esc_attr( msc_names_text( 'Cancel this invitation? The link will stop working immediately.', '¿Cancelar esta invitación? El enlace dejará de funcionar de inmediato.' ) ); ?>"
            data-canceled="<?php echo esc_attr( msc_names_text( 'Invitation canceled. The link no longer works.', 'Invitación cancelada. El enlace ya no funciona.' ) ); ?>"
            data-accepted="<?php echo esc_attr( msc_names_text( 'Your partner already accepted the invitation. You’re connected.', 'Tu pareja ya aceptó la invitación. Ya están conectados.' ) ); ?>"
            data-replaced="<?php echo esc_attr( msc_names_text( 'A newer invitation is still active.', 'Hay una invitación más reciente que sigue activa.' ) ); ?>"
            data-expired="<?php echo esc_attr( msc_names_text( 'This invitation was canceled, expired or already used.', 'La invitación se canceló, caducó o ya se usó.' ) ); ?>"
            data-limit="<?php echo esc_attr( msc_names_text( 'Permanent lists support up to 100 names.', 'Las listas permanentes admiten hasta 100 nombres.' ) ); ?>"
            data-saved="<?php echo esc_attr( msc_names_text( 'List saved.', 'Lista guardada.' ) ); ?>"
            data-saving="<?php echo esc_attr( msc_names_text( 'Saving…', 'Guardando…' ) ); ?>"
            data-dirty="<?php echo esc_attr( msc_names_text( 'You have unsaved changes.', 'Tienes cambios sin guardar.' ) ); ?>">
            <p role="status"></p>
            <button type="button" hidden class="bn-button" data-action="save"><?php echo esc_html( msc_names_text( 'Try saving again', 'Volver a guardar' ) ); ?></button>
            <div data-only="list compare" class="bn-create-note" hidden>
                <p><?php echo esc_html( msc_names_text(
                    'These names are saved on this device. Save a new list to open them elsewhere. If you already have a list, open the private link in your email instead.',
                    'Estos nombres están en este dispositivo. Guarda una lista nueva para abrirlos en otro lugar. Si ya tienes una lista, abre el enlace privado de tu correo.'
                ) ); ?></p>
                <button type="button" hidden class="bn-button" data-action="create"><?php echo esc_html( msc_names_text( 'Save as a new list', 'Guardar como lista nueva' ) ); ?></button>
            </div>
            <button type="button" hidden class="bn-button" data-action="join"><?php echo esc_html( msc_names_text( 'Connect and save my list', 'Conectar y guardar mi lista' ) ); ?></button>
            <div class="bn-options" data-only="compare">
                <section class="bn-connect bn-option" hidden
                    data-replace="<?php echo esc_attr( msc_names_text( 'Replace invitation', 'Reemplazar invitación' ) ); ?>"
                    data-expires="<?php echo esc_attr( msc_names_text( 'Expires %s.', 'Vence el %s.' ) ); ?>">
                    <h3><?php msc_names_icon( 'partner' ); echo esc_html( msc_names_text( 'Compare with a partner', 'Comparar con tu pareja' ) ); ?></h3>
                    <p><?php echo esc_html( msc_names_text(
                        'Start with matches. You can see both lists if you both agree.',
                        'Verán las coincidencias. Si ambos aceptan, podrán ver las dos listas.'
                    ) ); ?></p>
                    <p class="bn-invite-help"><?php echo esc_html( msc_names_text(
                        'Email one invitation. It works once for seven days.',
                        'Envía una invitación por correo. Es de un solo uso y dura siete días.'
                    ) ); ?></p>
                    <p class="bn-pending" hidden aria-live="polite" data-ready="<?php echo esc_attr( msc_names_text( 'Invitation ready to email.', 'Invitación lista para enviar.' ) ); ?>"
                        data-pending="<?php echo esc_attr( msc_names_text( 'Invitation pending.', 'Invitación pendiente.' ) ); ?>"
                        data-sent="<?php echo esc_attr( msc_names_text( 'Invitation sent. Waiting for your partner to accept.', 'Invitación enviada. Esperando a que tu pareja acepte.' ) ); ?>"></p>
                    <button type="button" hidden class="bn-button" data-action="email_invite"
                        data-resend="<?php echo esc_attr( msc_names_text( 'Send invitation again', 'Reenviar invitación' ) ); ?>"><?php echo esc_html( msc_names_text( 'Email invitation', 'Enviar invitación por correo' ) ); ?></button>
                    <p class="bn-invite-change" hidden><?php echo esc_html( msc_names_text(
                        'Replacing or canceling disables the old link.',
                        'Al reemplazar o cancelar la invitación se desactiva el enlace anterior.'
                    ) ); ?></p>
                    <button type="button" class="bn-button" data-action="invite"><?php echo esc_html( msc_names_text( 'Create invitation', 'Crear invitación' ) ); ?></button>
                    <button type="button" hidden class="bn-button bn-secondary" data-action="cancel_invite"><?php echo esc_html( msc_names_text( 'Cancel invitation', 'Cancelar invitación' ) ); ?></button>
                </section>
                <section class="bn-paired" hidden>
                    <div class="bn-pair-main"
                        data-empty="<?php echo esc_attr( msc_names_text( 'No matches yet.', 'Aún no hay coincidencias.' ) ); ?>"
                        data-both="<?php echo esc_attr( msc_names_text( 'You both share full lists.', 'Ambos comparten sus listas completas.' ) ); ?>"
                        data-wait="<?php echo esc_attr( msc_names_text( 'Waiting for your partner to agree.', 'Falta la autorización de tu pareja.' ) ); ?>"
                        data-private="<?php echo esc_attr( msc_names_text( 'Only matches are visible.', 'Solo se ven las coincidencias.' ) ); ?>"
                        data-error="<?php echo esc_attr( msc_names_text( 'Couldn’t confirm sharing. Refresh to check.', 'No se pudo confirmar. Actualiza la página.' ) ); ?>">
                        <h2><?php echo esc_html( msc_names_text( 'Our names', 'Nuestros nombres' ) ); ?></h2>
                        <?php msc_names_view_switch(); ?>
                        <p class="bn-pair-status" aria-live="polite"></p>
                        <p class="bn-pair-empty" hidden></p>
                        <table hidden>
                            <thead><tr>
                                <th scope="col"><?php echo esc_html( msc_names_text( 'Name', 'Nombre' ) ); ?></th>
                                <th scope="col"><?php echo esc_html( msc_names_text( 'You', 'Tú' ) ); ?></th>
                                <th scope="col"><?php echo esc_html( msc_names_text( 'Partner', 'Pareja' ) ); ?></th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                        <ol hidden></ol>
                    </div>
                    <div class="bn-pair-side">
                        <section class="bn-option">
                            <h3><?php echo esc_html( msc_names_text( 'List sharing', 'Compartir lista' ) ); ?></h3>
                            <label class="bn-choice"><input type="checkbox" autocomplete="off" disabled aria-describedby="bn-consent-help">
                                <?php echo esc_html( msc_names_text( 'Share my full list with my partner', 'Compartir mi lista completa con mi pareja' ) ); ?>
                            </label>
                            <p id="bn-consent-help"><?php echo esc_html( msc_names_text(
                                'If you both agree, you’ll see each other’s names, rankings and future changes. Uncheck to stop.',
                                'Si ambos aceptan, verán todos los nombres, posiciones y cambios futuros. Desmarca para dejar de compartir.'
                            ) ); ?></p>
                        </section>
                        <section class="bn-option">
                            <h3><?php echo esc_html( msc_names_text( 'Matches link', 'Enlace de coincidencias' ) ); ?></h3>
                            <p id="bn-live-help"><?php echo esc_html( msc_names_text(
                                'Anyone with this link sees only your matches, including new ones.',
                                'El enlace solo muestra las coincidencias, incluidas las nuevas.'
                            ) ); ?></p>
                            <button type="button" class="bn-button" data-action="partner" aria-describedby="bn-live-help"><?php echo esc_html( msc_names_text( 'Email live matches', 'Enviar coincidencias' ) ); ?></button>
                            <a class="bn-link" target="_blank" rel="noopener noreferrer"><?php echo esc_html( msc_names_text( 'View matches link', 'Ver enlace' ) ); ?> ↗</a>
                        </section>
                    </div>
                </section>
            </div>
            <div data-only="list" class="bn-list-side">
                <label class="bn-initials"><?php echo esc_html( msc_names_text( 'Middle and family names', 'Segundo nombre y apellidos' ) ); ?>
                    <input type="text" maxlength="100" autocomplete="off" placeholder="García López">
                    <span><?php echo esc_html( msc_names_text( 'Preview initials. Never saved or shared.', 'Prueba las iniciales. No se guardan ni se comparten.' ) ); ?></span>
                </label>
                <section class="bn-share bn-option" hidden>
                    <h3><?php msc_names_icon( 'mail' ); echo esc_html( msc_names_text( 'Email a copy', 'Enviar una copia' ) ); ?></h3>
                    <p id="bn-copy-help"><?php echo esc_html( msc_names_text(
                        'Anyone with the link can view this copy. It can’t be updated or revoked.',
                        'Quien tenga el enlace verá la copia. No podrás cambiarla ni retirarla.'
                    ) ); ?></p>
                    <fieldset class="bn-share-mode">
                        <legend><?php echo esc_html( msc_names_text( 'What should they see?', '¿Qué quieres mostrar?' ) ); ?></legend>
                        <?php foreach ( array(
                            'ranked' => array(
                                msc_names_text( 'My whole list in my order', 'Toda mi lista en mi orden' ),
                                msc_names_text( 'Shows your ranking.', 'Muestra tus preferencias.' ),
                            ),
                            'alpha' => array(
                                msc_names_text( 'My whole list from A to Z', 'Toda mi lista de la A a la Z' ),
                                msc_names_text( 'Hides your ranking.', 'Oculta tus preferencias.' ),
                            ),
                            'combined' => array(
                                msc_names_text( 'Only names we both like', 'Solo los nombres en común' ),
                                msc_names_text( 'We use both rankings to put your top matches first. Other names stay private.', 'El orden combina las preferencias de los dos. Los demás nombres son privados.' ),
                            ),
                        ) as $value => [ $title, $help ] ) : ?>
                            <label>
                                <input type="radio" name="bn_share" value="<?php echo esc_attr( $value ); ?>" autocomplete="off"
                                    <?php checked( 'ranked', $value ); ?> <?php disabled( 'combined', $value ); ?>>
                                <span><strong><?php echo esc_html( $title ); ?></strong>
                                    <span><?php echo esc_html( $help ); ?></span>
                                    <?php if ( 'combined' === $value ) : ?>
                                        <span class="bn-share-help"><?php echo esc_html( msc_names_text(
                                            'Open a ranked list and save a name from it.',
                                            'Abre una lista ordenada por preferencia y guarda un nombre.'
                                        ) ); ?></span>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <button type="button" class="bn-button bn-email" aria-describedby="bn-copy-help"><?php echo esc_html( msc_names_text( 'Email this copy', 'Enviar esta copia' ) ); ?></button>
                </section>
            </div>
            <section data-only="list" class="bn-manage" hidden>
                <h3><?php msc_names_icon( 'privacy' ); echo esc_html( msc_names_text( 'Your list and privacy', 'Tu lista y tu privacidad' ) ); ?></h3>
                <button type="button" class="bn-download bn-text"><?php echo esc_html( msc_names_text( 'Download my names and rankings', 'Descargar mis nombres y posiciones' ) ); ?></button>
                <p><?php msc_names_privacy_link(); ?></p>
                <div class="bn-setting bn-exit">
                    <button type="button" class="bn-button bn-secondary" data-action="exit" aria-describedby="bn-exit-help"></button>
                    <p id="bn-exit-help" data-sign-out="<?php echo esc_attr( msc_names_text(
                        'Your list stays saved. Use your email link to return.',
                        'Tu lista se conserva. Vuelve con el enlace de tu correo.'
                    ) ); ?>" data-leave="<?php echo esc_attr( msc_names_text(
                        'Go back without connecting your list or sharing any names.',
                        'Vuelve sin conectar tu lista ni compartir nombres.'
                    ) ); ?>"></p>
                </div>
                <?php foreach ( array(
                    'edit' => array(
                        msc_names_text( 'Email me my private link', 'Enviarme mi enlace privado' ),
                        msc_names_text( 'Anyone with this link can edit your list. Keep it private.', 'Quien tenga este enlace podrá editar tu lista. No lo compartas.' ),
                    ),
                    'rotate' => array(
                        msc_names_text( 'Replace my private link', 'Cambiar mi enlace privado' ),
                        msc_names_text( 'Turn off the old link. Keep your list and partner.', 'Desactiva el enlace anterior. Conserva tu lista y tu pareja.' ),
                    ),
                    'rotate_live' => array(
                        msc_names_text( 'Replace matches link', 'Cambiar enlace de coincidencias' ),
                        msc_names_text( 'Stop the old link from showing your matches. You’ll stay connected and can send a new link.', 'El enlace anterior dejará de mostrar sus coincidencias. Seguirán conectados y podrán enviar el nuevo enlace.' ),
                    ),
                    'disconnect' => array(
                        msc_names_text( 'Disconnect partner', 'Desconectar a mi pareja' ),
                        msc_names_text( 'Stop comparing names. You both keep your lists. The link to your matches stops working.', 'Dejen de comparar nombres. Cada uno conserva su lista y el enlace de coincidencias deja de funcionar.' ),
                    ),
                    'delete' => array(
                        msc_names_text( 'Delete my list permanently', 'Eliminar mi lista para siempre' ),
                        msc_names_text( 'Erase your saved list and turn off its links. Your partner keeps their list. Copies you already sent will still work.', 'Borra tu lista y desactiva sus enlaces. Tu pareja conserva su lista. Las copias que enviaste seguirán disponibles.' ),
                    ),
                ) as $action => [ $title, $help ] ) : ?>
                    <div class="bn-setting<?php echo in_array( $action, array( 'rotate_live', 'disconnect' ), true ) ? ' bn-partner-setting' : ''; ?>">
                        <button type="button" class="bn-button bn-secondary" data-action="<?php echo esc_attr( $action ); ?>" aria-describedby="bn-help-<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $title ); ?></button>
                        <p id="bn-help-<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $help ); ?></p>
                    </div>
                <?php endforeach; ?>
            </section>
        </div>
    </div>
    <?php msc_names_mail_dialog();
}

function msc_names_url( array $filters ): string {
    return get_post_type_archive_link( BabyNames::TYPE ) . '?' . http_build_query( array_filter( $filters, static fn( $v ) => '' !== $v ), '', '&', PHP_QUERY_RFC3986 );
}

/** Resolve reference codes from the packaged research, never from query parameters. */
function msc_names_reference( string $ref, array $sources ): array {
    $fixed = array(
        'wordnet' => array( 'Princeton WordNet', 'https://wordnet.princeton.edu/' ),
        'cmu'     => array( 'CMUdict', 'https://github.com/cmusphinx/cmudict' ),
        'mx'      => array( 'IPA Dictionary · México', 'https://github.com/open-dict-data/ipa-dict/blob/master/data/es_MX.txt' ),
        'nick'    => array( 'Carlton Northern · Nicknames', 'https://github.com/carltonnorthern/nicknames' ),
        'wikien'  => array( 'Wiktionary · English given names', 'https://en.wiktionary.org/wiki/Appendix:English_given_names' ),
        'wikies'  => array( 'Wikipedia · Hipocorísticos en español', 'https://es.wikipedia.org/wiki/Anexo:Hipocor%C3%ADsticos_en_espa%C3%B1ol' ),
        'sofia'   => array( 'Wiktionary · Sofía', 'https://en.wiktionary.org/wiki/Sof%C3%ADa#Spanish' ),
        'jose'    => array( 'Wiktionary · José', 'https://en.wiktionary.org/wiki/Jos%C3%A9#Spanish' ),
    );
    if ( isset( $fixed[ $ref ] ) ) { return $fixed[ $ref ]; }
    [ $type, $key, $title ] = array_pad( explode( ':', $ref, 3 ), 3, '' );
    if ( 'b' === $type ) { return array( 'Behind the Name · ' . $title, 'https://www.behindthename.com/name/' . rawurlencode( $key ) ); }
    if ( 'q' === $type ) { return array( 'Behind the Name · ' . $key, 'https://www.behindthename.com/names/search.php?terms=' . rawurlencode( $key ) ); }
    if ( 'a' === $type && isset( $sources[ $key ] ) ) { return array( $sources[ $key ]['title'], $sources[ $key ]['url'] ); }
    return array();
}

/** Only cite a field if the public spelling and its current value still match the source. */
function msc_names_details( int $id, array $labels, array $sources ): void {
    $values = array();
    foreach ( BabyNames::DETAILS as $field ) {
        $value = (string) get_post_meta( $id, 'msc_' . $field, true );
        if ( '' !== $value ) { $values[ $field ] = $value; }
    }
    if ( ! $values ) { return; }
    $title = get_post_field( 'post_title', $id, 'raw' );
    $entry = get_post_meta( $id, 'msc_name_key', true ) === mb_strtolower( $title ) ? ( BabyNames::research()[ $title ] ?? array() ) : array();
    $es = msc_names_spanish();
    $references = array();
    ?>
    <dl class="bn-facts">
        <?php foreach ( $values as $field => $value ) :
            if ( ( $entry[ $field ] ?? null ) === $value ) {
                foreach ( $entry['refs'][ $field ] as $ref ) {
                    $link = msc_names_reference( $ref, $sources );
                    if ( $link ) { $references[ $field ][] = $link; }
                }
            }
            ?>
            <div>
                <dt><?php echo esc_html( $labels[ $field ] ); ?></dt>
                <dd>
                    <?php if ( 'origin' === $field ) : ?>
                        <?php foreach ( msc_names_origin_parts( $value ) as $index => $origin ) :
                            if ( $index ) { echo ' · '; }
                            ?><a href="<?php echo esc_url( msc_names_url( array( 'bn_origin' => $origin ) ) . '#bn-results' ); ?>"><?php echo esc_html( $es['origins'][ $origin ] ?? $origin ); ?></a><?php
                        endforeach; ?>
                    <?php elseif ( 'meaning' === $field ) : ?>
                        <?php $meaning = $es['meanings'][ $value ] ?? $value; ?>
                        <?php if ( mb_strlen( $meaning ) <= 80 ) : ?>
                            <a href="<?php echo esc_url( msc_names_url( array( 'bn_meaning' => $meaning ) ) . '#bn-results' ); ?>"><?php echo esc_html( $meaning ); ?></a>
                        <?php else : echo esc_html( $meaning ); endif; ?>
                    <?php else : echo esc_html( $value ); endif; ?>
                </dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php if ( isset( $references['pronunciation'] ) && str_contains( $values['pronunciation'], '/' ) ) : ?>
        <p class="bn-pronunciation-note"><?php echo esc_html( msc_names_text(
            'The phonetic spelling (IPA) gives an approximate US English (US) or Spanish (ES) reading. Pronunciation can vary by region and family.',
            'La transcripción fonética (AFI) aproxima la pronunciación en inglés estadounidense (US) o español (ES). Puede variar según la región y la familia.'
        ) ); ?></p>
    <?php elseif ( isset( $references['pronunciation'] ) ) : ?>
        <p class="bn-pronunciation-note"><?php echo esc_html( msc_names_text(
            'This guide uses English sounds from the source article. Families may pronounce the name differently.',
            'Esta guía usa los sonidos del inglés del artículo original. La pronunciación puede variar según la familia.'
        ) ); ?></p>
    <?php endif; ?>
    <?php if ( $references ) : ?>
        <details class="bn-references">
            <summary><?php echo esc_html( msc_names_text( 'Sources for this name', 'Fuentes de este nombre' ) ); ?></summary>
            <p><?php echo esc_html( msc_names_text(
                'Origins can include the language of a root and the language of a later spelling. A name may have other meanings in other languages.',
                'Los orígenes pueden incluir tanto la lengua de la raíz como la de una variante posterior. Un nombre puede tener otros significados en otras lenguas.'
            ) ); ?></p>
            <ul>
                <?php foreach ( $references as $field => $links ) : ?>
                    <li><strong><?php echo esc_html( $labels[ $field ] ); ?></strong> ·
                        <?php foreach ( $links as $index => [ $label, $url ] ) :
                            if ( $index ) { echo ', '; }
                            ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a><?php
                        endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif;
}
