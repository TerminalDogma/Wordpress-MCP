<?php
use MSC\{Attribution, EditorialCoverage, HomepageLayout, Presentation};

$people = msc_cs_d_posts( (array) get_option( 'msc_rt_get_the_tea', array() ), array( 'msc_person' ), 6 );
$spotlight = EditorialCoverage::render( HomepageLayout::settings( 'f' )['spotlight'], 'tea' );
if ( ! $people && ! $spotlight ) { return; }
?>
<section id="get-the-tea" class="csd-people" aria-labelledby="csd-people-title">
	<div class="csd-frame">
		<div class="csd-section-heading">
			<h2 id="csd-people-title">Get the Tea</h2>
			<a class="csd-button csd-button--light" href="<?php echo esc_url( get_post_type_archive_link( 'msc_person' ) ); ?>">All people</a>
		</div>
		<?php echo $spotlight; ?>
		<?php if ( $people ) { ?>
		<ul class="csd-people-grid">
			<?php foreach ( $people as $post ) {
				$person = msc_rt_public_person( $post );
				if ( ! $person ) { continue; }
				$title = $person['data']['title'];
				$portrait = Presentation::artwork( $person, 'medium_large' );
				$parts = preg_split( '/\s+/u', trim( $title ), -1, PREG_SPLIT_NO_EMPTY );
				$initials = $parts ? mb_substr( $parts[0], 0, 1 ) . ( count( $parts ) > 1 ? mb_substr( end( $parts ), 0, 1 ) : '' ) : '';
				?>
				<li>
					<a href="<?php echo esc_url( Presentation::url( $person ) ); ?>">
						<div class="csd-person-art">
							<?php if ( $portrait ) { ?>
								<img src="<?php echo esc_url( $portrait['url'] ); ?>" alt="" loading="lazy" decoding="async">
							<?php } else { ?>
								<span class="csd-person-initials" aria-hidden="true"><?php echo esc_html( mb_strtoupper( $initials ) ); ?></span>
							<?php } ?>
						</div>
						<h3><?php echo esc_html( $title ); ?></h3>
					</a>
					<?php if ( $portrait ) { Attribution::collect_image( $person ); } ?>
				</li>
			<?php } ?>
		</ul>
		<?php } ?>
	</div>
</section>
