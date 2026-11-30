<?php
/**
 * Template Name: DogTime Breed Preview
 */

use MSC\Attribution;
use MSC\DogBreeds;
use MSC\Presentation;

if ( ! msc_dogtime_site() || post_password_required( get_queried_object() ) ) {
    require __DIR__ . '/page.php';
    return;
}

get_header();
the_post();
$preview = get_post();
$breed = get_post( (int) get_post_meta( $preview->ID, '_dogtime_preview_breed', true ) );
$shared = $breed && DogBreeds::TYPE === $breed->post_type ? msc_from_post( $breed->ID ) : null;
$profile = $shared ? Presentation::record( $shared['id'] ) : null;
$data = $profile['data'] ?? array();

$blocks = parse_blocks( $preview->post_content );
$lead = 'core/paragraph' === ( $blocks[0]['blockName'] ?? '' ) ? array_shift( $blocks ) : null;
$sections = array();
foreach ( $blocks as $block ) {
    if ( 'core/heading' === $block['blockName'] && ! empty( $block['attrs']['anchor'] ) ) {
        $sections[ $block['attrs']['anchor'] ] = html_entity_decode( wp_strip_all_tags( $block['innerHTML'], true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }
}

$stats = msc_dogtime_breed_facts( $data );
$facts = array_filter( array(
    'Breed group' => $stats['Dog Breed Group'] ?? '',
    'Origin' => $data['origin'] ?? '',
    'Height at shoulder' => str_replace( ' tall at the shoulder', '', $stats['Height'] ?? '' ),
    'Weight' => $stats['Weight'] ?? '',
    'Life span' => $stats['Life Span'] ?? '',
    'Coat' => $data['coat'] ?? '',
) );
$scores = array_filter( array_intersect_key( $data, DogBreeds::rating_fields() ), 'is_numeric' );
if ( $scores ) { $sections['ratings'] = 'Breed ratings'; }

$tag = $profile ? get_term_by( 'slug', $breed->post_name, 'post_tag' ) : false;
$coverage = $tag ? array_merge(
    msc_dogtime_stories( 'health-guides', 2, array( 'tag_id' => $tag->term_id ) ),
    msc_dogtime_stories( 'dog-news', 2, array( 'tag_id' => $tag->term_id ) )
) : array();

$reference = $data['breed_reference'] ?? '';
if ( preg_match( '~^https?://~i', $reference ) ) {
    Attribution::collect_html( 'Breed reference', '<div><a href="' . esc_url( $reference ) . '">DogTime</a></div>' );
}
?>
<article class="alignwide dogtime-breed-preview">
    <nav class="dogtime-breadcrumbs" aria-label="Breed navigation">
        <?php if ( $archive = get_post_type_archive_link( DogBreeds::TYPE ) ) : ?>
            <a href="<?php echo esc_url( $archive ); ?>">Dog Breeds</a>
        <?php endif; ?>
        <?php if ( $profile ) : ?>
            <a href="<?php echo esc_url( get_permalink( $breed ) ); ?>">Full breed profile</a>
        <?php endif; ?>
    </nav>

    <header class="dogtime-breed-preview-hero">
        <div class="dogtime-breed-preview-intro">
            <h1><?php the_title(); ?></h1>
            <?php if ( $lead ) { echo render_block( $lead ); } ?>
        </div>
        <?php if ( $profile && ( $photo = msc_dogtime_photo( $breed, 'large', true ) ) ) : ?>
            <figure><?php echo $photo; ?></figure>
        <?php endif; ?>
    </header>

    <?php if ( $facts ) : ?>
        <section class="dogtime-breed-preview-facts" aria-labelledby="breed-facts-title">
            <h2 id="breed-facts-title">At a glance</h2>
            <dl>
                <?php foreach ( $facts as $label => $value ) : ?>
                    <div>
                        <dt><?php echo esc_html( $label ); ?></dt>
                        <dd><?php echo esc_html( $value ); ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>
    <?php endif; ?>

    <?php if ( $sections ) : ?>
        <nav class="dogtime-breed-preview-jump" aria-label="On this page">
            <span aria-hidden="true">On this page</span>
            <ul>
                <?php foreach ( $sections as $id => $label ) : ?>
                    <li><a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <div class="dogtime-breed-preview-layout<?php echo $scores ? ' has-ratings' : ''; ?>">
        <div class="dogtime-breed-preview-copy">
            <?php echo apply_filters( 'the_content', serialize_blocks( $blocks ) ); ?>
        </div>
        <?php if ( $scores ) { get_template_part( 'parts/dogtime/preview-ratings', null, compact( 'scores' ) ); } ?>
    </div>

    <?php if ( $coverage ) : ?>
        <section class="dogtime-breed-preview-related" aria-labelledby="breed-related-title">
            <h2 id="breed-related-title">Related reading</h2>
            <ul>
                <?php foreach ( $coverage as $story ) : ?>
                    <li><a href="<?php echo esc_url( get_permalink( $story ) ); ?>"><?php echo esc_html( get_the_title( $story ) ); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</article>
<?php get_footer(); ?>
