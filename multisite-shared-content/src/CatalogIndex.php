<?php
namespace MSC;

/** Small public archive lookup rows, stored alongside the release and REST indexes. */
final class CatalogIndex {
    private const VERSION = 2;

    public static function upgrade(): void {
        if ( (int) get_option( 'msc_catalog_index_version' ) >= self::VERSION ) { return; }
        foreach ( (array) get_option( 'msc_types', array() ) as $type ) {
            if ( isset( Schema::all()[ $type ] ) ) { Queue::seed( get_current_blog_id(), $type ); }
        }
        update_option( 'msc_catalog_index_version', self::VERSION, false );
    }

    private static function scope( int $site ): string {
        return self::VERSION . ':' . GamePolicy::mode( $site ) . ':' . get_blog_option( $site, 'msc_site_identity', '' );
    }

    private static function key( string $kind, string $value ): string {
        return 'catalog:' . $kind . ':' . substr( hash( 'sha256', $value ), 0, 40 );
    }

    public static function index( array $record, int $site ): void {
        $type = $record['type'];
        $spec = CatalogArchive::spec( $type );
        $data = $record['data'];
        $parent = in_array( $spec['facet'], array( 'parent_show', 'parent_comic' ), true ) ? (string) ( $data[ $spec['facet'] ] ?? '' ) : '';
        $show = 'msc_episode' === $type || NetworkSites::show_in_catalog( $record );
        $title = (string) ( $data['title'] ?? '' );

        $fields = array(
            'catalog:scope' => self::scope( $site ),
            'catalog:visible' => $show && GamePolicy::accepts( $record, $site ) ? '1' : '0',
            'catalog:sort' => preg_replace_callback( '/[0-9]+/', static fn( $part ) => str_pad( $part[0], 12, '0', STR_PAD_LEFT ), $title ),
            'catalog:date' => CatalogArchive::release_date( $type, $data, $spec['date'] ),
            'catalog:parent' => $parent,
        );
        $platforms = 'msc_game' === $type ? array_merge(
            (array) ( $data['platforms'] ?? array() ), EntityCatalog::linked_names( $data, 'msc_console' )
        ) : array();
        foreach ( array( 'f' => (array) ( $data[ $spec['facet'] ] ?? array() ), 'p' => $platforms ) as $kind => $values ) {
            foreach ( $values as $value ) {
                if ( is_string( $value ) && '' !== $value ) { $fields[ self::key( $kind, $value ) ] = $value; }
            }
        }

        global $wpdb;
        $rows = array();
        foreach ( $fields as $field => $value ) {
            $rows[] = $wpdb->prepare( '(%d,%d,%s,%s)', $record['id'], $site, $field, mb_substr( $value, 0, 191 ) );
        }
        Database::check( $wpdb->query( 'INSERT INTO ' . Database::table( 'lookup' ) .
            ' (record_id,site_id,field,text_value) VALUES ' . implode( ',', $rows ) ) );
    }

    private static function related_parent( string $uuid, string $type ): ?array {
        $record = CatalogArchive::related( $uuid );
        if ( ! $record || $record['type'] !== $type || get_post_field( 'post_password', $record['mapping']['post_id'], 'raw' ) ) { return null; }
        return $record;
    }

