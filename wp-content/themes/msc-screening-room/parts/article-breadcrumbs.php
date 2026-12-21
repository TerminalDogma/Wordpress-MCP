<?php
$section = $args['section'] ?? null;
$trail = array();
if ( $section ) {
    foreach ( array_reverse( get_ancestors( $section->term_id, 'category', 'taxonomy' ) ) as $id ) {
        $parent = get_category( $id );
        if ( $parent instanceof WP_Term ) { $trail[] = $parent; }
    }
    $trail[] = $section;
}
?>
<nav class="<?php echo msc_dogtime_site() ? 'dogtime-breadcrumbs' : 'breadcrumbs'; ?>" aria-label="Breadcrumb">
    <a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a>
    <?php foreach ( $trail as $term ) : ?>
        <span aria-hidden="true">/</span>
        <a href="<?php echo esc_url( get_category_link( $term ) ); ?>"><?php echo esc_html( $term->name ); ?></a>
    <?php endforeach; ?>
</nav>
