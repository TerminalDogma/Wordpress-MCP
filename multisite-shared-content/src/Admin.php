<?php
namespace MSC;
final class Admin {
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'network_admin_menu', array( self::class, 'network_menu' ) );
		add_action( 'admin_post_msc_save', array( self::class, 'save' ) );
		add_action( 'wp_ajax_msc_timeline_titles', array( Timelines::class, 'search' ) );
		add_action( 'wp_ajax_msc_field_picker', array( FieldPicker::class, 'search' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'network_admin_notices', array( self::class, 'notices' ) );
		add_action( 'add_meta_boxes', array( self::class, 'metaboxes' ) );
		add_filter( 'get_edit_post_link', static function ( $link, $post ) { if ( ! current_user_can( 'msc_edit_global' ) || ! isset( Schema::all()[ get_post_type( $post ) ?: '' ] ) ) { return $link; } $r = Plugin::store()->by_post( (int) $post ); return $r && Schema::enabled( $r['type'] ) ? admin_url( 'admin.php?page=msc&mode=global&record=' . $r['uuid'] ) : $link; }, 20, 2 );
		add_filter( 'post_row_actions', static function ( $actions, $post ) { if ( isset( Schema::all()[ $post->post_type ] ) && current_user_can( 'msc_edit_global' ) && current_user_can( 'msc_override_local' ) && Plugin::store()->by_post( $post->ID ) ) { $actions['msc_edit_locally'] = '<a href="' . esc_url( admin_url( 'post.php?post=' . $post->ID . '&action=edit' ) ) . '">Edit locally (WordPress)</a>'; } return $actions; }, 30, 2 );
		add_action( 'admin_enqueue_scripts', static function ( string $hook ) {
			wp_enqueue_style( 'msc-admin', plugins_url( 'assets/admin.css', MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/assets/admin.css' ) );
			if ( ! current_user_can( Permissions::EDITOR ) ) { return; }
			$shared_editor = in_array( $_GET['page'] ?? '', array( 'msc', 'msc-acf' ), true );
			$article_editor = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && 'post' === get_current_screen()?->post_type && ArticleMentions::enabled_types();
			if ( $shared_editor || $article_editor ) {
				wp_enqueue_script( 'msc-field-picker', plugins_url( 'assets/field-picker.js', MSC_FILE ), array( 'jquery-ui-autocomplete' ), (string) filemtime( dirname( MSC_FILE ) . '/assets/field-picker.js' ), true );
				wp_localize_script( 'msc-field-picker', 'mscFieldPicker', array( 'nonce' => wp_create_nonce( 'msc_field_picker_' . get_current_blog_id() ) ) );
			}
			if ( $shared_editor ) {
				wp_enqueue_script( 'msc-credit-editor', plugins_url( 'assets/credit-editor.js', MSC_FILE ), array( 'msc-field-picker' ), MSC_VERSION, true );
			}
			if ( 'msc' === ( $_GET['page'] ?? '' ) ) { wp_enqueue_script( 'msc-structured-editor', plugins_url( 'assets/structured-editor.js', MSC_FILE ), array(), MSC_VERSION, true ); }
			if ( in_array( $_GET['page'] ?? '', array( 'msc-import', 'msc-omdb' ), true ) ) { wp_enqueue_script( 'msc-import-selection', plugins_url( 'assets/import-selection.js', MSC_FILE ), array(), MSC_VERSION, true ); }
			if ( in_array( $_GET['page'] ?? '', array( 'msc', 'msc-acf' ), true ) ) {
				Media::admin_assets();
			}
		} );
		foreach ( Schema::all() as $type => $schema ) {
			add_filter( 'manage_' . $type . '_posts_columns', static function ( $columns ) { $columns['msc'] = 'Shared content'; return $columns; } );
			add_action( 'manage_' . $type . '_posts_custom_column', static function ( $column, $id ) { if ( 'msc' === $column ) { $r = Plugin::store()->by_post( $id ); if ( $r ) { echo '<code>' . esc_html( $r['uuid'] ) . '</code><br>' . esc_html( count( Plugin::store()->overrides( (int) $r['id'] ) ) . ' local overrides' ); } } }, 10, 2 );
		}
		add_action( 'restrict_manage_posts', static function ( $type ) {
			if ( ! isset( Schema::all()[ $type ] ) ) { return; }
			$value = sanitize_key( $_GET['msc_mode'] ?? '' );
			echo '<select name="msc_mode"><option value="">All inheritance states</option><option value="inherit" ' . selected( $value, 'inherit', false ) . '>Fully inherited</option><option value="override" ' . selected( $value, 'override', false ) . '>Has local overrides</option></select>';
		} );
		add_action( 'pre_get_posts', static function ( $q ) {
			if ( ! is_admin() || ! $q->is_main_query() || ! isset( Schema::all()[ $q->get( 'post_type' ) ?: '' ] ) ) { return; }
			$mode = sanitize_key( $_GET['msc_mode'] ?? '' );
			if ( in_array( $mode, array( 'inherit', 'override' ), true ) ) { $q->set( 'meta_query', array( array( 'key' => '_msc_override_count', 'value' => 0, 'compare' => 'inherit' === $mode ? '=' : '>', 'type' => 'NUMERIC' ) ) ); }
		} );
	}
	public static function menu(): void { add_menu_page( 'Shared Content', 'Shared Content', Permissions::EDITOR, 'msc', array( self::class, 'page' ), 'dashicons-networking', 26 ); }
	public static function network_menu(): void { add_menu_page( 'Shared Content Network', 'Shared Content', 'msc_manage_schemas', 'msc-network', array( self::class, 'network_page' ), 'dashicons-networking' ); }
	public static function notice( string $message, string $type = 'success' ): void { set_transient( 'msc_notice_' . get_current_user_id(), array( $message, $type ), 120 ); }
	public static function notices(): void {
		$n = get_transient( 'msc_notice_' . get_current_user_id() );
		if ( $n ) { delete_transient( 'msc_notice_' . get_current_user_id() ); echo '<div class="notice notice-' . esc_attr( $n[1] ) . '"><p>' . esc_html( $n[0] ) . '</p></div>'; }
	}
	private static function form_start( string $action ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'msc_save' ); echo '<input type="hidden" name="action" value="msc_save"><input type="hidden" name="msc_action" value="' . esc_attr( $action ) . '">';
	}
	private static function hidden( string $key, $value ): void { echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">'; }
	private static function text( $value ): string { return is_array( $value ) || is_bool( $value ) ? wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : (string) $value; }
	private static function input( string $key, array $field, $value ): void {
		$name = 'fields[' . $key . ']'; $type = $field['type']; $id = 'msc-' . $key;
		if ( 'chronology' === ( $field['format'] ?? '' ) ) { Timelines::control( $name, $id, (array) $value ); return; }
		if ( 'release_dates' === $key && 'json' === $type ) { GameFields::control( (array) $value ); return; }
		if ( StructuredField::uses( $key, $field ) ) { StructuredField::control( $key, $name, $id, (array) $value, 'multiselect' === $type ); return; }
		if ( in_array( $type, array( 'media', 'media_list' ), true ) ) {
			Media::control( $name, $id, $value, 'media_list' === $type, $key );
		} elseif ( 'richtext' === $type ) {
			wp_editor( (string) $value, $id, array( 'textarea_name' => $name, 'textarea_rows' => 6, 'media_buttons' => false, 'teeny' => true, 'quicktags' => false ) );
		} elseif ( null !== ( $choices = Taxonomies::fixed_choices( $field, $value ) ) ) {
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"><option value="">Select an option</option>';
			foreach ( $choices as $choice ) { echo '<option value="' . esc_attr( $choice ) . '"' . selected( $choice, $value, false ) . '>' . esc_html( $choice ) . '</option>'; }
			echo '</select>';
		} elseif ( ! empty( $field['taxonomy'] ) || 'multiselect' === $type && ! empty( $field['options'] ) || in_array( $type, array( 'relationship', 'relationship_list' ), true ) ) {
			FieldPicker::control( $name, $id, $field, $value );
			if ( ! empty( $field['taxonomy'] ) ) { echo '<p class="description">Reusable category. Network administrators can add choices under Shared Content Network → Categories.</p>'; }
		} elseif ( ! empty( $field['multiline'] ) ) {
			$trailer_picker = 'trailers' === $key ? ' data-msc-trailers' : '';
			echo '<textarea' . $trailer_picker . ' class="large-text" rows="4" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( (string) $value ) . '</textarea><p class="description">' . esc_html( $field['instructions'] ?? '' ) . '</p>';
		} elseif ( 'boolean' === $type || 'select' === $type && ! empty( $field['options'] ) ) {
			$options = 'boolean' === $type ? array( '0', '1' ) : $field['options'];
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( $options as $option ) { echo '<option value="' . esc_attr( $option ) . '" ' . selected( 'boolean' === $type ? (string) (int) $value : (string) $value, (string) $option, false ) . '>' . esc_html( $option ) . '</option>'; }
			echo '</select>';
		} else {
			$input_type = array( 'date' => 'date', 'time' => 'time', 'integer' => 'number', 'number' => 'number', 'url' => 'url' )[ $type ] ?? 'text';
			echo '<input class="large-text" step="any" type="' . esc_attr( $input_type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( self::text( $value ) ) . '">';
			if ( ! empty( $field['instructions'] ) ) { echo '<p class="description">' . esc_html( $field['instructions'] ) . '</p>'; }
			if ( 'relationship' === $type ) { echo '<p class="description">Permanent global UUID of the related record.</p>'; }
		}
	}
	public static function page(): void {
		echo '<div class="wrap msc msc-record-editor"><h1>Shared Content</h1><p>Global information is shared across participating sites. Local overrides affect only this website.</p>';
		$available = array_values( array_filter( array_keys( Schema::all() ), static fn( $t ) => Schema::enabled( $t ) ) );
		$type = sanitize_key( $_GET['type'] ?? ( $available[0] ?? 'msc_show' ) );
		try { $schema = Schema::get( $type ); } catch ( \Throwable $e ) { echo '<p>Unknown type.</p></div>'; return; }
		$id = sanitize_text_field( $_GET['record'] ?? '' ); $r = $id ? Plugin::store()->resolved( $id ) : null;
		if ( $id && ( ! $r || ( NetworkSites::reality_filter( $r['type'] ) && ! NetworkSites::accepts( $r ) ) ) ) { echo '<p>Record not found.</p></div>'; return; }
		if ( $r ) { $type = $r['type']; $schema = Schema::get( $type ); }
		if ( ! Schema::enabled( $type ) ) { echo '<p>A network administrator must enable this type for this site.</p></div>'; return; }
		echo '<nav class="nav-tab-wrapper msc-type-navigation" aria-label="Shared content types">';
		foreach ( $available as $key ) {
			$current = $key === $type;
			echo '<a class="nav-tab' . ( $current ? ' nav-tab-active' : '' ) . '"' . ( $current ? ' aria-current="page"' : '' );
			echo ' href="' . esc_url( admin_url( 'admin.php?page=msc&type=' . $key ) ) . '">' . esc_html( Schema::get( $key )['label'] ) . '</a>';
		}
		echo '</nav>';
		$list = ! $r && empty( $_GET['new'] );
		$import = OpenImport::allowed() && isset( OpenImport::TYPES[ $type ] );
		if ( $import || ( $list && 'msc_episode' !== $type ) ) {
			echo '<div class="msc-workspace-actions">';
			if ( $list && CatalogCsvImport::allowed() ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'catalog', $type, CatalogCsvAdmin::url() ) ) . '">Import CSV</a>';
			}
			if ( $list && 'msc_episode' !== $type && current_user_can( 'msc_create_global' ) ) {
				echo '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=msc&type=' . $type . '&new=1' ) ) . '">Create global record</a>';
			}
			if ( $import ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'kind', $type, OpenAdmin::link( $r['uuid'] ?? '' ) ) ) . '">Search and import content</a>';
			}
			if ( $list && 'msc_episode' !== $type ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'post_type', $type, admin_url( 'edit.php' ) ) ) . '">Open post list for bulk publishing</a>';
			}
			echo '</div>';
		}
		if ( $list ) {
			if ( 'msc_episode' === $type ) { EpisodeAdmin::shared_list(); echo '</div>'; return; }
			echo '<div class="msc-admin-table" role="region" aria-label="Shared records" tabindex="0"><table class="widefat striped"><thead><tr><th>Title</th><th>Global identifier</th><th>Actions</th></tr></thead><tbody>';
			$after = absint( $_GET['after'] ?? 0 ); $ids = Plugin::store()->query( $type, array(), 0, 50, $after, true );
			foreach ( $ids as $record ) { $row = Plugin::store()->get( $record ); echo '<tr><td>' . esc_html( $row['data']['title'] ?? '(Untitled)' ) . '</td><td><code>' . esc_html( $row['uuid'] ) . '</code></td><td><a href="' . esc_url( admin_url( 'admin.php?page=msc&record=' . $row['uuid'] ) ) . '">Manage fields</a></td></tr>'; }
			echo '</tbody></table></div>';
			if ( count( $ids ) === 50 ) { echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=msc&type=' . $type . '&after=' . end( $ids ) ) ) . '">Next page</a></p>'; }
			echo '</div>'; return;
		}
		$global = ! $r || self::global_scope( $_GET['mode'] ?? '' );
		if ( ! current_user_can( $global ? ( $r ? 'msc_edit_global' : 'msc_create_global' ) : 'msc_override_local' ) ) { echo '<p>You do not have permission for this editing mode.</p></div>'; return; }
		if ( ! $r ) { EpisodeAdmin::new_context( $type ); }
		if ( $r ) {
			PersonReview::notice( $r );
			if ( $global && CatalogCsvImport::allowed() && 'active' === $r['state'] ) {
				echo '<p>Shared record #' . (int) $r['id'] . ' &nbsp; <a class="button" href="' . esc_url( CatalogCsvAdmin::update_url( $r ) ) . '">Download update CSV</a></p>';
			}
			EpisodeAdmin::context( $r, $global ); ComicAdmin::context( $r, $global );
			if ( function_exists( 'acf_form' ) ) { echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=msc-acf&record=' . $r['uuid'] . '&scope=' . ( $global ? 'global' : 'local' ) ) ) . '">Edit supported fields with ACF</a></p>'; }
			echo '<p><code>' . esc_html( $r['uuid'] ) . '</code> · Global revision ' . esc_html( $r['version'] ) . '</p><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=msc&record=' . $r['uuid'] . '&mode=' . ( $global ? 'local' : 'global' ) ) ) . '">' . ( $global ? 'Switch to local overrides' : 'Switch to global editing' ) . '</a></p>';
			if ( ! $r['mapping'] ) { Queue::sync( (int) $r['id'], get_current_blog_id() ); echo '<p>Local post is queued. Refresh after synchronization.</p></div>'; return; }
		}
		echo '<div class="msc-workspace-scope"><strong class="msc-workspace-badge" data-scope="' . ( $global ? 'global' : 'local' ) . '">' . ( $global ? 'Global editing' : 'Local editing' ) . '</strong>';
		echo '<span>' . ( $global ? 'Saving updates every site that inherits these fields.' : 'Use Override to customize a field for this site.' ) . '</span></div>';
		self::form_start( $global ? 'global' : 'local' ); self::hidden( 'type', $type ); self::hidden( 'record', $r['uuid'] ?? '' ); self::hidden( 'version', $r['version'] ?? 0 ); self::hidden( 'local_version', $r['mapping']['local_version'] ?? 0 );
		$managed = array_merge( CreditEditor::keys( $schema ), CreditEditor::legacy( $schema ) );
		$entities = EntityEditor::fields( $schema, $global );
		$managed = array_merge( $managed, array_column( $entities, 'names' ) );
		$editor_data = $r[ $global ? 'global' : 'data' ] ?? array();
		$overview = EditorLayout::overview( $type, $schema, $editor_data );
		if ( $overview ) { $managed = array_merge( $managed, array_diff( Overview::keys( $type ), array( $overview ) ) ); }
		$combined_release = MovieEditorial::combined_release_editor( $type, $schema, $global );
		if ( $combined_release ) { $managed[] = 'additional_release_dates'; }
		$fields = array_filter( $schema['fields'], static fn( $field, $key ) => empty( $field['hidden'] ) && ! in_array( $key, $managed, true ), ARRAY_FILTER_USE_BOTH );
		EditorLayout::render( $fields, $type, static function ( array $fields ) use ( $entities, $r, $global, $type, $combined_release, $overview, $editor_data ) {
			echo '<table class="form-table msc-fields"><tbody>';
			foreach ( $fields as $key => $field ) {
				if ( isset( $entities[ $key ] ) ) {
					echo '<tr><th><label for="msc-' . esc_attr( $key ) . '">' . esc_html( $entities[ $key ]['label'] ) . '</label></th><td>';
					EntityEditor::control( $key, $field, $entities[ $key ], $r ?? array(), $global );
					echo '</td></tr>';
					continue;
				}
				$value = $r ? ( $editor_data[ $key ] ?? '' ) : ( 'parent_show' === $key ? sanitize_text_field( $_GET['parent'] ?? '' ) : ( Comics::defaults( $type )[ $key ] ?? '' ) );
				$merged_dates = $combined_release && 'release_history' === $key;
				if ( $merged_dates ) { $value = MovieEditorial::release_history( $editor_data ); }
				if ( '' === $value && in_array( $field['type'], array( 'json', 'media', 'media_list', 'multiselect', 'relationship_list' ), true ) ) { $value = array(); }
				$label = esc_html( EditorLayout::label( $type, $key, $field, $overview ) );
				echo '<tr><th>' . ( StructuredField::uses( $key, $field ) ? '<span id="msc-' . esc_attr( $key ) . '-label">' . $label . '</span>' : '<label for="msc-' . esc_attr( $key ) . '">' . $label . '</label>' ) . '</th><td>';
				if ( ! $global ) {
					$overridden = array_key_exists( $key, $r['overrides'] ) || ( $merged_dates && array_key_exists( 'additional_release_dates', $r['overrides'] ) );
					echo '<details><summary>Global value · ' . ( $overridden ? 'Overridden here' : 'Inherited' ) . '</summary>';
					if ( in_array( $field['type'], array( 'media', 'media_list' ), true ) ) { echo '<div class="msc-media-previews">' . Media::previews( $r['global'][ $key ] ?? array(), 'media_list' === $field['type'] ) . '</div>'; }
					elseif ( 'richtext' === $field['type'] ) { echo wp_kses_post( wpautop( $r['global'][ $key ] ?? '' ) ); }
					elseif ( 'json' === $field['type'] || StructuredField::uses( $key, $field ) ) { echo StructuredField::preview( $merged_dates ? MovieEditorial::release_history( $r['global'] ) : ( $r['global'][ $key ] ?? array() ) ); }
					else { echo '<pre>' . esc_html( self::text( $r['global'][ $key ] ?? '' ) ) . '</pre>'; }
					echo '</details>';
					if ( false === ( $field['override'] ?? true ) ) { echo '<p>Network locked; local overrides disabled.</p></td></tr>'; continue; }
					echo '<label><input type="checkbox" name="override[' . esc_attr( $key ) . ']" value="1" ' . checked( $overridden, true, false ) . '> Override on this site (including an intentionally empty value)</label>';
				}
				if ( $merged_dates ) {
					self::hidden( 'release_history_original', wp_json_encode( $value, JSON_PRESERVE_ZERO_FRACTION ) );
					$sources = MovieEditorial::release_sources( $editor_data );
					StructuredField::control( $key, 'fields[release_history]', 'msc-release_history', $value, false, $sources );
				} else {
					self::input( $key, $field, $value );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		} );
		CreditEditor::control( $schema, $editor_data, $r['overrides'] ?? array(), $global, 'fields' );
		if ( ! $global && current_user_can( 'msc_publish_local' ) ) {
			echo '<label>Publish on this website <select name="status">';
			foreach ( array( 'draft', 'publish', 'private', 'unpublished', 'removed' ) as $status ) { echo '<option ' . selected( $r['mapping']['status'], $status, false ) . '>' . esc_html( $status ) . '</option>'; }
			echo '</select></label><p class="description">Removed deletes only the local post. Choosing another status recreates it with its overrides preserved.</p>';
		}
		submit_button( $global ? 'Save global record' : 'Save local overrides' ); echo '</form>';
		if ( ! empty( $r['mapping']['post_id'] ) ) { StructuredData::shared_panel( (int) $r['mapping']['post_id'] ); }
		if ( $r && $global ) { Propagation::render( $r ); }
		if ( $r && $global && 'msc_show' === $r['type'] ) { self::episodes( $r ); }
		if ( $r && current_user_can( 'msc_edit_global' ) ) {
			echo '<details><summary>Global revision history and recovery</summary><ul>';
			foreach ( Plugin::store()->revisions( $r['id'] ) as $v ) { echo '<li>Revision ' . esc_html( $v['version'] ) . ' · ' . esc_html( $v['created_at'] ) . ' UTC · user ' . esc_html( $v['actor'] ) . '</li>'; }
			echo '</ul>'; self::form_start( 'restore' ); self::hidden( 'record', $r['uuid'] ); self::hidden( 'version', $r['version'] ); echo '<label>Restore data from revision <input type="number" min="1" name="revision" required></label>'; submit_button( 'Restore as a new global revision', 'secondary' ); echo '</form></details>';
		}
		if ( $r && current_user_can( 'manage_network_options' ) ) {
			echo '<details><summary>Global lifecycle (network administrator)</summary><p>Trashing or archiving unpublishes all local posts after propagation. Restoring preserves local publication preferences. Permanent purge is deliberately unavailable.</p>';
			self::form_start( 'lifecycle' ); self::hidden( 'record', $r['uuid'] ); self::hidden( 'version', $r['version'] ); echo '<select name="state"><option>active</option><option>trash</option><option>archived</option></select><p><label>Confirm global UUID <input class="large-text" name="confirm" required></label></p>'; submit_button( 'Change global lifecycle', 'secondary' ); echo '</form></details>';
		}
		echo '</div>';
	}
	private static function episodes( array $show ): void {
		echo '<h2>Global Episodes by season</h2>';
		foreach ( Relationships::seasons( $show['uuid'] ) as $season => $episodes ) {
			echo '<h3>' . esc_html( 'unknown' === $season ? 'Season not set' : 'Season ' . $season ) . '</h3><ul>';
			foreach ( $episodes as $e ) { echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=msc&record=' . $e['uuid'] ) ) . '">' . esc_html( EpisodeAdmin::position( $e['data'] ) . ' — ' . ( $e['data']['title'] ?? '(Untitled)' ) ) . '</a> · ' . esc_html( $e['data']['release_date'] ?? '' ) . '</li>'; }
			echo '</ul>';
		}
	}
	public static function metaboxes(): void {
		foreach ( array_keys( Schema::all() ) as $type ) { remove_meta_box( 'postimagediv', $type, 'side' ); }
		foreach ( Schema::all() as $type => $schema ) { if ( Schema::enabled( $type ) ) { add_meta_box( 'msc-inheritance', 'Shared content: local editing', array( self::class, 'metabox' ), $type, 'normal', 'high', array( '__block_editor_compatible_meta_box' => true ) ); } }
	}
	public static function metabox( \WP_Post $post ): void {
		$r = Plugin::store()->by_post( $post->ID );
		if ( ! $r ) { echo '<p>The first save creates a global record. Only users with Create Global permission can do this.</p>'; return; }
		EpisodeAdmin::context( Plugin::store()->resolved( (int) $r['id'] ) );
		$m = Plugin::store()->mapping( (int) $r['id'] );
		self::hidden( 'msc_expected_version', $m['local_version'] );
		echo '<p>Edits here create <strong>local overrides</strong>. Use Manage fields to edit the published overview, view global values, reset inheritance, edit media, or make a global change.</p><p><code>' . esc_html( $r['uuid'] ) . '</code> · ' . esc_html( count( Plugin::store()->overrides( (int) $r['id'] ) ) ) . ' overrides · local revision ' . esc_html( $m['local_version'] ) . '</p><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=msc&record=' . $r['uuid'] ) ) . '">Manage fields and inheritance</a></p>';
	}
	public static function global_scope( $scope ): bool { return 'global' === $scope || '' === $scope && current_user_can( 'msc_edit_global' ); }
	public static function network_page(): void {
		$queue = Queue::status();
		echo '<div class="wrap msc"><header class="msc-workspace-header"><h1>Shared Content Network</h1><div class="msc-workspace-actions">';
		echo '<a class="button button-primary" href="' . esc_url( network_admin_url( 'admin.php?page=msc-sites' ) ) . '">Sites and Content Types</a>';
		echo '<a class="button" href="' . esc_url( network_admin_url( 'admin.php?page=msc-igdb-settings' ) ) . '">IGDB API settings</a>';
		echo '<a class="button" href="#categories">Categories</a></div></header>';
		echo '<section class="msc-workspace-header"><h2>Synchronization</h2><dl class="msc-queue-status">';
		foreach ( array( 'pending' => 'Pending jobs', 'failed' => 'Failed jobs' ) as $key => $label ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( number_format_i18n( $queue[ $key ] ) ) . '</dd></div>';
		}
		echo '</dl>';
		global $wpdb;
		$jobs = $wpdb->get_results( 'SELECT job_key,attempts,state,last_error FROM ' . Database::table( 'jobs' ) . " WHERE last_error<>'' ORDER BY id LIMIT 50", ARRAY_A );
		if ( $jobs ) {
			echo '<details><summary>Job errors</summary><div class="msc-admin-table" role="region" aria-label="Job errors" tabindex="0"><table class="widefat striped">';
			echo '<thead><tr><th>Job</th><th>State</th><th>Attempts</th><th>Last error</th></tr></thead><tbody>';
			foreach ( $jobs as $job ) {
				echo '<tr><td><code>' . esc_html( $job['job_key'] ) . '</code></td><td>' . esc_html( ucfirst( $job['state'] ) ) . '</td>';
				echo '<td>' . esc_html( $job['attempts'] ) . '</td><td>' . esc_html( $job['last_error'] ) . '</td></tr>';
			}
			echo '</tbody></table></div></details>';
		}
		self::form_start( 'retry' );
		submit_button( 'Retry failed jobs', 'secondary' );
		echo '</form><p class="description">Run the queue every minute with <code>wp msc queue --limit=100</code>.</p></section>';
		echo '<details class="msc-workspace-header"><summary>Set content types by site ID</summary><p>Choose all catalog types that should be active on the site.</p>';
		self::form_start( 'participate' ); echo '<label>Site ID <input type="number" name="site" min="1" required></label>';
		foreach ( Schema::all() as $type => $s ) { echo '<p><label><input type="checkbox" name="types[]" value="' . esc_attr( $type ) . '">' . esc_html( $s['label'] ) . '</label></p>'; }
		echo '<p>Submit the complete type selection for the site. None disables all shared types.</p>'; submit_button( 'Set site participation' ); echo '</form></details><h2>Sites</h2><ul>';
		foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 100, 'offset' => absint( $_GET['offset'] ?? 0 ) ) ) as $site ) { echo '<li>' . esc_html( $site->blog_id . ': ' . $site->domain . $site->path . ' — ' . implode( ', ', get_blog_option( (int) $site->blog_id, 'msc_types', array() ) ) ) . '</li>'; }
		echo '</ul><p><a href="' . esc_url( network_admin_url( 'admin.php?page=msc-network&offset=' . ( absint( $_GET['offset'] ?? 0 ) + 100 ) ) ) . '">Next 100 sites</a></p>';
		echo '<h2 id="categories">Categories</h2><p>Add reusable choices for every site. Existing values are preserved; choosing a category also assigns the native WordPress taxonomy on each site.</p>';
		self::form_start( 'category' ); echo '<label>Category <select name="taxonomy">'; foreach ( Taxonomies::definitions() as $key => $definition ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $definition[0] ) . '</option>'; } echo '</select></label> <label>Name <input name="category_name" maxlength="180" required></label>'; submit_button( 'Add category choice', 'secondary' ); echo '</form>';
		echo '<details class="msc-workspace-header"><summary>Advanced type and field schemas</summary><p>Changes to field types require a data migration. Back up the current schema before editing.</p>';
		self::form_start( 'schemas' ); echo '<textarea class="large-text code" rows="24" name="schemas">' . esc_textarea( wp_json_encode( Schema::all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</textarea>'; submit_button( 'Save network schemas' ); echo '</form></details></div>';
	}
	public static function save(): void {
		check_admin_referer( 'msc_save' );
		$action = sanitize_key( $_POST['msc_action'] ?? '' ); $redirect = admin_url( 'admin.php?page=msc' );
		try {
			$id = sanitize_text_field( $_POST['record'] ?? '' ); $r = $id ? Plugin::store()->get( $id ) : null;
			if ( in_array( $action, array( 'global', 'local' ), true ) ) {
				if ( isset( $_POST['streaming_services'] ) ) { throw new \InvalidArgumentException( 'This editor was updated. Refresh the page before saving.' ); }
				$type = $r['type'] ?? sanitize_key( $_POST['type'] ?? '' ); $schema = Schema::get( $type ); $values = array(); $reset = array();
				$global = 'global' === $action;
				$request = wp_unslash( array_intersect_key( $_POST, array( 'entities' => true, 'override' => true ) ) );
				$entities = EntityEditor::submitted( EntityEditor::fields( $schema, $global ), $request );
				$managed = array_merge( CreditEditor::legacy( $schema ), array_keys( $entities ), array_column( $entities, 'names' ) );
				$combined_release = isset( $_POST['release_history_original'] ) && MovieEditorial::combined_release_editor( $type, $schema, $global );
				if ( $combined_release ) { array_push( $managed, 'release_history', 'additional_release_dates' ); }
				$prose = Overview::keys( $type );
				foreach ( $schema['fields'] as $key => $field ) {
					if ( ! empty( $field['hidden'] ) || in_array( $key, $managed, true ) ) { continue; }
					if ( in_array( $key, $prose, true ) && ! isset( $_POST['fields'][ $key ] ) ) { continue; }
					if ( 'local' === $action && empty( $_POST['override'][ $key ] ) ) { if ( false !== ( $field['override'] ?? true ) ) { $reset[] = $key; } continue; }
					$value = wp_unslash( $_POST['fields'][ $key ] ?? '' );
					if ( in_array( $field['type'], array( 'json', 'media', 'media_list', 'multiselect', 'relationship_list' ), true ) ) { $value = is_array( $value ) ? $value : json_decode( $value ?: '[]', true, 32, JSON_THROW_ON_ERROR ); }
					$values[ $key ] = $value;
				}
				$resolved = ! $global && ( $entities || $combined_release ) ? Plugin::store()->resolved( $id ) : null;
				if ( $entities ) {
					$record = $global ? $r : $resolved;
					EntityEditor::changes( $entities, $request, $record ?? array(), $global, $values, $reset );
				}
				if ( $combined_release ) {
					$release_keys = array( 'release_history', 'additional_release_dates' );
					if ( ! $global && empty( $_POST['override']['release_history'] ) ) {
						$reset = array_merge( $reset, $release_keys );
					} else {
						$dates = json_decode( wp_unslash( $_POST['fields']['release_history'] ?? '[]' ), true, 32, JSON_THROW_ON_ERROR );
						$original_dates = json_decode( wp_unslash( $_POST['release_history_original'] ), true, 32, JSON_THROW_ON_ERROR );
						if ( $dates !== $original_dates ) {
							$sources = json_decode( wp_unslash( $_POST['release_history_sources'] ?? '[]' ), true, 32, JSON_THROW_ON_ERROR );
							$values += MovieEditorial::split_release_history( $dates, $sources );
						} elseif ( $resolved && ! array_intersect( $release_keys, array_keys( $resolved['overrides'] ) ) ) {
							foreach ( $release_keys as $key ) { $values[ $key ] = $resolved['data'][ $key ] ?? array(); }
						}
					}
				}
				if ( 'global' === $action ) {
					$r = $r ? Plugin::store()->update( $id, $values, absint( $_POST['version'] ) ) : Plugin::store()->create( $type, $values );
					Propagation::send( $r );
					self::notice( 'Global revision saved. Check Site synchronization for each site’s delivery and local overrides.' );
				} else { Plugin::store()->local( $id, $values, $reset, absint( $_POST['local_version'] ), isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : null ); self::notice( 'Local overrides saved.' ); }
				$redirect = admin_url( 'admin.php?page=msc&record=' . $r['uuid'] . ( 'global' === $action ? '&mode=global' : '&mode=local' ) );
			} elseif ( 'category' === $action ) { Taxonomies::add_choice( sanitize_key( $_POST['taxonomy'] ?? '' ), wp_unslash( $_POST['category_name'] ?? '' ) ); self::notice( 'Category choice added for all sites.' ); $redirect = network_admin_url( 'admin.php?page=msc-network#categories' ); } elseif ( 'schemas' === $action ) { Schema::save( json_decode( wp_unslash( $_POST['schemas'] ), true, 64, JSON_THROW_ON_ERROR ) ); self::notice( 'Schemas saved. Re-save participation to rematerialize sites after schema changes.' ); $redirect = network_admin_url( 'admin.php?page=msc-network' ); }
			elseif ( 'participate' === $action ) { Schema::participate( absint( $_POST['site'] ), array_map( 'sanitize_key', (array) ( $_POST['types'] ?? array() ) ) ); self::notice( 'Participation saved; materialization is queued.' ); $redirect = network_admin_url( 'admin.php?page=msc-network' ); }
			elseif ( 'retry' === $action ) { Queue::retry(); self::notice( 'Failed jobs queued for retry.' ); $redirect = network_admin_url( 'admin.php?page=msc-network' ); }
			elseif ( 'restore' === $action ) { Plugin::store()->restore( $id, absint( $_POST['revision'] ), absint( $_POST['version'] ) ); self::notice( 'Global data restored as a new revision; propagation queued.' ); $redirect .= '&record=' . rawurlencode( $id ); }
			elseif ( 'lifecycle' === $action ) { if ( ! hash_equals( $id, sanitize_text_field( $_POST['confirm'] ?? '' ) ) ) { throw new \InvalidArgumentException( 'Confirmation UUID does not match.' ); } Plugin::store()->update( $id, array(), absint( $_POST['version'] ), sanitize_key( $_POST['state'] ) ); self::notice( 'Global lifecycle changed; propagation queued.' ); $redirect .= '&record=' . rawurlencode( $id ); }
			else { throw new \InvalidArgumentException( 'Unknown action.' ); }
		} catch ( \Throwable $e ) { self::notice( $e->getMessage(), 'error' ); $redirect = wp_get_referer() ?: $redirect; }
		wp_safe_redirect( $redirect ); exit;
	}
}
