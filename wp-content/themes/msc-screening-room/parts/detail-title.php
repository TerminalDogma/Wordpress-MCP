<?php
use MSC\{Attribution, CatalogArticles, EntityCatalog, Franchises, MovieEditorial, Presentation, ReleaseCalendar, ReviewScores, Reviews, Timelines};

$record = $args['record'];
$show = 'msc_show' === $record['type'];
$research = 'research' === ( $args['design_preview'] ?? null );
$data = $record['data'];
$title = $data['title'];
$art_record = $show ? Presentation::show_art( $record ) : $record;
$poster_sizes = '(max-width: 360px) 104px, (max-width: 680px) 85px, (max-width: 810px) 144px, 160px';
$release = $show
    ? array( 'date' => ReleaseCalendar::date( $data['premiere_date'] ?? '' ), 'label' => 'Series premiere' )
    : MovieEditorial::theatrical_release( $data );
$release_year = $show ? $release['date'] : ( ReleaseCalendar::date( $data['release_date'] ?? '' ) ?: $release['date'] );
$year = substr( $release_year, 0, 4 );
$credits = EntityCatalog::rows( $record );
$franchises = Franchises::related( $record );
$timelines = Timelines::related( $record );
$watch = MovieEditorial::watch( $data );
$review = Reviews::own( $record );
$sample_review = $review && get_post_meta( $review['review_id'], '_msc_movie_preview', true );
$scores = ReviewScores::rows( $record );
$trailer_url = MovieEditorial::link( $data['trailer_source_url'] ?? '' );
$latest = CatalogArticles::query( $record, 1 )->posts[0] ?? null;
if ( $latest && (int) get_post_time( 'U', true, $latest ) < time() - 90 * DAY_IN_SECONDS ) { $latest = null; }

