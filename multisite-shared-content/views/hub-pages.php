<?php
namespace MSC;
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap msc-hubs">
	<h1>Hub Pages</h1>
	<?php if ( ! empty( $_GET['restored'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>The standard tag layout is back. Your custom layout is saved as a draft.</p></div>
	<?php endif; ?>
	<p>Choose a tag to design its first page in the block editor. Publishing changes the layout at the existing tag URL. Restoring the standard layout keeps your work as a draft.</p>
	<div class="msc-hubs-tools">
		<nav aria-label="Tag filters">
			<a href="<?php echo esc_url( self::url() ); ?>" <?php if ( ! $custom && ! $single ) { echo 'aria-current="page"'; } ?>>All tags</a>
			<a href="<?php echo esc_url( self::url( array( 'custom' => 1 ) ) ); ?>" <?php if ( $custom ) { echo 'aria-current="page"'; } ?>>Custom layouts</a>
		</nav>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<?php if ( $custom ) : ?><input type="hidden" name="custom" value="1"><?php endif; ?>
			<label class="screen-reader-text" for="msc-hub-search">Tag name or slug</label>
			<input type="search" id="msc-hub-search" name="s" placeholder="Tag name or slug" value="<?php echo esc_attr( $search ); ?>">
			<button class="button">Search tags</button>
		</form>
	</div>
	<table class="widefat striped">
		<thead><tr><th scope="col">Tag</th><th scope="col">Posts</th><th scope="col">Layout</th><th scope="col">Actions</th></tr></thead>
		<tbody>
		<?php foreach ( $tags as $tag ) :
			$layout = self::layout( $tag->term_id );
			$live = self::active( $layout );
			$action = $layout ? 'restore' : 'create';
			$status = 'Standard';
			if ( $layout ) {
				$status = 'publish' === $layout->post_status
					? ( $live ? 'Live' : 'Password protected' )
					: ( get_post_status_object( $layout->post_status )->label ?? 'Inactive' );
			}
			?>
			<tr>
				<th scope="row"><strong><?php echo esc_html( $tag->name ); ?></strong><span><?php echo esc_html( $tag->slug ); ?></span></th>
				<td data-label="Posts"><?php echo esc_html( number_format_i18n( $tag->count ) ); ?></td>
				<td data-label="Layout"><span class="msc-hub-state<?php if ( $live ) { echo ' is-live'; } ?>"><?php echo esc_html( $status ); ?></span></td>
				<td><div class="msc-hub-actions">
					<?php if ( $layout ) : ?>
						<a class="button" href="<?php echo esc_url( get_edit_post_link( $layout->ID, 'raw' ) ); ?>">Edit layout</a>
					<?php endif; ?>
					<?php if ( ! $layout || in_array( $layout->post_status, array( 'publish', 'future' ), true ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="msc_hub_layout">
							<input type="hidden" name="operation" value="<?php echo esc_attr( $action ); ?>">
							<input type="hidden" name="tag_id" value="<?php echo esc_attr( $tag->term_id ); ?>">
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::nonce( $action, $tag->term_id, $layout ) ) ); ?>">
							<button class="button"><?php echo $layout ? 'Restore tag layout' : 'Create Hub Page'; ?></button>
						</form>
					<?php endif; ?>
					<a href="<?php echo esc_url( get_tag_link( $tag ) ); ?>">View tag</a>
				</div></td>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $tags ) : ?>
			<tr><td colspan="4">No matching tags. <a href="<?php echo esc_url( self::url() ); ?>">Show all tags</a> or <a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=post_tag' ) ); ?>">manage tags</a>.</td></tr>
		<?php endif; ?>
		</tbody>
	</table>
	<?php if ( $count > self::PER_PAGE ) : ?>
		<nav class="msc-hub-pages" aria-label="Tag pages">
			<?php echo wp_kses_post( paginate_links( array(
				'base' => self::url( array( 's' => $search, 'custom' => (int) $custom ) ) . '&paged=%#%',
				'format' => '', 'current' => $page, 'total' => (int) ceil( $count / self::PER_PAGE ),
			) ) ); ?>
		</nav>
	<?php endif; ?>
</div>
