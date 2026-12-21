<?php
/** Run on ComingSoon in an isolated seven-site network. */
use MSC\{AutoListicals, AutoListicalCatalog, AutoListicalCards, NetworkSites, Plugin, Schema};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() || 'a' !== NetworkSites::key( get_site()->path ) ) {
	throw new RuntimeException( 'Run this fixture only on the disposable ComingSoon site.' );
}
function listical_check( $condition, string $label ): void {
	if ( ! $condition ) { throw new RuntimeException( $label ); }
	WP_CLI::log( 'PASS ' . $label );
}
function listical_create( string $type, array $values, string $status = 'publish' ): array {
	$store = Plugin::store();
	$r = $store->create( $type, $values );
	Plugin::materializer()->sync( (int) $r['id'], get_current_blog_id() );
	$map = $store->mapping( $r['id'] );
	if ( $status !== $map['status'] ) { $store->local( $r['id'], array(), array(), (int) $map['local_version'], $status ); }
	return $store->resolved( $r['id'] );
}
function listical_preview( array $filters, int $feature = 0 ): string {
	$previous = array( $_POST, $_GET, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? '' );
	try {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET = array( 'feature' => $feature );
		$_REQUEST = $_POST = wp_slash( array( '_wpnonce' => wp_create_nonce( 'msc_listical_preview_' . $feature ) ) + $filters );
		ob_start();
		try { AutoListicals::page(); $html = ob_get_contents(); } finally { ob_end_clean(); }
		if ( ! preg_match( '/name="preview" value="([^"]+)"/', $html, $matches ) ) { throw new RuntimeException( 'No confirmation offered.' ); }
		return $matches[1];
	} finally {
		list( $_POST, $_GET, $_REQUEST, $_SERVER['REQUEST_METHOD'] ) = $previous;
	}
}
function listical_reject( callable $fn, string $label ): void {
	try { $fn(); } catch ( InvalidArgumentException $error ) { WP_CLI::log( 'PASS ' . $label ); return; }
	throw new RuntimeException( $label );
}

