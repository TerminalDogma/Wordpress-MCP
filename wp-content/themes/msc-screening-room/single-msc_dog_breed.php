<?php
use MSC\Attribution;
use MSC\DogBreeds;

get_header();
the_post();
$breed = get_post();
?>
<nav class="dog-crumbs" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a><span aria-hidden="true">/</span><a href="<?php echo esc_url( get_post_type_archive_link( DogBreeds::TYPE ) ); ?>">Dog Breeds</a></nav>
<?php if ( post_password_required() ) : ?>
    <div class="dog-page-heading"><h1><?php the_title(); ?></h1><?php the_content(); ?></div>
<?php else :
    $record = msc_screen_record();
    $data = $record['data'] ?? array();
    $sections = array_intersect_key( DogBreeds::SECTIONS, array_filter( $data ) );
    $traits = array_intersect_key( DogBreeds::TRAITS, array_filter( $data ) );
    $tag = get_term_by( 'slug', sanitize_title( get_the_title() ), 'post_tag' ) ?: get_term_by( 'slug', $breed->post_name, 'post_tag' );
    $news = $tag ? msc_dogtime_stories( 'dog-news', 4, array( 'tag_id' => $tag->term_id ) ) : array();
    $guides = $tag ? msc_dogtime_stories( 'health-guides', 4, array( 'tag_id' => $tag->term_id ) ) : array();

    $reference = $data['breed_reference'] ?? '';
    if ( preg_match( '~^https?://~i', $reference ) ) {
        Attribution::collect_html( 'Breed reference', '<div><a href="' . esc_url( $reference ) . '">Breed profile source</a></div>' );
    }
    ?>
    <article class="dog-profile">
        <header class="dog-profile-header">
            <div class="dog-profile-title">
                <?php if ( ! empty( $data['breed_group'] ) ) : ?><p class="dog-kicker"><?php echo esc_html( $data['breed_group'] ); ?> group</p><?php endif; ?>
                <h1><?php the_title(); ?></h1>
            </div>
            <div class="dog-profile-hero">
                <?php if ( $photo = msc_dogtime_photo( $breed, 'large', true ) ) : ?><figure class="dog-profile-photo"><?php echo $photo; ?></figure><?php endif; ?>
                <section class="dog-quick-facts" aria-labelledby="dog-quick-facts">
                    <h2 id="dog-quick-facts">Quick Facts</h2>
                    <dl>
                        <?php foreach ( DogBreeds::FACTS as $key => $label ) : if ( empty( $data[ $key ] ) ) { continue; } ?>
                            <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $data[ $key ] ); ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            </div>
        </header>
        <div class="dog-profile-body">
            <nav class="dog-jump-nav" aria-label="On this page">
                <h2>On this page</h2>
                <a href="#overview">Overview</a>
                <?php if ( $traits ) : ?><a href="#traits">Breed traits</a><?php endif; ?>
                <?php foreach ( $sections as $key => $label ) : ?><a href="#<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
                <?php if ( $news || $guides ) : ?><a href="#breed-coverage">News and guides</a><?php endif; ?>
            </nav>
            <div class="dog-profile-content">
                <section id="overview" class="dog-prose dog-profile-overview"><h2>Overview</h2><?php the_content(); ?></section>
                <?php if ( $traits ) : ?>
                    <section class="dog-traits" id="traits">
                        <h2>Breed Traits</h2>
                        <p>Typical tendencies on a scale of 1 to 5. Individual dogs vary.</p>
                        <dl>
                            <?php foreach ( $traits as $key => $label ) : $score = max( 1, min( 5, (int) $data[ $key ] ) ); ?>
                                <div><dt><?php echo esc_html( $label ); ?></dt><dd><meter min="0" max="5" value="<?php echo esc_attr( $score ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"></meter><span><?php echo esc_html( $score ); ?>/5</span></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                <?php endif; ?>
                <?php foreach ( $sections as $key => $label ) : ?>
                    <section id="<?php echo esc_attr( $key ); ?>" class="dog-prose"><h2><?php echo esc_html( $label ); ?></h2><?php echo wp_kses_post( wpautop( $data[ $key ] ) ); ?></section>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ( $news || $guides ) : ?>
            <section id="breed-coverage" class="dog-profile-coverage">
                <div class="dog-section-head"><h2><?php the_title(); ?> News &amp; Guides</h2><a href="<?php echo esc_url( get_tag_link( $tag->term_id ) ); ?>">All tagged stories <span aria-hidden="true">↗</span></a></div>
                <div class="dog-coverage-grid">
                    <?php if ( $news ) : ?><div><h3>Dog News</h3><?php foreach ( $news as $story ) { msc_dogtime_story( $story, false ); } ?></div><?php endif; ?>
                    <?php if ( $guides ) : ?><div><h3>Health Guides</h3><?php foreach ( $guides as $guide ) { msc_dogtime_story( $guide, false ); } ?></div><?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </article>
<?php endif; ?>
<?php get_footer(); ?>
