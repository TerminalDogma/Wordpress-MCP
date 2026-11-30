<?php
$record = $args['record'];
$url = \MSC\AmazonAffiliate::url( $record['data']['amazon_affiliate_url'] ?? '' );
if ( ! $url ) { return; }
?>
<div class="amazon-affiliate">
    <a class="amazon-affiliate-link" href="<?php echo esc_url( $url ); ?>" rel="sponsored nofollow" aria-describedby="amazon-affiliate-disclosure">
        <img src="https://assets.ads.amazon.com/is/image/amazonads/available-at-amazon-us-stacked-logo-rgb-squid-ink?scl=1&amp;fmt=png-alpha" alt="Available at Amazon" width="100" decoding="async">
    </a>
    <p class="amazon-affiliate-disclosure" id="amazon-affiliate-disclosure">
        <span>As an Amazon Associate, we earn from qualifying purchases.</span>
        <span>Amazon and the Amazon logo are trademarks of Amazon.com, Inc. or its affiliates.</span>
    </p>
</div>
