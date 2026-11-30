<?php
use MSC\ArticleTitleLinks;

$titles = array(
    'avengers: doomsday' => 'Avengers: Doomsday',
    'avengers' => 'Avengers',
    'iron man' => 'Iron Man',
    'spider-man' => 'Spider-Man',
    'it' => 'It',
);
$url = static fn( $key ) => home_url( '/movies/' . sanitize_title( $key ) . '/' );
$check = static function ( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $message ); }
    WP_CLI::log( 'PASS: ' . $message );
};

$html = '<p>Avengers: Doomsday comes before Avengers: Doomsday. Avengers follows, as does Iron Man.</p>';
$linked = ArticleTitleLinks::apply( $html, $titles, $url );
$check( 3 === substr_count( $linked, 'msc-article-catalog-link' ) && 1 === substr_count( $linked, '<strong>Avengers: Doomsday</strong>' ), 'Each title links only once, and a longer title takes precedence.' );

$skip = static fn( $key ) => 'avengers: doomsday' === $key ? '' : $url( $key );
$linked = ArticleTitleLinks::apply( $html, $titles, $skip );
$check( 2 === substr_count( $linked, 'msc-article-catalog-link' ) && ! str_contains( $linked, 'movies/avengers-doomsday/' ) && 2 === substr_count( $linked, 'Avengers: Doomsday' ), 'An override suppresses every mention, including the shorter overlapping title.' );

$manual = '<p><a href="/original">Avengers: <em>Doomsday</em></a> and Avengers: Doomsday.</p>';
$check( $manual === ArticleTitleLinks::apply( $manual, $titles, $url ), 'A manual link counts as the first mention and retains its original markup.' );

$inline = '<p>“New” <em>Watch Avengers</em>: <i>Doomsday today</i>, then Iron Man.</p>';
$linked = ArticleTitleLinks::apply( $inline, $titles, $url );
$check( str_contains( $linked, '<em>Watch </em><a' ) && str_contains( $linked, '<strong><em>Avengers</em>: <i>Doomsday</i></strong></a><i> today</i>' ), 'Titles crossing styled text keep their inline formatting and adjacent punctuation.' );

$html = '<pre>Iron Man</pre><p>It’s Spider–Man, not irons or iron mandate.</p>';
$linked = ArticleTitleLinks::apply( $html, $titles, $url );
$check( str_contains( $linked, '<pre>Iron Man</pre>' ) && 2 === substr_count( $linked, 'msc-article-catalog-link' ) && str_contains( $linked, '<strong>Spider–Man</strong>' ), 'Code is excluded, and punctuation variants and word boundaries work.' );

$later = '<p>Watch Iron Man and Avengers: Doomsday.</p>';
$linked = ArticleTitleLinks::apply( $later, $titles, $url, array( '<p>Earlier, Iron <em>Man</em>.</p>' ) );
$check( 1 === substr_count( $linked, 'msc-article-catalog-link' ) && ! str_contains( $linked, '<strong>Iron Man</strong>' ), 'A title seen on an earlier article page does not get a later link.' );
