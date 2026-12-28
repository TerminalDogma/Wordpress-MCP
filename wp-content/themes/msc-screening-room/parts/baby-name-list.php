<?php
$filter = array( 'bn_list' => $args['ref'] );
$matches = msc_names_find( $filter, 1, 100 );
if ( ! $matches['total'] ) { return; }
?>
<aside class="bn bn-article">
    <h2><?php echo esc_html( msc_names_text( 'Names in this guide', 'Nombres de esta guía' ) ); ?></h2>
    <div class="bn-pills">
        <?php foreach ( $matches['rows'] as $name ) : ?>
            <a href="<?php echo esc_url( get_permalink( $name->ID ) ); ?>"><?php echo esc_html( $name->post_title ); ?></a>
        <?php endforeach; ?>
    </div>
    <a class="bn-link" href="<?php echo esc_url( msc_names_url( $filter ) ); ?>"><?php echo esc_html( msc_names_text( 'Filter and compare these names', 'Filtrar y comparar estos nombres' ) ); ?> →</a>
</aside>
