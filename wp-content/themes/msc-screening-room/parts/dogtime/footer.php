</main>
<footer class="dog-footer">
    <div class="dog-shell">
        <div class="dog-footer-row">
            <a class="dog-wordmark" href="<?php echo esc_url( home_url( '/' ) ); ?>">Dog<span>Time</span></a>
            <nav aria-label="Footer navigation">
                <?php if ( $url = get_post_type_archive_link( \MSC\DogBreeds::TYPE ) ) : ?><a href="<?php echo esc_url( $url ); ?>">Dog Breeds</a><?php endif; ?>
                <a href="<?php echo esc_url( msc_news_category_url( 'Dog News' ) ); ?>">Dog News</a>
                <a href="<?php echo esc_url( msc_news_category_url( 'Health Guides' ) ); ?>">Health Guides</a>
            </nav>
        </div>
        <div id="msc-source-footer"><?php echo \MSC\Attribution::footer(); ?></div>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
