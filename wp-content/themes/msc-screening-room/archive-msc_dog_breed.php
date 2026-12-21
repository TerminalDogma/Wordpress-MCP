<?php
use MSC\DogBreeds;

get_header();
$url = get_post_type_archive_link( DogBreeds::TYPE );
$groups = \MSC\Schema::get( DogBreeds::TYPE )['fields']['breed_group']['options'] ?? array();
$filter = array_filter( array( 'breed_q' => msc_dogtime_filter( 'breed_q' ), 'breed_group' => msc_dogtime_filter( 'breed_group' ) ) );
$letter = strtoupper( msc_dogtime_filter( 'breed_letter' ) );
$trending = msc_dogtime_stories( 'dog-news', 4 );
?>
<div class="is-style-spacing-huge alignwide">
    <h1 class="wp-block-heading has-text-align-center">Dog Breeds</h1>
    <?php get_template_part( 'parts/dogtime/finder', null, compact( 'url' ) ); ?>
    <div class="dogtime-directory-intro entry-content wp-block-post-content">
        <?php echo wp_kses_post( file_get_contents( get_template_directory() . '/assets/dogtime/directory-intro.html' ) ); ?>
    </div>
</div>
<div class="alignwide is-style-spacing-huge">
    <h2 class="wp-block-heading" id="breed-filters">Browse Dog Breeds A-Z:</h2>
    <div class="wp-block-columns dogtime-columns">
        <div class="wp-block-column dogtime-main-column">
            <nav class="dogtime-letters" aria-label="Filter breeds by initial">
                <?php foreach ( array_merge( array( '' ), range( 'A', 'Z' ) ) as $initial ) : ?>
                    <a href="<?php echo esc_url( add_query_arg( $filter + array_filter( array( 'breed_letter' => $initial ) ), $url ) . '#breed-filters' ); ?>"<?php if ( $letter === $initial ) { echo ' aria-current="true"'; } ?>><?php echo esc_html( $initial ?: 'All' ); ?></a>
                <?php endforeach; ?>
            </nav>
            <form class="dogtime-breed-search" action="<?php echo esc_url( $url . '#breed-filters' ); ?>" method="get">
                <?php if ( $letter ) : ?><input type="hidden" name="breed_letter" value="<?php echo esc_attr( $letter ); ?>"><?php endif; ?>
                <label><span class="screen-reader-text">Breed name</span><input type="search" name="breed_q" value="<?php echo esc_attr( $filter['breed_q'] ?? '' ); ?>" placeholder="Search breed names"></label>
                <label><span class="screen-reader-text">Breed group</span><select name="breed_group"><option value="">All breed groups</option><?php foreach ( $groups as $option ) : ?><option value="<?php echo esc_attr( $option ); ?>" <?php selected( $filter['breed_group'] ?? '', $option ); ?>><?php echo esc_html( $option ); ?></option><?php endforeach; ?></select></label>
                <div class="wp-block-button"><button type="submit" class="wp-block-button__link">Find breeds</button></div>
                <?php if ( $filter || $letter ) : ?><a href="<?php echo esc_url( $url . '#breed-filters' ); ?>">Clear filters</a><?php endif; ?>
            </form>
            <?php if ( have_posts() ) : ?>
                <div class="wp-block-xwp-curated-content is-layout-3-columns">
                    <div class="wp-block-xwp-curated-content__cards" id="dogtime-directory-cards">
                        <?php while ( have_posts() ) { the_post(); msc_dogtime_breed_card( get_post() ); } ?>
                    </div>
                </div>
                <div class="wp-block-buttons dogtime-directory-pagination">
                    <?php if ( $previous = get_previous_posts_page_link() ) : ?><a href="<?php echo esc_url( $previous . '#breed-filters' ); ?>">Previous breeds</a><?php endif; ?>
                    <div class="wp-block-button" data-dogtime-more>
                        <?php if ( $next = get_next_posts_page_link() ) : ?><a class="wp-block-button__link" href="<?php echo esc_url( $next . '#breed-filters' ); ?>">More Dog Breeds</a><?php endif; ?>
                    </div>
                </div>
            <?php else : ?>
                <p>No breeds match those filters.</p>
            <?php endif; ?>
        </div>
        <aside class="wp-block-column dogtime-side-column"><?php msc_dogtime_collection( 'Trending', $trending, '1-column' ); ?></aside>
    </div>
</div>
<?php get_footer(); ?>
