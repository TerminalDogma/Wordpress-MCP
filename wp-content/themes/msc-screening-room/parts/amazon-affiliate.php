<?php
$record = $args['record'];
$url = \MSC\AmazonAffiliate::url( $record['data']['amazon_affiliate_url'] ?? '' );
if ( ! $url ) { return; }
?>
<div class="amazon-affiliate">
    <a class="amazon-affiliate-link" href="<?php echo esc_url( $url ); ?>" rel="sponsored nofollow" aria-describedby="amazon-affiliate-disclosure">
        <img src="<?php echo esc_url( get_theme_file_uri( 'assets/available-at-amazon.png' ) ); ?>" alt="Available at Amazon" width="100" height="53" decoding="async">
    </a>
    <p class="amazon-affiliate-disclosure" id="amazon-affiliate-disclosure">
        <span>As an Amazon Associate, we earn from qualifying purchases.</span>
        <span>Amazon and the Amazon logo are trademarks of Amazon.com, Inc. or its affiliates.</span>
    </p>
</div>