$sites = array();
foreach ( get_sites() as $site ) { $sites[ NetworkSites::key( $site->path ) ] = (int) $site->blog_id; }
$store = Plugin::store();
$stamp = substr( wp_generate_uuid4(), 0, 8 );
$genre = 'Adventure ' . $stamp;
$name = 'Alex Rivers ' . $stamp;
$day = wp_date( 'Y-m-d' );
$schemas = Schema::all();
$legacy = $schemas;
foreach ( array_keys( AutoListicalCatalog::TYPES ) as $type ) { unset( $legacy[ $type ]['fields']['listical_blurb'] ); }
$legacy['msc_show']['fields']['listical_blurb'] = array( 'type' => 'richtext', 'label' => 'Custom', 'override' => false );
try {
	update_network_option( get_current_network_id(), 'msc_schemas', $legacy );
	update_network_option( get_current_network_id(), 'msc_builtin_schema_version', 24 );
	Schema::upgrade_defaults();
	$upgraded = Schema::all();
	listical_check( 'richtext' === $upgraded['msc_movie']['fields']['listical_blurb']['type']
		&& 'richtext' === $upgraded['msc_game']['fields']['listical_blurb']['type']
		&& $legacy['msc_show'] === $upgraded['msc_show'] && ! isset( $upgraded['msc_episode']['fields']['listical_blurb'] ), 'Additive blurb upgrade preserves custom fields and excludes episodes.' );
} finally {
	update_network_option( get_current_network_id(), 'msc_schemas', $schemas );
	update_network_option( get_current_network_id(), 'msc_builtin_schema_version', Schema::BUILTIN_VERSION );
}
$actor = listical_create( 'msc_person', array( 'title' => $name ) );
$seed = get_network_option( get_current_network_id(), 'msc_network_demo_200', array() );
$base = array(
	'genres' => array( $genre ), 'actors' => array( $actor['uuid'] ),
	'listical_blurb' => '<p>A <strong>carefully paced</strong> journey with an unexpected ending.</p>',
	'metacritic_score' => 84, 'rotten_tomatoes_score' => 96, 'streaming_service' => 'Netflix',
	'additional_metadata' => array( 'omdb' => array( 'imdbRating' => '8.2', 'imdbID' => 'tt1234567' ) ),
);
$movie = listical_create( 'msc_movie', array(
	'title' => 'Northbound ' . $stamp, 'release_date' => '1998-01-04', 'runtime' => 109,
	'poster' => $store->get( $seed['movie'] )['data']['poster'],
	'release_history' => array( array( 'label' => 'Streaming', 'date' => $day ) ),
) + $base );
$show = listical_create( 'msc_show', array(
	'title' => 'Night Shift ' . $stamp, 'premiere_date' => $day, 'number_of_seasons' => 2,
	'poster' => $store->get( $seed['show'] )['data']['poster'],
	'metacritic_score' => 92, 'rotten_tomatoes_score' => 89, 'streaming_service' => 'Hulu',
	'listical_blurb' => '<p>Each episode pulls another thread of the mystery. <em>Watch for the final scene.</em></p>',
	'additional_metadata' => array( 'omdb' => array( 'imdbRating' => '7.5' ) ),
) + $base );
listical_create( 'msc_movie', array( 'title' => 'Blank ' . $stamp, 'listical_blurb' => '<p>&nbsp;<br></p>', 'metacritic_score' => 100 ) + $base );
listical_create( 'msc_movie', array( 'title' => 'Draft ' . $stamp, 'metacritic_score' => 100 ) + $base, 'draft' );
listical_create( 'msc_movie', array( 'title' => 'No score ' . $stamp, 'genres' => array( $genre ), 'listical_blurb' => 'No score' ) );
$filter = array( 'type' => 'screen', 'source' => 'metacritic', 'genre' => $genre );
$ids = static fn( array $args ) => array_column( AutoListicalCatalog::rank( $args + $filter )['entries'], 'uuid' );
listical_check( $ids( array() ) === array( $show['uuid'], $movie['uuid'] ), 'Mixed rankings exclude blanks, drafts and missing scores.' );
$worst = array( 'ranking' => 'worst' );
listical_check( $ids( $worst + array( 'limit' => 1 ) ) === array( $movie['uuid'] )
	&& $ids( $worst + array( 'source' => 'imdb', 'maximum' => 8 ) ) === array( $show['uuid'] )
	&& $ids( $worst + array( 'source' => 'rotten_tomatoes', 'limit' => 1 ) ) === array( $show['uuid'] ), 'Worst selects the lowest scores before limiting, on each source scale.' );
$countdown = AutoListicalCatalog::rank( $worst + array( 'order' => 'countdown' ) + $filter )['entries'];
listical_check( array_column( $countdown, 'rank' ) === array( 2, 1 ) && $countdown[1]['uuid'] === $movie['uuid'], 'Worst countdown ends on the lowest-scoring title.' );
$low = AutoListicals::confirm( listical_preview( $worst + array( 'maximum' => '90', 'order' => 'countdown' ) + $filter ), "Lowest rated $stamp" );
$saved = get_post_meta( $low, '_msc_listical_snapshot', true );
listical_check( 'worst' === $saved['criteria']['ranking'] && '90' === $saved['criteria']['maximum'] && 'countdown' === $saved['criteria']['order']
	&& array_column( $saved['entries'], 'uuid' ) === array( $movie['uuid'] ), 'Worst and score ceiling persist with the approved feature.' );
listical_reject( static fn() => $ids( array( 'ranking' => 'other' ) ), 'Unknown rankings are rejected.' );
listical_reject( static fn() => $ids( array( 'maximum' => '70', 'minimum' => '80' ) ), 'Inverted score ranges are rejected.' );
listical_reject( static fn() => $ids( array( 'maximum' => '11', 'source' => 'imdb' ) ), 'Maximum respects source scale.' );
listical_check( $ids( array( 'order' => 'countdown' ) ) === array( $movie['uuid'], $show['uuid'] )
	&& $ids( array( 'order' => 'countdown', 'limit' => 1 ) ) === array( $show['uuid'] ), 'Limit applies before countdown.' );
listical_check( $ids( array( 'source' => 'imdb', 'minimum' => '8' ) ) === array( $movie['uuid'] )
	&& $ids( array( 'source' => 'rotten_tomatoes', 'limit' => 1 ) ) === array( $movie['uuid'] ), 'IMDb and Rotten Tomatoes use their own scores and scales.' );
