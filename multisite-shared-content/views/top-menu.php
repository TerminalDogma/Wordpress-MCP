<?php
namespace MSC;
defined( 'ABSPATH' ) || exit;
$result = sanitize_key( $_GET['result'] ?? '' );
$messages = array(
	'saved' => 'Top menu saved.',
	'changed' => 'Another editor saved the menu first. Review the current links before editing again.',
	'error' => 'WordPress could not save the menu. Please try again.',
);
?>
<div class="wrap msc-menu-editor">
	<h1>Top Menu <a class="page-title-action" href="<?php echo esc_url( home_url( '/' ) ); ?>">View homepage</a></h1>
	<?php if ( isset( $messages[ $result ] ) ) { ?>
		<div class="notice notice-<?php echo 'saved' === $result ? 'success' : 'error'; ?>"><p><?php echo esc_html( $messages[ $result ] ); ?></p></div>
	<?php } ?>
	<p>Manage primary navigation for <strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>. Other header buttons and catalog links stay in place.</p>
	<noscript>Enable JavaScript to edit this menu.</noscript>
	<div id="msc-menu-board" data-menu="<?php echo esc_attr( wp_json_encode( $model ) ); ?>">
		<div class="msc-menu-config">
			<fieldset>
				<legend>Homepage navigation</legend>
				<label><input type="radio" name="mode" value="match">Match main menu</label>
				<label><input type="radio" name="mode" value="separate">Separate menu</label>
			</fieldset>
			<form id="msc-menu-save" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="msc_save_top_menu">
				<input type="hidden" name="version" value="<?php echo esc_attr( self::version() ); ?>">
				<input type="hidden" name="items">
				<?php wp_nonce_field( self::OPTION ); ?>
				<button type="submit" class="button button-primary" disabled>Save menu</button>
			</form>
		</div>
		<p class="description" id="msc-menu-help"></p>
		<div id="msc-menu-feedback" role="status"></div>
		<div class="msc-menu-grid">
			<div>
				<div class="msc-menu-switch">
					<button type="button" data-area="main">Main menu</button>
					<button type="button" data-area="home">Homepage menu</button>
				</div>
				<p>Drag to reorder. Use the arrows to move or nest items, or choose a parent under Edit.</p>
				<div id="msc-menu-tree"></div>
				<button class="button" type="button" id="msc-menu-restore">Restore defaults</button>
			</div>
			<form id="msc-menu-item">
				<h2>Add menu item</h2>
				<label>Link type
					<select id="msc-menu-type">
						<?php foreach ( $model['types'] as $type => $title ) { ?>
							<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $title ); ?></option>
						<?php } ?>
					</select>
				</label>
				<p id="msc-menu-hint" class="description"></p>
				<label hidden>Search this site<input type="search" id="msc-menu-query" autocomplete="off" placeholder="Search by name or title"></label>
				<label hidden>Destination<select id="msc-menu-target"></select></label>
				<label hidden>URL<input type="text" id="msc-menu-url" placeholder="https:// or /path"></label>
				<label>Menu label<input type="text" id="msc-menu-label" maxlength="120" required></label>
				<label>Parent item<select id="msc-menu-parent"></select></label>
				<p role="alert" id="msc-menu-error"></p>
				<button type="submit" class="button button-primary">Add item</button>
				<button type="button" class="button" id="msc-menu-cancel" hidden>Cancel</button>
			</form>
		</div>
	</div>
	<template id="msc-menu-row">
		<li>
			<div class="msc-menu-card">
				<span class="dashicons dashicons-menu" aria-hidden="true"></span>
				<div><strong></strong><small></small></div>
				<div class="msc-menu-tools">
					<button type="button" data-cmd="edit">Edit</button>
					<?php foreach ( array( 'up' => 'Move up', 'down' => 'Move down', 'left' => 'Move out one level', 'right' => 'Nest under previous item', 'trash' => 'Remove' ) as $key => $label ) { ?>
						<button type="button" data-cmd="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>"><span class="dashicons dashicons-<?php echo 'trash' === $key ? 'trash' : 'arrow-' . esc_attr( $key ) . '-alt2'; ?>" aria-hidden="true"></span></button>
					<?php } ?>
				</div>
			</div>
		</li>
	</template>
</div>
