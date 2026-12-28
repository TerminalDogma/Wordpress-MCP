<?php
use MSC\BabyNames;

function msc_names_text( string $en, string $es ): string {
    return 'mamaslatinas' === msc_network_homepage_identity() ? $es : $en;
}

function msc_names_sources(): array {
    return get_network_option( get_current_network_id(), BabyNames::SOURCES, array() );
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

/** Read only the public site's projections, so drafts, private entries and other sites' overrides never leak. */
function msc_names_find( array $filters, int $page, int $size = 18 ): array {
    global $wpdb;
    $sql = "SELECT p.ID, p.post_title, c.meta_value AS collections, l.meta_value AS lists
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} c ON c.post_id=p.ID AND c.meta_key='msc_name_collections'
        LEFT JOIN {$wpdb->postmeta} l ON l.post_id=p.ID AND l.meta_key='msc_name_lists'
        WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password=''";
    $args = array( BabyNames::TYPE );
    if ( ! empty( $filters['bn_list'] ) ) {
        $sql .= ' AND l.meta_value LIKE %s';
        $args[] = '%"' . $wpdb->esc_like( $filters['bn_list'] ) . '"%';
    }
    foreach ( $filters['bn_in'] ?? array() as $collection ) {
        $sql .= ' AND c.meta_value LIKE %s';
        $args[] = '%"' . $wpdb->esc_like( $collection ) . '"%';
    }
    $sql .= ' ORDER BY p.post_title, p.ID';
    $matches = array();
    $needle = mb_strtolower( remove_accents( $filters['bn_q'] ?? '' ) );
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
        $row->count = count( array_filter( (array) maybe_unserialize( $row->lists ) ) );
        $matches[] = $row;
    }
    if ( 'lists' === ( $filters['bn_sort'] ?? '' ) ) {
        usort( $matches, static fn( $a, $b ) => $b->count <=> $a->count );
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

function msc_names_save( int $id ): void {
    $name = get_post_field( 'post_title', $id, 'raw' );
    ?>
    <button type="button" hidden class="bn-heart" aria-pressed="false" data-name="<?php echo esc_attr( $name ); ?>"
        data-link="<?php echo esc_url( get_permalink( $id ) ); ?>"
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
        <ul aria-live="polite"></ul>
    </details>
    <?php
}

function msc_names_url( array $filters ): string {
    return get_post_type_archive_link( BabyNames::TYPE ) . '?' . http_build_query( array_filter( $filters, static fn( $v ) => '' !== $v ), '', '&', PHP_QUERY_RFC3986 );
}
