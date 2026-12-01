<?php
$slots = msc_cs_d_featured_slots( msc_cs_d_featured_ids() );
$stories = array_map( static fn( ?WP_Post $post ): ?array => $post ? msc_cs_d_featured_story( $post ) : null, $slots );
?>
<div class="wrap msc-featured">
	<div class="msc-featured-heading">
		<h1>Featured Posts</h1>
		<a class="button" href="<?php echo esc_url( home_url( '/homepage-preview-d/#featured' ) ); ?>">View homepage preview</a>
	</div>
	<?php if ( isset( $_GET['updated'] ) ) { ?>
		<div class="notice notice-success is-dismissible"><p>Featured posts saved.</p></div>
	<?php } ?>
	<noscript><p>Enable JavaScript to edit featured story positions.</p></noscript>
	<form id="msc-featured-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
		data-stories="<?php echo esc_attr( wp_json_encode( $stories, JSON_INVALID_UTF8_SUBSTITUTE ) ); ?>"
		data-search-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
		data-search-nonce="<?php echo esc_attr( wp_create_nonce( 'msc_cs_d_search_featured' ) ); ?>" hidden>
		<input type="hidden" name="action" value="msc_cs_d_save_featured">
		<?php wp_nonce_field( 'msc_cs_d_save_featured' ); ?>
		<div class="msc-featured-layout">
			<div>
				<div class="msc-featured-board-heading">
					<h2>Story positions</h2>
					<span data-filled></span>
				</div>
				<p class="description">Select a square to choose a story. Drag a story to another square or use its Move button.</p>
				<ol class="msc-featured-grid">
					<?php foreach ( $slots as $index => $post ) { ?>
						<li class="msc-featured-slot">
							<input type="hidden" name="featured_posts[]" value="<?php echo esc_attr( $post->ID ?? 0 ); ?>">
							<button type="button" class="msc-featured-card" data-pick aria-controls="msc-featured-picker" aria-pressed="false">
								<img alt="" draggable="false" hidden>
								<span class="msc-featured-position">Position <?php echo esc_html( $index + 1 ); ?></span>
								<span class="msc-featured-add" aria-hidden="true"><span class="dashicons dashicons-plus-alt2"></span> Add story</span>
								<span class="msc-featured-title" data-title hidden></span>
							</button>
							<div class="msc-featured-actions" data-actions hidden>
								<button type="button" class="button-link" data-move>Move</button>
								<button type="button" class="button-link" data-remove>Remove</button>
							</div>
						</li>
					<?php } ?>
				</ol>
				<?php submit_button(); ?>
			</div>
			<div id="msc-featured-picker" class="msc-featured-picker">
				<h2 data-picker-title>Choose a story</h2>
				<p data-picker-hint>Select a position to search published posts.</p>
				<div data-picker-fields hidden>
					<label for="msc-featured-search">Search published posts</label>
					<input type="search" id="msc-featured-search" autocomplete="off">
					<p data-search-status role="status"></p>
					<ul data-results aria-label="Published posts"></ul>
				</div>
			</div>
		</div>
		<div class="screen-reader-text" role="status" data-announcement></div>
	</form>
</div>
