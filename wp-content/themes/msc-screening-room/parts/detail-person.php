<?php $r = $args['record']; get_template_part( 'parts/hero', null, array( 'record' => $r, 'label' => 'Person', 'facts' => array( 'country' => 'Country', 'birth_date' => 'Birth date' ) ) );
get_template_part( 'parts/story', null, array( 'record' => $r, 'facts' => array( 'country' => 'Country', 'birth_date' => 'Birth date' ) ) ); ?>
<?php $credits = \MSC\Presentation::filmography( $r['uuid'] ); ?>
<section class="filmography">
    <div class="section-heading"><h2>Filmography</h2></div>
    <?php if ( $credits ) : ?>
        <div class="filmography-grid">
            <?php foreach ( $credits as $credit ) { \MSC\Presentation::card( $credit, true ); } ?>
        </div>
    <?php else : ?>
        <p class="empty-state">No published Movies, TV Shows or Episodes are linked to this Person.</p>
    <?php endif; ?>
</section>
<?php get_template_part( 'parts/recent-articles', null, $args ); ?>
