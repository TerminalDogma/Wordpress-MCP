<?php
use MSC\DogBreeds;

/** The sign specifies which end of the five-star scale fits the preference. */
function msc_dogtime_preferences(): array {
    return array(
        'At home' => array(
            'apartment_living' => array( 'Apartment living', 1 ),
            'first_time_owners' => array( 'First-time owner', 1 ),
            'time_alone' => array( 'Tolerates time alone', 1 ),
            'barking_howling' => array( 'Less barking', -1 ),
        ),
        'Family & friends' => array(
            'kid_friendliness' => array( 'Good with kids', 1 ),
            'dog_friendliness' => array( 'Good with dogs', 1 ),
            'playfulness' => array( 'Playful', 1 ),
            'ease_of_training' => array( 'Easy to train', 1 ),
        ),
        'Daily life' => array(
            'shedding' => array( 'Less shedding', -1 ),
            'prey_drive' => array( 'Low prey drive', -1 ),
            'heat_tolerance' => array( 'Hot weather', 1 ),
            'cold_tolerance' => array( 'Cold weather', 1 ),
        ),
    );
}

/** Read just the selected effective site fields, without loading every article and its full meta cache. */
function msc_dogtime_matches( array $criteria, string $size ): array {
    global $wpdb;
    if ( ! $criteria && ! $size ) { return array(); }
    $keys = array_intersect_key( DogBreeds::rating_fields(), $criteria );
    $meta = array_merge( array( 'msc_size', 'msc_breed_ratings' ), array_map( static fn( $name ) => 'msc_' . $name, array_keys( $keys ) ) );
    $placeholders = implode( ',', array_fill( 0, count( $meta ), '%s' ) );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT p.ID, m.meta_key, m.meta_value
         FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
         WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password=''
         AND m.meta_key IN ($placeholders) ORDER BY p.post_title, p.ID",
        array_merge( array( DogBreeds::TYPE ), $meta )
    ) );
    $profiles = array();
    foreach ( $rows as $row ) {
        $profiles[ $row->ID ][ substr( $row->meta_key, 4 ) ] = maybe_unserialize( $row->meta_value );
    }

    $matches = array();
    foreach ( $profiles as $id => $data ) {
        if ( $size && $size !== ( $data['size'] ?? '' ) ) { continue; }
        // Older profiles have a rating snapshot and empty projected fields. Respect explicit blanks saved later.
        if ( ! empty( $data['breed_ratings'] ) ) {
            $baseline = get_post_meta( $id, '_msc_baseline', true );
            foreach ( $keys as $name => $field ) {
                if ( '' === ( $data[ $name ] ?? null ) && ! isset( $baseline[ $name ] ) ) { unset( $data[ $name ] ); }
            }
            $data = DogBreeds::with_rating_defaults( $data );
        }
        $hits = $total = 0;
        $cells = array();
        foreach ( $criteria as $key => list( $label, $direction ) ) {
            $rating = (int) ( $data[ $key ] ?? 0 );
            if ( $rating < 1 || $rating > 5 ) { continue; }
            $score = $direction > 0 ? $rating : 6 - $rating;
            $hit = $score >= 4;
            $cells[ $key ] = compact( 'rating', 'hit' );
            $hits += (int) $hit;
            $total += $score;
        }
        if ( $criteria && ! $hits ) { continue; }
        $matches[] = array( 'id' => $id, 'size' => $data['size'] ?? '', 'hits' => $hits, 'total' => $total, 'cells' => $cells );
    }
    // Stable sorting leaves ties in the directory's alphabetical order.
    usort( $matches, static fn( $a, $b ) => ( $b['hits'] <=> $a['hits'] ) ?: ( $b['total'] <=> $a['total'] ) );
    return $matches;
}
