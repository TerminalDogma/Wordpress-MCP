<?php
$carousel = 'carousel' === $args['layout'];
$label = $args['label'];
$priority = ! empty( $args['priority'] );
$cards_id = wp_unique_id( 'dogtime-cards-' );
?>
<section class="wp-block-xwp-curated-content is-layout-<?php echo esc_attr( $args['layout'] ); ?> <?php echo $label ? 'has-title ' : ''; ?>dogtime-collection<?php echo $carousel ? ' is-style-spacing-medium-const has-scrolling' : ' is-style-spacing-huge'; ?>" <?php if ( $label ) : ?>aria-labelledby="<?php echo esc_attr( $cards_id ); ?>-title"<?php endif; ?>>
    <?php if ( $label ) : ?><h2 id="<?php echo esc_attr( $cards_id ); ?>-title" class="wp-block-xwp-curated-content__title is-style-heading-underlined"><?php echo esc_html( $label ); ?></h2><?php endif; ?>
    <?php if ( $carousel ) : ?>
        <div class="wp-block-xwp-curated-content__post-navigation wp-block-xwp-curated-content__scroll-wrapper" aria-label="<?php echo esc_attr( $label . ' navigation' ); ?>">
            <?php foreach ( array( -1 => 'left', 1 => 'right' ) as $direction => $side ) : ?>
                <button type="button" class="wp-block-xwp-curated-content__post-navigation-button wp-block-xwp-curated-content__scroll-button wp-block-xwp-curated-content__scroll-button--<?php echo esc_attr( $side ); ?>" data-dogtime-scroll="<?php echo esc_attr( $direction ); ?>" aria-controls="<?php echo esc_attr( $cards_id ); ?>" aria-label="<?php echo $direction < 0 ? 'Previous stories' : 'Next stories'; ?>">
                    <svg class="wp-block-xwp-curated-content__scroll-button-icon" width="9" height="14" viewBox="0 0 9 14" fill="none" aria-hidden="true"><path d="M1.5 0.75L7.75 7L1.5 13.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="wp-block-xwp-curated-content__cards wp-block-xwp-curated-content__scroll-row" id="<?php echo esc_attr( $cards_id ); ?>"<?php if ( $carousel ) : ?> tabindex="0" aria-label="<?php echo esc_attr( $label ); ?>"<?php endif; ?>>
        <?php foreach ( $args['posts'] as $card_post ) {
            $lead = $priority && has_post_thumbnail( $card_post );
            msc_dogtime_story( $card_post, true, $args['excerpt'], $lead );
            if ( $lead ) { $priority = false; }
        } ?>
    </div>
</section>
