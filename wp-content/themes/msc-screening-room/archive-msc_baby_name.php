<?php
use MSC\BabyNames;

$url = get_post_type_archive_link( BabyNames::TYPE );
$sources = msc_names_site_lists();
$stories = msc_names_local_stories( $sources );
$ref = msc_names_param( 'list' );
$origins = msc_names_origins();
$choices = array(
    'first' => array_combine( range( 'A', 'Z' ), range( 'A', 'Z' ) ),
    'length' => array( 2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6', 7 => '7', '8+' => '8+' ),
    'marks' => array( 'yes' => msc_names_text( 'With accents', 'Con acentos' ), 'no' => msc_names_text( 'Without accents', 'Sin acentos' ) ),
);
$labels = array(
    'first' => msc_names_text( 'First letter', 'Inicial' ), 'length' => msc_names_text( 'Letters', 'Letras' ),
    'marks' => msc_names_text( 'Spelling', 'Escritura' ),
);
$selected = array_intersect( array_keys( BabyNames::COLLECTIONS ), array_filter( (array) ( $_GET['bn_in'] ?? array() ), 'is_string' ) );
$orders = array( 'az' => 'A–Z', 'za' => 'Z–A', 'random' => msc_names_text( 'Random', 'Aleatorio' ) );
$sort = msc_names_param( 'sort' );
$filters = array(
    'bn_origin' => isset( $origins[ msc_names_param( 'origin' ) ] ) ? msc_names_param( 'origin' ) : '',
    'bn_meaning' => msc_names_param( 'meaning' ),
    'bn_q' => msc_names_param( 'q' ), 'bn_list' => isset( $sources[ $ref ] ) ? $ref : '',
    'bn_in' => array_values( $selected ), 'bn_sort' => isset( $orders[ $sort ] ) ? $sort : 'random',
);
if ( 'random' === $filters['bn_sort'] ) {
    $seed = filter_var( msc_names_param( 'seed' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 2147483647 ) ) );
    $filters['bn_seed'] = $seed ?: wp_rand( 1, 2147483647 );
}
foreach ( $choices as $field => $values ) {
    $param = msc_names_param( $field );
    $filters[ 'bn_' . $field ] = isset( $values[ $param ] ) ? $param : '';
}
$results = msc_names_find( $filters, (int) msc_names_param( 'page' ) );
$page = $results['page'];
get_header( null, array( 'section_layout' => true ) );
?>
<section class="bn" lang="<?php echo msc_names_text( 'en', 'es' ); ?>">
    <header class="bn-mast">
        <?php msc_names_moon(); ?>
        <h1><?php echo esc_html( msc_names_text( 'Baby names', 'Nombres para bebés' ) ); ?></h1>
        <?php if ( $stories ) : ?><a class="bn-link" href="#bn-stories"><?php echo esc_html( msc_names_text( 'Name guides', 'Guías de nombres' ) ); ?> ↓</a><?php endif; ?>
    </header>
    <?php msc_names_shared_list(); ?>
    <form id="bn-filter" class="bn-filter" action="<?php echo esc_url( $url ); ?>#bn-results" method="get">
        <?php if ( $filters['bn_list'] ) : ?>
            <input type="hidden" name="bn_list" value="<?php echo esc_attr( $ref ); ?>">
            <p class="bn-focus"><?php echo esc_html( $sources[ $ref ]['title'] ); ?>
                <a href="<?php echo esc_url( msc_names_url( array_diff_key( $filters, array( 'bn_list' => true ) ) ) ); ?>"><?php echo esc_html( msc_names_text( 'Remove list', 'Quitar lista' ) ); ?> ×</a>
            </p>
        <?php endif; ?>
        <div class="bn-query">
            <label class="bn-search"><?php msc_names_icon( 'search' ); ?><?php echo esc_html( msc_names_text( 'Name', 'Nombre' ) ); ?>
                <input name="bn_q" type="search" placeholder="Sofia, Sofía…" maxlength="80" value="<?php echo esc_attr( $filters['bn_q'] ); ?>">
            </label>
            <label><?php echo esc_html( msc_names_text( 'Origin', 'Origen' ) ); ?>
                <select name="bn_origin">
                    <option value=""><?php echo esc_html( msc_names_text( 'Any origin', 'Cualquiera' ) ); ?></option>
                    <?php foreach ( $origins as $origin => $label ) : ?>
                        <option value="<?php echo esc_attr( $origin ); ?>" <?php selected( $filters['bn_origin'], $origin ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?php echo esc_html( msc_names_text( 'Meaning', 'Significado' ) ); ?>
                <input name="bn_meaning" type="search" maxlength="80" placeholder="<?php echo esc_attr( msc_names_text( 'Love, light…', 'Luz, amor…' ) ); ?>" value="<?php echo esc_attr( $filters['bn_meaning'] ); ?>">
            </label>
        </div>
        <details class="bn-more-filters"<?php echo $selected || $filters['bn_first'] || $filters['bn_marks'] || $filters['bn_length'] ? ' open' : ''; ?>>
            <summary><?php msc_names_icon( 'filters' ); echo esc_html( msc_names_text( 'More filters', 'Más filtros' ) ); ?></summary>
            <div class="bn-controls">
                <?php foreach ( $choices as $field => $values ) : ?>
                    <label><?php echo esc_html( $labels[ $field ] ); ?>
                        <select name="bn_<?php echo esc_attr( $field ); ?>">
                            <option value=""><?php echo esc_html( msc_names_text( 'Any', 'Todas' ) ); ?></option>
                            <?php foreach ( $values as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters[ 'bn_' . $field ], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endforeach; ?>
            </div>
            <fieldset>
                <legend><?php echo esc_html( msc_names_text( 'Show names that appear in all selected collections', 'Mostrar nombres que aparecen en todas las colecciones elegidas' ) ); ?></legend>
                <div class="bn-pills">
                    <?php foreach ( BabyNames::COLLECTIONS as $en => $es ) : ?>
                        <label><input type="checkbox" name="bn_in[]" value="<?php echo esc_attr( $en ); ?>" <?php checked( in_array( $en, $selected, true ) ); ?>><span><?php echo esc_html( msc_names_text( $en, $es ) ); ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        </details>
        <div class="bn-actions">
            <button class="bn-button"><?php echo esc_html( msc_names_text( 'Search', 'Buscar' ) ); ?></button>
            <a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( msc_names_text( 'Reset', 'Restablecer' ) ); ?></a>
        </div>
    </form>
    <button hidden type="button" class="bn-button bn-skip-results"><?php echo esc_html( msc_names_text( 'Skip to name results', 'Saltar a los resultados' ) ); ?></button>
    <div class="bn-workspace">
        <?php msc_names_shortlist(); ?>
        <div id="bn-browse">
            <section class="bn-results" aria-labelledby="bn-results">
                <div class="bn-results-bar">
                    <h2 id="bn-results" tabindex="-1"><?php echo esc_html( number_format_i18n( $results['total'] ) . ' ' . ( 1 === $results['total'] ? msc_names_text( 'name', 'nombre' ) : msc_names_text( 'names', 'nombres' ) ) ); ?></h2>
                    <label><?php echo esc_html( msc_names_text( 'Order', 'Orden' ) ); ?>
                        <select name="bn_sort" form="bn-filter">
                            <?php foreach ( $orders as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['bn_sort'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <noscript><button form="bn-filter"><?php echo esc_html( msc_names_text( 'Apply', 'Aplicar' ) ); ?></button></noscript>
                </div>
                <?php if ( ! $results['total'] ) : ?>
                    <p><?php echo esc_html( msc_names_text( 'Try a shorter spelling or remove a filter.', 'Prueba con menos letras o quita un filtro.' ) ); ?></p>
                <?php endif; ?>
                <div class="bn-grid">
                    <?php foreach ( $results['groups'] as $group ) :
                        $multiple = count( $group ) > 1;
                        $choices_id = 'bn-choices-' . $group[0]->ID;
                        $meanings = array_unique( array_column( $group, 'meaning' ) );
                        $languages = msc_names_origin_parts( implode( ', ', array_column( $group, 'origin' ) ) );
                        ?>
                        <article class="bn-result">
                            <div class="bn-spelling">
                                <div>
                                    <h3><?php foreach ( $group as $index => $row ) :
                                        if ( $index ) { echo ', '; }
                                        ?><a href="<?php echo esc_url( get_permalink( $row->ID ) ); ?>"><?php echo esc_html( $row->post_title ); ?></a><?php
                                    endforeach; ?></h3>
                                    <?php if ( $languages ) : ?>
                                        <p class="bn-origin"><?php echo esc_html( implode( ', ', array_map( static fn( $o ) => $origins[ $o ] ?? $o, $languages ) ) ); ?></p>
                                    <?php endif; ?>
                                    <?php if ( count( $meanings ) === 1 ) : ?>
                                        <?php if ( $group[0]->meaning ) : ?><p class="bn-meaning"><?php echo esc_html( $group[0]->meaning ); ?></p><?php endif; ?>
                                    <?php else : ?>
                                        <?php foreach ( $group as $row ) :
                                            if ( ! $row->meaning ) { continue; }
                                            ?>
                                            <p class="bn-meaning"><?php echo esc_html( $row->meaning . ' (' . $row->post_title . ')' ); ?></p>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                <?php if ( $multiple ) : ?>
                                    <button type="button" hidden class="bn-choose" aria-expanded="false" aria-controls="<?php echo esc_attr( $choices_id ); ?>"
                                        aria-label="<?php echo esc_attr( msc_names_text( 'Choose a spelling to save', 'Elige cómo guardar el nombre' ) . ' · ' . implode( ', ', array_column( $group, 'post_title' ) ) ); ?>">
                                        <?php msc_names_icon( 'heart' ); ?>
                                    </button>
                                    <div class="bn-choices" id="<?php echo esc_attr( $choices_id ); ?>" hidden>
                                        <?php foreach ( $group as $row ) : ?>
                                            <?php msc_names_heart( $row->post_title, get_permalink( $row->ID ), true ); ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else : ?>
                                    <?php msc_names_save( $group[0]->ID ); ?>
                                <?php endif; ?>
                                <span hidden class="bn-pick"></span>
                            </div>
                            <p class="bn-letters"><?php echo esc_html( sprintf( msc_names_text( '%d letters', '%d letras' ), $group[0]->letters ) ); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if ( 'random' === $filters['bn_sort'] && $results['total'] > 1 ) :
                    // Keep the search criteria but start a fresh shuffle on page one.
                    $shuffle = $filters;
                    $shuffle['bn_seed'] = wp_rand( 1, 2147483647 );
                    ?>
                    <div class="bn-shuffle">
                        <a class="bn-button" href="<?php echo esc_url( msc_names_url( $shuffle ) . '#bn-results' ); ?>">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 5h2c6 0 8 14 14 14h2m-3-3 3 3-3 3M3 19h2c2 0 4-2 5-4m4-6c2-3 3-4 5-4h2m-3-3 3 3-3 3"/>
                            </svg>
                            <?php echo esc_html( msc_names_text( 'Shuffle names', 'Mezclar nombres' ) ); ?>
                        </a>
                    </div>
                <?php endif; ?>
                <?php if ( $results['pages'] > 1 ) : ?>
                    <nav class="bn-pages" aria-label="<?php echo esc_attr( msc_names_text( 'Name results', 'Resultados' ) ); ?>">
                        <?php foreach ( array_unique( array_merge( array( 1 ), range( max( 1, $page - 2 ), min( $results['pages'], $page + 2 ) ), array( $results['pages'] ) ) ) as $number ) : ?>
                            <a <?php if ( $page === $number ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( msc_names_url( $filters + array( 'bn_page' => $number ) ) . '#bn-results' ); ?>"><?php echo (int) $number; ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
            </section>
        </div>
    </div>
    <?php if ( $stories ) : ?>
        <h2 id="bn-stories"><?php echo esc_html( msc_names_text( 'Baby name guides', 'Guías de nombres' ) ); ?></h2>
        <div class="bn-grid bn-guides">
            <?php foreach ( $stories as $source_id => $id ) : ?>
                <article>
                    <a href="<?php echo esc_url( get_permalink( $id ) ); ?>"><?php echo get_the_post_thumbnail( $id, 'medium_large', array( 'alt' => '' ) ); ?><h3><?php echo esc_html( get_the_title( $id ) ); ?></h3></a>
                    <a class="bn-link" href="<?php echo esc_url( add_query_arg( 'bn_list', $source_id, $url ) ); ?>"><?php echo esc_html( msc_names_text( 'Explore these names', 'Explorar estos nombres' ) ); ?> →</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php get_footer( null, array( 'section_layout' => true ) ); ?>
