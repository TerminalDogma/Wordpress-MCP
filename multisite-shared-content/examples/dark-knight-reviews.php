<?php
/** Publish two independent demo reviews of the same catalog movie on a local network. */
use MSC\{Database, NetworkSites, Plugin, Presentation, Reviews};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! is_multisite() || 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
    throw new RuntimeException( 'Run this example as a network administrator on a local installation.' );
}

$reviews = array(
    'a' => array(
        'title' => 'The Dark Knight Review – Christopher Nolan Knows When to Cut the Music',
        'score' => '9',
        'paragraphs' => array(
            'I’d forgotten how quiet the chase through Gotham is. For a stretch of The Dark Knight, all I could hear was the rumble of tires on concrete. Harvey Dent is in the back of an armored truck, the Joker is closing in behind him in a semi, and I’m listening for the next vehicle to come around the corner.',
            'Christopher Nolan and his sound crew get a wonderful effect out of those lower streets. A gunshot echoes off the ceiling, and for a second you can hear just how little room the drivers have to maneuver. By the time the chase comes up into the open air, the sight of a wide, empty street is a relief. Then Nolan flips a truck over on it.',
            'The movie can be just as tense with two people sitting across a table. Watch Heath Ledger in the interrogation room. Early on, he’s almost solicitous as he explains to Batman what a poor job he’s doing of beating information out of him. Christian Bale gives him very little back. It takes a while to realize how closely the Joker has been watching for a reaction, and how much he learns when he finally gets one.',
            'I wish the movie had spent a little more time with Rachel Dawes. Maggie Gyllenhaal gives Rachel a dry sense of humor, particularly when Bruce tries to talk his way back into her good graces. I wanted another scene or two of her at work with Dent. It would have helped to see what she likes about the life she’s building with him.',
            'On this viewing, the performance I enjoyed most was Gary Oldman’s. His Jim Gordon looks like a man who has been up all night and still has to get his kids to school. When he gets home and takes his son in his arms, I could feel myself unclenching for the first time since that truck went underground.',
        ),
        'verdict' => 'I came back to The Dark Knight for the chase through Gotham. This time it was Gary Oldman’s performance as Jim Gordon that stayed with me.',
        'pros' => array( 'The sound design makes the convoy chase remarkably tense.', 'Gary Oldman brings a weary tenderness to Jim Gordon.' ),
        'cons' => array( 'Rachel gets too few scenes to develop her relationship with Harvey.' ),
    ),
    'b' => array(
        'title' => 'The Dark Knight Review – Why Batman Needs Harvey Dent',
        'score' => '10',
        'paragraphs' => array(
            'Bruce Wayne goes out to dinner with the man who’s dating the woman he loves and comes away determined to throw him a fundraiser. I love that scene in The Dark Knight. For a few minutes, Christian Bale gets to play Bruce as a jealous ex, a spectacularly rude billionaire and a guy who thinks he’s just found someone who can take over for Batman.',
            'Aaron Eckhart makes it easy to see what Bruce sees in Harvey Dent. When the conversation turns to Batman, Harvey is happy to argue the case for a masked vigilante in front of the very man who wears the mask. Rachel has heard enough of his speeches to know exactly where this one is going. Bruce is hanging on every word.',
            'For anyone who grew up reading Batman comics, the hard part of a Harvey Dent story is getting invested in the district attorney when you already know who’s on the other side of that coin. Eckhart had me rooting for Harvey to win his case against the mob. I’d have happily watched him and Gordon argue over which cops they could trust for another hour.',
            'That affection for Harvey changes the way the Joker fits into the story. Heath Ledger gets a lot of laughs out of the way he walks around a hospital in a nurse’s uniform. What scares me is how patiently he sits at Harvey’s bedside and listens to him. He understands just how badly Harvey wants someone to blame, and he’s willing to put a gun in Harvey’s hand to prove it.',
            'Batman spends much of the movie looking for a way to retire. By the end, he has to decide what he’s willing to let the people of Gotham believe about him. I think that last ride works so well because we’ve seen Bruce at the dinner table, imagining how good it would feel to hang up the cape. We know exactly what he’s giving up.',
        ),
        'verdict' => 'I’ve seen plenty of Batman movies with great villains. This is the one that made me want Bruce Wayne to get his wish and give up being Batman.',
        'pros' => array( 'Aaron Eckhart makes Harvey Dent worth rooting for.', 'Christian Bale lets us see how much Bruce wants an ordinary life.', 'The ending pays off Bruce’s faith in Harvey.' ),
        'cons' => array( 'The sonar sequence makes the last fight harder to follow than it needs to be.' ),
    ),
);

