<?php
use MSC\DogBreeds;

$scores = $args['scores'];
$labels = array(
    'health_grooming' => 'Health and grooming',
    'friendliness' => 'Friendliness',
    'first_time_owners' => 'First-time owners',
    'time_alone' => 'Tolerance for time alone',
    'large_size' => 'Size',
    'kid_friendliness' => 'Good with children',
    'dog_friendliness' => 'Good with other dogs',
    'barking_howling' => 'Barking or howling',
    'exercise_requirement' => 'Amount of exercise',
);
?>
<aside class="dogtime-breed-preview-ratings" id="ratings" aria-labelledby="breed-ratings-title">
    <h2 id="breed-ratings-title">Breed ratings</h2>
    <p>Scores describe breed tendencies. Individual dogs vary.</p>
    <?php foreach ( DogBreeds::RATING_GROUPS as $key => list( $label, $traits ) ) :
        $rated = array_intersect_key( $traits, $scores );
        if ( ! $rated && ! isset( $scores[ $key ] ) ) { continue; }
        $group_label = $labels[ $key ] ?? ucfirst( $label );
        $score = (int) ( $scores[ $key ] ?? 0 );
        ?>
        <?php if ( $rated ) : ?>
            <details name="dogtime-preview-ratings">
                <summary>
                    <span><?php echo esc_html( $group_label ); ?></span>
                    <?php if ( $score ) : ?><span class="dogtime-preview-score"><?php echo esc_html( $score ); ?>/5</span><?php endif; ?>
                </summary>
                <dl>
                    <?php foreach ( $rated as $trait => $description ) : ?>
                        <div>
                            <dt><?php echo esc_html( $labels[ $trait ] ?? ucfirst( str_replace( '_', ' ', $trait ) ) ); ?></dt>
                            <dd><?php echo esc_html( (int) $scores[ $trait ] ); ?>/5</dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </details>
        <?php else : ?>
            <div class="dogtime-preview-solo-score">
                <span><?php echo esc_html( $group_label ); ?></span>
                <span class="dogtime-preview-score"><?php echo esc_html( $score ); ?>/5</span>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</aside>