listical_check( $ids( array( 'year' => '1998' ) ) === array( $movie['uuid'] )
	&& $ids( array( 'decade' => '1990', 'person' => $name, 'role' => 'actors' ) ) === array( $movie['uuid'] )
	&& ! $ids( array( 'person' => $name, 'role' => 'directors' ) ) && ! $ids( array( 'person' => 'Alex' ) ), 'Release year, decade and exact credit role can be combined.' );
listical_check( $ids( array( 'window' => '7' ) ) === array( $show['uuid'] )
	&& $ids( array( 'window' => '30', 'release' => 'streaming' ) ) === array( $show['uuid'], $movie['uuid'] )
	&& $ids( array( 'window' => 'custom', 'start' => $day, 'end' => $day, 'release' => 'streaming', 'service' => 'Netflix' ) ) === array( $movie['uuid'] ),
	'Original releases, streaming history, service filters and inclusive dates stay distinct.' );
$other = array( 'genre' => 'Drama ' . $stamp, 'source' => 'imdb' );
$simulcast = listical_create( 'msc_show', array(
	'title' => 'Westward ' . $stamp, 'genres' => array( $other['genre'] ), 'premiere_date' => $day, 'imdb_score' => 9.1,
	'watch_options' => array( array( 'service' => 'Hulu', 'kind' => 'stream', 'url' => 'https://www.hulu.com/' ) ),
	'release_history' => array(
		array( 'label' => 'Streaming on Hulu', 'date' => $day ),
		array( 'label' => 'Streaming on Netflix', 'date' => '2002-01-03' ),
	),
) + $base );
$duplicate = listical_create( 'msc_show', array(
	'title' => 'Eastward ' . $stamp, 'genres' => array( $other['genre'] ), 'imdb_score' => 9.1,
) + $base );
listical_check( $ids( $other + array( 'minimum' => 9 ) ) === array( $duplicate['uuid'], $simulcast['uuid'] ),
	'Manual IMDb scores take precedence over imports and ties are alphabetical.' );
$recent = $other + array( 'release' => 'streaming', 'window' => '7' );
listical_check( $ids( $recent + array( 'service' => 'Hulu' ) ) === array( $simulcast['uuid'] )
	&& ! $ids( $recent + array( 'service' => 'Netflix' ) ), 'Explicit service dates take precedence over TV premieres and other platforms.' );
$protected = $duplicate['mapping']['post_id'];
wp_update_post( array( 'ID' => $protected, 'post_password' => wp_generate_password() ) );
listical_check( $ids( $other ) === array( $simulcast['uuid'] ), 'Password-protected titles do not qualify.' );
$review = wp_insert_post( array( 'post_type' => 'msc_review', 'post_title' => 'Local review ' . $stamp, 'post_status' => 'publish',
	'meta_input' => array( '_msc_review_item' => $movie['uuid'], '_msc_review_score' => 9.5 ) ) );
