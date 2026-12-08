<?php
use MSC\EditorialCoverage;

$is_tea = 'get-the-tea' === $section;
$noun = $is_tea ? 'coverage hub' : 'story';
$items = $is_tea ? 'coverage hubs' : 'posts';
$slots = msc_cs_d_featured_slots( $is_tea ? (array) get_option( EditorialCoverage::TEA_OPTION, array() ) : msc_cs_d_featured_ids(), $is_tea ? EditorialCoverage::TYPE : 'post' );
$stories = array_map( static fn( ?WP_Post $post ): ?array => $post ? msc_cs_d_featured_story( $post ) : null, $slots );
?>
<div class="wrap msc-featured">
	<div class="msc-featured-heading">
		<h1><?php echo esc_html( $title ); ?></h1>
		<a class="button" href="<?php echo esc_url( home_url( '/#' . $section ) ); ?>">View homepage</a>
	</div>
	<?php if ( isset( $_GET['updated'] ) ) { ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $title . ' saved.' ); ?></p></div>
	<?php } ?>
	<?php if ( $is_tea ) { ?>
		<p>Choose the developing stories to feature on the homepage. <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . EditorialCoverage::TYPE ) ); ?>">Create a coverage hub</a> to set its headline, image and story tag.</p>
	<?php } ?>
	<noscript><p>Enable JavaScript to edit the positions.</p></noscript>
	<form id="msc-featured-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
		data-stories="<?php echo esc_attr( wp_json_encode( $stories, JSON_INVALID_UTF8_SUBSTITUTE ) ); ?>"
		data-section="<?php echo esc_attr( $section ); ?>" data-noun="<?php echo esc_attr( $noun ); ?>" data-items="<?php echo esc_attr( $items ); ?>"
		data-search-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
		data-search-nonce="<?php echo esc_attr( wp_create_nonce( $is_tea ? 'msc_rt_search_get_the_tea' : 'msc_cs_d_search_featured' ) ); ?>" hidden>
		<input type="hidden" name="action" value="msc_cs_d_save_featured">
		<input type="hidden" name="section" value="<?php echo esc_attr( $section ); ?>">
		<?php wp_nonce_field( $is_tea ? 'msc_rt_save_get_the_tea' : 'msc_cs_d_save_featured' ); ?>
		<?php if ( $is_tea ) { ?>
			<p>
				<label for="msc-tea-heading"><strong>Homepage section heading</strong></label><br>
				<input class="regular-text" id="msc-tea-heading" name="msc_tea_heading" maxlength="100" value="<?php echo esc_attr( get_option( EditorialCoverage::TEA_HEADING, '' ) ); ?>" placeholder="Get the Tea">
			</p>
		<?php } ?>
		<div class="msc-featured-layout">
			<div>
				<div class="msc-featured-board-heading">
					<h2><?php echo esc_html( ucfirst( $noun ) . ' positions' ); ?></h2>
					<span data-filled></span>
				</div>
				<p class="description"><?php echo esc_html( "Select a square to choose a $noun. Drag a $noun to another square or use its Move button." ); ?></p>
				<ol class="msc-featured-grid">
					<?php foreach ( $slots as $index => $post ) { ?>
						<li class="msc-featured-slot">
							<input type="hidden" name="featured_posts[]" value="<?php echo esc_attr( $post->ID ?? 0 ); ?>">
							<button type="button" class="msc-featured-card" data-pick aria-controls="msc-featured-picker" aria-pressed="false">
								<img alt="" draggable="false" hidden>
								<span class="msc-featured-position">Position <?php echo esc_html( $index + 1 ); ?></span>
								<span class="msc-featured-add" aria-hidden="true"><span class="dashicons dashicons-plus-alt2"></span> <?php echo esc_html( 'Add ' . $noun ); ?></span>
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
				<h2 data-picker-title><?php echo esc_html( 'Choose a ' . $noun ); ?></h2>
				<p data-picker-hint><?php echo esc_html( 'Select a position to search published ' . $items . '.' ); ?></p>
				<div data-picker-fields hidden>
					<label for="msc-featured-search"><?php echo esc_html( 'Search published ' . $items ); ?></label>
					<input type="search" id="msc-featured-search" autocomplete="off">
					<p data-search-status role="status"></p>
					<ul data-results aria-label="<?php echo esc_attr( 'Published ' . $items ); ?>"></ul>
				</div>
			</div>
		</div>
		<div class="screen-reader-text" role="status" data-announcement></div>
	</form>
</div>
