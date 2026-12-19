<?php
namespace MSC;
defined( 'ABSPATH' ) || exit;
$choices = self::choices();
$messages = array(
	'saved' => 'Article sidebar saved.',
	'changed' => 'Another editor saved this sidebar first. Review their changes below before editing again.',
	'error' => 'WordPress could not save the sidebar. Please try again.',
);
$status = sanitize_key( $_GET['sidebar'] ?? '' );
$sample = get_posts( array( 'post_type' => 'post', 'numberposts' => 1, 'post_status' => 'publish', 'has_password' => false, 'msc_cs_d_include_samples' => true ) );
?>
<div class="wrap msc-sidebar-editor">
	<h1>Article Sidebar <?php if ( $sample ) { ?><a class="page-title-action" href="<?php echo esc_url( get_permalink( $sample[0] ) ); ?>">View article</a><?php } ?></h1>
	<?php if ( isset( $messages[ $status ] ) ) { ?>
		<div class="notice notice-<?php echo 'saved' === $status ? 'success' : 'error'; ?>"><p><?php echo esc_html( $messages[ $status ] ); ?></p></div>
	<?php } ?>
	<p>Arrange modules for articles on <strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>. The sidebar moves below the article on small screens. Empty feeds and disabled ads are skipped.</p>
	<noscript><p>Enable JavaScript to edit the sidebar.</p></noscript>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="msc-side-form">
		<input type="hidden" name="action" value="msc_save_article_sidebar">
		<input type="hidden" name="version" value="<?php echo esc_attr( self::token() ); ?>">
		<input type="hidden" name="modules" value="<?php echo esc_attr( wp_json_encode( self::modules() ) ); ?>">
		<?php wp_nonce_field( self::OPTION ); ?>
		<div class="msc-side-board">
			<div>
				<h2>Sidebar order</h2>
				<p>Drag the handles or use the arrows. Open a feed to customize it.</p>
				<ol id="msc-side-list" data-limit="<?php echo self::LIMIT; ?>"></ol>
				<p id="msc-side-empty">No modules. Saving an empty layout removes the sidebar.</p>
				<div class="msc-side-actions">
					<button class="button button-primary" type="submit" disabled>Save sidebar</button>
					<button class="button button-secondary" type="button" id="msc-side-reset" data-defaults="<?php echo esc_attr( wp_json_encode( self::defaults() ) ); ?>">Restore defaults</button>
				</div>
				<p role="status" id="msc-side-status"></p>
			</div>
			<div class="msc-side-library">
				<h2>Add a module</h2>
				<p>Choose up to <?php echo self::LIMIT; ?> modules. Use each ad slot once.</p>
				<?php foreach ( $choices as $type => $title ) { ?>
					<button type="button" data-add="<?php echo esc_attr( $type ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php echo esc_html( $title ); ?></button>
				<?php } ?>
				<p>Manage ad sizes and code in Layouts → Ads as a network super admin.</p>
			</div>
		</div>
	</form>
	<template id="msc-side-row">
		<li>
			<div class="msc-side-bar">
				<span class="dashicons dashicons-menu msc-drag" aria-hidden="true"></span>
				<div class="msc-side-name"><strong></strong><small></small></div>
				<button type="button" data-do="edit" aria-expanded="false">Edit</button>
				<button type="button" data-do="up" aria-label="Move up" title="Move up"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
				<button type="button" data-do="down" aria-label="Move down" title="Move down"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
				<button type="button" data-do="remove" aria-label="Remove" title="Remove"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
			</div>
			<div class="msc-side-fields" hidden>
				<label>Heading<input type="text" maxlength="100" data-key="heading"></label>
				<label>Category<select data-key="category">
					<option value="">Choose category</option>
					<?php foreach ( get_categories( array( 'hide_empty' => false ) ) as $term ) { ?>
						<option value="<?php echo (int) $term->term_id; ?>"><?php echo esc_html( $term->name ); ?></option>
					<?php } ?>
				</select></label>
				<label>Items<select data-key="limit">
					<?php foreach ( range( 1, 6 ) as $i ) { ?><option><?php echo $i; ?></option><?php } ?>
				</select></label>
				<label>Display<select data-key="style"><option value="cards">Thumbnail cards</option><option value="headlines">Headlines only</option></select></label>
			</div>
		</li>
	</template>
</div>
