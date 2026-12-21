<form role="search" class="header-search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label class="screen-reader-text" for="network-search">Search this site</label>
	<input id="network-search" type="search" name="s" placeholder="Search" value="<?php echo get_search_query(); ?>">
	<button type="submit" aria-label="Search">⌕</button>
</form>
