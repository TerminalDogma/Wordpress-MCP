<?php
namespace MSC;

/** Date-only events indexed from the effective fields of published local records. */
final class ReleaseCalendar {
    public const FIELDS = array(
        'msc_movie' => array( 'release_date' => 'Theatrical', 'digital_release_date' => 'Digital', 'streaming_release_date' => 'Streaming', 'physical_release_date' => 'Disc' ),
        'msc_show' => array( 'premiere_date' => 'TV premiere', 'finale_date' => 'TV finale', 'digital_release_date' => 'Digital', 'streaming_release_date' => 'Streaming', 'physical_release_date' => 'Disc' ),
        'msc_episode' => array( 'release_date' => 'Episode' ), 'msc_game' => array( 'release_date' => 'Video Game' ), 'msc_console' => array( 'release_date' => 'Platform launch' ), 'msc_comic_issue' => array( 'release_date' => 'Comic issue' ),
    );
    public static function date( $value ): string {
        if ( ! is_string( $value ) || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value ) ) { return ''; }
        $d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) ); return $d && $d->format( 'Y-m-d' ) === $value ? $value : '';
    }
    private static function platforms( array $record, int $site ): array {
        if ( 'msc_console' === $record['type'] ) { return array_filter( array( $record['data']['title'] ?? '' ) ); }
        if ( 'msc_game' !== $record['type'] ) { return array(); }
        $values = (array) ( $record['data']['platforms'] ?? array() );
        $switched = $site && $site !== get_current_blog_id(); if ( $switched ) { switch_to_blog( $site ); }
        try { foreach ( (array) ( $record['data']['console_records'] ?? array() ) as $uuid ) { $console = $site ? Presentation::record( $uuid ) : Plugin::store()->get( $uuid ); if ( $console && 'msc_console' === $console['type'] && 'active' === $console['state'] && ! empty( $console['data']['title'] ) ) { $values[] = $console['data']['title']; } } }
        finally { if ( $switched ) { restore_current_blog(); } }
        return array_values( array_unique( $values ) );
    }
    public static function events( array $record, int $site ): array {
        if ( ! isset( self::FIELDS[ $record['type'] ] ) || $site && ( ! Schema::enabled( $record['type'], $site ) || ! NetworkSites::accepts( $record, $site ) ) ) { return array(); }
        if ( $site ) { $record = GamePolicy::project( $record, $site ); } $data = $record['data']; $events = array();
        $screen_title = in_array( $record['type'], array( 'msc_movie', 'msc_show' ), true );
        if ( $screen_title ) {
            foreach ( MovieEditorial::releases( $data, $record['type'] ) as $event ) {
                $events[] = array(
                    'date' => $event['date'], 'kind' => self::FIELDS[ $record['type'] ][ $event['field'] ] ?? $event['label'],
                    'field' => $event['field'], 'region' => $event['region'], 'platforms' => array(),
                );
            }
        }
        if ( 'msc_game' === $record['type'] && ! array_key_exists( 'release_date', $record['overrides'] ?? array() ) ) {
            foreach ( (array) ( $data['release_dates'] ?? array() ) as $row ) {
                if ( ! is_array( $row ) || 'day' !== ( $row['precision'] ?? 'day' ) || ! self::date( $row['date'] ?? '' ) || $site && ! GamePolicy::platform_allowed( $row['platform_id'] ?? 0, $row['platform'] ?? '', $site ) ) { continue; }
                $region = sanitize_text_field( $row['region'] ?? '' ); $key = $row['date'] . '|' . $region;
                if ( ! isset( $events[ $key ] ) ) { $events[ $key ] = array( 'date' => $row['date'], 'kind' => 'Video Game', 'field' => 'release_dates', 'region' => $region, 'platforms' => array() ); }
                if ( ! empty( $row['platform'] ) ) { $events[ $key ]['platforms'][] = sanitize_text_field( $row['platform'] ); }
            }
        }
        if ( ! $events && ! $screen_title ) {
            foreach ( self::FIELDS[ $record['type'] ] as $field => $kind ) { $date = self::date( $data[ $field ] ?? '' ); if ( $date ) { $events[ $field ] = array( 'date' => $date, 'kind' => $kind, 'field' => $field, 'region' => '', 'platforms' => self::platforms( $record, $site ) ); } }
        }
        foreach ( $events as &$event ) { $event['platforms'] = array_values( array_unique( $event['platforms'] ) ); $event['id'] = hash( 'sha256', $record['uuid'] . '|' . $event['date'] . '|' . $event['field'] . '|' . $event['region'] . ( 'release_history' === $event['field'] ? '|' . $event['kind'] : '' ) ); } unset( $event ); return array_values( $events );
    }
    public static function index( array $record, int $site, array $data ): void {
        if ( ! isset( self::FIELDS[ $record['type'] ] ) ) { return; } $record['global'] = $record['data']; $record['data'] = $data; $record['overrides'] = $site && 'msc_game' === $record['type'] ? Plugin::store()->overrides( (int) $record['id'], $site ) : array();
        global $wpdb; foreach ( self::events( $record, $site ) as $event ) { Database::check( $wpdb->replace( Database::table( 'lookup' ), array( 'record_id' => $record['id'], 'site_id' => $site, 'field' => 'cal:' . substr( $event['id'], 0, 40 ), 'text_value' => $event['date'], 'number_value' => null ) ) ); }
    }
    public static function month( $month ): string {
        if ( ! is_string( $month ) || ! preg_match( '/^(19[0-9]{2}|20[0-9]{2}|21[0-9]{2}|2200)-(0[1-9]|1[0-2])$/D', $month ) ) { throw new \InvalidArgumentException( 'Choose a calendar month between 1900 and 2200.' ); } return $month;
    }
    /** Exclusive end dates keep month/week boundaries and DST changes predictable. */
    public static function range( string $month, string $view = 'month', string $anchor = '' ): array {
        self::month( $month ); if ( ! in_array( $view, array( 'month', 'week' ), true ) ) { throw new \InvalidArgumentException( 'Choose month or week view.' ); }
        if ( $anchor && ( ! self::date( $anchor ) || substr( $anchor, 0, 4 ) < '1900' || substr( $anchor, 0, 4 ) > '2200' ) ) { throw new \InvalidArgumentException( 'Choose a calendar date between 1900 and 2200.' ); }
        $anchor = $anchor ?: ( $month === wp_date( 'Y-m' ) ? wp_date( 'Y-m-d' ) : $month . '-01' );
        $date = new \DateTimeImmutable( 'week' === $view ? $anchor : $month . '-01', wp_timezone() );
        if ( 'week' === $view ) { $offset = ( (int) $date->format( 'w' ) - (int) get_option( 'start_of_week', 0 ) + 7 ) % 7; $date = $date->modify( '-' . $offset . ' days' ); }
        $end = $date->modify( 'week' === $view ? '+7 days' : '+1 month' );
        return array( 'start' => $date->format( 'Y-m-d' ), 'end' => $end->format( 'Y-m-d' ), 'date' => $anchor, 'view' => $view );
    }
    public static function data( string $month, string $type = '', string $platform = '', string $region = '', string $view = 'month', string $anchor = '', string $service = '' ): array {
        $range = self::range( $month, $view, $anchor );
        return array( 'month' => $month ) + self::collect( $range, $type, $platform, $region, $service );
    }
    /**
     * Read an exact date window with an exclusive end using the public release rules.
     * A list of content types lets a consumer narrow the index query before records are hydrated.
     *
     * @param string|list<string> $type A type, a list of types, or an empty string for all enabled types.
     */
    public static function between( string $start, string $end, string|array $type = '' ): array {
        if ( ! self::date( $start ) || ! self::date( $end ) || $end <= $start ) {
            throw new \InvalidArgumentException( 'Choose a valid release date range.' );
        }
        return self::collect( compact( 'start', 'end' ), $type, '', '', '' )['events'];
    }

    private static function collect( array $range, string|array $type, string $platform, string $region, string $service ): array {
        $directory = StreamingServices::directory();
        if ( $service && ! isset( $directory[ $service ] ) ) {
            throw new \InvalidArgumentException( 'Choose a published streaming service.' );
        }
        $types = array_values( array_filter( array_keys( self::FIELDS ), array( Schema::class, 'enabled' ) ) );
        if ( '' !== $type ) {
            $requested = is_array( $type ) ? $type : array( $type );
            foreach ( $requested as $candidate ) {
                if ( ! in_array( $candidate, $types, true ) ) {
                    throw new \InvalidArgumentException( 'This content type is not available on this site.' );
                }
            }
            $types = array_values( array_unique( $requested ) );
        }
        $result = array(
            'events' => array(),
            'platforms' => array(),
            'regions' => array(),
            'types' => $types,
            'services' => $directory,
        ) + $range;
        if ( ! $types ) {
            return $result;
        }

        // Check both the shared mapping and the native post before resolving candidate records.
        global $wpdb;
        $site_id = get_current_blog_id();
        $lookup = Database::table( 'lookup' );
        $records = Database::table( 'records' );
        $maps = Database::table( 'maps' );
        $type_placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
        $args = array_merge( array( $site_id, $range['start'], $range['end'] ), $types );
        $sql = "SELECT DISTINCT r.id FROM $lookup l
                INNER JOIN $records r ON r.id = l.record_id
                INNER JOIN $maps m ON m.record_id = r.id AND m.site_id = l.site_id
                INNER JOIN $wpdb->posts p ON p.ID = m.post_id
                WHERE l.site_id = %d AND l.field LIKE 'cal:%%' AND l.text_value >= %s AND l.text_value < %s
                AND r.state = 'active' AND m.status = 'publish' AND m.suppressed = 0
                AND p.post_status = 'publish' AND p.post_password = '' AND r.type IN ($type_placeholders)
                ORDER BY r.id";
        $ids = $wpdb->get_col( $wpdb->prepare( $sql, ...$args ) );
        $parents = array();
        foreach ( $ids as $id ) {
            $r = Presentation::record( (int) $id );
            if ( ! $r || ! NetworkSites::show_in_catalog( $r ) ) {
                continue;
            }
            $parent = null;
            $show_title = '';
            $parent_url = '';
            $is_comic_issue = 'msc_comic_issue' === $r['type'];
            $parent_field = $is_comic_issue ? 'parent_comic' : 'parent_show';
            $parent_type = $is_comic_issue ? 'msc_comic' : 'msc_show';
            $parent_uuid = $r['data'][ $parent_field ] ?? '';
            if ( in_array( $r['type'], array( 'msc_episode', 'msc_comic_issue' ), true ) && is_string( $parent_uuid ) && $parent_uuid ) {
                $parent_key = $parent_type . ':' . $parent_uuid;
                if ( ! array_key_exists( $parent_key, $parents ) ) {
                    // Several episodes may share a parent. Cache missing or hidden parents too.
                    $parent = Presentation::record( $parent_uuid );
                    $parents[ $parent_key ] = $parent && $parent_type === $parent['type'] && '' === get_post_field( 'post_password', (int) $parent['mapping']['post_id'] ) ? $parent : null;
                }
                $parent = $parents[ $parent_key ];
                if ( $parent ) {
                    $show_title = $parent['data']['title'] ?? '';
                    $parent_url = Presentation::url( $parent );
                    Attribution::collect( $parent, array( 'title' ) );
                }
            }
            foreach ( self::events( $r, $site_id ) as $event ) {
                // A single record can have several release dates. Filter the dates after selecting records.
                if ( $event['date'] < $range['start'] || $event['date'] >= $range['end'] ) {
                    continue;
                }
                array_push( $result['platforms'], ...$event['platforms'] );
                if ( $event['region'] ) {
                    $result['regions'][] = $event['region'];
                }
                if ( ( $platform && ! in_array( $platform, $event['platforms'], true ) ) || ( $region && $region !== $event['region'] ) ) {
                    continue;
                }
                $services = array();
                // Service assignments apply to airings and streaming releases, never disc or digital sales.
                if ( 'msc_episode' === $r['type'] || in_array( $event['field'], array( 'premiere_date', 'finale_date', 'streaming_release_date' ), true ) ) {
                    $services = StreamingServices::for_record( $r, $directory, $parent );
                }
                if ( $service && ! in_array( $service, array_column( $services, 'uuid' ), true ) ) {
                    continue;
                }
                foreach ( $services as $entry ) {
                    Attribution::collect_media( (array) $entry['logo_ref'], $entry['title'] );
                }
                Attribution::collect( $r, array( $event['field'] ) );
                $result['events'][] = $event + array(
                    'title' => $r['data']['title'] ?? '(Untitled)',
                    'url' => Presentation::url( $r ),
                    'type' => $r['type'],
                    'uuid' => $r['uuid'],
                    'show_title' => $show_title,
                    'parent_url' => $parent_url,
                    'services' => $services,
                );
            }
        }
        foreach ( array( 'platforms', 'regions' ) as $key ) {
            $options = array_unique( $result[ $key ] );
            natcasesort( $options );
            $result[ $key ] = array_values( $options );
        }
        usort( $result['events'], static fn( array $a, array $b ): int =>
            array( $a['date'], $a['title'], $a['kind'], $a['id'] ) <=> array( $b['date'], $b['title'], $b['kind'], $b['id'] )
        );
        return $result;
    }
    private static function filters( array $args ): array {
        $month = $args['month'] ?? wp_date( 'Y-m' ); self::month( $month ); $out = array( 'month' => $month );
        foreach ( array( 'type', 'platform', 'region', 'view', 'date', 'service' ) as $key ) { $value = $args[ $key ] ?? ( 'view' === $key ? 'month' : '' ); if ( ! is_string( $value ) || strlen( $value ) > 120 ) { throw new \InvalidArgumentException( 'Invalid calendar filter.' ); } $out[ $key ] = sanitize_text_field( $value ); }
        $limit = $args['limit'] ?? '3'; if ( ! is_scalar( $limit ) || ! in_array( (string) $limit, array( '0', '3', '5', '10' ), true ) ) { throw new \InvalidArgumentException( 'Choose a daily limit of 3, 5, 10 or all releases.' ); } $out['limit'] = (int) $limit;
        $range = self::range( $month, $out['view'], $out['date'] ); $out['date'] = $range['date'];
        if ( 'week' === $out['view'] ) { $out['month'] = substr( $out['date'], 0, 7 ); } elseif ( substr( $out['date'], 0, 7 ) !== $month ) { $out['date'] = $month . '-01'; } return $out;
    }
    private static function url( array $f ): string { return add_query_arg( array_filter( array( 'calendar_month' => $f['month'], 'calendar_view' => $f['view'], 'calendar_date' => $f['date'], 'calendar_limit' => (string) $f['limit'], 'release_type' => $f['type'], 'release_platform' => $f['platform'], 'release_region' => $f['region'], 'release_service' => $f['service'] ), 'strlen' ), NetworkSites::calendar_url() ) . '#release-calendar'; }
    private static function event_markup( array $event ): string {
        $html = '<a class="calendar-event type-' . esc_attr( $event['type'] ) . '" href="' . esc_url( $event['url'] ) . '"><span class="calendar-event-kind">' . esc_html( $event['kind'] ) . '</span>' . ( ! empty( $event['show_title'] ) ? '<span class="calendar-event-show">' . esc_html( $event['show_title'] ) . '</span>' : '' ) . '<strong>' . esc_html( $event['title'] ) . '</strong>';
        foreach ( $event['services'] ?? array() as $entry ) { $html .= '<span class="calendar-event-service">' . ( $entry['logo'] ? '<img src="' . esc_url( $entry['logo'] ) . '" alt="" width="32" height="16" loading="lazy">' : '' ) . esc_html( $entry['title'] ) . '</span>'; }
        if ( $event['platforms'] || $event['region'] ) { $html .= '<small>' . esc_html( implode( ' · ', array_filter( array( implode( ', ', $event['platforms'] ), $event['region'] ) ) ) ) . '</small>'; } return $html . '</a>';
    }
    public static function markup( array $args ): string {
        $filters = self::filters( $args );
        return self::render( $filters, self::filtered_data( $filters ) );
    }
    private static function filtered_data( array $f ): array {
        return self::data( $f['month'], $f['type'], $f['platform'], $f['region'], $f['view'], $f['date'], $f['service'] );
    }
    private static function render( array $f, array $d ): string {
        $week = 'week' === $f['view']; $date = new \DateTimeImmutable( $d['start'], wp_timezone() ); $last = ( new \DateTimeImmutable( $d['end'], wp_timezone() ) )->modify( '-1 day' );
        $label = $week ? wp_date( 'M j, Y', $date->getTimestamp() ) . ' – ' . wp_date( 'M j, Y', $last->getTimestamp() ) : wp_date( 'F Y', $date->getTimestamp() );
        $prev = $f; $next = $f;
        foreach ( array( 'prev' => -1, 'next' => 1 ) as $key => $direction ) { $target = $date->modify( $direction . ( $week ? ' week' : ' month' ) ); $nav = $f; $nav['month'] = $target->format( 'Y-m' ); $nav['date'] = $target->format( 'Y-m-d' ); if ( 'prev' === $key ) { $prev = $nav; } else { $next = $nav; } }
        ob_start(); echo '<div class="release-calendar-content" data-view="' . esc_attr( $f['view'] ) . '"><nav class="calendar-views" aria-label="Calendar view">';
        foreach ( array( 'month' => 'Month', 'week' => 'Week' ) as $key => $text ) { $view = $f; $view['view'] = $key; echo '<a class="calendar-view-link" href="' . esc_url( self::url( $view ) ) . '"' . ( $key === $f['view'] ? ' aria-current="page"' : '' ) . '>' . $text . '</a>'; } echo '</nav><div class="calendar-heading">';
        if ( $prev['month'] >= '1900-01' ) { echo '<a class="calendar-month-link" href="' . esc_url( self::url( $prev ) ) . '" aria-label="Previous ' . ( $week ? 'week' : 'month' ) . '">← Previous</a>'; } else { echo '<span></span>'; }
        echo '<h2>' . esc_html( $label ) . '</h2>';
        if ( $next['month'] <= '2200-12' ) { echo '<a class="calendar-month-link" href="' . esc_url( self::url( $next ) ) . '" aria-label="Next ' . ( $week ? 'week' : 'month' ) . '">Next →</a>'; } else { echo '<span></span>'; }
        $action = NetworkSites::calendar_url();
        echo '</div><form class="calendar-filters" method="get" action="' . esc_url( $action ) . '"><input type="hidden" name="calendar_view" value="' . esc_attr( $f['view'] ) . '">';
        echo NetworkSites::form_route_inputs( $action, array( 'calendar_view', 'calendar_month', 'calendar_date', 'calendar_limit', 'release_type', 'release_platform', 'release_region', 'release_service' ) );
        if ( $week ) { echo '<input type="hidden" name="calendar_month" value="' . esc_attr( $f['month'] ) . '"><label>Week containing<input type="date" name="calendar_date" value="' . esc_attr( $f['date'] ) . '" min="1900-01-01" max="2200-12-31"></label>'; }
        else { echo '<label>Month<input type="month" name="calendar_month" value="' . esc_attr( $f['month'] ) . '" min="1900-01" max="2200-12"></label><input type="hidden" name="calendar_date" value="' . esc_attr( $f['date'] ) . '">'; }
        echo '<label>Content<select name="release_type"><option value="">All release types</option>';
        foreach ( array_keys( self::FIELDS ) as $type ) { if ( Schema::enabled( $type ) ) { echo '<option value="' . esc_attr( $type ) . '"' . selected( $f['type'], $type, false ) . '>' . esc_html( Schema::get( $type )['label'] ) . '</option>'; } } echo '</select></label>';
        if ( Schema::enabled( 'msc_game' ) ) { foreach ( array( 'platform' => 'Platform', 'region' => 'Region' ) as $key => $text ) { $options = $d[ $key . 's' ]; if ( $f[ $key ] && ! in_array( $f[ $key ], $options, true ) ) { $options[] = $f[ $key ]; } echo '<label>' . $text . '<select name="release_' . $key . '"><option value="">All ' . strtolower( $text ) . 's</option>'; foreach ( $options as $value ) { echo '<option value="' . esc_attr( $value ) . '"' . selected( $f[ $key ], $value, false ) . '>' . esc_html( $value ) . '</option>'; } echo '</select></label>'; } }
        if ( $d['services'] ) { echo '<label>Streaming service<select name="release_service"><option value="">All services</option>'; foreach ( $d['services'] as $entry ) { echo '<option value="' . esc_attr( $entry['uuid'] ) . '"' . selected( $f['service'], $entry['uuid'], false ) . '>' . esc_html( $entry['title'] ) . '</option>'; } echo '</select></label>'; }
        echo '<label>Daily display<select name="calendar_limit">'; foreach ( array( 3 => 'First 3 releases', 5 => 'First 5 releases', 10 => 'First 10 releases', 0 => 'All releases' ) as $limit => $text ) { echo '<option value="' . $limit . '"' . selected( $f['limit'], $limit, false ) . '>' . $text . '</option>'; } echo '</select></label><button class="calendar-apply" type="submit">Show releases</button></form><p class="calendar-count" role="status">' . esc_html( count( $d['events'] ) . ' releases ' . ( $week ? 'this week' : 'in ' . $label ) ) . '</p>';
        $by_date = array(); foreach ( $d['events'] as $event ) { $by_date[ $event['date'] ][] = $event; }
        $start = (int) get_option( 'start_of_week', 0 ); $offset = $week ? 0 : ( (int) $date->format( 'w' ) - $start + 7 ) % 7; $days = $week ? 7 : (int) $date->format( 't' ); $today = wp_date( 'Y-m-d' );
        echo '<div class="calendar-grid calendar-' . esc_attr( $f['view'] ) . '" role="group" aria-label="Release dates">'; for ( $i = 0; $i < 7; ++$i ) { echo '<div class="calendar-weekday">' . esc_html( array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' )[ ( $start + $i ) % 7 ] ) . '</div>'; }
        for ( $i = 0; $i < $offset; ++$i ) { echo '<div class="calendar-day calendar-empty" aria-hidden="true"></div>'; }
        for ( $day = 0; $day < $days; ++$day ) {
            $current = $date->modify( '+' . $day . ' days' ); $iso = $current->format( 'Y-m-d' ); echo '<section class="calendar-day' . ( $iso === $today ? ' is-today' : '' ) . '" data-date="' . esc_attr( $iso ) . '" aria-label="' . esc_attr( wp_date( 'l, F j, Y', $current->getTimestamp() ) ) . '"><time datetime="' . $iso . '">' . esc_html( $week ? wp_date( 'D, M j', $current->getTimestamp() ) : $current->format( 'j' ) ) . '</time>';
            $events = $by_date[ $iso ] ?? array(); $limit = $f['limit'] ?: count( $events ); foreach ( array_slice( $events, 0, $limit ) as $event ) { echo self::event_markup( $event ); }
            $more = array_slice( $events, $limit ); if ( $more ) { echo '<details class="calendar-overflow"><summary><span class="calendar-show-more">Show ' . count( $more ) . ' more</span><span class="calendar-show-less">Show fewer</span></summary><div class="calendar-more-events">'; foreach ( $more as $event ) { echo self::event_markup( $event ); } echo '</div></details>'; }
            if ( $week && ! $events ) { echo '<p class="calendar-no-events">No releases</p>'; } echo '</section>';
        }
        echo '</div>'; if ( ! $d['events'] ) { echo '<p class="empty-state">No published releases with exact dates match this ' . ( $week ? 'week' : 'month' ) . ' and these filters.</p>'; }
        echo '<p class="calendar-note">Dates update from this site’s catalog. Release windows without an exact day remain on the title’s page.</p></div>'; return ob_get_clean();
    }
    public static function shortcode(): string {
        $args = array(); foreach ( array( 'month' => 'calendar_month', 'view' => 'calendar_view', 'date' => 'calendar_date', 'limit' => 'calendar_limit', 'type' => 'release_type', 'platform' => 'release_platform', 'region' => 'release_region', 'service' => 'release_service' ) as $key => $query ) { if ( isset( $_GET[ $query ] ) ) { $args[ $key ] = wp_unslash( $_GET[ $query ] ); } }
        try { return '<section id="release-calendar" class="release-calendar" data-endpoint="' . esc_url( rest_url( 'msc/v1/calendar' ) ) . '">' . self::markup( $args ) . '</section>'; }
        catch ( \InvalidArgumentException $e ) { return '<p class="empty-state">' . esc_html( $e->getMessage() ) . '</p>'; }
        catch ( \Throwable $e ) { return '<p class="empty-state">The release calendar is currently unavailable.</p>'; }
    }
    public static function boot(): void {
        add_shortcode( 'msc_release_calendar', array( self::class, 'shortcode' ) );
        add_action( 'rest_api_init', static function () {
            register_rest_route( 'msc/v1', '/calendar', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => static function ( $request ) {
                try {
                    $filters = self::filters( $request->get_params() );
                    $data = self::filtered_data( $filters );
                    return array( 'month' => $filters['month'], 'data' => $data, 'html' => self::render( $filters, $data ), 'credits_html' => Attribution::footer() );
                } catch ( \InvalidArgumentException $e ) {
                    return new \WP_Error( 'msc_calendar', $e->getMessage(), array( 'status' => 400 ) );
                } catch ( \Throwable $e ) {
                    return new \WP_Error( 'msc_calendar', 'The release calendar is currently unavailable.', array( 'status' => 500 ) );
                }
            } ) );
        } );
        add_action( 'wp_enqueue_scripts', static function () { if ( is_page( (int) get_option( 'msc_calendar_page' ) ) || is_singular() && has_shortcode( get_post_field( 'post_content', get_queried_object_id() ), 'msc_release_calendar' ) ) { wp_enqueue_style( 'msc-release-calendar', plugins_url( 'assets/calendar.css', MSC_FILE ), array(), MSC_VERSION ); wp_enqueue_script( 'msc-release-calendar', plugins_url( 'assets/calendar.js', MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/assets/calendar.js' ), true ); } } );
    }
}