    /** Return null while the affected site is being backfilled or changing its catalog policy. */
    public static function page( array $types, array $spec, array $filters, ?\WP_Term $term, int $page ): ?array {
        global $wpdb;
        $site = get_current_blog_id();
        $lookup = Database::table( 'lookup' );
        $records = Database::table( 'records' );
        $maps = Database::table( 'maps' );
        $type_slots = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $base = $wpdb->prepare(
            " FROM $records r JOIN $maps m ON m.record_id=r.id AND m.site_id=%d
            JOIN $wpdb->posts p ON p.ID=m.post_id
            WHERE r.type IN ($type_slots) AND r.state='active' AND m.status='publish'
            AND m.suppressed=0 AND p.post_status='publish' AND p.post_password=''",
            $site, ...$types
        );
        if ( $term ) {
            $base .= $wpdb->prepare(
                " AND EXISTS (SELECT 1 FROM $wpdb->term_relationships tr WHERE tr.object_id=p.ID AND tr.term_taxonomy_id=%d)",
                $term->term_taxonomy_id
            );
        }

        $scope = self::scope( $site );
        $missing = $wpdb->prepare(
            " AND (m.version<>r.version OR NOT EXISTS (SELECT 1 FROM $lookup s
            WHERE s.site_id=m.site_id AND s.record_id=r.id AND s.field='catalog:scope' AND s.text_value=%s)) LIMIT 1",
            $scope
        );
        if ( $wpdb->get_var( 'SELECT 1' . $base . $missing ) || $wpdb->last_error ) { return null; }

        $joins = " JOIN $lookup visibility ON visibility.site_id=m.site_id AND visibility.record_id=r.id AND visibility.field='catalog:visible' AND visibility.text_value='1'
            JOIN $lookup sortkey ON sortkey.site_id=m.site_id AND sortkey.record_id=r.id AND sortkey.field='catalog:sort'
            JOIN $lookup dates ON dates.site_id=m.site_id AND dates.record_id=r.id AND dates.field='catalog:date'";
        $base = str_replace( 'WHERE r.type', $joins . ' WHERE r.type', $base );
        if ( 'f' === get_option( 'msc_site_identity' ) && in_array( 'msc_episode', $types, true ) ) {
            $base .= " AND (r.type<>'msc_episode' OR EXISTS (
                SELECT 1 FROM $lookup parent JOIN $records pr ON pr.uuid=parent.text_value AND pr.type='msc_show' AND pr.state='active'
                JOIN $maps pm ON pm.record_id=pr.id AND pm.site_id=m.site_id AND pm.status='publish' AND pm.suppressed=0
                JOIN $wpdb->posts pp ON pp.ID=pm.post_id AND pp.post_status='publish' AND pp.post_password=''
                JOIN $lookup pv ON pv.site_id=pm.site_id AND pv.record_id=pr.id AND pv.field='catalog:visible' AND pv.text_value='1'
                WHERE parent.site_id=m.site_id AND parent.record_id=r.id AND parent.field='catalog:parent'
            ))";
        }
        $total = (int) $wpdb->get_var( 'SELECT COUNT(*)' . $base );
        $facets = array();
        $parent_type = array( 'parent_show' => 'msc_show', 'parent_comic' => 'msc_comic' )[ $spec['facet'] ] ?? '';
        if ( 'type' === $spec['facet'] ) {
            foreach ( $wpdb->get_col( 'SELECT DISTINCT r.type' . $base ) as $type ) { $facets[ $type ] = Schema::get( $type )['label']; }
        } elseif ( $spec['facet'] ) {
            foreach ( self::options( $base, 'f' ) as $value ) {
                if ( $parent_type ) {
                    $parent = self::related_parent( $value, $parent_type );
                    if ( $parent ) { $facets[ $value ] = $parent['data']['title']; }
                } else { $facets[ $value ] = $value; }
            }
        }
        $years = $wpdb->get_col( "SELECT DISTINCT LEFT(dates.text_value, 4)" . $base . " AND dates.text_value<>'' ORDER BY 1 DESC" );
        $platforms = in_array( 'msc_game', $types, true ) ? self::options( $base, 'p' ) : array();
        natcasesort( $facets );
        natcasesort( $platforms );

        $filtered = $base;
        if ( '' !== $filters['catalog_q'] ) {
            $filtered .= $wpdb->prepare( ' AND p.post_title LIKE %s', '%' . $wpdb->esc_like( $filters['catalog_q'] ) . '%' );
        }
        if ( '' !== $filters['catalog_year'] ) {
            $filtered .= $wpdb->prepare( ' AND LEFT(dates.text_value,4)=%s', $filters['catalog_year'] );
        }
        $facet = $filters['catalog_facet'];
        if ( '' !== $facet ) {
            if ( 'type' === $spec['facet'] ) {
                $filtered .= $wpdb->prepare( ' AND r.type=%s', $facet );
            } elseif ( ! $spec['facet'] || ( $parent_type && ! isset( $facets[ $facet ] ) ) ) {
                $filtered .= ' AND 1=0';
            } else {
                $filtered .= self::term_filter( 'f', $facet );
            }
        }
        if ( '' !== $filters['catalog_platform'] ) { $filtered .= self::term_filter( 'p', $filters['catalog_platform'] ); }

        $matched = $base === $filtered ? $total : (int) $wpdb->get_var( 'SELECT COUNT(*)' . $filtered );
        $order = array(
            'updated' => 'p.post_modified_gmt DESC,sortkey.text_value ASC',
            'title_asc' => 'sortkey.text_value ASC', 'title_desc' => 'sortkey.text_value DESC',
            'date_new' => "dates.text_value='' ASC,dates.text_value DESC,sortkey.text_value ASC",
            'date_old' => "dates.text_value='' ASC,dates.text_value ASC,sortkey.text_value ASC",
        )[ $filters['catalog_sort'] ];
        $selected = $matched > ( $page - 1 ) * CatalogArchive::PAGE_SIZE
            ? $wpdb->get_col( 'SELECT r.id' . $filtered . ' ORDER BY ' . $order . ',r.id ASC' .
                $wpdb->prepare( ' LIMIT %d OFFSET %d', CatalogArchive::PAGE_SIZE, ( $page - 1 ) * CatalogArchive::PAGE_SIZE ) )
            : array();
        $next_id = $wpdb->get_var( $wpdb->prepare(
            'SELECT r.id' . $base . ' AND dates.text_value>=%s ORDER BY dates.text_value ASC,sortkey.text_value ASC,r.id ASC LIMIT 1',
            wp_date( 'Y-m-d' )
        ) );
        $next = $next_id ? CatalogArchive::card_record( (int) $next_id ) : null;
        $records = array();
        foreach ( $selected as $id ) {
            $record = CatalogArchive::card_record( (int) $id );
            if ( $record ) { $records[] = $record; }
        }
        return array(
            'records' => $records, 'total' => $total, 'matched' => $matched, 'next' => $next,
            'facets' => $facets, 'years' => array_combine( $years, $years ),
            'platforms' => array_combine( $platforms, $platforms ),
        );
    }

    private static function term_filter( string $kind, string $value ): string {
        global $wpdb;
        return $wpdb->prepare(
            ' AND EXISTS (SELECT 1 FROM ' . Database::table( 'lookup' ) .
            ' t WHERE t.site_id=m.site_id AND t.record_id=r.id AND t.field=%s)',
            self::key( $kind, $value )
        );
    }

    private static function options( string $base, string $kind ): array {
        global $wpdb;
        $lookup = Database::table( 'lookup' );
        $join = $wpdb->prepare(
            " JOIN $lookup opts ON opts.site_id=m.site_id AND opts.record_id=r.id AND opts.field LIKE %s ",
            $wpdb->esc_like( 'catalog:' . $kind . ':' ) . '%'
        );
        return $wpdb->get_col( 'SELECT DISTINCT opts.text_value' . str_replace( 'WHERE r.type', $join . 'WHERE r.type', $base ) );
    }
}
