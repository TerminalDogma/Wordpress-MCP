<?php
use MSC\{BabyNames, Publications};

get_header( null, array( 'section_layout' => true ) );
while ( have_posts() ) :
    the_post();
    $url = get_post_type_archive_link( BabyNames::TYPE );
    $id = get_the_ID();
    if ( post_password_required() ) { echo get_the_password_form(); continue; }
    $spellings = msc_names_other_spellings( $id );
    $sources = msc_names_site_lists();
    $refs = array_intersect_key( $sources, array_flip( array_filter( (array) get_post_meta( $id, 'msc_name_lists', true ), 'is_string' ) ) );
    $notes = (array) get_post_meta( $id, 'msc_name_notes', true );
    $collections = array_intersect_key( BabyNames::COLLECTIONS, array_flip( array_filter( (array) get_post_meta( $id, 'msc_name_collections', true ), 'is_string' ) ) );
    $local = msc_names_local_stories( $sources );
    $brands = Publications::profiles();
    // Prefer published local copies and articles with a note for this name.
    $priority = static fn( $r ) => array( ! isset( $local[ $r ] ), ! isset( $notes[ $r ] ) );
    uksort( $refs, static fn( $a, $b ) => $priority( $a ) <=> $priority( $b ) );
    $batch = 5;
    $list_pages = (int) ceil( count( $refs ) / $batch );
    $list_page = max( 1, min( $list_pages, (int) msc_names_param( 'lists_page' ) ) );
    $list_page_url = static fn( $n ) => ( 1 === $n ? get_permalink( $id ) : add_query_arg( 'bn_lists_page', $n, get_permalink( $id ) ) ) . '#bn-lists';
    $facts = array(
        'meaning' => msc_names_text( 'Meaning', 'Significado' ), 'origin' => msc_names_text( 'Origin', 'Origen' ),
        'pronunciation' => msc_names_text( 'Pronunciation', 'Pronunciación' ), 'nicknames' => msc_names_text( 'Nicknames', 'Diminutivos' ),
    );
    ?>
    <article class="bn bn-profile" lang="<?php echo msc_names_text( 'en', 'es' ); ?>">
        <a class="bn-link" href="<?php echo esc_url( $url ); ?>">← <?php echo esc_html( msc_names_text( 'All baby names', 'Todos los nombres' ) ); ?></a>
        <div class="bn-workspace">
            <div class="bn-name-details">
                <div class="bn-hero">
                    <div>
                        <p class="bn-overline"><?php echo esc_html( msc_names_text( 'Baby names', 'Nombres para bebés' ) ); ?></p>
                        <h1 tabindex="-1"><?php the_title(); ?></h1>
                        <?php if ( $spellings ) : ?>
                            <p class="bn-other-spellings">
                                <?php echo esc_html( msc_names_text( 'Also spelled', 'También se escribe' ) ); ?>
                                <?php foreach ( $spellings as $spelling ) : ?>
                                    <a href="<?php echo esc_url( get_permalink( $spelling ) ); ?>"><?php echo esc_html( $spelling->post_title ); ?></a>
                                <?php endforeach; ?>
                            </p>
                        <?php endif; ?>
                        <?php if ( $collections ) : ?>
                            <div class="bn-pills">
                                <?php foreach ( $collections as $en => $es ) : ?>
                                    <a href="<?php echo esc_url( msc_names_url( array( 'bn_in' => array( $en ) ) ) ); ?>"><?php echo esc_html( msc_names_text( $en, $es ) ); ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <span hidden class="bn-pick"></span>
                    <?php msc_names_save( $id ); ?>
                </div>
                <?php msc_names_details( $id, $facts, msc_names_sources() ); ?>
                <?php if ( get_the_content() ) : ?><div class="prose"><?php the_content(); ?></div><?php endif; ?>
            </div>
            <?php msc_names_shortlist(); ?>
            <div id="bn-browse">
                <?php if ( $refs ) : ?>
                    <h2 id="bn-lists"><?php echo esc_html( sprintf( msc_names_text( 'Lists featuring %s', 'Listas que incluyen a %s' ), get_the_title() ) ); ?></h2>
                    <?php if ( $list_page > 1 ) : ?>
                        <a class="bn-link" href="<?php echo esc_url( $list_page_url( $list_page - 1 ) ); ?>">← <?php echo esc_html( msc_names_text( 'Previous lists', 'Listas anteriores' ) ); ?></a>
                    <?php endif; ?>
                    <div class="bn-citations">
                        <?php foreach ( array_slice( $refs, ( $list_page - 1 ) * $batch, $batch, true ) as $ref => $story ) :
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
                    <?php if ( $list_page < $list_pages ) : ?>
                        <a class="bn-more-lists" href="<?php echo esc_url( $list_page_url( $list_page + 1 ) ); ?>"><?php echo esc_html( msc_names_text( 'Show more lists', 'Ver más listas' ) ); ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </article>
<?php endwhile; get_footer( null, array( 'section_layout' => true ) ); ?>