$section = static function ( string $part, array $values ): string {
    ob_start();
    get_template_part( 'parts/' . $part, null, $values );
    return trim( (string) ob_get_clean() );
};
$sections = array(
    'overview' => array( 'Overview', $section( 'movie-overview', $args ) ),
    'episodes' => array( 'Episodes', $show ? $section( 'episodes', $args ) : '' ),
    'trailers' => array( 'Trailers', $section( 'movie-trailers', $args ) ),
    'gallery' => array( 'Image gallery', $section( 'gallery', array( 'record' => $art_record ) + $args ) ),
    'credits' => array( 'Cast and crew', $section( 'movie-credits', $args + array( 'credits' => $credits ) ) ),
    'review-scores' => array( 'Review scores', $section( 'movie-scores', $args + array( 'scores' => $scores ) ) ),
    'franchise-position' => array( 'Franchise', $section( 'movie-franchise', $args + compact( 'franchises', 'timelines' ) ) ),
    'recent-articles' => array( 'Coverage', $section( 'movie-coverage', $args ) ),
    ( $show ? 'show-details' : 'movie-details' ) => array( 'Details', $section( 'movie-details', $args ) ),
);
$sections = array_filter( $sections, static fn( array $row ) => '' !== $row[1] );
if ( $research ) {
    $priority = array_fill_keys( array( 'overview', 'recent-articles', 'trailers', 'review-scores', 'credits' ), null );
    $sections = array_filter( array_replace( $priority, $sections ) );
}
$sidebar_keys = array( 'actors', 'directors', 'screenwriters', 'producers', 'creators', ...array_keys( MovieEditorial::CREW ) );
$side_credits = array_diff_key( $credits, array_flip( $sidebar_keys ) );
foreach ( $side_credits as &$row ) {
    if ( 'Distributors' === $row['label'] && 1 === count( $row['items'] ) ) { $row['label'] = 'Distributor'; }
}
unset( $row );
$website = MovieEditorial::link( $data['official_website'] ?? '' );
ob_start();
$series_facts = $show ? array(
    'status' => 'Status', 'network' => 'Network', 'number_of_seasons' => 'Seasons',
    'number_of_episodes' => 'Episodes', 'finale_date' => 'Finale',
    'air_time' => 'Airtime', 'time_zone' => 'Time zone',
) : array();
msc_screen_facts( $record, $series_facts + array( 'country' => 'Country', 'language' => 'Language', 'distributor' => 'Distributor', 'production_companies' => 'Production companies', 'streaming_service' => 'Streaming service' ) );
$side_facts = ob_get_clean() . EntityCatalog::sidebar( $record, $side_credits );
$creators = $show ? array_column( $credits['creators']['items'] ?? array(), 'title' ) : array();
$directors = array_column( $credits['directors']['items'] ?? array(), 'title' );
if ( ! $directors && ! empty( $data['director'] ) ) { $directors = array( $data['director'] ); }
$stars = array_slice( array_column( $credits['actors']['items'] ?? array(), 'title' ), 0, 3 );
$hero_scores = $research ? array_filter( $scores, static fn( $row ) => 'editorial' === $row['provider'] ) : $scores;
?>
<article class="screen-title movie-page<?php echo $show ? ' show-page' : ''; ?>">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a><span aria-hidden="true">/</span>
        <?php if ( $archive = get_post_type_archive_link( $record['type'] ) ) { ?>
            <a href="<?php echo esc_url( $archive ); ?>"><?php echo esc_html( \MSC\Schema::get( $record['type'] )['label'] ); ?></a><span aria-hidden="true">/</span>
        <?php } ?>
        <span aria-current="page"><?php echo esc_html( $title ); ?></span>
    </nav>

    <header class="movie-hero">
        <div class="hero-art">
            <?php echo Presentation::image( $art_record, 'movie-poster', 'medium_large', '', $poster_sizes ); Attribution::collect_image( $art_record ); ?>
            <?php if ( $review ) { echo ReviewScores::badge_row( $sample_review ? array_replace( $review, array( 'name' => 'Sample review score' ) ) : $review ); } ?>
        </div>
        <div class="movie-hero-copy">
            <div class="catalog-hero-info">
                <?php if ( $franchises ) { ?><p class="movie-franchise-kicker"><a href="<?php echo esc_url( Presentation::url( $franchises[0] ) ); ?>"><?php echo esc_html( $franchises[0]['data']['title'] ); ?></a></p><?php } ?>
                <h1><?php echo esc_html( $title ); ?><?php if ( $year && ! $show ) { ?> <span class="movie-year">(<?php echo esc_html( $year ); ?>)</span><?php } ?></h1>
                <?php if ( ! empty( $data['original_title'] ) && $data['original_title'] !== $title ) { ?><p class="movie-original"><?php echo esc_html( $data['original_title'] ); ?></p><?php } ?>
                <?php if ( $release['date'] ) { ?>
                    <p class="movie-hero-release"><span><?php echo esc_html( $release['label'] ); ?></span> <time datetime="<?php echo esc_attr( $release['date'] ); ?>"><?php echo esc_html( wp_date( 'M j, Y', strtotime( $release['date'] . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) ) ); ?></time></p>
                <?php } ?>
                <div class="movie-hero-meta">
                    <?php if ( ! empty( $data['content_rating'] ) ) { ?><span class="movie-cert"><?php echo esc_html( $data['content_rating'] ); ?></span><?php } ?>
                    <?php if ( ! empty( $data['runtime'] ) ) { ?><span><?php echo esc_html( $data['runtime'] . ( $show ? ' min per episode' : ' min' ) ); ?></span><?php } ?>
                    <?php if ( $show ) { ?>
                        <div class="chips"><?php msc_screen_chips( $record ); ?></div>
                    <?php } elseif ( ! empty( $data['genres'] ) ) { ?><span><?php echo esc_html( implode( ' · ', array_map( static fn( $genre ) => msc_screen_genre( $genre, 'msc_movie' ), array_slice( (array) $data['genres'], 0, 3 ) ) ) ); ?></span><?php } ?>
                </div>
                <?php if ( $creators ) { ?><p class="movie-hero-credits"><strong>Created by</strong> <?php echo esc_html( implode( ', ', $creators ) ); ?></p><?php } ?>
                <?php if ( $directors ) { ?><p class="movie-hero-credits"><strong>Directed by</strong> <?php echo esc_html( implode( ', ', $directors ) ); ?></p><?php } ?>
                <?php if ( $stars ) { ?><p class="movie-hero-credits"><strong>Starring</strong> <?php echo esc_html( implode( ', ', $stars ) ); ?></p><?php } ?>
                <?php if ( $hero_scores ) { ?>
                    <div class="movie-hero-scores" aria-label="Review scores">
                        <?php foreach ( $hero_scores as $row ) { ?>
                            <a class="movie-hero-score<?php echo 'editorial' === $row['provider'] ? ' movie-editorial-chip' : ''; ?>" href="<?php echo esc_url( 'editorial' !== $row['provider'] && $row['url'] ? $row['url'] : '#movie-score-' . $row['provider'] ); ?>">
                                <strong><?php echo esc_html( Reviews::number( $row['score'] ) . ( 'rotten_tomatoes' === $row['provider'] ? '%' : '/' . $row['max'] ) ); ?></strong>
                                <span><?php echo esc_html( $sample_review && 'editorial' === $row['provider'] ? 'Sample review score' : $row['name'] ); ?></span>
                            </a>
                        <?php } ?>
                    </div>
                <?php } ?>
                <?php if ( $watch || isset( $sections['trailers'] ) || $trailer_url ) { ?>
                    <div class="movie-hero-actions">
                        <?php if ( isset( $sections['trailers'] ) || $trailer_url ) { ?><a class="movie-action primary" href="<?php echo esc_url( isset( $sections['trailers'] ) ? '#trailers' : $trailer_url ); ?>"><span aria-hidden="true">▶</span> Watch trailer</a><?php } ?>
                        <?php if ( $watch ) { ?>
                            <?php if ( ! $research ) { ?><a class="movie-action" href="<?php echo esc_url( $watch[0]['url'] ); ?>"><?php echo esc_html( $watch[0]['service'] ); ?></a><?php } ?>
                            <a class="movie-action" href="#where-to-watch"><?php echo $research ? 'Where to watch' : 'All watch options'; ?></a>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
            <?php get_template_part( 'parts/amazon-affiliate', null, array( 'record' => $record ) ); ?>
        </div>
    </header>

    <?php if ( $watch ) { get_template_part( 'parts/movie-watch', null, array( 'watch' => $watch ) ); } ?>
    <?php if ( $latest ) { ?>
        <div class="movie-latest"><strong>Latest coverage</strong><a href="<?php echo esc_url( get_permalink( $latest ) ); ?>"><?php echo esc_html( get_the_title( $latest ) ); ?></a><time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $latest ) ); ?>"><?php echo esc_html( get_the_date( 'M j, Y', $latest ) ); ?></time></div>
    <?php } ?>
    <?php if ( $sections ) { ?>
        <nav class="movie-tabs" aria-label="On this page" data-movie-tabs>
            <?php foreach ( $sections as $id => $row ) { ?><a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $row[0] ); ?></a><?php } ?>
        </nav>
    <?php } ?>

    <?php $ad_rail = MSC_ComingSoon_Ads::enabled( 'rail_a' ) || MSC_ComingSoon_Ads::enabled( 'rail_b' ); ?>
    <div class="movie-body<?php echo $side_facts || $website || $ad_rail ? ' has-rail' : ''; ?><?php echo $ad_rail ? ' cs-title-layout' : ''; ?>">
        <div class="movie-main"><?php foreach ( $sections as $row ) { echo $row[1]; } ?></div>
        <?php if ( $ad_rail ) { ?><div class="cs-title-rail"><?php MSC_ComingSoon_Ads::render( 'rail_a' ); } ?>
        <?php if ( $side_facts || $website ) { ?>
            <section class="movie-rail" aria-labelledby="title-facts-heading"><div class="details-panel">
                <h2 id="title-facts-heading"><?php echo $show ? 'Series facts' : 'Film facts'; ?></h2>
                <?php echo $side_facts; ?>
                <?php if ( $website ) { ?><p><a class="text-link" href="<?php echo esc_url( $website ); ?>"><?php echo $show ? 'Official series site' : 'Official film site'; ?> ↗</a></p><?php } ?>
            </div></section>
        <?php } ?>
        <?php if ( $ad_rail ) {
            // Avoid two consecutive ads when a title has no fact panel.
            if ( $side_facts || $website || ! MSC_ComingSoon_Ads::enabled( 'rail_a' ) ) {
                MSC_ComingSoon_Ads::render( 'rail_b' );
            }
            ?></div>
        <?php } ?>
    </div>
</article>
<?php if ( empty( $args['design_preview'] ) && ! function_exists( 'YoastSEO' ) ) { echo MovieEditorial::structured_data( $record, $credits, $review ); } ?>
