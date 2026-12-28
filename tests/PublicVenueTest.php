<?php
class PublicVenueTest extends Envelat_TestCase {

	private function prepare( array $venue = array() ): int {
		envelat_apply_setup( array( 'venues' => array( $venue + array( 'name' => 'Seu central', 'address' => 'Carrer Major 1', 'directions' => 'Metro & bus', 'spaces' => 'Sala' ) ) ) );
		$event = $this->event( array( 'envelat_start' => '2030-01-09 19:00', 'envelat_artists' => array( array( 'name' => 'Cobla <x>', 'url' => 'https://example.org' ), array( 'name' => 'Sense web', 'url' => '' ) ) ) );
		wp_set_object_terms( $event, envelat_ensure_term( 'Sala', 'envelat_space' ), 'envelat_space' );
		return $event;
	}

	public function test_the_event_page_shows_artists_and_how_to_get_there(): void {
		$html = envelat_single_data( $this->prepare() );
		$this->assertStringContainsString( 'href="https://example.org"', $html );
		$this->assertStringContainsString( 'Sense web', $html );
		$this->assertStringContainsString( 'Carrer Major 1', $html );
		$this->assertStringContainsString( 'Metro &amp; bus', $html );
		$this->assertStringNotContainsString( 'Cobla <x>', $html );
		$this->assertStringContainsString( 'openstreetmap.org/search?query=Carrer%20Major%201', $html );
		$this->assertStringNotContainsString( 'data-envelat-map', $html );
	}

	public function test_with_coordinates_the_map_is_offered_but_not_loaded(): void {
		$html = envelat_single_data( $this->prepare( array( 'lat' => '41.4', 'lon' => '2.19' ) ) );
		$this->assertStringContainsString( 'data-envelat-map="https://www.openstreetmap.org/export/embed.html', $html );
		$this->assertStringContainsString( 'directions?to=41.4%2C2.19', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_the_calendar_marks_the_days_of_the_active_calendars(): void {
		envelat_apply_setup( array( 'custom_days' => '2030-01-15 | Festa & ball' ) );
		$html = envelat_calendar_view( array( 'month' => '2030-01' ) );
		$this->assertStringContainsString( 'envelat-observance envelat-celebration', $html );
		$this->assertStringContainsString( 'Festa &amp; ball', $html );
	}

	public function test_the_look_can_be_chosen(): void {
		$this->assertStringContainsString( 'class="envelat envelat-calendar"', envelat_calendar_view( array() ) );
		envelat_apply_setup( array( 'look' => 'dark' ) );
		$this->assertStringContainsString( 'envelat-dark', envelat_calendar_view( array() ) );
		envelat_apply_setup( array( 'look' => 'x' ) );
		$this->assertSame( '', envelat_setting( 'look' ) );
	}

	public function test_coordinates_are_searched_only_on_request_and_cached(): void {
		$calls = 0;
		$fake  = static function () use ( &$calls ) {
			++$calls;
			return array( 'response' => array( 'code' => 200 ), 'body' => '[{"lat":"41.43","lon":"2.19"}]', 'headers' => array(), 'cookies' => array(), 'filename' => null );
		};
		add_filter( 'pre_http_request', $fake );
		delete_transient( 'envelat_geo_' . md5( 'Carrer Major 1' ) );
		$this->assertSame( array( 'lat' => '41.43', 'lon' => '2.19' ), envelat_geocode( 'Carrer Major 1' ) );
		envelat_geocode( 'Carrer Major 1' );
		$this->assertSame( array(), envelat_geocode( '' ) );
		remove_filter( 'pre_http_request', $fake );
		$this->assertSame( 1, $calls );
	}
}
