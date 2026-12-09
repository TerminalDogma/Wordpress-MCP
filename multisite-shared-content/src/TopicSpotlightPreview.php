<?php
namespace MSC;

/** Render an unsaved spotlight with the actual front-end template at a known homepage viewport. */
final class TopicSpotlightPreview {
	public const ACTION = 'msc_spotlight_preview';

	public static function render(): void {
		if ( ! TopicSpotlight::can_edit() ) {
			wp_send_json_error( array( 'message' => 'You cannot preview this homepage.' ), 403 );
		}
		check_ajax_referer( self::ACTION );
		$input = wp_unslash( $_POST );
		$raw = $input['settings'] ?? '';
		$settings = is_string( $raw ) && strlen( $raw ) <= 4096 ? json_decode( $raw, true, 4 ) : null;
		if ( ! is_array( $settings ) ) {
			wp_send_json_error( array( 'message' => 'The spotlight preview could not read these settings.' ), 400 );
		}
		$key = $input['key'] ?? '';
		if ( ! is_string( $key ) || ! TopicSpotlight::is_key( $key ) ) {
			wp_send_json_error( array( 'message' => 'The spotlight preview could not read this placement.' ), 400 );
		}
		$row = $input['row'] ?? '';
		$slots = is_string( $row ) && strlen( $row ) <= 16384 ? json_decode( $row, true, 5 ) : null;
		$column = filter_var( $input['column'] ?? '', FILTER_VALIDATE_INT );
		if ( ! is_array( $slots ) || ! array_is_list( $slots ) || count( $slots ) > HomepageLayout::MAX_COLUMNS ||
			( $slots && ( false === $column || $key !== ( $slots[ $column ]['key'] ?? '' ) ) ) ) {
			wp_send_json_error( array( 'message' => 'The spotlight preview could not read this row.' ), 400 );
		}
		$slots = $slots ?: array( array( 'key' => $key, 'weight' => 1 ) );
		$weights = array();
		$recipes = array();
		try {
			$stored = TopicSpotlight::profiles( (array) get_option( HomepageLayout::OPTION, array() ) );
			$recipe = TopicSpotlight::sanitize_profile( $settings, $stored[ $key ] ?? array() );
			foreach ( $slots as $slot ) {
				$section = $slot['key'] ?? null;
				$weight = $slot['weight'] ?? null;
				if ( ! is_string( $section ) || strlen( $section ) > 64 || ! is_int( $weight ) || $weight < 1 || $weight > 100 ) {
					throw new \InvalidArgumentException( 'invalid' );
				}
				if ( '' === $section ) { continue; }
				$weights[ $section ] = $weight;
				if ( $section === $key ) {
					$recipes[ $key ] = $recipe;
				} elseif ( TopicSpotlight::is_key( $section ) && is_array( $slot['settings'] ?? null ) ) {
					$recipes[ $section ] = TopicSpotlight::sanitize_profile( $slot['settings'], $stored[ $section ] ?? array() );
				}
			}
		} catch ( \InvalidArgumentException $error ) {
			$message = match ( $error->getMessage() ) {
				'contrast' => 'Choose text and background colors with stronger contrast to update the preview.',
				'image' => 'Choose an available image from this site to update the preview.',
				'source' => 'Choose an available tag or title to update the preview.',
				'stories' => 'Choose up to four published stories from this site to update the preview.',
				default => 'Review the spotlight settings to update the preview.',
			};
			wp_send_json_error( array( 'message' => $message ), 400 );
		}

		$viewport = 'mobile' === ( $input['device'] ?? '' ) ? 390 : 1440;
		$identity = get_option( 'msc_site_identity', '' );
		ob_start();
		get_template_part( 'parts/network-homepage', null, array( 'spotlight_preview' => array(
			'key' => $key, 'weights' => $weights, 'recipes' => $recipes, 'desktop' => 1440 === $viewport,
		) ) );
		$preview = trim( (string) ob_get_clean() );
		ob_start();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<link rel="stylesheet" href="<?php echo esc_url( get_stylesheet_uri() ); ?>">
			<?php foreach ( array( '/assets/network.css', '/assets/comingsoon/homepage-d.css' ) as $file ) { ?>
				<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', filemtime( get_template_directory() . $file ), get_template_directory_uri() . $file ) ); ?>">
			<?php } ?>
			<style>body{margin:0;overflow:hidden}main{display:flow-root}.msc-spotlight-empty{padding:1rem;margin:0}</style>
		</head>
		<body class="csd-home" data-identity="<?php echo esc_attr( $identity ); ?>">
			<main inert data-spotlight-preview-content>
				<?php if ( '' === $preview ) { ?>
					<p class="msc-spotlight-empty"><?php echo 'manual' === $recipe['story_mode']
						? 'Select published stories to preview the spotlight.'
						: 'The spotlight will appear here when its source has published articles.'; ?></p>
				<?php } else { echo $preview; } ?>
			</main>
		</body>
		</html>
		<?php
		wp_send_json_success( array( 'html' => ob_get_clean(), 'viewport' => $viewport ) );
	}
}
