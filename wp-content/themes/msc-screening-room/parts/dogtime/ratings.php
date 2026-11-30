<?php
use MSC\DogBreeds;

$scores = array_filter( array_intersect_key( $args['data'], DogBreeds::rating_fields() ), 'is_numeric' );
if ( ! $scores ) { return; }
$guides = json_decode( file_get_contents( get_template_directory() . '/assets/dogtime/trait-guides.json' ), true ) ?: array();
$stars = static function ( int $score ): void {
    $score = min( 5, max( 0, $score ) );
    ?>
    <span class="xe-breed-star-rating">
        <span class="screen-reader-text"><?php printf( '%d out of 5', $score ); ?></span>
        <?php for ( $i = 0; $i < 5; ++$i ) : ?><span class="xe-breed-star<?php echo $i < $score ? ' xe-breed-star--selected' : ''; ?>" aria-hidden="true"> ★ </span><?php endfor; ?>
    </span>
    <?php
};
?>
<div class="xe-breed-card">
    <?php foreach ( DogBreeds::RATING_GROUPS as $key => list( $label, $traits ) ) :
        $rated_traits = array_intersect_key( $traits, $scores );
        if ( ! isset( $scores[ $key ] ) && ! $rated_traits ) { continue; }
        ?>
        <details class="xe-breed-accordion">
            <summary class="xe-breed-accordion__summary">
                <h2 class="xe-breed-accordion__summary-heading"><?php echo esc_html( $label ); ?></h2>
                <?php if ( isset( $scores[ $key ] ) ) { $stars( (int) $scores[ $key ] ); } ?>
                <?php if ( $rated_traits ) : ?><span class="xe-expander" aria-hidden="true"></span><?php endif; ?>
            </summary>
            <?php if ( $rated_traits ) : ?>
                <ul class="xe-breed-characteristics-list">
                    <?php foreach ( $rated_traits as $trait => $trait_label ) : ?>
                        <li class="xe-breed-characteristics-list__item">
                            <details class="xe-breed-accordion__item">
                                <summary class="xe-breed-accordion__item-summary">
                                    <span class="xe-expander" aria-hidden="true"></span>
                                    <h3 class="xe-breed-characteristics-list__heading"><?php echo esc_html( $trait_label ); ?></h3>
                                    <?php $stars( (int) $scores[ $trait ] ); ?>
                                </summary>
                                <div class="xe-breed-characteristics-list__item-description"><?php echo wp_kses_post( $guides[ $trait_label ] ?? '' ); ?></div>
                            </details>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
</div>
