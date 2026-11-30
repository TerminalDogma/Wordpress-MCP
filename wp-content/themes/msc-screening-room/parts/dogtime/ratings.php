<?php
$ratings = $args['data']['breed_ratings'] ?? array();
if ( ! $ratings ) { return; }
$guides = json_decode( file_get_contents( get_template_directory() . '/assets/dogtime/trait-guides.json' ), true ) ?: array();
$group_fields = array( 'adaptability', 'health_grooming', 'friendliness', 'trainability', 'exercise' );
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
    <?php foreach ( $ratings as $index => $group ) : ?>
        <details class="xe-breed-accordion">
            <summary class="xe-breed-accordion__summary">
                <h2 class="xe-breed-accordion__summary-heading"><?php echo esc_html( $group['label'] ); ?></h2>
                <?php $stars( (int) ( $args['data'][ $group_fields[ $index ] ?? '' ] ?? $group['score'] ) ); ?>
                <span class="xe-expander" aria-hidden="true"></span>
            </summary>
            <ul class="xe-breed-characteristics-list">
                <?php foreach ( $group['traits'] as $trait_index => $trait ) :
                    $label = $trait['label'];
                    $score = ( 1 === $index && 0 === $trait_index ) ? ( $args['data']['shedding'] ?? $trait['score'] ) : $trait['score'];
                    ?>
                    <li class="xe-breed-characteristics-list__item">
                        <details class="xe-breed-accordion__item">
                            <summary class="xe-breed-accordion__item-summary">
                                <span class="xe-expander" aria-hidden="true"></span>
                                <h3 class="xe-breed-characteristics-list__heading"><?php echo esc_html( $label ); ?></h3>
                                <?php $stars( (int) $score ); ?>
                            </summary>
                            <div class="xe-breed-characteristics-list__item-description"><?php echo wp_kses_post( $guides[ $label ] ?? '' ); ?></div>
                        </details>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endforeach; ?>
</div>
