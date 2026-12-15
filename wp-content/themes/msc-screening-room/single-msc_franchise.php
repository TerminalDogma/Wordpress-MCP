<?php
use MSC\{Attribution, Franchises, Media, Presentation, Timelines};

get_header();
while ( have_posts() ) {
    the_post();
    $record = msc_screen_record();
    if ( ! $record ) { continue; }
    $data = $record['data'];
    $members = Franchises::members( $record );
    $counts = array_count_values( array_column( $members, 'type' ) );
    $backdrop = Media::url( (array) ( $data['featured_image'] ?? array() ), 'full' );
    $timeline_links = Timelines::related( $record );
    ?>
    <article class="franchise-page"<?php if ( preg_match( '/^#[0-9a-fA-F]{6}$/D', $data['theme_color'] ?? '' ) ) { echo ' style="--accent:' . esc_attr( $data['theme_color'] ) . '"'; } ?>>
        <header class="franchise-hero">
            <?php if ( $backdrop ) { ?><img class="franchise-backdrop" src="<?php echo esc_url( $backdrop ); ?>" alt=""><?php } ?>
            <div class="franchise-heading">
                <div class="catalog-hero-info">
                    <p class="eyebrow">Franchise collection</p>
                    <h1><?php echo esc_html( $data['title'] ); ?></h1>
                    <p class="franchise-counts">
                        <?php $movie_count = (int) ( $counts['msc_movie'] ?? 0 ); echo esc_html( $movie_count . ' ' . ( 1 === $movie_count ? 'Movie' : 'Movies' ) ); ?>
                        <span aria-hidden="true"> / </span>
                        <?php $show_count = (int) ( $counts['msc_show'] ?? 0 ); echo esc_html( $show_count . ' ' . ( 1 === $show_count ? 'TV Show' : 'TV Shows' ) ); ?>
                    </p>
                    <?php msc_screen_chips( $record ); ?>
                    <?php get_template_part( 'parts/timeline-links', null, array( 'timelines' => $timeline_links, 'link_to_header' => true ) ); ?>
                </div>
                <?php get_template_part( 'parts/amazon-affiliate', null, array( 'record' => $record ) ); ?>
            </div>
            <div class="franchise-poster">
                <?php echo Presentation::image( $record ); Attribution::collect_image( $record ); Attribution::collect_media( (array) ( $data['featured_image'] ?? array() ), $data['title'] ); ?>
            </div>
        </header>
        <?php if ( trim( wp_strip_all_tags( $data['content'] ?? '' ) ) ) { ?>
            <section class="franchise-overview reading-width">
                <h2>About this franchise</h2><div class="catalog-description"><?php echo msc_screen_overview( $record ); ?></div>
            </section>
        <?php } ?>

        <?php get_template_part( 'parts/franchise-titles', null, array( 'record' => $record, 'members' => $members ) ); ?>
        <?php get_template_part( 'parts/recent-articles', null, array( 'record' => $record ) ); ?>
    </article>
    <?php Attribution::collect( $record );
}
get_footer();