$sites = array();
foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) ) as $site ) {
    $key = NetworkSites::key( $site->path );
    if ( isset( $reviews[ $key ] ) && get_blog_option( $site->blog_id, 'msc_site_identity' ) === $key ) {
        $sites[ $key ] = (int) $site->blog_id;
    }
}
if ( count( $sites ) !== 2 ) { WP_CLI::error( 'Set up ComingSoon and SuperHeroHype on the local network first.' ); }

$results = Database::lock( 'dark-knight-reviews', static function () use ( $sites, $reviews ) {
    // Check both publications before writing. Site-local post IDs and slugs can differ.
    $uuid = null;
    $plan = array();
    foreach ( $reviews as $key => $review ) {
        switch_to_blog( $sites[ $key ] );
        try {
            $name = Presentation::identity()['name'];
            if ( ! Reviews::enabled() ) { throw new RuntimeException( "Reviews are disabled on $name." ); }
            $matches = array();
            foreach ( get_posts( array(
                'post_type' => 'msc_movie', 'title' => 'The Dark Knight', 'post_status' => 'publish',
                'has_password' => false, 'numberposts' => -1, 'fields' => 'ids',
            ) ) as $id ) {
                $record = Plugin::store()->by_post( $id );
                if ( ! $record || 'msc_movie' !== $record['type'] ) { continue; }
                $data = $record['data'];
                $imdb = $data['external_ids']['imdb'] ?? $data['score_imdb_id'] ?? '';
                $year = substr( $data['release_date'] ?? '', 0, 4 );
                if ( $imdb ? 'tt0468569' !== $imdb : '2008' !== $year ) { continue; }
                $movie = Presentation::record( $record['uuid'] );
                if ( $movie ) { $matches[] = $movie; }
            }
            if ( 1 !== count( $matches ) || ( $uuid && $matches[0]['uuid'] !== $uuid ) ) {
                throw new RuntimeException( "Check $name. The same 2008 movie must be published once on both sites." );
            }
            $movie = $matches[0];
            $uuid = $movie['uuid'];
            $existing = get_posts( array(
                'post_type' => 'msc_review', 'post_status' => array_keys( get_post_stati() ), 'numberposts' => 2,
                'meta_query' => array(
                    'relation' => 'OR',
                    array( 'key' => '_msc_review_item', 'value' => $uuid ),
                    array( 'key' => '_msc_movie_preview', 'value' => 'dark-knight-review' ),
                ),
            ) );
            $own = Reviews::own( $movie );
            $is_demo = 1 === count( $existing ) && ( $own['review_id'] ?? null ) === $existing[0]->ID
                && 'dark-knight-review' === get_post_meta( $existing[0]->ID, '_msc_movie_preview', true );
            if ( $existing && ! $is_demo ) {
                throw new RuntimeException( "Check the existing Dark Knight review on $name. No reviews were changed." );
            }
            $plan[ $key ] = array( $movie, $own );
        } finally { restore_current_blog(); }
    }

    return Database::transaction( static function () use ( $sites, $reviews, $plan ) {
        $results = array();
        foreach ( $plan as $key => [ $movie, $own ] ) {
            switch_to_blog( $sites[ $key ] );
            try {
                $review = $reviews[ $key ];
                $action = $own ? 'Kept' : 'Published';
                if ( ! $own ) {
                    $content = '';
                    foreach ( $review['paragraphs'] as $paragraph ) {
                        $content .= "<!-- wp:paragraph -->\n<p>" . esc_html( $paragraph ) . "</p>\n<!-- /wp:paragraph -->\n\n";
                    }
                    $content .= "<!-- wp:paragraph -->\n<p><em>This review was written for the local demo.</em></p>\n<!-- /wp:paragraph -->";
                    $id = wp_insert_post( wp_slash( array(
                        'post_type' => 'msc_review', 'post_status' => 'publish', 'post_name' => 'the-dark-knight-review',
                        'post_title' => $review['title'], 'post_content' => $content, 'post_excerpt' => $review['verdict'],
                        'meta_input' => array(
                            '_msc_movie_preview' => 'dark-knight-review', '_msc_review_item' => $movie['uuid'],
                            '_msc_review_score' => $review['score'], '_msc_review_verdict' => $review['verdict'],
                            '_msc_review_pros' => implode( "\n", $review['pros'] ), '_msc_review_cons' => implode( "\n", $review['cons'] ),
                        ),
                    ) ), true );
                    if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
                    $own = Reviews::own( $movie );
                    if ( ( $own['review_id'] ?? null ) !== $id || $own['score'] !== (float) $review['score'] ) {
                        throw new RuntimeException( 'WordPress could not link the demo review to The Dark Knight.' );
                    }
                }
                $results[] = sprintf( '%s %s (%s/10) %s', $action, $own['name'], Reviews::number( $own['score'] ), $own['url'] );
                $results[] = Presentation::url( $movie ) . '#review-scores';
            } finally { restore_current_blog(); }
        }
        return $results;
    } );
} );
foreach ( $results as $line ) { WP_CLI::log( $line ); }
