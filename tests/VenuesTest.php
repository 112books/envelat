<?php
class VenuesTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once ABSPATH . 'wp-admin/includes/template.php';
	}

	private function venues(): array {
		return get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) );
	}

	private function setup_two(): void {
		$input = array(
			'slogan'   => 'Cultura de barri',
			'website'  => 'https://example.org',
			'services' => "Cessió de sales\nBar",
			'venues'   => array(
				array( 'name' => 'Seu central', 'address' => 'Carrer Major 1', 'directions' => 'Metro L1', 'spaces' => "Sala gran\nAula" ),
				array( 'name' => 'Annex', 'address' => 'Carrer Nou 2', 'directions' => '', 'spaces' => 'Pati' ),
				array( 'name' => '', 'address' => 'res', 'directions' => '', 'spaces' => '' ),
			),
		);
		envelat_apply_setup( $input );
		envelat_apply_setup( $input );
	}

	private function in_space( string $space ): int {
		$event = $this->event( array( 'envelat_start' => '2027-01-09 19:00' ) );
		wp_set_object_terms( $event, envelat_ensure_term( $space, 'envelat_space' ), 'envelat_space' );
		return $event;
	}

	public function test_setup_saves_the_organisation_and_its_venues_once(): void {
		$this->setup_two();
		$this->assertSame( 'Cultura de barri', envelat_setting( 'slogan' ) );
		$this->assertSame( 'https://example.org', envelat_setting( 'website' ) );
		$this->assertSame( "Cessió de sales\nBar", envelat_setting( 'services' ) );
		$this->assertCount( 2, $this->venues() );
		$this->assertCount( 3, get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ) );
	}

	public function test_an_event_takes_the_venue_of_its_space(): void {
		$this->setup_two();
		$this->assertSame( 'Annex', get_the_title( envelat_event_venue( $this->in_space( 'Pati' ) ) ) );
	}

	public function test_an_external_place_has_no_venue(): void {
		$this->setup_two();
		$event = $this->in_space( 'Pati' );
		update_post_meta( $event, 'envelat_venue_text', 'Plaça de fora' );
		$this->assertSame( 0, envelat_event_venue( $event ) );
		$this->assertStringNotContainsString( 'Carrer', envelat_schema_script( $event ) );
	}

	public function test_structured_data_has_the_venue_address_and_coordinates_only_if_known(): void {
		$this->setup_two();
		$event = $this->in_space( 'Pati' );
		$this->assertStringContainsString( 'Carrer Nou 2', envelat_schema_script( $event ) );
		$this->assertStringNotContainsString( 'GeoCoordinates', envelat_schema_script( $event ) );
		envelat_save_venue( envelat_event_venue( $event ), array( 'address' => 'Carrer Nou 2', 'lat' => '41,4', 'lon' => '2.2' ) );
		$this->assertStringContainsString( '"latitude":"41.4"', envelat_schema_script( $event ) );
	}

	public function test_artists_are_cleaned_and_described(): void {
		$event = $this->event( array( 'envelat_start' => '2027-01-09 19:00' ) );
		envelat_save_fields( $event, array( 'start' => '2027-01-09 19:00', 'artists' => array(
			array( 'name' => 'Cobla <b>Nova</b>', 'url' => 'https://example.org/cobla' ),
			array( 'name' => 'Trampa', 'url' => 'javascript:alert(1)' ),
			array( 'name' => '', 'url' => 'https://example.org' ),
		) ) );
		$this->assertSame( array(
			array( 'name' => 'Cobla Nova', 'url' => 'https://example.org/cobla' ),
			array( 'name' => 'Trampa', 'url' => '' ),
		), get_post_meta( $event, 'envelat_artists', true ) );
		$this->assertStringContainsString( '"performer"', envelat_schema_script( $event ) );
		envelat_save_fields( $event, array( 'start' => '2027-01-09 19:00' ) );
		$this->assertCount( 2, get_post_meta( $event, 'envelat_artists', true ) );
	}
}
