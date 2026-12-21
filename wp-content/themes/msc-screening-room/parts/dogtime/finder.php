<?php
use MSC\DogBreeds;
use MSC\Schema;

$url = $args['url'];
$groups = msc_dogtime_preferences();
$chosen = array();
$query = array( 'find_breeds' => '1' );
foreach ( $groups as $options ) {
    foreach ( $options as $key => $option ) {
        if ( '1' === msc_dogtime_filter( 'fit_' . $key ) ) {
            $chosen[ $key ] = $option;
            $query[ 'fit_' . $key ] = '1';
        }
    }
}
$sizes = Schema::get( DogBreeds::TYPE )['fields']['size']['options'] ?? array();
$size = msc_dogtime_filter( 'fit_size' );
if ( ! in_array( $size, $sizes, true ) ) { $size = ''; }
if ( $size ) { $query['fit_size'] = $size; }
$activity = msc_dogtime_filter( 'fit_activity' );
if ( in_array( $activity, array( 'low', 'high' ), true ) ) {
    $chosen['exercise_requirement'] = 'low' === $activity ? array( 'Less exercise', -1 ) : array( 'More exercise', 1 );
    $query['fit_activity'] = $activity;
}
$matches = msc_dogtime_matches( $chosen, $size );
$count = count( $matches );
$per_page = 6;
$pages = (int) ceil( $count / $per_page );
$page = max( 1, min( $pages, (int) msc_dogtime_filter( 'fit_page' ) ) );
$offset = ( $page - 1 ) * $per_page;
?>
<section class="dog-finder" id="breed-finder" aria-labelledby="breed-finder-heading">
    <div class="dog-finder-top">
        <h2 id="breed-finder-heading">Find your dog breed</h2>
        <a href="#breed-filters">Browse all breeds A–Z ↓</a>
    </div>
    <p>Choose what matters to you. Compare breeds by how many of your preferences they meet.</p>
    <form action="<?php echo esc_url( $url . '#breed-matches' ); ?>" method="get">
        <input type="hidden" name="find_breeds" value="1">
        <div class="dog-finder-options">
            <?php foreach ( $groups as $group => $options ) : ?>
                <fieldset>
                    <legend><?php echo esc_html( $group ); ?></legend>
                    <?php foreach ( $options as $key => list( $label ) ) : ?>
                        <label><input type="checkbox" name="fit_<?php echo esc_attr( $key ); ?>" value="1" <?php checked( isset( $chosen[ $key ] ) ); ?>><?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
        </div>
        <div class="dog-finder-controls">
            <label>Size
                <select name="fit_size">
                    <option value="">Any size</option>
                    <?php foreach ( $sizes as $option ) : ?><option <?php selected( $size, $option ); ?>><?php echo esc_html( $option ); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Exercise needs
                <select name="fit_activity">
                    <option value="">Any activity level</option>
                    <option value="low" <?php selected( $activity, 'low' ); ?>>Less exercise</option>
                    <option value="high" <?php selected( $activity, 'high' ); ?>>More exercise</option>
                </select>
            </label>
            <button type="submit">Show matches</button>
            <a href="<?php echo esc_url( $url . '#breed-finder' ); ?>">Reset</a>
        </div>
    </form>
    <?php if ( $chosen || $size || msc_dogtime_filter( 'find_breeds' ) ) : ?>
        <div class="dog-results" id="breed-matches" tabindex="-1">
            <?php if ( ! $chosen && ! $size ) : ?>
                <p>Choose a trait, size or exercise level to find matches.</p>
            <?php elseif ( ! $count ) : ?>
                <p>No breeds match those choices. Try another size or change a preference.</p>
            <?php else : ?>
                <div class="dog-finder-top">
                    <h3><?php echo $chosen ? 'Your closest matches' : esc_html( $size . ' breeds' ); ?></h3>
                    <span><?php echo esc_html( sprintf( '%d–%d of %d', $offset + 1, min( $count, $offset + $per_page ), $count ) ); ?></span>
                </div>
                <?php if ( $chosen ) : ?>
                    <p>✓ marks a match. Look for 1–2 stars for less barking, shedding, prey drive or exercise, and 4–5 for other preferences. Unrated traits don’t count as matches.<?php if ( $size ) { echo esc_html( " Showing only breeds listed as $size." ); } ?></p>
                <?php endif; ?>
                <div class="dog-matrix" tabindex="0" role="region" aria-label="Compare breeds">
                    <table>
                        <caption class="screen-reader-text">Breed ratings out of five for your selected traits</caption>
                        <thead><tr>
                            <th scope="col">Breed</th>
                            <th scope="col"><?php echo $chosen ? 'Matches' : 'Size'; ?></th>
                            <?php foreach ( $chosen as list( $label ) ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?>
                        </tr></thead>
                        <tbody>
                            <?php foreach ( array_slice( $matches, $offset, $per_page ) as $match ) :
                                $breed = get_post( $match['id'] );
                                if ( ! $breed || 'publish' !== $breed->post_status || $breed->post_password ) { continue; }
                                ?>
                                <tr>
                                    <th scope="row"><a href="<?php echo esc_url( get_permalink( $breed ) ); ?>"><?php echo msc_dogtime_photo( $breed, 'thumbnail', false, true ); ?><?php echo esc_html( get_the_title( $breed ) ); ?></a></th>
                                    <td class="dog-score"><?php echo esc_html( $chosen ? $match['hits'] . ' of ' . count( $chosen ) : $match['size'] ); ?></td>
                                    <?php foreach ( $chosen as $key => list( $label ) ) :
                                        $cell = $match['cells'][ $key ] ?? null;
                                        ?>
                                        <td><span class="dog-cell-label" aria-hidden="true"><?php echo esc_html( $label ); ?></span>
                                            <span<?php if ( ! empty( $cell['hit'] ) ) { echo ' class="dog-hit"'; } ?>>
                                                <?php if ( ! empty( $cell['hit'] ) ) : ?><span aria-hidden="true">✓ </span><span class="screen-reader-text">Match, </span><?php endif; ?><?php echo $cell ? (int) $cell['rating'] . '/5' : 'Unrated'; ?>
                                            </span>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ( $pages > 1 ) : ?>
                    <nav aria-label="Breed match pages">
                        <?php foreach ( array( -1 => 'Previous matches', 1 => 'Next matches' ) as $delta => $label ) :
                            if ( $page + $delta < 1 || $page + $delta > $pages ) { continue; }
                            ?><a href="<?php echo esc_url( add_query_arg( $query + array( 'fit_page' => $page + $delta ), $url ) . '#breed-matches' ); ?>"><?php echo esc_html( $label ); ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
            <a href="#breed-finder">Edit preferences ↑</a>
        </div>
    <?php endif; ?>
</section>
