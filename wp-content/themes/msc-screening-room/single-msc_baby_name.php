<?php
use MSC\{BabyNames, Publications};

get_header( null, array( 'section_layout' => true ) );
while ( have_posts() ) :
    the_post();
    $url = get_post_type_archive_link( BabyNames::TYPE );
    $id = get_the_ID();
    if ( post_password_required() ) { echo get_the_password_form(); continue; }
    $sources = msc_names_sources();
    $refs = array_intersect_key( $sources, array_flip( array_filter( (array) get_post_meta( $id, 'msc_name_lists', true ), 'is_string' ) ) );
    $notes = (array) get_post_meta( $id, 'msc_name_notes', true );
    $collections = array_intersect_key( BabyNames::COLLECTIONS, array_flip( array_filter( (array) get_post_meta( $id, 'msc_name_collections', true ), 'is_string' ) ) );
    $local = msc_names_local_stories( $sources );
    $site = msc_network_homepage_identity();
    $brands = Publications::profiles();
    // Surface the current publication's own articles before linking out to the other lists.
    $priority = static fn( $r ) => array( ! isset( $local[ $r ] ), $sources[ $r ]['site'] !== $site, ! isset( $notes[ $r ] ) );
    uksort( $refs, static fn( $a, $b ) => $priority( $a ) <=> $priority( $b ) );
    $facts = array(
        'meaning' => msc_names_text( 'Meaning', 'Significado' ), 'origin' => msc_names_text( 'Origin', 'Origen' ),
        'pronunciation' => msc_names_text( 'Pronunciation', 'Pronunciación' ), 'nicknames' => msc_names_text( 'Nicknames', 'Diminutivos' ),
    );
    ?>
    <article class="bn bn-profile" lang="<?php echo msc_names_text( 'en', 'es' ); ?>">
        <a class="bn-link" href="<?php echo esc_url( $url ); ?>">← <?php echo esc_html( msc_names_text( 'All baby names', 'Todos los nombres' ) ); ?></a>
        <div class="bn-hero">
            <div>
                <p class="bn-overline"><?php echo esc_html( msc_names_text( 'Baby names', 'Nombres para bebés' ) ); ?></p>
                <h1><?php the_title(); ?></h1>
                <?php if ( $collections ) : ?>
                    <div class="bn-pills">
                        <?php foreach ( $collections as $en => $es ) : ?>
                            <a href="<?php echo esc_url( msc_names_url( array( 'bn_in' => array( $en ) ) ) ); ?>"><?php echo esc_html( msc_names_text( $en, $es ) ); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php msc_names_save( $id ); ?>
        </div>
        <?php msc_names_shortlist(); ?>
        <?php foreach ( $facts as $key => $label ) :
            $value = get_post_meta( $id, 'msc_' . $key, true );
            if ( $value ) : ?>
                <p><strong><?php echo esc_html( $label ); ?></strong> · <?php echo esc_html( $value ); ?></p>
            <?php endif;
        endforeach; ?>
        <?php if ( get_the_content() ) : ?><div class="prose"><?php the_content(); ?></div><?php endif; ?>
        <?php if ( $refs ) : ?>
            <h2><?php echo esc_html( sprintf( msc_names_text( 'Lists featuring %s', 'Listas que incluyen a %s' ), get_the_title() ) ); ?></h2>
            <div class="bn-citations">
                <?php foreach ( $refs as $ref => $story ) :
                    $href = isset( $local[ $ref ] ) ? get_permalink( $local[ $ref ] ) : $story['url'];
                    ?>
                    <article>
                        <?php if ( isset( $local[ $ref ] ) ) { echo get_the_post_thumbnail( $local[ $ref ], 'medium', array( 'alt' => '' ) ); } ?>
                        <div>
                            <p class="bn-overline"><?php echo esc_html( $brands[ $story['site'] ]['name'] ); ?></p>
                            <h3><a href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $story['title'] ); ?> <?php echo isset( $local[ $ref ] ) ? '' : '↗'; ?></a></h3>
                            <?php if ( ! empty( $notes[ $ref ] ) && is_string( $notes[ $ref ] ) ) : ?>
                                <blockquote cite="<?php echo esc_url( $story['url'] ); ?>"><?php echo esc_html( $notes[ $ref ] ); ?></blockquote>
                            <?php endif; ?>
                            <a class="bn-link" href="<?php echo esc_url( msc_names_url( array( 'bn_list' => $ref ) ) ); ?>"><?php echo esc_html( msc_names_text( 'Compare names on this list', 'Comparar nombres de esta lista' ) ); ?> →</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
<?php endwhile; get_footer( null, array( 'section_layout' => true ) ); ?>
