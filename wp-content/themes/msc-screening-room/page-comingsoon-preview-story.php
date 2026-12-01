<?php
/** Template Name: ComingSoon Preview Story */
require_once __DIR__ . '/inc/comingsoon-preview.php';

$requested = $_GET['design'] ?? '';
$variant = 'a';
if ( in_array( $requested, array( 'b', 'c' ), true ) && msc_cs_preview_home( $requested ) ) { $variant = $requested; }
$home_id = msc_cs_preview_home( $variant );
msc_cs_detail_styles( $variant );
get_header( 'comingsoon-preview', array( 'preview_home' => $home_id, 'preview_variant' => $variant ) );
?>
<main id="main" class="cs-frame cs-detail-preview">
	<?php while ( have_posts() ) {
		the_post();
		if ( post_password_required() ) {
			echo get_the_password_form();
		} else {
			get_template_part( 'parts/comingsoon-detail-article', null, array( 'story' => get_post(), 'home_id' => $home_id, 'research' => false, 'back' => true ) );
		}
	} ?>
</main>
<?php get_footer( 'comingsoon-preview', array( 'sources' => true ) ); ?>
