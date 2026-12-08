<?php
/** Publish a fictional ongoing story on the local Reality Tea demo. */
use MSC\{ArticleMentions, Database, EditorialCoverage, HomepageLayout, Plugin};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
	WP_CLI::error( 'Run the coverage example as a network administrator on the local installation.' );
}
$sites = get_sites( array( 'network_id' => get_current_network_id(), 'path' => '/site-f/', 'number' => 1, 'fields' => 'ids' ) );
if ( ! $sites ) { WP_CLI::error( 'Set up Reality Tea before adding the coverage example.' ); }

switch_to_blog( (int) $sites[0] );
try {
	EditorialCoverage::register();
	Plugin::register_posts();
	if ( ! post_type_exists( EditorialCoverage::TYPE ) ) { WP_CLI::error( 'The Reality Tea homepage must be enabled first.' ); }
	Database::lock( 'reality-tea-baking-school-coverage-demo', static function (): void {
		$stories = array(
			'announcement' => array( 'Weekend Bakeoff’s Alex Cho Announces a Baking School', 'alex-cho',
				'Weekend Bakeoff host Alex Cho has announced plans for a small baking school. The fictional host said the first workshops would focus on the same skills that come up on the competition series, beginning with dough temperature, oven placement and how to tell when a bake is done.',
				'Cho described the school as a place for people who want to learn one technique at a time. Students will make the same recipe twice and compare the results. The first announcement did not include an opening date, but Cho said the team would test the classes with a small group before releasing a public schedule.',
			),
			'first-look' => array( 'Alex Cho Shares a First Look Inside the Baking School', 'weekend-bakeoff',
				'Alex Cho shared the first look at the room where the school’s workshops will take place. The kitchen is arranged around six workstations with two students at each. A demonstration bench sits at the front, with a low mirror above it so students can see the dough from their own stations.',
				'Cho explained that the school will use ordinary home ovens. Each pair will check the temperature of its oven before baking and compare it with the dial setting. The exercise is meant to explain why a recipe can turn out differently in kitchens with the same ingredients.',
			),
			'pilot-class' => array( 'Alex Cho’s First Test Class Puts Pie Dough on the Menu', 'alex-cho',
				'A small group of home bakers tried the first workshop at Alex Cho’s school this week. Each participant made two pie crusts, starting with chilled butter for one and warmer butter for the other. The group compared the layers after the crusts cooled.',
				'Cho said the pilot exposed one change the school needed to make. Students wanted more time between preparing the dough and rolling it out. The revised class now includes a break during chilling and a demonstration on how to patch a crust if the edges begin to crack.',
			),
			'registration' => array( 'Alex Cho Opens Registration for the First Baking School Classes', 'weekend-bakeoff',
				'Registration has opened for the first two workshops at Alex Cho’s baking school. The initial schedule pairs the pie dough class with a Saturday lesson on layered cakes. Each session has a small number of places and includes ingredients, written instructions and something to take home.',
				'Cho said the opening classes will repeat before the school adds more topics. A short survey at the end of each workshop asks whether students have tried the recipe at home before. The school plans to use the responses to decide which basic skills need additional classes.',
			),
			'opening-day' => array( 'Alex Cho’s Baking School Welcomes Its First Public Class', 'alex-cho',
				'Alex Cho’s baking school held its first public class this week. The opening lesson began with a comparison of two crusts so students could see how the same recipe responds to different handling. By the end, each pair had baked a small fruit tart.',
				'The class finished with written notes about oven temperature and baking time for students to use at home. Cho said the next public workshop will cover cakes and will keep the same small-group format. The announcement, pilot class and registration details are collected in the coverage timeline.',
			),
		);
		$find = static function ( string $type, string $key ): int {
			$ids = get_posts( array(
				'post_type' => $type, 'post_status' => array_values( get_post_stati() ), 'numberposts' => 1, 'fields' => 'ids',
				'meta_key' => '_msc_editorial_coverage_demo', 'meta_value' => $key, 'msc_cs_d_include_samples' => true,
			) );
			return (int) ( $ids[0] ?? 0 );
		};
		$insert = static function ( array $post ): int {
			$id = wp_insert_post( wp_slash( $post ), true );
			if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
			if ( ! $id ) { throw new RuntimeException( 'WordPress did not save the sample.' ); }
			return $id;
		};
		$art = static function ( string $key ): int {
			$ids = get_posts( array(
				'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids',
				'meta_key' => '_msc_realitytea_example', 'meta_value' => $key,
			) );
			return (int) ( $ids[0] ?? 0 );
		};

		$topic_id = $find( EditorialCoverage::TYPE, 'alex-cho-baking-school' );
		$meta = '_msc_editorial_demo_seeded';
		if ( ! $topic_id ) {
			$topic_id = $insert( array(
				'post_type' => EditorialCoverage::TYPE, 'post_status' => 'draft', 'post_name' => 'alex-cho-baking-school',
				'post_title' => 'Alex Cho’s Baking School',
				'post_excerpt' => 'Follow the Weekend Bakeoff host from the first announcement to the opening class.',
				'post_content' => '<p><em>Fictional coverage example for the Reality Tea prototype.</em></p><p>Alex Cho spent the first season of Weekend Bakeoff helping contestants break down unfamiliar recipes. This sample follows the host’s next project, a baking school built around small classes and techniques students can practice at home.</p>',
				'meta_input' => array( '_msc_editorial_coverage_demo' => 'alex-cho-baking-school', '_thumbnail_id' => $art( 'weekend-bakeoff' ) ),
			) );
		}
		$catalog = (array) get_option( 'msc_realitytea_demo_catalog', array() );
		$person = msc_local_post_id( $catalog['alex-cho']['uuid'] ?? '' );
		$show = $catalog['weekend-bakeoff']['uuid'] ?? '';
		$news_term = term_exists( 'news', 'category' ) ?: wp_insert_term( 'News', 'category', array( 'slug' => 'news' ) );
		if ( is_wp_error( $news_term ) ) { throw new RuntimeException( $news_term->get_error_message() ); }
		$news = (int) ( is_array( $news_term ) ? $news_term['term_id'] : $news_term );
		$ids = array();
		foreach ( $stories as $slug => list( $title, $image, $first, $second ) ) {
			$id = $find( 'post', $slug );
			if ( ! $id ) {
				$date = time() - ( count( $stories ) - count( $ids ) - 1 ) * DAY_IN_SECONDS - 60;
				$content = '<p><em>Fictional news example for the Reality Tea prototype.</em></p>' . wpautop( esc_html( $first ) . "\n\n" . esc_html( $second ) );
				if ( 'announcement' === $slug || 'opening-day' === $slug ) {
					$content .= "\n<!-- wp:msc/coverage-timeline " . wp_json_encode( array( 'id' => $topic_id ) ) . " /-->";
				}
				$id = $insert( array(
					'post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'alex-cho-baking-school-' . $slug,
					'post_title' => $title, 'post_excerpt' => $first, 'post_content' => $content,
					'post_date' => wp_date( 'Y-m-d H:i:s', $date ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $date ),
					'post_category' => array_filter( array( $news ) ),
					'tags_input' => array( 'Alex Cho', 'Weekend Bakeoff', 'Alex Cho Baking School' ),
					'meta_input' => array( '_msc_editorial_coverage_demo' => $slug, '_thumbnail_id' => $art( $image ) ),
				) );
				if ( $show ) {
					$terms = wp_set_object_terms( $id, array( $show ), ArticleMentions::TAXONOMY );
					if ( is_wp_error( $terms ) ) { throw new RuntimeException( $terms->get_error_message() ); }
				}
			}
			$ids[] = $id;
		}

		if ( ! get_post_meta( $topic_id, $meta, true ) && 'draft' === get_post_status( $topic_id ) ) {
			update_post_meta( $topic_id, EditorialCoverage::STORIES, $ids );
			update_post_meta( $topic_id, EditorialCoverage::SUBJECT, (int) $person );
			update_post_meta( $topic_id, '_msc_coverage_promo_title', $stories['announcement'][0] );
			$result = wp_update_post( array( 'ID' => $topic_id, 'post_status' => 'publish' ), true );
			if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
			update_post_meta( $topic_id, $meta, 1 );
			// A demo is opt-in. Leave an already curated homepage layout in place.
			$rows = HomepageLayout::rows( 'f', true );
			$tea_row = array_search( array( 'tea' ), $rows, true );
			array_splice( $rows, $tea_row, 0, array( array( 'coverage:' . $topic_id ) ) );
			add_option( HomepageLayout::OPTION, HomepageLayout::settings( 'f', array( 'rows' => $rows ) ), '', false );
		}
		foreach ( array_merge( array( $topic_id ), $ids ) as $id ) { WP_CLI::log( get_permalink( $id ) ); }
		WP_CLI::success( 'The Alex Cho timeline and five fictional news articles are ready.' );
	} );
} finally { restore_current_blog(); }
