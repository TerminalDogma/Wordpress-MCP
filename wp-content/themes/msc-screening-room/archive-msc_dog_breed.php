<?php
use MSC\DogBreeds;
get_header();
$url = get_post_type_archive_link( DogBreeds::TYPE );
$groups = \MSC\Schema::get( DogBreeds::TYPE )['fields']['breed_group']['options'] ?? array();
$search = msc_dogtime_filter( 'breed_q' );
$group = msc_dogtime_filter( 'breed_group' );
?>
<header class="dog-page-heading">
    <h1>Dog Breeds</h1>
    <p>Compare size, temperament, exercise needs and everyday care across breed profiles.</p>
</header>
<form class="dog-breed-search dog-directory-search" action="<?php echo esc_url( $url ); ?>" method="get">
    <div><label for="dog-breed-name">Breed name</label><input type="search" id="dog-breed-name" name="breed_q" value="<?php echo esc_attr( $search ); ?>" placeholder="Search by name"></div>
    <div><label for="dog-breed-group">Breed group</label><select id="dog-breed-group" name="breed_group"><option value="">All groups</option><?php foreach ( $groups as $option ) : ?><option value="<?php echo esc_attr( $option ); ?>" <?php selected( $group, $option ); ?>><?php echo esc_html( $option ); ?></option><?php endforeach; ?></select></div>
    <button type="submit">Find breeds</button>
    <?php if ( $search || $group ) : ?><a href="<?php echo esc_url( $url ); ?>">Clear filters</a><?php endif; ?>
</form>
<?php if ( have_posts() ) : ?>
    <p class="dog-directory-count"><?php printf( esc_html( _n( '%s breed', '%s breeds', $wp_query->found_posts ) ), esc_html( number_format_i18n( $wp_query->found_posts ) ) ); ?></p>
    <div class="dog-breed-grid dog-directory-grid">
        <?php while ( have_posts() ) { the_post(); msc_dogtime_breed_card( get_post() ); } ?>
    </div>
    <?php the_posts_pagination(); ?>
<?php else : ?>
    <p class="dog-empty">No breeds match those filters.</p>
<?php endif; ?>
<?php get_footer(); ?>
