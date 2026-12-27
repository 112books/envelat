<?php
class ImportTest extends Envelat_TestCase {

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		delete_option( 'envelat_import_failed' );
		delete_option( 'tribe_events_calendar_options' );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tec_occurrences" );
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'" );
	}

	private function source( string $type, string $title, array $meta = array(), array $post = array() ): int {
		$id = wp_insert_post( wp_slash( $post + array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title ) ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
		return $id;
	}

	private function category( int $post_id, string $name ): void {
		global $wpdb;
		$wpdb->insert( $wpdb->terms, array( 'name' => $name, 'slug' => sanitize_title( $name ) ) );
		$wpdb->insert( $wpdb->term_taxonomy, array( 'term_id' => $wpdb->insert_id, 'taxonomy' => 'tribe_events_cat', 'description' => '' ) );
		$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $post_id, 'term_taxonomy_id' => $wpdb->insert_id ) );
	}

	private function sample(): int {
		$venue     = $this->source( 'tribe_venue', 'Sala gran', array( '_VenueAddress' => 'Carrer Major 1', '_VenueCity' => 'Vila' ) );
		$organizer = $this->source( 'tribe_organizer', "Colla de l'Om" );
		$content   = "<!-- wp:tribe/event-datetime /-->\n<!-- wp:paragraph -->\n<p>Hola \\ món</p>\n<!-- /wp:paragraph -->\n<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:tribe/event-venue --><p>vell</p><!-- /wp:tribe/event-venue --></div>\n<!-- /wp:group -->";
		$id        = $this->source(
			'tribe_events',
			'Concert',
			array(
				'_EventStartDate'        => '2027-01-09 19:00:00',
				'_EventEndDate'          => '2027-01-09 21:00:00',
				'_EventCost'             => '8',
				'_EventCurrencySymbol'   => '€',
				'_EventCurrencyPosition' => 'suffix',
				'_EventURL'              => 'https://example.org/c',
				'_EventVenueID'          => $venue,
				'_EventOrganizerID'      => $organizer,
				'_thumbnail_id'          => 999,
			),
			array( 'post_content' => $content, 'post_name' => 'concert', 'post_excerpt' => 'Resum' )
		);
		$this->category( $id, 'Música &amp; dansa' );
		return $id;
	}

	private function copies(): array {
		return get_posts( array( 'post_type' => 'envelat_event', 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => 'meta_value', 'meta_key' => 'envelat_start', 'order' => 'ASC' ) );
	}

	public function test_preview_counts_without_writing(): void {
		$this->sample();
		$this->assertSame( array( 'events' => 1, 'venues' => 1, 'organizers' => 1, 'types' => 1, 'already' => 0 ), envelat_import_preview() );
		$this->assertSame( array(), $this->copies() );
	}

	public function test_imports_every_field_and_leaves_the_original(): void {
		$source = $this->sample();
		$before = get_post( $source )->to_array();
		$meta   = get_post_meta( $source );
		$this->assertSame( array( 'done' => 1, 'remaining' => 0, 'errors' => array() ), envelat_import_run() );
		$copy = $this->copies()[0];
		$this->assertSame( 'Concert', $copy->post_title );
		$this->assertSame( 'concert', $copy->post_name );
		$this->assertSame( 'Resum', $copy->post_excerpt );
		$this->assertStringContainsString( 'Hola \\ món', $copy->post_content );
		$this->assertStringNotContainsString( 'tribe/', $copy->post_content );
		$this->assertStringNotContainsString( 'vell', $copy->post_content );
		$this->assertStringContainsString( "Colla de l", $copy->post_content );
		$this->assertSame( '2027-01-09 19:00', get_post_meta( $copy->ID, 'envelat_start', true ) );
		$this->assertSame( '2027-01-09 21:00', get_post_meta( $copy->ID, 'envelat_end', true ) );
		$this->assertSame( '8 €', get_post_meta( $copy->ID, 'envelat_price', true ) );
		$this->assertSame( array( array( 'kind' => 'web', 'url' => 'https://example.org/c' ) ), get_post_meta( $copy->ID, 'envelat_links', true ) );
		$this->assertSame( '999', get_post_meta( $copy->ID, '_thumbnail_id', true ) );
		$this->assertSame( array( 'Sala gran' ), wp_list_pluck( get_the_terms( $copy->ID, 'envelat_space' ), 'name' ) );
		$this->assertSame( 'Carrer Major 1, Vila', get_the_terms( $copy->ID, 'envelat_space' )[0]->description );
		$this->assertSame( array( 'Música &amp; dansa' ), wp_list_pluck( get_the_terms( $copy->ID, 'envelat_type' ), 'name' ) );
		$this->assertSame( $before, get_post( $source )->to_array() );
		$this->assertSame( $meta, get_post_meta( $source ) );
	}

	public function test_running_twice_imports_nothing_new_even_if_a_copy_is_trashed(): void {
		$this->sample();
		envelat_import_run();
		wp_trash_post( $this->copies()[0]->ID );
		$this->assertSame( 0, envelat_import_run()['done'] );
		$this->assertSame( 1, envelat_import_preview()['already'] );
	}

	public function test_event_without_date_is_an_error_and_does_not_block_the_batch(): void {
		$this->source( 'tribe_events', 'Sense data' );
		$this->sample();
		$first = envelat_import_run( 1 );
		$this->assertSame( 0, $first['done'] );
		$this->assertCount( 1, $first['errors'] );
		$this->assertStringContainsString( 'Sense data', $first['errors'][0] );
		$this->assertSame( 1, $first['remaining'] );
		$this->assertSame( array( 'done' => 1, 'remaining' => 0, 'errors' => array() ), envelat_import_run( 1 ) );
	}

	public function test_drafts_keep_status_and_trash_is_ignored(): void {
		$meta = array( '_EventStartDate' => '2027-01-09 19:00:00' );
		$this->source( 'tribe_events', 'Esborrany', $meta, array( 'post_status' => 'draft' ) );
		wp_trash_post( $this->source( 'tribe_events', 'Paperera', $meta ) );
		envelat_import_run();
		$this->assertSame( array( 'draft' ), wp_list_pluck( $this->copies(), 'post_status' ) );
	}

	public function test_series_in_occurrence_table_become_single_events(): void {
		global $wpdb;
		$id = $this->sample();
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}tec_occurrences (occurrence_id INTEGER, post_id INTEGER, start_date TEXT, end_date TEXT)" );
		foreach ( array( '2027-01-09', '2027-01-16' ) as $i => $day ) {
			$wpdb->insert( $wpdb->prefix . 'tec_occurrences', array( 'occurrence_id' => $i + 1, 'post_id' => $id, 'start_date' => "$day 19:00:00", 'end_date' => "$day 21:00:00" ) );
		}
		$this->assertSame( 2, envelat_import_preview()['events'] );
		$this->assertSame( 2, envelat_import_run()['done'] );
		$this->assertSame( array( '2027-01-09 19:00', '2027-01-16 19:00' ), array_map( static fn( $p ) => get_post_meta( $p->ID, 'envelat_start', true ), $this->copies() ) );
		$this->assertSame( 0, envelat_import_run()['done'] );
	}

	public function test_old_address_points_to_the_copy_only_without_the_old_type(): void {
		$this->sample();
		envelat_import_run();
		$url = get_permalink( $this->copies()[0]->ID );
		$this->assertSame( $url, envelat_old_address_target( '/event/concert/' ) );
		$this->assertSame( $url, envelat_old_address_target( '/event/concert/2027-01-09/?x=1' ) );
		$this->assertSame( '', envelat_old_address_target( '/event/res/' ) );
		$this->assertSame( '', envelat_old_address_target( '/blog/concert/' ) );
		update_option( 'tribe_events_calendar_options', array( 'singleEventsSlug' => 'activitat' ) );
		$this->assertSame( $url, envelat_old_address_target( '/activitat/concert/' ) );
		register_post_type( 'tribe_events' );
		$this->assertSame( '', envelat_old_address_target( '/activitat/concert/' ) );
		unregister_post_type( 'tribe_events' );
	}
}
