<?php
use MSC\{Attribution, Franchises, Presentation, ReviewScores};

$members = $args['members'] ?? Franchises::members( $args['record'] );
$titles_per_page = 8;
$title_pages = (int) ceil( count( $members ) / $titles_per_page );
$title_page = min( max( 1, $title_pages ), msc_collection_page( 'franchise_titles_page' ) );
$title_offset = ( $title_page - 1 ) * $titles_per_page;
?>
<section class="franchise-collection franchise-titles" id="franchise-titles" data-catalog-collection aria-labelledby="franchise-titles-heading">
    <div class="section-heading"><h2 id="franchise-titles-heading">Movies and TV Shows</h2><span>Release order</span></div>
    <?php if ( $members ) { ?>
        <ol class="franchise-grid" start="<?php echo $title_offset + 1; ?>" data-collection-items>
            <?php foreach ( array_slice( $members, $title_offset, $titles_per_page, true ) as $index => $member ) {
                $date = $member['franchise_date'];
                $url = Presentation::url( $member );
                ?>
                <li><article class="franchise-title">
                    <a class="franchise-title-art" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( $member['data']['title'] ); ?>">
                        <?php echo Presentation::image( $member, '', 'medium_large' ); echo ReviewScores::badge( $member ); ?>
                        <span class="franchise-position" aria-hidden="true"><?php echo esc_html( str_pad( $index + 1, 2, '0', STR_PAD_LEFT ) ); ?></span>
                    </a>
                    <div class="franchise-title-copy">
                        <p class="eyebrow"><?php echo 'msc_movie' === $member['type'] ? 'Movie' : 'TV Show'; ?><?php if ( $date ) { ?> · <time datetime="<?php echo esc_attr( $date ); ?>"><?php echo esc_html( substr( $date, 0, 4 ) ); ?></time><?php } ?></p>
                        <h3><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $member['data']['title'] ); ?></a></h3>
                    </div>
                </article></li>
                <?php Attribution::collect_image( $member );
            } ?>
        </ol>
    <?php } else { ?><p>Titles will appear here when published.</p><?php } ?>
    <?php get_template_part( 'parts/collection-pagination', null, array(
        'id' => 'franchise-titles', 'key' => 'franchise_titles_page', 'page' => $title_page, 'pages' => $title_pages, 'label' => 'titles',
    ) ); ?>
</section>