listical_check( $ids( array( 'source' => 'editorial' ) ) === array( $movie['uuid'] ), 'A published local review qualifies without using other sites’ scores.' );
wp_update_post( array( 'ID' => $review, 'post_status' => 'draft' ) );
listical_check( ! $ids( array( 'source' => 'editorial' ) ), 'Withdrawing a local review removes it from new rankings.' );
listical_reject( static fn() => $ids( array( 'type' => 'msc_game' ) ), 'Disabled title types are rejected.' );
listical_reject( static fn() => $ids( array( 'limit' => 99999 ) ), 'Entry limit is bounded.' );
listical_reject( static fn() => $ids( array( 'window' => 'custom', 'start' => '2025-02-30', 'end' => $day ) ), 'Impossible dates are rejected.' );
$before = wp_count_posts( AutoListicals::TYPE )->draft;
$token = listical_preview( $filter );
listical_check( $before === wp_count_posts( AutoListicals::TYPE )->draft, 'Preview does not create a post.' );
$store->local( $movie['uuid'], array( 'listical_blurb' => '<p>Our <strong>local recommendation</strong>.</p>', 'metacritic_score' => 97 ), array(), (int) $movie['mapping']['local_version'] );
listical_reject( static fn() => AutoListicals::confirm( $token, 'Stale' ), 'Local edits invalidate stale previews.' );
$token = listical_preview( $filter );
$feature = AutoListicals::confirm( $token, 'Test ranking ' . $stamp );
listical_check( AutoListicals::TYPE === get_post_type( $feature ) && 'draft' === get_post_status( $feature ), 'Confirmation creates a separate draft.' );
listical_reject( static fn() => AutoListicals::confirm( $token, 'Duplicate' ), 'A confirmation cannot be submitted twice.' );
$snapshot = get_post_meta( $feature, '_msc_listical_snapshot', true );
listical_check( $movie['uuid'] === $snapshot['entries'][0]['uuid'] && str_contains( AutoListicalCards::render( $snapshot ), '<strong>local recommendation</strong>' ), 'Local scores and rich text appear in ranked cards.' );
$store->local( $movie['uuid'], array(), array( 'listical_blurb', 'metacritic_score' ), (int) $store->mapping( $movie['id'] )['local_version'] );
listical_check( $snapshot === get_post_meta( $feature, '_msc_listical_snapshot', true ) && str_contains( AutoListicalCards::render( $snapshot ), 'local recommendation' ), 'Catalog edits leave approved copy and ranking unchanged.' );
$store->local( $movie['uuid'], array(), array(), (int) $store->mapping( $movie['id'] )['local_version'], 'draft' );
$cards = AutoListicalCards::render( $snapshot );
listical_check( ! str_contains( $cards, 'local recommendation' ) && str_contains( $cards, 'data-rank="2"' ), 'Withdrawn titles disappear without renumbering approved entries.' );
$store->local( $movie['uuid'], array(), array(), (int) $store->mapping( $movie['id'] )['local_version'], 'publish' );
wp_update_post( array( 'ID' => $feature, 'post_content' => 'Retain this introduction.', 'post_status' => 'publish' ) );
$token = listical_preview( $filter, $feature );
listical_check( $feature === AutoListicals::confirm( $token, '' ) && 'Retain this introduction.' === get_post_field( 'post_content', $feature )
	&& $show['uuid'] === get_post_meta( $feature, '_msc_listical_snapshot', true )['entries'][0]['uuid'], 'Confirmed refresh keeps the article, publication state and introduction.' );
listical_check( array_column( \MSC\PublicationHistory::page( $feature, '' )['entries'], 'action' ) === array( 'Ranking refreshed', 'Published', 'Draft created' ), 'Each feature action, including a ranking-only refresh, appears once in publication history.' );
$author = wp_insert_user( array( 'user_login' => 'list-author-' . $stamp, 'role' => 'author', 'user_pass' => wp_generate_password() ) );
wp_set_current_user( $author );
listical_check( ! current_user_can( 'edit_post', $feature ), 'Authors cannot edit generated features.' );
listical_reject( static fn() => AutoListicals::confirm( wp_generate_uuid4(), 'Forbidden' ), 'Authors cannot generate a feature.' );
wp_set_current_user( 1 );
switch_to_blog( $sites['c'] );
try {
	$game = listical_create( 'msc_game', array( 'title' => 'Rally ' . $stamp, 'genres' => array( $genre ), 'listical_blurb' => 'Tight corners.', 'platforms' => array( 'PlayStation 5' ), 'metacritic_score' => 88, 'release_date' => '2018-02-01' ) );
	listical_check( $ids( array( 'type' => 'msc_game', 'platform' => 'PlayStation 5' ) ) === array( $game['uuid'] ), 'Game rankings use local platform eligibility.' );
	$zero = listical_create( 'msc_game', array( 'title' => "Zero $stamp", 'genres' => array( $genre ), 'listical_blurb' => 'Critic response.', 'platforms' => array( 'PlayStation 5' ), 'metacritic_score' => 0 ) );
	listical_check( $ids( $worst + array( 'type' => 'msc_game', 'maximum' => 0 ) ) === array( $zero['uuid'] ), 'Worst games allow a real zero score and a zero ceiling.' );
	listical_reject( static fn() => $ids( array( 'type' => 'msc_game', 'source' => 'rotten_tomatoes' ) ), 'Unsupported game sources are rejected.' );
} finally { restore_current_blog(); }
echo 'LISTICAL=' . wp_json_encode( array( 'genre' => $genre, 'person' => $name, 'movie' => $movie['uuid'], 'feature' => get_permalink( $feature ) ) ) . PHP_EOL;
