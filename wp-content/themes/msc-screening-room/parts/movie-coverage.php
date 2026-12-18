<?php
use MSC\{CatalogArticles, NetworkSites};

$record = $args['record'];
$key = 'recent_articles_page';
$page = msc_collection_page( $key );
$collection_id = 'recent-articles';
$kinds = CatalogArticles::COVERAGE;
$requested = $_GET['coverage_type'] ?? '';
$kind = is_string( $requested ) && isset( $kinds[ $requested ] ) ? $requested : '';
$oldest = 'oldest' === ( $_GET['coverage_order'] ?? '' );
$coverage = CatalogArticles::movie_coverage( $record, $page, $kind, $oldest );
$coverage_posts = $coverage['posts'];
if ( ! $kind && 1 === $page && ! $coverage_posts ) { return; }
$source_logo_url = get_template_directory_uri() . '/assets/network/logo-';
$profiles = NetworkSites::profiles();
$filters = static function ( array $values ) use ( $key, $collection_id ): string {
    return esc_url( add_query_arg( $values, remove_query_arg( $key ) ) . '#' . $collection_id );
};
?>
<section class="movie-section movie-coverage" id="<?php echo esc_attr( $collection_id ); ?>" data-catalog-collection data-movie-coverage>
    <h2>Coverage</h2>
    <div class="movie-coverage-controls">
        <nav aria-label="Coverage type">
            <?php foreach ( array( '' => 'All coverage' ) + $kinds as $value => $label ) { ?>
                <a data-coverage-filter="<?php echo esc_attr( 'type-' . ( $value ?: 'all' ) ); ?>" href="<?php echo $filters( array( 'coverage_type' => $value !== '' ? $value : false ) ); ?>"<?php if ( $value === $kind ) { ?> aria-current="true"<?php } ?>><?php echo esc_html( $label ); ?></a>
            <?php } ?>
        </nav>
        <nav aria-label="Coverage order">
            <a data-coverage-filter="order-newest" href="<?php echo $filters( array( 'coverage_order' => false ) ); ?>"<?php if ( ! $oldest ) { ?> aria-current="true"<?php } ?>>Newest first</a>
            <a data-coverage-filter="order-oldest" href="<?php echo $filters( array( 'coverage_order' => 'oldest' ) ); ?>"<?php if ( $oldest ) { ?> aria-current="true"<?php } ?>>Oldest first</a>
        </nav>
    </div>
    <p class="movie-coverage-status" role="status"></p>
    <?php if ( $coverage_posts ) { ?>
        <ul class="movie-coverage-list" data-collection-items>
            <?php foreach ( $coverage_posts as $entry ) {
                $article = $entry['post'];
                $source = $entry['source'];
                $source_id = $source ? 'movie-article-source-' . $entry['site_id'] . '-' . $article->ID : '';
                if ( $source ) { switch_to_blog( $entry['site_id'] ); }
                try {
                    $thumbnail = get_the_post_thumbnail( $article, 'medium', array( 'alt' => '' ) );
                    $author = get_the_author_meta( 'display_name', (int) $article->post_author );
                    $sample = get_post_meta( $article->ID, '_msc_mcu_article', true ) || get_post_meta( $article->ID, '_msc_movie_preview', true );
                    ?>
                    <li><article class="movie-coverage-card">
                        <?php if ( $thumbnail ) { echo $thumbnail; } elseif ( $sample ) { msc_news_art( $article ); } ?>
                        <div>
                            <div class="movie-article-labels">
                                <p class="movie-article-kind"><?php echo esc_html( CatalogArticles::coverage_kind( $article ) ); ?></p>
                                <?php if ( $source ) { ?>
                                    <span id="<?php echo esc_attr( $source_id ); ?>" class="movie-article-source source-<?php echo esc_attr( $source ); ?>">
                                        <img src="<?php echo esc_url( $source_logo_url . $source . '.svg' ); ?>" alt="<?php echo esc_attr( 'Opens on ' . $profiles[ $source ]['name'] ); ?>">
                                        <span class="movie-article-source-arrow" aria-hidden="true"></span>
                                    </span>
                                <?php } ?>
                            </div>
                            <h3><a href="<?php echo esc_url( get_permalink( $article ) ); ?>"<?php if ( $source ) { ?> rel="external" aria-describedby="<?php echo esc_attr( $source_id ); ?>"<?php } ?>><?php echo esc_html( get_the_title( $article ) ); ?></a></h3>
                            <p class="movie-article-meta"><?php if ( $author ) { echo esc_html( $author ) . ' · '; } ?><time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $article ) ); ?>"><?php echo esc_html( get_the_date( '', $article ) ); ?></time></p>
                        </div>
                    </article></li>
                <?php
                } finally {
                    if ( $source ) { restore_current_blog(); }
                }
            } ?>
        </ul>
    <?php } else { ?><p>No <?php echo esc_html( $kind ? strtolower( $kinds[ $kind ] ) : 'articles' ); ?> yet.</p><?php } ?>
    <?php get_template_part( 'parts/collection-pagination', null, array( 'id' => $collection_id, 'key' => $key, 'page' => $page, 'pages' => $coverage['pages'], 'label' => 'articles' ) ); ?>
</section>
