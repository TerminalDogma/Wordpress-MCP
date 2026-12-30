<?php
use MSC\BabyNames;

require_once __DIR__ . '/baby-name-links.php';

function msc_names_text( string $en, string $es ): string {
    return 'mamaslatinas' === msc_network_homepage_identity() ? $es : $en;
}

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

/** Resolve only this publication's public profiles. No lists or user records are saved. */
add_action( 'rest_api_init', static function () {
    if ( ! post_type_exists( BabyNames::TYPE ) || ! in_array( msc_network_homepage_identity(), BabyNames::SITES, true ) ) { return; }
    register_rest_route( 'msc/v1', '/baby-names/resolve', array(
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => static function ( WP_REST_Request $request ) {
            $slugs = $request->get_json_params()['slugs'] ?? null;
            if ( ! is_array( $slugs ) || ! array_is_list( $slugs ) || ! $slugs || count( $slugs ) > 100
                || array_filter( $slugs, static fn( $s ) => ! is_string( $s ) || ! preg_match( '/^[a-z0-9_%~-]{1,200}$/iD', $s ) ) ) {
                return new WP_Error( 'invalid_names', 'Invalid name list.', array( 'status' => 400 ) );
            }
            $posts = get_posts( array(
                'post_type' => BabyNames::TYPE, 'post_status' => 'publish', 'has_password' => false,
                'post_name__in' => $slugs, 'orderby' => 'post_name__in', 'numberposts' => count( $slugs ),
                'cache_results' => false, 'update_post_term_cache' => false, 'update_post_meta_cache' => false,
            ) );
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
    <section hidden class="bn-shared" aria-labelledby="bn-shared-heading"
        data-title="<?php echo esc_attr( msc_names_text( 'Names shared with you', 'Nombres que compartieron contigo' ) ); ?>"
        data-alpha="<?php echo esc_attr( msc_names_text( 'Shared names from A to Z', 'Nombres compartidos de la A a la Z' ) ); ?>"
        data-combined="<?php echo esc_attr( msc_names_text( 'Your combined ranking', 'Clasificación conjunta' ) ); ?>"
        data-resolve="<?php echo esc_url( rest_url( 'msc/v1/baby-names/resolve' ) ); ?>"
        data-missing="<?php echo esc_attr( msc_names_text( 'Some names are no longer available.', 'Algunos nombres ya no están disponibles.' ) ); ?>"
        data-error="<?php echo esc_attr( msc_names_text( 'This list could not be opened. Check the link or try again.', 'No se pudo abrir la lista. Comprueba el enlace o vuelve a intentarlo.' ) ); ?>">
        <h2 id="bn-shared-heading" tabindex="-1"><?php echo esc_html( msc_names_text( 'Names shared with you', 'Nombres que compartieron contigo' ) ); ?></h2>
        <p role="status"></p>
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
            <span aria-live="polite"></span>
        </div>
        <div class="bn-grid"></div>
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

function msc_names_heart( string $name, string $link ): void {
    ?>
    <button type="button" hidden class="bn-heart" aria-pressed="false" data-name="<?php echo esc_attr( $name ); ?>"
        data-link="<?php echo esc_url( $link ); ?>"
        aria-label="<?php echo esc_attr( msc_names_text( 'Save ', 'Guardar ' ) . $name ); ?>">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21 3.8 13C-3 6 6-2 12 5.3 18-2 27 6 20.2 13Z"/></svg>
    </button>
    <?php
}

function msc_names_shortlist(): void {
    ?>
    <details hidden class="bn-saved" data-directory="<?php echo esc_url( get_post_type_archive_link( BabyNames::TYPE ) ); ?>" data-remove="<?php echo esc_attr( msc_names_text( 'Remove', 'Quitar' ) ); ?>">
        <summary><?php echo esc_html( msc_names_text( 'Saved names', 'Mis favoritos' ) ); ?> (<span>0</span>)</summary>
        <p><?php echo esc_html( msc_names_text( 'Use the heart to save names in this browser. Add a middle or family name to compare the initials.', 'Usa el corazón para guardar tus favoritos en este navegador. Añade un segundo nombre o los apellidos para comparar las iniciales.' ) ); ?></p>
        <label><?php echo esc_html( msc_names_text( 'Middle and family names', 'Segundo nombre y apellidos' ) ); ?>
            <input type="text" maxlength="100" autocomplete="off" placeholder="García López">
        </label>
        <p hidden id="bn-rank-help" class="bn-rank-help" data-rank="<?php echo esc_attr( msc_names_text( 'Rank', 'Posición' ) ); ?>"><?php echo esc_html( msc_names_text(
            'Drag the numbers to rank your favorites. You can also tap a number and then its new position, or use the arrow keys.',
            'Arrastra los números para ordenar tus favoritos. También puedes tocar un número y luego su nueva posición o usar las flechas del teclado.'
        ) ); ?></p>
        <ul aria-live="polite"></ul>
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
                'Permanently delete your list? This cannot be undone. Your edit link, any pending invitation and live matches will stop working. Your partner keeps their list. Device favorites and shared snapshots will remain.',
                '¿Eliminar tu lista para siempre? No se puede deshacer. Tu enlace de edición, las invitaciones pendientes y las coincidencias en vivo dejarán de funcionar. Tu pareja conservará su lista. Los favoritos del dispositivo y las copias compartidas se mantendrán.'
            ) ); ?>"
            data-deleted="<?php echo esc_attr( msc_names_text( 'Your permanent list was deleted. You’re viewing device favorites.', 'Se eliminó tu lista permanente. Estás viendo los favoritos del dispositivo.' ) ); ?>"
            data-inactive="<?php echo esc_attr( msc_names_text( 'This edit link is no longer active. You’re viewing device favorites.', 'Este enlace de edición ya no está activo. Estás viendo los favoritos del dispositivo.' ) ); ?>"
            data-confirm="<?php echo esc_attr( msc_names_text(
                'Disconnect your partner? Both of you will keep your names, rankings and private edit links. The live matches link will stop working permanently. Copies already shared will stay available.',
                '¿Desconectar a tu pareja? Cada persona conservará sus nombres, su orden y su enlace privado de edición. El enlace de coincidencias en vivo dejará de funcionar para siempre. Las copias ya compartidas seguirán disponibles.'
            ) ); ?>"
            data-disconnected="<?php echo esc_attr( msc_names_text( 'Partner disconnected. Both lists are saved separately.', 'Pareja desconectada. Las dos listas se conservan por separado.' ) ); ?>"
            data-revoked="<?php echo esc_attr( msc_names_text( 'This live matches link is no longer active.', 'Este enlace de coincidencias en vivo ya no está activo.' ) ); ?>"
            data-discard="<?php echo esc_attr( msc_names_text( 'Leave without saving your changes?', '¿Salir sin guardar los cambios?' ) ); ?>"
            data-invitation="<?php echo esc_attr( msc_names_text( 'Compare baby names with me', 'Compara nombres de bebés conmigo' ) ); ?>"
            data-live="<?php echo esc_attr( msc_names_text( 'Live matches link', 'Enlace de coincidencias en vivo' ) ); ?>"
            data-private="<?php echo esc_attr( msc_names_text( 'Private edit link for you only', 'Enlace privado de edición solo para ti' ) ); ?>"
            data-cancel-confirm="<?php echo esc_attr( msc_names_text( 'Cancel this invitation? The link will stop working immediately.', '¿Cancelar esta invitación? El enlace dejará de funcionar de inmediato.' ) ); ?>"
            data-canceled="<?php echo esc_attr( msc_names_text( 'Invitation canceled. The link no longer works.', 'Invitación cancelada. El enlace ya no funciona.' ) ); ?>"
            data-accepted="<?php echo esc_attr( msc_names_text( 'Your partner already accepted the invitation. You’re connected.', 'Tu pareja ya aceptó la invitación. Ya están conectados.' ) ); ?>"
            data-replaced="<?php echo esc_attr( msc_names_text( 'A newer invitation is still active.', 'Hay una invitación más reciente que sigue activa.' ) ); ?>"
            data-expired="<?php echo esc_attr( msc_names_text( 'This invitation was canceled, expired or already used.', 'La invitación se canceló, caducó o ya se usó.' ) ); ?>"
            data-limit="<?php echo esc_attr( msc_names_text( 'Permanent lists support up to 100 names.', 'Las listas permanentes admiten hasta 100 nombres.' ) ); ?>"
            data-saved="<?php echo esc_attr( msc_names_text( 'Saved. Email your edit link to yourself.', 'Guardado. Envíate tu enlace de edición por correo.' ) ); ?>"
            data-dirty="<?php echo esc_attr( msc_names_text( 'You have unsaved changes.', 'Tienes cambios sin guardar.' ) ); ?>"
            data-snapshot="<?php echo esc_attr( msc_names_text( 'Saved baby names', 'Nombres favoritos para bebés' ) ); ?>"
            data-mutual="<?php echo esc_attr( msc_names_text( 'Our favorite baby names', 'Nuestros nombres favoritos' ) ); ?>"
            data-draft="<?php echo esc_attr( msc_names_text( 'Choose a recipient and send the draft in your email app.', 'Elige un destinatario y envía el borrador en tu aplicación de correo.' ) ); ?>"
            data-self="<?php echo esc_attr( msc_names_text( 'Send this draft only to yourself. Anyone with this link can edit your list.', 'Envíate este borrador solo a ti. Quien tenga el enlace podrá editar tu lista.' ) ); ?>"
            data-invite-body="<?php echo esc_attr( msc_names_text( 'Compare baby names with me. This invitation works once within seven days. Only matches are shared.', 'Compara nombres de bebés conmigo. Esta invitación funciona una vez durante siete días. Solo se comparten las coincidencias.' ) ); ?>"
            data-edit-body="<?php echo esc_attr( msc_names_text( 'Keep this email private. Use the link below to open and edit your saved names.', 'Guarda este correo en privado. Usa el enlace para abrir y editar tus favoritos.' ) ); ?>">
            <p class="bn-warning"><strong><?php echo esc_html( msc_names_text(
                'Email yourself your private edit link. You’ll need it to open and update your list again. Anyone with it can edit your list. We can’t recover a lost link.',
                'Envíate tu enlace privado de edición por correo. Lo necesitarás para volver a abrir y actualizar tu lista. Quien tenga el enlace podrá editarla. No podemos recuperar un enlace perdido.'
            ) ); ?></strong></p>
            <p class="bn-join-note" hidden><?php echo esc_html( msc_names_text(
                'Save and rank your names, then connect your list. Your partner will see only the names you both choose, including future matches.',
                'Guarda y ordena tus favoritos y conecta tu lista. Tu pareja solo verá las coincidencias actuales y futuras.'
            ) ); ?></p>
            <p class="bn-create-note"><?php echo esc_html( msc_names_text(
                'Save your ranked names on this site without an account. Middle and family names stay on this device.',
                'Guarda tus favoritos en este sitio sin crear una cuenta. Los segundos nombres y apellidos se quedan en este dispositivo.'
            ) ); ?></p>
            <?php foreach ( array(
                'create' => msc_names_text( 'Save permanently', 'Guardar permanentemente' ),
                'join' => msc_names_text( 'Connect and save my list', 'Conectar y guardar mi lista' ),
                'save' => msc_names_text( 'Save changes', 'Guardar cambios' ),
                'edit' => msc_names_text( 'Email my edit link to myself', 'Enviarme mi enlace de edición' ),
                'rotate' => msc_names_text( 'Replace my private edit link', 'Reemplazar mi enlace privado de edición' ),
                'exit' => msc_names_text( 'Return to device favorites', 'Volver a los favoritos del dispositivo' ),
            ) as $action => $label ) : ?>
                <button type="button" hidden class="bn-button" data-action="<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $label ); ?></button>
            <?php endforeach; ?>
            <div class="bn-connect" hidden>
                <p><?php echo esc_html( msc_names_text(
                    'Invite one partner to compare privately. Only mutual favorites will be visible. Each new invitation replaces the last and works once within seven days.',
                    'Invita a tu pareja a comparar en privado. Solo se verán las coincidencias. Cada invitación sustituye a la anterior y funciona una vez durante siete días.'
                ) ); ?></p>
                <button type="button" class="bn-button" data-action="invite"><?php echo esc_html( msc_names_text( 'Create partner invitation', 'Crear invitación para mi pareja' ) ); ?></button>
                <button type="button" hidden class="bn-button" data-action="email_invite"><?php echo esc_html( msc_names_text( 'Email invitation', 'Enviar invitación por correo' ) ); ?></button>
                <button type="button" hidden class="bn-button" data-action="cancel_invite"><?php echo esc_html( msc_names_text( 'Cancel pending invitation', 'Cancelar invitación pendiente' ) ); ?></button>
            </div>
            <div class="bn-paired" hidden>
                <a class="bn-link" target="_blank" rel="noopener noreferrer"><?php echo esc_html( msc_names_text( 'View live matches', 'Ver coincidencias en vivo' ) ); ?></a>
                <button type="button" class="bn-button" data-action="partner"><?php echo esc_html( msc_names_text( 'Email live matches', 'Enviar coincidencias en vivo por correo' ) ); ?></button>
                <button type="button" class="bn-button" data-action="rotate_live"><?php echo esc_html( msc_names_text( 'Replace live matches link', 'Reemplazar enlace de coincidencias en vivo' ) ); ?></button>
                <button type="button" class="bn-button" data-action="disconnect"><?php echo esc_html( msc_names_text( 'Disconnect partner', 'Desconectar a mi pareja' ) ); ?></button>
            </div>
            <button type="button" hidden class="bn-button" data-action="delete"><?php echo esc_html( msc_names_text( 'Delete my list permanently', 'Eliminar mi lista para siempre' ) ); ?></button>
            <p role="status"></p>
        </div>
        <div class="bn-share" hidden>
            <label><?php echo esc_html( msc_names_text( 'Share a separate snapshot', 'Compartir una copia independiente' ) ); ?>
                <select class="bn-share-mode" autocomplete="off">
                    <option value="ranked"><?php echo esc_html( msc_names_text( 'Full list · My ranking', 'Lista completa · Mi orden' ) ); ?></option>
                    <option value="alpha"><?php echo esc_html( msc_names_text( 'Full list · A to Z', 'Lista completa · A a Z' ) ); ?></option>
                    <option value="combined" disabled><?php echo esc_html( msc_names_text( 'Matches only · Combined ranking', 'Solo coincidencias · Orden conjunto' ) ); ?></option>
                </select>
            </label>
            <p class="bn-share-help"><?php echo esc_html( msc_names_text(
                'To compare privately, save your list permanently and invite your partner.',
                'Para comparar en privado, guarda tu lista permanentemente e invita a tu pareja.'
            ) ); ?></p>
            <p><?php echo esc_html( msc_names_text(
                'Anyone with the link can see the names you share. Middle and family names stay private. Send a new link after making changes.',
                'Quien tenga el enlace podrá ver los nombres que compartas. No se incluyen los segundos nombres ni los apellidos. Envía un enlace nuevo si haces cambios.'
            ) ); ?></p>
            <button type="button" class="bn-button bn-email"><?php echo esc_html( msc_names_text( 'Email this list', 'Enviar lista por correo' ) ); ?></button>
            <span role="status"></span>
        </div>
    </details>
    <?php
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
