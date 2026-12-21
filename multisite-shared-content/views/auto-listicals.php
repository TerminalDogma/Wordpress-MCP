<?php
namespace MSC;
defined( 'ABSPATH' ) || exit;

$types = AutoListicalCatalog::types();
$select = static function ( string $key, string $label, array $choices ) use ( $c ) {
	?>
	<label><?php echo esc_html( $label ); ?>
		<select name="<?php echo esc_attr( $key ); ?>">
			<?php foreach ( $choices as $value => $text ) { ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $c[ $key ], $value ); ?>><?php echo esc_html( $text ); ?></option>
			<?php } ?>
		</select>
	</label>
	<?php
};
$suggest = static function ( string $key, string $label, array $values, string $placeholder ) use ( $c ) {
	natcasesort( $values );
	?>
	<label><?php echo esc_html( $label ); ?>
		<input type="text" name="<?php echo esc_attr( $key ); ?>" list="msc-options-<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $c[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off">
	</label>
	<datalist id="msc-options-<?php echo esc_attr( $key ); ?>">
		<?php foreach ( array_unique( $values ) as $value ) { ?><option value="<?php echo esc_attr( $value ); ?>"></option><?php } ?>
	</datalist>
	<?php
};
$names = static function ( string $taxonomy ): array {
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'names' ) );
	return is_wp_error( $terms ) ? array() : array_map( array( Presentation::class, 'text' ), $terms );
};
$people = array();
if ( Schema::enabled( 'msc_person' ) ) {
	foreach ( CatalogArchive::published( array( 'msc_person' ), array( 'title' ) ) as $person ) {
		$people[] = Presentation::text( $person['data']['title'] );
	}
}
$screen = isset( $types['msc_movie'] ) || isset( $types['msc_show'] );
$sources = AutoListicalCatalog::sources( $screen ? 'screen' : 'msc_game' );
$ten = in_array( $c['source'], array( 'editorial', 'imdb' ), true );
?>
<div class="wrap msc-listicals">
	<header class="msc-listical-header">
		<div>
			<h1>Auto-Listicals</h1>
			<p><?php echo $id ? 'Refresh the ranked entries in “' . esc_html( get_the_title( $id ) ) . '”.' : 'Turn scored catalog titles into a ranked feature for ' . esc_html( get_bloginfo( 'name' ) ) . '.'; ?></p>
		</div>
		<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . AutoListicals::TYPE ) ); ?>">All Auto-Listicals</a>
	</header>
	<?php if ( $error ) { ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php } ?>
	<div class="msc-listical-grid">
		<form action="<?php echo esc_url( AutoListicals::url( $id ) . '#ranking' ); ?>" method="post" id="msc-listical-builder" class="msc-listical-box">
			<?php wp_nonce_field( 'msc_listical_preview_' . $id ); ?>
			<fieldset>
				<legend>Build your ranking</legend>
				<?php $select( 'type', 'Catalog', $types ); ?>
				<?php $select( 'source', 'Rank by', $sources ); ?>
				<div class="msc-listical-pair">
					<?php $select( 'ranking', 'Ranking', array( 'best' => 'Best', 'worst' => 'Worst' ) ); ?>
					<label>Entries<input type="number" min="1" max="50" name="limit" required value="<?php echo esc_attr( $c['limit'] ); ?>"></label>
				</div>
				<div class="msc-listical-pair">
					<label>Min. score <span id="msc-scale">/ <?php echo $ten ? 10 : 100; ?></span><input type="number" step="0.1" min="0" max="<?php echo $ten ? 10 : 100; ?>" name="minimum" placeholder="Any" value="<?php echo esc_attr( $c['minimum'] ); ?>"></label>
					<label>Max. score <span id="msc-max-scale">/ <?php echo $ten ? 10 : 100; ?></span><input type="number" step="0.1" min="0" max="<?php echo $ten ? 10 : 100; ?>" name="maximum" placeholder="Any" value="<?php echo esc_attr( $c['maximum'] ); ?>"></label>
				</div>
				<?php $select( 'order', 'Reading order', array( 'best' => '#1 first', 'countdown' => 'Countdown to #1' ) ); ?>
			</fieldset>
			<fieldset>
				<legend>Narrow the list</legend>
				<?php $suggest( 'genre', 'Genre', $names( 'msc_genre' ), 'Any genre' ); ?>
				<?php if ( $screen ) { ?>
					<div data-for="screen">
						<?php $suggest( 'person', 'Person', $people, 'Any credited name' ); ?>
						<?php $select( 'role', 'Credit', array( '' => 'Any role' ) + AutoListicalCatalog::ROLES ); ?>
					</div>
				<?php } ?>
				<?php if ( isset( $types['msc_game'] ) ) { ?>
					<div data-for="game">
						<?php $suggest( 'platform', 'Platform', array_filter( $names( 'msc_game_platform' ), static fn( $v ) => GamePolicy::platform_allowed( 0, $v ) ), 'All platforms' ); ?>
					</div>
				<?php } ?>
				<div class="msc-listical-pair">
					<label>Release year<input type="number" name="year" min="1000" max="2999" placeholder="Any year" value="<?php echo esc_attr( $c['year'] ); ?>"></label>
					<?php
					$decades = array( '' => 'Any decade' );
					for ( $y = (int) floor( (int) wp_date( 'Y' ) / 10 ) * 10; $y >= 1880; $y -= 10 ) { $decades[ $y ] = $y . 's'; }
					$select( 'decade', 'Or decade', $decades );
					?>
				</div>
			</fieldset>
			<fieldset>
				<legend>Release window</legend>
				<?php if ( $screen ) { ?>
					<div data-for="screen">
						<?php $select( 'release', 'Date to use', array( 'original' => 'Original release or premiere', 'streaming' => 'Streaming release' ) ); ?>
						<?php $suggest( 'service', 'Streaming service', array_merge( array_column( StreamingServices::directory(), 'title' ), $names( 'msc_platform' ) ), 'All services' ); ?>
					</div>
				<?php } ?>
				<?php $select( 'window', 'When', AutoListicalCatalog::WINDOWS ); ?>
				<div data-for="custom">
					<label>From<input type="date" name="start" value="<?php echo esc_attr( $c['start'] ); ?>"></label>
					<label>Through<input type="date" name="end" value="<?php echo esc_attr( $c['end'] ); ?>"></label>
				</div>
			</fieldset>
			<button class="button button-primary button-hero" type="submit">Preview list</button>
			<a class="msc-listical-reset" href="<?php echo esc_url( AutoListicals::url() ); ?>">Start over</a>
		</form>
		<div id="ranking" tabindex="-1">
			<?php if ( $token ) {
				$count = count( $preview['entries'] );
				$published = $id && 'publish' === $existing['status'];
				?>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="msc-listical-box" id="msc-listical-confirm">
					<input type="hidden" name="action" value="msc_generate_listical">
					<input type="hidden" name="preview" value="<?php echo esc_attr( $token ); ?>">
					<?php wp_nonce_field( 'msc_generate_' . $token ); ?>
					<h2><?php echo $id ? 'Replace the current ranking?' : 'Generate a feature from this list?'; ?></h2>
					<p>Showing <?php echo (int) $count; ?> of <?php echo (int) $preview['matches']; ?> matching titles. <?php echo $id ? 'Your headline and introduction will stay intact.' : 'This creates a draft. You can edit it before publishing.'; ?></p>
					<?php if ( ! $id ) { ?>
						<label>Headline<input type="text" name="headline" maxlength="240" required value="<?php echo esc_attr( AutoListicalCards::headline( $c, $count ) ); ?>"></label>
					<?php } ?>
					<?php if ( $published ) { ?><p><strong>This changes the published feature immediately.</strong></p><?php } ?>
					<button class="button button-primary button-hero"><?php echo $id ? ( $published ? 'Update published ranking' : 'Replace ranking' ) : 'Generate feature draft'; ?></button>
					<a href="<?php echo esc_url( AutoListicals::url() ); ?>">Cancel</a>
				</form>
				<p class="msc-listical-stale" hidden>Filters changed. Preview again to confirm the new ranking.</p>
				<?php echo AutoListicalCards::render( array( 'criteria' => $c ) + $preview, true ); ?>
			<?php } else { ?>
				<div class="msc-listical-box msc-listical-empty">
					<span class="dashicons dashicons-editor-ol" aria-hidden="true"></span>
					<h2><?php echo $preview ? 'No matching titles' : 'List preview'; ?></h2>
					<?php if ( $preview ) { ?>
						<p>Of <?php echo (int) $preview['total']; ?> published titles, <?php echo (int) $preview['written']; ?> have a blurb and <?php echo (int) $preview['scored']; ?> also have a <?php echo esc_html( $sources[ $c['source'] ] ); ?> score. Try another source or broaden the filters.</p>
					<?php } else { ?>
						<p>Choose a catalog and score source, then preview the ranked titles, artwork and blurbs before creating a draft.</p>
					<?php } ?>
				</div>
				<div class="msc-listical-box msc-listical-coverage">
					<h2>Catalog readiness</h2>
					<p>Only published titles with an Auto-Listical blurb and the selected score qualify. Add a blurb in the Overview section of a catalog entry.</p>
					<?php
					$missing = array();
					foreach ( array_intersect_key( $types, AutoListicalCatalog::TYPES ) as $type => $label ) {
						$ready = $total = 0;
						foreach ( CatalogArchive::published( array( $type ), array( 'title', 'genres', 'listical_blurb', 'platforms', 'platform_ids', 'release_dates', 'console_records' ) ) as $r ) {
							++$total;
							if ( AutoListicalCatalog::blurb( $r['data']['listical_blurb'] ?? '' ) ) { ++$ready; }
							elseif ( count( $missing ) < 5 && ( $type === $c['type'] || 'screen' === $c['type'] ) ) { $missing[ $r['uuid'] ] = $r['data']['title']; }
						}
						?>
						<div class="msc-listical-stat">
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $type ) ); ?>"><?php echo esc_html( $label ); ?></a>
							<progress max="<?php echo max( 1, $total ); ?>" value="<?php echo (int) $ready; ?>"></progress>
							<span><?php echo (int) $ready; ?> of <?php echo (int) $total; ?> with blurbs</span>
						</div>
					<?php } ?>
					<?php if ( $missing ) { ?>
						<h3>Needs a blurb</h3>
						<?php foreach ( $missing as $uuid => $name ) { ?>
							<div class="msc-listical-missing"><span><?php echo esc_html( $name ); ?></span><a href="<?php echo esc_url( AutoListicalCards::edit_url( $uuid ) ); ?>">Write blurb</a></div>
						<?php } ?>
					<?php } ?>
				</div>
			<?php } ?>
		</div>
	</div>
</div>
