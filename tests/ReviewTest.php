<?php
/** Casos trobats a la revisió final. */
class ReviewTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'envelat_import_lock' );
		delete_option( 'envelat_import_failed' );
		delete_option( 'envelat_slugs' );
		delete_option( 'tribe_events_calendar_options' );
	}

	private function tec( string $title, array $meta, array $post = array() ): int {
		$id = wp_insert_post( $post + array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'post_title' => $title ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return $id;
	}

	private function copies(): array {
		return get_posts( array( 'post_type' => 'envelat_event', 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	}

	public function test_overlapping_imports_do_not_duplicate(): void {
		$this->tec( 'Un', array( '_EventStartDate' => '2027-01-09 19:00:00' ) );
		$again = static function () use ( &$again ) {
			remove_action( 'wp_insert_post', $again );
			envelat_import_run();
		};
		add_action( 'wp_insert_post', $again );
		envelat_import_run();
		remove_action( 'wp_insert_post', $again );
		$this->assertCount( 1, $this->copies() );
		$this->assertFalse( get_option( 'envelat_import_lock' ) );
		$this->tec( 'Dos', array( '_EventStartDate' => '2027-01-10 19:00:00' ) );
		$this->assertSame( 1, envelat_import_run()['done'], 'el bloqueig s\'allibera' );
	}

	public function test_url_slugs_follow_the_site_language_and_stay(): void {
		$ca = static fn() => 'ca';
		add_filter( 'locale', $ca );
		$this->assertSame( array( 'events' => 'events', 'type' => 'tipus', 'space' => 'espai', 'tag' => 'etiqueta' ), envelat_slugs() );
		remove_filter( 'locale', $ca );
		$this->assertSame( 'tipus', envelat_slugs()['type'] );
	}

	public function test_a_page_with_the_archive_address_wins(): void {
		$this->assertNotFalse( envelat_archive_slug() );
		wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Events' ) );
		$this->assertFalse( envelat_archive_slug() );
	}

	public function test_imported_event_without_cost_is_not_announced_as_free(): void {
		$this->tec( 'Sense preu', array( '_EventStartDate' => '2027-01-09 19:00:00' ) );
		$this->tec( 'Gratis', array( '_EventStartDate' => '2027-01-10 19:00:00', '_EventCost' => '0' ) );
		envelat_import_run();
		list( $unknown, $free ) = $this->copies();
		$this->assertSame( '', envelat_price_label( $unknown->ID ) );
		$this->assertSame( 'Free', envelat_price_label( $free->ID ) );
		envelat_save_fields( $unknown->ID, array( 'start' => '2027-01-09 19:00', 'price' => '5 €' ) );
		$this->assertSame( '5 €', envelat_price_label( $unknown->ID ) );
	}

	public function test_old_dated_category_and_venue_addresses(): void {
		global $wpdb;
		$venue = wp_insert_post( array( 'post_type' => 'tribe_venue', 'post_status' => 'publish', 'post_title' => 'La Sala', 'post_name' => 'sala-vella' ) );
		$meta  = array( '_EventStartDate' => '2027-01-09 19:00:00', '_EventVenueID' => $venue );
		$id    = $this->tec( 'Serie', $meta, array( 'post_name' => 'serie' ) );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}tec_occurrences (occurrence_id INTEGER, post_id INTEGER, start_date TEXT, end_date TEXT)" );
		foreach ( array( '2027-01-09', '2027-01-16' ) as $i => $day ) {
			$wpdb->insert( $wpdb->prefix . 'tec_occurrences', array( 'occurrence_id' => $i + 1, 'post_id' => $id, 'start_date' => "$day 19:00:00", 'end_date' => "$day 21:00:00" ) );
		}
		$wpdb->insert( $wpdb->terms, array( 'name' => 'Música Viva', 'slug' => 'musica-en-directe' ) );
		$wpdb->insert( $wpdb->term_taxonomy, array( 'term_id' => $wpdb->insert_id, 'taxonomy' => 'tribe_events_cat', 'description' => '' ) );
		$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $id, 'term_taxonomy_id' => $wpdb->insert_id ) );
		envelat_import_run();
		$wpdb->query( "DROP TABLE {$wpdb->prefix}tec_occurrences" );
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'" );
		$second = $this->copies()[1];
		$this->assertSame( get_permalink( $second ), envelat_old_address_target( '/event/serie/2027-01-16/' ) );
		$this->assertSame( get_term_link( 'musica-viva', 'envelat_type' ), envelat_old_address_target( '/events/category/musica-en-directe/' ) );
		$this->assertSame( get_term_link( 'la-sala', 'envelat_space' ), envelat_old_address_target( '/venue/sala-vella/' ) );
	}

	public function test_date_moved_before_the_series_start_is_listed(): void {
		$id = $this->event();
		envelat_save_fields( $id, array( 'start' => '2027-02-01 19:00', 'repeat' => array( 'freq' => 'weekly', 'except' => array( array( 'date' => '2027-02-01', 'start' => '2027-01-28 19:00' ) ) ) ) );
		$this->assertCount( 1, envelat_events( array( 'from' => '2027-01-01', 'to' => '2027-01-31' ) ) );
	}

	public function test_listing_does_not_query_once_per_event(): void {
		global $wpdb;
		for ( $i = 0; $i < 30; $i++ ) {
			$this->event( array( 'envelat_start' => '2020-01-01 10:00', 'envelat_end' => '2020-01-01 10:00', 'envelat_until' => '2020-01-01 10:00' ) );
		}
		wp_cache_flush();
		$before = $wpdb->num_queries;
		do_shortcode( '[envelat_list when="past"]' );
		$this->assertLessThan( 30, $wpdb->num_queries - $before );
	}

	public function test_calendar_filters_by_type_and_space(): void {
		$a = $this->event( array( 'envelat_start' => '2027-01-09 19:00', 'envelat_end' => '2027-01-09 19:00', 'envelat_until' => '2027-01-09 19:00' ), array( 'post_title' => 'Musical' ) );
		$this->event( array( 'envelat_start' => '2027-01-10 19:00', 'envelat_end' => '2027-01-10 19:00', 'envelat_until' => '2027-01-10 19:00' ), array( 'post_title' => 'Altre' ) );
		wp_set_object_terms( $a, 'music', 'envelat_type' );
		wp_set_object_terms( $a, 'hall', 'envelat_space' );
		foreach ( array( 'type="music"', 'space="hall"' ) as $filter ) {
			$html = do_shortcode( "[envelat_calendar month=\"2027-01\" $filter]" );
			$this->assertStringContainsString( 'Musical', $html );
			$this->assertStringNotContainsString( 'Altre', $html );
		}
	}

	public function test_until_before_start_still_shows_the_first_date(): void {
		$id = $this->event();
		envelat_save_fields( $id, array( 'start' => '2027-02-01 19:00', 'repeat' => array( 'freq' => 'weekly', 'until' => '2027-01-01' ) ) );
		$this->assertCount( 1, envelat_events( array( 'from' => '2027-01-01', 'to' => '2027-03-01' ) ) );
	}

	public function test_translated_old_addresses_redirect(): void {
		$venue = wp_insert_post( array( 'post_type' => 'tribe_venue', 'post_status' => 'publish', 'post_title' => 'Sala Major', 'post_name' => 'sala-vella-2' ) );
		$this->tec( 'Acte', array( '_EventStartDate' => '2027-01-09 19:00:00', '_EventVenueID' => $venue ), array( 'post_name' => 'acte' ) );
		envelat_import_run();
		$url = get_permalink( $this->copies()[0] );
		foreach ( array( '/esdeveniment/acte/', '/evento/acte/', '/event/acte/' ) as $old ) {
			$this->assertSame( $url, envelat_old_address_target( $old ), $old );
		}
		$this->assertSame( get_term_link( 'sala-major', 'envelat_space' ), envelat_old_address_target( '/lloc/sala-vella-2/' ) );
		$this->assertSame( '', envelat_old_address_target( '/noticies/acte/' ) );
	}
}
