    <?php if ( \MSC\AdPlacements::has_sidebar() ) { ?></div><?php \MSC\AdPlacements::sidebar(); ?></div><?php } ?>
    </main>
    <?php \MSC\AdPlacements::render( 'bottom' ); ?>
    <footer id="colophon" class="xe-block-container is-style-spacing-huge xe-site-footer">
        <div class="xe-site-footer__inner wp-block-group alignwide">
            <nav class="xe-footer-nav" aria-label="Footer menu">
                <ul class="xe-footer-nav__menu">
                    <?php foreach ( array( 'about-us' => 'About us', 'contact' => 'Contact us', 'advertiser-info' => 'Advertising', 'cookies' => 'AD Choices', 'privacy-policy' => 'Privacy Policy', 'terms' => 'Terms & Conditions' ) as $path => $label ) : ?>
                        <li class="menu-item"><a href="<?php echo esc_url( 'privacy-policy' === $path && get_privacy_policy_url() ? get_privacy_policy_url() : 'https://dogtime.com/' . $path ); ?>"><?php echo esc_html( $label ); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        </div>
        <div class="xe-site-footer__bottom wp-block-group alignwide">
            <div class="xe-site-footer__bottom-column-1"><a href="https://www.evolvemediallc.com/" aria-label="Evolve Media"><?php msc_dogtime_icon( 'evolve-media-logo', 'xe-site-footer__logo' ); ?></a></div>
            <div class="xe-site-footer__bottom-column-2">DogTime is a property of <a href="https://www.evolvemediallc.com/">Evolve Media Holdings</a>, LLC. © <?php echo esc_html( wp_date( 'Y' ) ); ?> All Rights Reserved.</div>
        </div>
        <div class="alignwide dogtime-footer-meta">
            <nav aria-label="Network test sites"><?php msc_network_switcher(); ?></nav>
            <div id="msc-source-footer"><?php echo \MSC\Attribution::footer(); ?></div>
        </div>
    </footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
