<?php
/**
 * Template Name: ComingSoon Detail Preview
 * Template Post Type: page, post
 */

require_once __DIR__ . '/inc/comingsoon-preview.php';

$preview = get_queried_object();
$is_movie = 'page' === $preview->post_type;
$kind = $is_movie ? 'Movie page' : 'Article';
$variant = msc_cs_preview_meta( $preview, 'detail_variant' );
$variant = in_array( $variant, array( 'b', 'c', 'research' ), true ) ? $variant : 'a';
$research = 'research' === $variant;
$home_id = msc_cs_preview_home( $variant );
msc_cs_detail_styles( $variant );

get_header( 'comingsoon-preview', array(
	'preview_home' => $home_id,
	'preview_variant' => $variant,
	'preview_label' => $kind . ' preview ' . strtoupper( $variant ),
	'preview_route' => $is_movie ? 'movie-page-preview-' : 'article-preview-',
) );
?>
<main id="main" class="cs-frame cs-detail-preview">
	<?php while ( have_posts() ) {
		the_post();
		if ( post_password_required() ) {
			echo get_the_password_form();
		} elseif ( $is_movie ) {
			$movie = get_page_by_path( 'iron-man', OBJECT, 'msc_movie' );
			$record = $movie ? msc_from_post( $movie->ID ) : null;
			$record = $record ? \MSC\Presentation::record( $record['id'] ) : null;
			if ( $record ) {
				get_template_part( 'parts/detail', 'movie', array( 'record' => $record, 'design_preview' => $variant ) );
				\MSC\Attribution::collect( $record );
			} else {
				?><h1>Iron Man</h1><p>This preview needs a published Iron Man entry on ComingSoon.</p><?php
			}
		} else {
			get_template_part( 'parts/comingsoon-detail-article', null, array( 'story' => $preview, 'research' => $research, 'home_id' => $home_id ) );
		}
	} ?>
</main>
<?php get_footer( 'comingsoon-preview', array(
	'preview_note' => $is_movie ? 'ComingSoon movie page design preview.' : 'Fictional news article for the ComingSoon design preview.',
	'sources' => true,
) ); ?>
