<?php
use MSC\{Attribution, CatalogArchive, EntityCatalog, Overview, Presentation};

// Reviews::item() has already applied the publication's visibility rules and overrides.
$record = $args['record'];
$type = $record['type'];
$data = $record['data'];
$labels = array(
    'msc_movie' => 'Movie', 'msc_show' => 'TV show', 'msc_episode' => 'Episode',
    'msc_game' => 'Video game', 'msc_console' => 'Gaming platform',
);
$date = CatalogArchive::release_date( $type, $data, CatalogArchive::spec( $type )['date'] );
$art = 'msc_show' === $type ? Presentation::show_art( $record ) : $record;
$facts = array();
$details = array();
$rating = $data['content_rating'] ?? '';
$minutes = (int) ( $data['runtime'] ?? 0 );
if ( $minutes > 0 ) {
    $time = ( $minutes >= 60 ? intdiv( $minutes, 60 ) . 'h ' : '' ) . ( $minutes % 60 ? ( $minutes % 60 ) . 'm' : '' );
    $facts[] = trim( $time ) . ( 'msc_show' === $type ? ' per episode' : '' );
}
if ( ! empty( $data['genres'] ) ) {
    $genres = array_map( static fn( $genre ) => msc_screen_genre( $genre, $type ), array_slice( (array) $data['genres'], 0, 3 ) );
    $facts[] = implode( ', ', $genres );
}

// Resolve only the short credit list displayed here, even for titles with a large cast.
$names = static function ( string $field ) use ( $record, $data ): string {
    $imported = (array) ( $data['additional_metadata']['credit_names'][ $field ] ?? array() );
    $record['data'] = array(
        $field => array_slice( (array) ( $data[ $field ] ?? array() ), 0, 3 ),
        'additional_metadata' => array( 'credit_names' => array( $field => array_slice( $imported, 0, 3 ) ) ),
    );
    $people = Presentation::people( $record, $field );
    return implode( ', ', array_column( array_slice( $people, 0, 3 ), 'title' ) );
};
switch ( $type ) {
    case 'msc_movie':
        $details['Directed by'] = $names( 'directors' ) ?: ( $data['director'] ?? '' );
        $details['Starring'] = $names( 'actors' );
        break;
    case 'msc_show':
        $seasons = (int) ( $data['number_of_seasons'] ?? 0 );
        if ( $seasons ) { array_unshift( $facts, $seasons . ( 1 === $seasons ? ' season' : ' seasons' ) ); }
        $details['Created by'] = $names( 'creators' );
        $details['Network'] = ( $data['network'] ?? '' ) ?: ( EntityCatalog::linked_names( $data, 'msc_tv_network' )[0] ?? '' );
        $details['Streaming'] = ( $data['streaming_service'] ?? '' ) ?: ( EntityCatalog::linked_names( $data, 'msc_streaming' )[0] ?? '' );
        break;
    case 'msc_episode':
        $meta = msc_archive_meta( array( 'catalog_date' => $date ) + $record );
        $facts = array_merge( $meta['tags'], $facts );
        if ( 'Episode' !== $meta['kicker'] ) { $details['Series'] = $meta['kicker']; }
        $details['Directed by'] = $names( 'directors' );
        break;
    case 'msc_game':
        foreach ( array( 'Developed by' => 'msc_developer', 'Platforms' => 'msc_console', 'Published by' => 'msc_publisher' ) as $label => $target ) {
            $field = EntityCatalog::definitions()[ $target ][4];
            $legacy = EntityCatalog::legacy_names( $target, $data[ $field ] ?? array() );
            $values = array_unique( array_merge( $legacy, EntityCatalog::linked_names( $data, $target ) ) );
            if ( $values ) { $details[ $label ] = implode( ', ', array_slice( $values, 0, 4 ) ); }
            if ( count( $details ) === 2 ) { break; }
        }
        break;
    case 'msc_console':
        if ( ! empty( $data['platform_kind'] ) ) { $facts[] = $data['platform_kind']; }
        $details['Manufacturer'] = $data['manufacturer'] ?? '';
        $details['Country'] = $data['country'] ?? '';
        break;
}
$details = array_slice( array_unique( array_filter( $details ) ), 0, 2, true );
$summary = $details ? '' : Overview::summary( $record, 24 );
?>
<div class="review-catalog-card">
    <div class="review-catalog-grid">
        <?php echo Presentation::image( $art, 'review-catalog-art', 'medium', '' ); ?>
        <div class="review-catalog-main">
            <div class="review-catalog-meta">
                <span class="review-catalog-kind"><?php echo esc_html( $labels[ $type ] ?? 'Catalog' ); ?></span>
                <?php if ( $date ) : ?>
                    <time datetime="<?php echo esc_attr( $date ); ?>"><?php echo esc_html( msc_archive_date( $date ) ); ?></time>
                <?php endif; ?>
            </div>
            <span id="review-catalog-title" class="review-catalog-title"><?php echo esc_html( $data['title'] ); ?></span>
            <?php if ( $rating || $facts ) : ?>
                <div class="review-catalog-facts">
                    <?php if ( $rating ) : ?><span class="review-catalog-rating"><?php echo esc_html( $rating ); ?></span><?php endif; ?>
                    <?php foreach ( $facts as $fact ) : ?><span><?php echo esc_html( $fact ); ?></span><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ( $details || $summary ) : ?>
            <div class="review-catalog-details">
                <?php foreach ( $details as $label => $value ) : ?>
                    <div><strong><?php echo esc_html( $label ); ?></strong> <?php echo esc_html( $value ); ?></div>
                <?php endforeach; ?>
                <?php echo esc_html( $summary ); ?>
            </div>
        <?php endif; ?>
        <a class="review-catalog-link" href="<?php echo esc_url( $args['url'] ); ?>" aria-labelledby="review-catalog-action review-catalog-title">
            <span id="review-catalog-action">View in catalog</span>
        </a>
    </div>
</div>
<?php
Attribution::collect_image( $art );
$fields = array(
    'title', 'content_rating', 'runtime', 'genres', 'release_date', 'premiere_date', 'number_of_seasons',
    'directors', 'director', 'actors', 'creators', 'network', 'streaming_service', 'parent_show', 'season_number',
    'episode_number', 'developers', 'platforms', 'publishers', 'manufacturer', 'country', 'platform_kind',
);
if ( $summary ) { $fields[] = Overview::source( $type, $data ); }
Attribution::collect( $record, $fields );
