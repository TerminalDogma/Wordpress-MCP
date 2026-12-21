<?php
namespace MSC;

final class CatalogCsvAdmin {
	public const PAGE = 'msc-catalog-csv';

	public static function boot(): void {
		add_action( 'admin_menu', static function () {
			if ( ! CatalogCsvImport::allowed() ) { return; }
			$hook = add_submenu_page( 'msc', 'Catalog CSV import', 'CSV Import', 'upload_files', self::PAGE, array( self::class, 'page' ) );
			add_action( 'load-' . $hook, static function () {
				foreach ( array( 'css', 'js' ) as $ext ) {
					$file = 'assets/catalog-csv.' . $ext;
					$version = (string) filemtime( dirname( MSC_FILE ) . '/' . $file );
					if ( 'js' === $ext ) { wp_enqueue_script( self::PAGE, plugins_url( $file, MSC_FILE ), array(), $version, true ); }
					else { wp_enqueue_style( self::PAGE, plugins_url( $file, MSC_FILE ), array(), $version ); }
				}
			} );
		}, 25 );
		add_action( 'admin_post_msc_csv_template', array( self::class, 'download' ) );
	}

	public static function url(): string { return admin_url( 'admin.php?page=' . self::PAGE ); }

	public static function update_url( array $r ): string {
		return add_query_arg( array(
			'action' => 'msc_csv_template', '_wpnonce' => wp_create_nonce( 'msc_csv_template' ),
			'catalog' => $r['type'], 'record' => $r['uuid'],
		), admin_url( 'admin-post.php' ) );
	}

	public static function download(): void {
		if ( ! CatalogCsvImport::allowed() ) { wp_die( 'Access denied.', 403 ); }
		check_admin_referer( 'msc_csv_template' );
		$type = sanitize_key( $_GET['catalog'] ?? '' );
		if ( ! isset( CatalogCsv::types()[ $type ] ) ) { wp_die( 'Choose an enabled type.', 400 ); }
		$name = preg_replace( '/^msc_/', '', $type );
		$headers = CatalogCsv::template( $type );
		$format = 'template';
		if ( isset( $_GET['record'] ) ) {
			$r = Plugin::store()->resolved( sanitize_text_field( $_GET['record'] ) );
			if ( ! $r || $r['type'] !== $type || 'active' !== $r['state'] || ! current_user_can( 'msc_edit_global' ) || ! NetworkSites::accepts( $r ) ) {
				wp_die( 'Record unavailable.', 403 );
			}
			$format = 'update-' . (int) $r['id'];
			$values = array_fill_keys( $headers, '' );
			$values['type'] = $name;
			$values['record_id'] = $r['id'];
		} elseif ( 'sample' === ( $_GET['format'] ?? '' ) ) {
			$format = 'example';
			$values = array(
				'type' => $name, 'key' => 'sample1', 'record_id' => '', 'title' => 'Example ' . str_replace( '_', ' ', $name ),
				'content' => '<p>Write a short description here.</p>', 'release_date' => '2026-05-14',
				'premiere_date' => '2026-05-14', 'birth_date' => '1987-04-02', 'listical_blurb' => '<p>Explain why this title belongs on the list.</p>',
				'genres' => NetworkSites::reality_filter( $type ) ? 'Reality TV' : 'Adventure|Comedy',
				'platforms' => 'PlayStation 5|PC', 'professions' => 'Actor|Producer', 'imdb_score' => '7.6',
				'metacritic_score' => '74', 'rotten_tomatoes_score' => '81', 'poster' => '', 'headshot' => '',
				'actors' => '', 'directors' => '', 'parent_show' => '', 'season_number' => 1, 'episode_number' => 1,
				'parent_comic' => '', 'franchise' => '',
			);
			$values = array_intersect_key( $values, array_flip( $headers ) );
			$headers = array_keys( $values );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="catalog-' . $name . '-' . $format . '.csv"' );
		$out = fopen( 'php://output', 'wb' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, $headers, ',', '"', '', "\r\n" );
		if ( isset( $values ) ) { fputcsv( $out, array_values( $values ), ',', '"', '', "\r\n" ); }
		fclose( $out );
		exit;
	}

	public static function display( $value ): string {
		if ( null === $value || '' === $value || array() === $value ) { return '—'; }
		if ( is_bool( $value ) ) { return $value ? 'Yes' : 'No'; }
		if ( is_array( $value ) ) {
			if ( array_is_list( $value ) && ! array_filter( $value, 'is_array' ) ) { return implode( ' | ', $value ); }
			return wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		return (string) $value;
	}

	public static function page(): void {
		if ( ! CatalogCsvImport::allowed() ) { wp_die( 'Access denied.', 403 ); }
		$types = CatalogCsv::types();
		$mode = 'create';
		$error = $token = '';
		$plan = $result = null;
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			try {
				if ( isset( $_POST['csv_token'] ) ) {
					$token = sanitize_text_field( wp_unslash( $_POST['csv_token'] ) );
					check_admin_referer( 'msc_csv_confirm_' . $token );
					$result = CatalogCsvImport::confirm( $token );
				} else {
					check_admin_referer( 'msc_csv_preview' );
					$mode = sanitize_key( $_POST['mode'] ?? '' );
					$file = $_FILES['catalog_csv'] ?? array();
					if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
						|| 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) || $file['size'] > CatalogCsv::MAX_BYTES ) {
						throw new \InvalidArgumentException( 'Select a CSV file up to 2 MB.' );
					}
					$plan = CatalogCsvImport::preview( (string) file_get_contents( $file['tmp_name'] ), $mode );
					$token = $plan['token'] ?? '';
				}
			} catch ( \InvalidArgumentException | \RuntimeException $e ) { $error = $e->getMessage(); }
		}
		require dirname( MSC_FILE ) . '/views/catalog-csv.php';
	}
}
