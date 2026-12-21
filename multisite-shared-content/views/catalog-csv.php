<?php
namespace MSC;
defined( 'ABSPATH' ) || exit;
$base = CatalogCsvAdmin::url();
$chosen = sanitize_key( $_GET['catalog'] ?? '' );
if ( ! isset( $types[ $chosen ] ) ) { $chosen = isset( $types['msc_movie'] ) ? 'msc_movie' : array_key_first( $types ); }
$link = static fn( $uuid ) => add_query_arg( array( 'page' => 'msc', 'record' => $uuid, 'mode' => 'global' ), admin_url( 'admin.php' ) );
?>
<div class="wrap msc-csv">
	<h1>Catalog CSV import</h1>
	<p class="msc-csv-lead">Import shared records for <strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>. New entries stay in draft on every participating site.</p>
	<?php if ( $error || ! empty( $plan['errors'] ) ) { ?>
		<div class="notice notice-error" role="alert">
			<p><strong>No catalog records were saved.</strong> <?php echo esc_html( $error ?: 'Correct these rows, then upload the file again.' ); ?></p>
			<?php foreach ( $plan['errors'] ?? array() as $number => $message ) { ?>
				<p><strong>Row <?php echo (int) $number; ?></strong> &nbsp; <?php echo esc_html( $message ); ?></p>
			<?php } ?>
		</div>
	<?php } ?>
	<?php if ( isset( $result['results'] ) ) { ?>
		<section class="msc-csv-card">
			<h2>Import complete</h2>
			<p>The site queues are syncing these entries. Open a shared record to review its fields and revision history.</p>
			<table class="widefat striped">
				<thead><tr><th>Row</th><th>Record</th><th>Result</th><th>Revision</th></tr></thead>
				<tbody>
				<?php foreach ( $result['results'] as $number => $item ) { ?>
					<tr><td><?php echo (int) $number; ?></td><td><a href="<?php echo esc_url( $link( $item['uuid'] ) ); ?>"><?php echo esc_html( $item['title'] ); ?></a> &middot; #<?php echo (int) $item['id']; ?></td>
					<td><?php echo esc_html( $item['action'] ); ?></td><td><?php echo (int) $item['version']; ?></td></tr>
				<?php } ?>
				</tbody>
			</table>
			<p><a class="button" href="<?php echo esc_url( $base ); ?>">Import another CSV</a></p>
		</section>
	<?php } elseif ( isset( $result['progress'] ) || ! empty( $plan['token'] ) ) { ?>
		<section class="msc-csv-card">
		<?php if ( isset( $result['progress'] ) ) { ?>
			<h2>Saving images</h2>
			<p role="status"><?php echo (int) $result['progress']; ?> of <?php echo (int) $result['total']; ?> images saved. Keep this page open to finish the import.</p>
			<progress value="<?php echo (int) $result['progress']; ?>" max="<?php echo (int) $result['total']; ?>"></progress>
		<?php } else {
			$rows = $plan['rows'];
			ksort( $rows );
			$updates = count( array_filter( array_column( $rows, 'id' ) ) );
			?>
			<h2>Review the import</h2>
			<div class="msc-csv-counts">
				<span><b><?php echo count( $rows ) - $updates; ?></b> New drafts</span>
				<span><b><?php echo (int) $updates; ?></b> Existing records</span>
				<span><b><?php echo count( $plan['images'] ); ?></b> Remote images</span>
			</div>
			<?php if ( $updates ) { ?><p><strong>Changes to published records will go live.</strong> Supplied values replace shared fields. Earlier values stay in revision history. Local overrides and publication settings stay in place.</p><?php } ?>
			<p>Expand any row to compare the fields. The preview expires in 30 minutes.</p>
			<?php foreach ( $rows as $number => $row ) { ?>
				<details class="msc-csv-row">
					<summary><span>Row <?php echo (int) $number; ?></span> <strong><?php echo esc_html( $row['title'] ); ?></strong> &middot; <?php echo esc_html( $types[ $row['type'] ] ); ?> <b><?php echo $row['id'] ? 'Update #' . (int) $row['id'] . ' · revision ' . (int) $row['version'] : 'New draft'; ?></b></summary>
					<table class="widefat striped">
						<thead><tr><th>Field</th><th>Current shared value</th><th>From CSV</th></tr></thead>
						<tbody>
						<?php foreach ( $row['values'] as $field => $value ) { ?>
							<tr><th scope="row"><?php echo esc_html( $field ); ?></th>
							<td><?php echo esc_html( CatalogCsvAdmin::display( $row['before'][ $field ] ?? null ) ); ?></td>
							<td><?php echo esc_html( CatalogCsvAdmin::display( $value ) ); ?></td></tr>
						<?php } ?>
						</tbody>
					</table>
				</details>
			<?php } ?>
		<?php } ?>
			<form method="post" action="<?php echo esc_url( $base ); ?>" class="msc-csv-actions" id="msc-csv-confirm">
				<?php wp_nonce_field( 'msc_csv_confirm_' . $token ); ?>
				<input type="hidden" name="csv_token" value="<?php echo esc_attr( $token ); ?>">
				<button class="button button-primary button-hero"><?php echo isset( $result['progress'] ) ? 'Continue import' : 'Confirm import'; ?></button>
				<a href="<?php echo esc_url( $base ); ?>">Cancel</a>
			</form>
		</section>
	<?php } else { ?>
		<div class="msc-csv-columns">
			<form action="<?php echo esc_url( $base ); ?>" class="msc-csv-card" method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'msc_csv_preview' ); ?>
				<h2>Upload catalog entries</h2>
				<label class="msc-csv-file">CSV file
					<input name="catalog_csv" type="file" accept=".csv,text/csv" required aria-describedby="msc-csv-limits">
					<small id="msc-csv-limits">UTF-8 &middot; Comma-separated &middot; Up to 500 rows and 2 MB</small>
				</label>
				<fieldset>
					<legend>How should matching records be handled?</legend>
					<?php foreach ( CatalogCsv::MODES as $value => $label ) {
						if ( ( 'update' !== $value && ! current_user_can( 'msc_create_global' ) ) || ( 'create' !== $value && ! current_user_can( 'msc_edit_global' ) ) ) { continue; }
						?>
						<label><input type="radio" name="mode" value="<?php echo esc_attr( $value ); ?>" required <?php checked( $mode, $value ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php } ?>
				</fieldset>
				<p>Updates replace supplied values and save the previous version in revision history. Blank cells and omitted columns keep their current values.</p>
				<button class="button button-primary button-hero">Preview import</button>
			</form>
			<section class="msc-csv-card">
				<h2>Templates and examples</h2>
				<p>Get all available columns for one type or a shorter example to adapt. You can mix types in one file.</p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="get">
					<input type="hidden" name="action" value="msc_csv_template">
					<?php wp_nonce_field( 'msc_csv_template', '_wpnonce', false ); ?>
					<label>Catalog type
						<select name="catalog">
							<?php foreach ( $types as $type => $label ) { ?>
								<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $chosen, $type ); ?>><?php echo esc_html( $label ); ?></option>
							<?php } ?>
						</select>
					</label>
					<div class="msc-csv-actions">
						<button class="button" name="format" value="template">Download template</button>
						<button class="button" name="format" value="sample">Download example</button>
					</div>
				</form>
				<h3>How to fill the CSV</h3>
				<ul>
					<li>Use <code>type</code> on every row. Include <code>title</code> for new records.</li>
					<li>Choose <strong>Download update CSV</strong> in a record’s global editor to prefill <code>record_id</code>. A UUID or source ID such as <code>imdb_id</code> also works.</li>
					<li>Separate lists with <code>|</code>. Link people or a parent show by name, ID or <code>@key</code> from another row.</li>
					<li>Use direct HTTPS image URLs or local Media Library IDs. Use YYYY-MM-DD dates and quoted text for commas and line breaks.</li>
					<li>Put article copy in <code>listical_blurb</code>. Basic HTML is supported.</li>
				</ul>
			</section>
		</div>
		<section class="msc-csv-card msc-csv-reference">
			<h2>Column reference</h2>
			<?php foreach ( $types as $type => $label ) { ?>
				<details class="msc-csv-row">
					<summary><?php echo esc_html( $label ); ?> &middot; <code><?php echo esc_html( preg_replace( '/^msc_/', '', $type ) ); ?></code></summary>
					<table class="widefat striped">
						<thead><tr><th>Column</th><th>Format</th><th>Accepted values</th></tr></thead>
						<tbody>
						<?php foreach ( CatalogCsv::fields( $type ) as $name => $spec ) { ?>
							<tr><th scope="row"><?php echo esc_html( $name ); ?></th><td><?php echo esc_html( $spec['type'] ); ?></td>
								<td><?php echo esc_html( isset( $spec['target'] ) ? Schema::get( $spec['target'] )['label'] : ( ! empty( $spec['options'] ) ? implode( ', ', $spec['options'] ) : ( isset( $spec['min'] ) ? $spec['min'] . ' – ' . ( $spec['max'] ?? 'no maximum' ) : ( $spec['label'] ?? '' ) ) ) ); ?></td></tr>
						<?php } ?>
						</tbody>
					</table>
				</details>
			<?php } ?>
		</section>
	<?php } ?>
</div>
