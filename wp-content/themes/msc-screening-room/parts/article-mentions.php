<?php
use MSC\{ArticleMentions, Attribution, Presentation};

$records = ArticleMentions::for_post( $args['post'] );
if ( ! $records ) { return; }
$types = array_unique( array_column( $records, 'type' ) );
$mixed = count( $types ) > 1;
$label = $mixed ? 'Media Mentioned' : ( 'msc_movie' === reset( $types ) ? 'Movies Mentioned' : 'TV Shows Mentioned' );
$heading = wp_unique_id( 'article-mentions-heading-' );
?>
<section class="article-mentions" aria-labelledby="<?php echo esc_attr( $heading ); ?>">
    <h2 id="<?php echo esc_attr( $heading ); ?>"><?php echo esc_html( $label ); ?></h2>
    <ul>
        <?php foreach ( $records as $record ) :
            $data = $record['data'];
            $year = substr( $data['release_date'] ?? $data['premiere_date'] ?? '', 0, 4 );
            $details = array_filter( array( $mixed ? ArticleMentions::TYPES[ $record['type'] ] : '', $year ) );
            ?>
            <li>
                <a href="<?php echo esc_url( Presentation::url( $record ) ); ?>">
                    <div class="article-mention-poster" aria-hidden="true">
                        <?php echo Presentation::image( $record, 'article-mention-art', 'medium' ); ?>
                    </div>
                    <span class="article-mention-copy">
                        <strong><?php echo esc_html( Presentation::text( $data['title'] ) ); ?></strong>
                        <?php if ( $details ) : ?><small><?php echo esc_html( implode( ' · ', $details ) ); ?></small><?php endif; ?>
                    </span>
                    <span class="article-mention-arrow" aria-hidden="true">→</span>
                </a>
                <?php Attribution::collect_image( $record ); ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
