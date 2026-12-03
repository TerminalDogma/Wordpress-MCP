<?php
/** Publish four editorial samples for the shared Iron Man movie on the local network. */
use MSC\{ArticleMentions, Database, Presentation};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
    throw new RuntimeException( 'Run this example as a network administrator on a local installation.' );
}

$stories = array(
    array(
        'site' => 'a', 'kind' => 'Features', 'slug' => 'iron-man-the-workshop-scenes',
        'title' => 'Why the Workshop Is the Best Part of Iron Man',
        'paragraphs' => array(
            'The first Iron Man spends an unusual amount of time on Tony Stark’s workbench. The audience sees him test a boot, lose his balance and start over. Every attempt teaches him and the viewer what the suit can do before he puts it on for a fight.',
            'Jon Favreau also gives Tony’s workshop its own supporting cast. JARVIS can keep up with his explanations, but the robot arm with the fire extinguisher has a simpler job. That gag makes the danger legible without stopping the scene for exposition.',
            'Those scenes are a useful place to start on a rewatch. When the finished armor finally takes off, the film has already shown what Tony had to learn to make that flight possible.',
        ),
    ),
    array(
        'site' => 'b', 'kind' => 'Features', 'slug' => 'iron-man-mark-i-comic-origins',
        'title' => 'What Iron Man’s First Suit Keeps From the Comics',
        'paragraphs' => array(
            'The armor Tony Stark builds to escape captivity in Iron Man looks closer to industrial equipment than to the red-and-gold suit on the poster. Its exposed joints and heavy footsteps make clear that it was built with whatever was available.',
            'The 1963 debut in Tales of Suspense #39 uses much the same premise. Tony is wounded and builds a suit with fellow captive Ho Yinsen. The film changes the setting from Vietnam to Afghanistan, but keeps Yinsen and the idea that the first suit is an improvised means of escape.',
            'It is also a reminder that the armor does not start out as Tony’s signature look. He develops that later, back in a real workshop. The difference between those suits tells you about the circumstances in which each one was built.',
        ),
    ),
    array(
        'site' => 'a', 'kind' => 'Features', 'slug' => 'iron-man-mcu-rewatch-guide',
        'title' => 'Where Iron Man Fits in an MCU Rewatch',
        'paragraphs' => array(
            'Iron Man opened in the U.S. on May 2, 2008. It is the starting point for a release-order Marvel Cinematic Universe watch. The Incredible Hulk followed that June, and Iron Man 2 continued Tony Stark’s story in 2010.',
            'The starting point changes if you are watching by the events inside the films. Captain America: The First Avenger spends most of its runtime during World War II, and Captain Marvel is largely set in the 1990s. Both stories take place before Tony builds his first suit, even though their films opened later.',
            'For a first watch, release order also preserves the sequence of the original introductions. For a Tony-focused rewatch, Iron Man and Iron Man 2 make a useful pair before The Avengers brings his story into the team films.',
        ),
    ),
    array(
        'site' => 'b', 'kind' => 'Reviews', 'slug' => 'iron-man-retrospective-review',
        'title' => 'Iron Man Retrospective: A Superhero Movie Built Around Its Lead',
        'paragraphs' => array(
            'Robert Downey Jr. makes Tony Stark entertaining well before he has a working suit. His quick delivery is useful in the workshop, but it is just as important when Tony is making a decision he would rather avoid. Jeff Bridges gives those scenes an effective counterweight as Obadiah Stane.',
            'The final fight is less distinctive than the escape and flight scenes. Watching Tony learn the limitations of the armor gives those earlier sequences a clearer rhythm than the clash between two armored opponents.',
            'Iron Man holds up because it gives its lead a set of choices that can sustain a whole film. The promise of a larger Marvel universe comes later, after that story has had room to work.',
        ),
    ),
);

Database::lock( 'iron-man-network-coverage', static function () use ( $stories ): void {
    $sites = array();
    foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'deleted' => 0, 'spam' => 0, 'archived' => 0 ) ) as $site ) {
        $brand = get_blog_option( (int) $site->blog_id, 'msc_site_identity', '' );
        if ( in_array( $brand, array( 'a', 'b' ), true ) ) { $sites[ $brand ] = (int) $site->blog_id; }
    }
    if ( ! isset( $sites['a'], $sites['b'] ) ) { throw new RuntimeException( 'ComingSoon and SuperHeroHype must be configured first.' ); }

    switch_to_blog( $sites['a'] );
    try {
        $movie = get_page_by_path( 'iron-man', OBJECT, 'msc_movie' );
        $uuid = $movie ? get_post_meta( $movie->ID, '_msc_uuid', true ) : '';
    } finally { restore_current_blog(); }
    foreach ( $sites as $site_id ) {
        switch_to_blog( $site_id );
        try {
            if ( ! $uuid || ! Presentation::record( $uuid ) ) {
                throw new RuntimeException( 'Publish the same Iron Man record on ComingSoon and SuperHeroHype first.' );
            }
        } finally { restore_current_blog(); }
    }

    $now = time();
    foreach ( $stories as $index => $story ) {
        switch_to_blog( $sites[ $story['site'] ] );
        try {
            $existing = get_posts( array(
                'post_type' => 'post', 'post_status' => array_keys( get_post_stati() ), 'numberposts' => 1,
                'meta_key' => '_msc_iron_man_coverage_story', 'meta_value' => $story['slug'],
            ) );
            if ( $existing ) { continue; }
            $timestamp = $now - $index * MINUTE_IN_SECONDS;
            $content = '<p><em>Sample story for the network prototype.</em></p>' . wpautop( implode( "\n\n", array_map( 'esc_html', $story['paragraphs'] ) ) );
            $id = wp_insert_post( wp_slash( array(
                'post_type' => 'post', 'post_status' => 'draft', 'post_name' => $story['slug'],
                'post_title' => $story['title'], 'post_content' => $content,
                'post_date' => wp_date( 'Y-m-d H:i:s', $timestamp ),
                'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $timestamp ),
                'meta_input' => array( '_msc_iron_man_coverage_story' => $story['slug'] ),
            ) ), true );
            if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
            try {
                $tags = wp_set_post_tags( $id, array( 'Iron Man', 'Marvel Cinematic Universe', $story['kind'] ) );
                $title = wp_set_object_terms( $id, array( $uuid ), ArticleMentions::TAXONOMY );
                if ( is_wp_error( $tags ) || is_wp_error( $title ) ) {
                    throw new RuntimeException( 'Could not link the sample story to Iron Man.' );
                }
                $published = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
                if ( is_wp_error( $published ) ) { throw new RuntimeException( $published->get_error_message() ); }
            } catch ( Throwable $error ) {
                wp_delete_post( $id, true );
                throw $error;
            }
            WP_CLI::log( get_permalink( $id ) );
        } finally { restore_current_blog(); }
    }
} );
WP_CLI::success( 'Iron Man coverage samples are ready on ComingSoon and SuperHeroHype.' );
