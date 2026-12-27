<?php
class FeaturesTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', 'Europe/Madrid' );
	}

	private function saved( array $input, array $post = array() ): int {
		$id = $this->event( array(), $post );
		envelat_save_fields( $id, $input + array( 'start' => '2027-01-09T19:00' ) );
		return $id;
	}

	private function ical( int $id ): string {
		return envelat_ical( array( 'from' => '2027-01-01', 'to' => '2027-12-31', 'event' => $id ) );
	}

	public function test_status_is_saved_and_only_known_values(): void {
		$this->assertSame( 'cancelled', envelat_status_of( $this->saved( array( 'status' => 'cancelled' ) ) ) );
		$this->assertSame( '', envelat_status_of( $this->saved( array( 'status' => 'bogus' ) ) ) );
	}

	public function test_all_day_covers_whole_days(): void {
		$id = $this->saved( array( 'all_day' => '1', 'end' => '2027-01-11T10:00' ) );
		$this->assertSame( '2027-01-09 00:00', get_post_meta( $id, 'envelat_start', true ) );
		$this->assertSame( '2027-01-11 23:59', get_post_meta( $id, 'envelat_end', true ) );
		$ical = $this->ical( $id );
		$this->assertStringContainsString( 'DTSTART;VALUE=DATE:20270109', $ical );
		$this->assertStringContainsString( 'DTEND;VALUE=DATE:20270112', $ical );
		$this->assertSame( 'All day', envelat_time_label( $id, '2027-01-09 00:00' ) );
		$this->assertStringNotContainsString( '12:00 am', envelat_single_data( $id ) );
	}

	public function test_ical_of_one_event_and_cancelled_status(): void {
		$id = $this->saved( array( 'status' => 'cancelled' ) );
		$this->saved( array() );
		$ical = $this->ical( $id );
		$this->assertSame( 1, substr_count( $ical, 'BEGIN:VEVENT' ) );
		$this->assertStringContainsString( 'STATUS:CANCELLED', $ical );
	}

	public function test_ical_of_a_draft_is_empty(): void {
		$id = $this->saved( array(), array( 'post_status' => 'draft' ) );
		$this->assertStringNotContainsString( 'BEGIN:VEVENT', $this->ical( $id ) );
	}

	public function test_structured_data(): void {
		$id = $this->saved( array( 'end' => '2027-01-09T21:00', 'status' => 'postponed', 'venue_text' => 'Sala </script>', 'price' => '8 €' ), array( 'post_title' => 'Concert' ) );
		$html = envelat_schema_script( $id );
		$this->assertStringStartsWith( '<script type="application/ld+json">', $html );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$data = json_decode( substr( $html, 35, -9 ), true );
		$this->assertSame( 'Event', $data['@type'] );
		$this->assertSame( 'Concert', $data['name'] );
		$this->assertSame( '2027-01-09T19:00:00+01:00', $data['startDate'] );
		$this->assertSame( 'https://schema.org/EventPostponed', $data['eventStatus'] );
		$this->assertSame( '8', $data['offers']['price'] );
		$this->assertSame( '', envelat_schema_script( $this->event() ) );
		$draft = $this->saved( array(), array( 'post_status' => 'draft' ) );
		$this->assertSame( '', envelat_schema_script( $draft ) );
	}

	public function test_duplicate_copies_fields_as_draft(): void {
		$id = $this->saved( array( 'price' => '5', 'links' => array( array( 'kind' => 'web', 'url' => 'https://example.org' ) ) ), array( 'post_title' => 'Taller', 'post_content' => wp_slash( 'Text \\ final' ) ) );
		wp_set_object_terms( $id, 'music', 'envelat_type' );
		update_post_meta( $id, '_thumbnail_id', 55 );
		update_post_meta( $id, 'envelat_imported_from', '7' );
		$copy = envelat_duplicate( $id );
		$this->assertNotSame( $id, $copy );
		$this->assertSame( 'draft', get_post_status( $copy ) );
		$this->assertSame( 'Text \\ final', get_post( $copy )->post_content );
		foreach ( array( 'envelat_start', 'envelat_price', 'envelat_links', '_thumbnail_id' ) as $key ) {
			$this->assertSame( get_post_meta( $id, $key, true ), get_post_meta( $copy, $key, true ), $key );
		}
		$this->assertSame( array( 'music' ), wp_list_pluck( get_the_terms( $copy, 'envelat_type' ), 'name' ) );
		$this->assertSame( '', get_post_meta( $copy, 'envelat_imported_from', true ) );
	}

	public function test_duplicate_needs_permission_and_an_event(): void {
		$id = $this->saved( array() );
		$this->assertSame( 0, envelat_duplicate( wp_insert_post( array( 'post_title' => 'x' ) ) ) );
		$user = wp_insert_user( array( 'user_login' => 'su' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) );
		wp_set_current_user( $user );
		$this->assertSame( 0, envelat_duplicate( $id ) );
	}
}
