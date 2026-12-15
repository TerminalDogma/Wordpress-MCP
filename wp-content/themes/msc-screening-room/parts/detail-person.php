<?php $r = $args['record']; get_template_part( 'parts/hero', null, array( 'record' => $r, 'label' => 'Person', 'facts' => array( 'country' => 'Country', 'birth_date' => 'Birth date' ) ) );
get_template_part( 'parts/story', null, array( 'record' => $r, 'facts' => array( 'country' => 'Country', 'birth_date' => 'Birth date' ) ) ); ?>
<?php $page = msc_collection_page( 'filmography_page' ); $size = 24;
$credits = \MSC\Presentation::filmography( $r['uuid'], ( $page - 1 ) * $size, $size + 1 ); ?>
<section class="filmography" id="filmography">
    <div class="section-heading"><h2>Filmography</h2></div>
    <?php if ( $credits ) : ?>
        <div class="filmography-grid">
            <?php foreach ( array_slice( $credits, 0, $size ) as $credit ) { \MSC\Presentation::card( $credit, true ); } ?>
        </div>
    <?php else : ?>
        <p class="empty-state">No published Movies, TV Shows or Episodes are linked to this Person.</p>
    <?php endif; ?>
    <?php msc_linked_titles_pager( 'filmography', 'filmography_page', $page, count( $credits ) > $size ); ?>
</section>
<?php get_template_part( 'parts/recent-articles', null, $args ); ?>
