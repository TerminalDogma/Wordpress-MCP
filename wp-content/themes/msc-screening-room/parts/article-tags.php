<?php
if ( post_password_required() ) { return; }
$tags = get_the_tags();
if ( ! $tags || is_wp_error( $tags ) ) { return; }

$breeds = array();
$links = array();
foreach ( $tags as $tag ) {
    $url = get_tag_link( $tag );
    if ( is_wp_error( $url ) ) { continue; }
    if ( msc_dogtime_site() ) {
        $breed_url = msc_dogtime_breed_link( $tag );
        if ( $breed_url !== $url ) {
            $breeds[ $breed_url ] = $tag->name;
            continue;
        }
    }
    $links[ $url ] = $tag->name;
}
?>
<?php if ( $breeds ) : ?>
    <nav class="dogtime-breed-tags" aria-label="Tagged dog breeds">
        <strong>Dog breeds in this article</strong>
        <?php foreach ( $breeds as $url => $name ) : ?>
            <a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php if ( $links ) : ?>
    <nav class="article-tags" aria-label="Article tags">
        <strong>Tags</strong>
        <?php foreach ( $links as $url => $name ) : ?>
            <a rel="tag" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
