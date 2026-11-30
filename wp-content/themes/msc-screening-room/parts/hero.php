<?php $r = $args['record']; $d = $r['data']; $label = $args['label']; ?>
<nav class="breadcrumbs" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a><span>/</span><a href="<?php echo esc_url( get_post_type_archive_link( $r['type'] ) ); ?>"><?php echo esc_html( \MSC\Schema::get( $r['type'] )['label'] ); ?></a><span>/</span><span><?php echo esc_html( $d['title'] ); ?></span></nav>
<section class="detail-hero <?php echo isset( \MSC\EntityCatalog::definitions()[ $r['type'] ] ) ? 'entity-hero ' : ''; ?>kind-<?php echo esc_attr( $r['type'] ); ?>"><div class="hero-art"><?php echo \MSC\Presentation::image( $r, 'detail-art' ); ?><?php echo \MSC\ReviewScores::badge( $r ); ?><?php echo \MSC\Attribution::collect_image( $r ); ?></div><div class="hero-copy">
    <div class="catalog-hero-info">
        <p class="eyebrow"><?php echo esc_html( $label ); ?></p><h1><?php echo esc_html( $d['title'] ); ?></h1><?php if ( ! empty( $d['original_title'] ) && $d['original_title'] !== $d['title'] ) { echo '<p class="original-title">' . esc_html( $d['original_title'] ) . '</p>'; } ?><div class="chips"><?php msc_screen_chips( $r ); ?></div><?php msc_screen_facts( $r, $args['facts'] ?? array() ); ?><?php if ( ! empty( $d['official_website'] ) ) { ?><a class="pill-button" href="<?php echo esc_url( $d['official_website'] ); ?>" target="_blank" rel="noopener">Official website <span class="arrow" aria-hidden="true"></span></a><?php } ?>
    </div>
    <?php get_template_part( 'parts/amazon-affiliate', null, array( 'record' => $r ) ); ?>
</div></section>
