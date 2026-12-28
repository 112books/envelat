<?php
class HolidaysTest extends Envelat_TestCase {

	private array $asked = array();

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat\\_hol%'" );
		wp_cache_flush();
		$this->asked = array();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
	}

	public $down = false;

	public function answer( $pre, $args, $url ) {
		$this->asked[] = $url;
		$body = array();
		if ( ! $this->down && str_contains( $url, 'yf2b-mjr6' ) && str_contains( $url, '2026' ) ) {
			$body = array( array( 'data' => '2026-04-03T00:00:00.000' ), array( 'data' => '2026-09-11T00:00:00.000' ), array( 'data' => '2026-09-11T00:00:00.000' ) );
		} elseif ( ! $this->down && str_contains( $url, 'b4eh-r8up' ) && str_contains( $url, '2026' ) ) {
			$body = array( array( 'data' => '2026-09-24T00:00:00.000' ), array( 'data' => 'res' ) );
		} elseif ( ! $this->down && str_contains( $url, 'date.nager.at' ) ) {
			$body = array(
				array( 'date' => substr( $url, -7, 4 ) . '-01-01', 'localName' => 'Año Nuevo', 'global' => true, 'counties' => null, 'types' => array( 'Public' ) ),
				array( 'date' => substr( $url, -7, 4 ) . '-02-28', 'localName' => 'Día de Andalucía', 'global' => false, 'counties' => array( 'ES-AN' ), 'types' => array( 'Public' ) ),
				array( 'date' => substr( $url, -7, 4 ) . '-07-07', 'localName' => '<b>Festa</b>', 'global' => false, 'counties' => array( 'ES-CT' ), 'types' => array( 'Public' ) ),
			);
		}
		return array( 'response' => array( 'code' => $this->down ? 500 : 200 ), 'body' => wp_json_encode( $body ), 'headers' => array(), 'cookies' => array(), 'filename' => null );
	}

	private function on( array $more = array() ): void {
		envelat_apply_setup( $more + array( 'holidays_auto' => '1', 'holiday_country' => 'es', 'holiday_region' => 'es-ct', 'holiday_town' => 'Barcelona' ) );
	}

	private function names( int $year ): array {
		return array_column( envelat_observances( "$year-01-01", "$year-12-31" ), 'name', 'date' );
	}

	public function test_nothing_is_requested_until_it_is_turned_on(): void {
		envelat_apply_setup( array( 'holiday_country' => 'ES' ) );
		$this->names( 2026 );
		$this->assertSame( array(), $this->asked );
	}

	public function test_general_and_local_holidays_from_open_data_once(): void {
		$this->on();
		$days = $this->names( 2026 );
		$this->assertSame( array( '2026-04-03', '2026-09-11', '2026-09-24' ), array_keys( $days ) );
		$this->assertSame( 'Good Friday', $days['2026-04-03'] );
		$this->assertStringContainsString( 'Barcelona', $days['2026-09-24'] );
		$count = count( $this->asked );
		$this->names( 2026 );
		$this->assertCount( $count, $this->asked );
	}

	public function test_without_the_year_in_catalonia_it_uses_the_international_service(): void {
		$this->on();
		$days = $this->names( 2027 );
		$this->assertSame( array( '2027-01-01', '2027-07-07' ), array_keys( $days ) );
		$this->assertSame( 'Festa', $days['2027-07-07'] );
		$this->assertArrayNotHasKey( '2027-02-28', $days );
	}

	public function test_downloaded_holidays_replace_the_fixed_list(): void {
		$this->on( array( 'calendars' => array( 'holidays_cat' ) ) );
		$this->assertArrayNotHasKey( '2026-12-26', $this->names( 2026 ) );
		$this->down = true;
		// Un any que no s'ha pogut demanar es queda amb la llista inclosa.
		$this->assertArrayHasKey( '2028-12-26', $this->names( 2028 ) );
	}

	public function test_years_far_away_are_never_requested(): void {
		$this->on();
		$this->names( 2090 );
		$this->assertSame( array(), $this->asked );
	}

	public function test_on_error_keeps_the_last_good_data(): void {
		global $wpdb;
		$this->on();
		$good = $this->names( 2026 );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%envelat\\_hol%'" );
		wp_cache_flush();
		$this->down = true;
		$this->assertSame( $good, $this->names( 2026 ) );
	}

	public function test_each_venue_can_have_its_own_town_and_the_source_is_shown(): void {
		$this->on();
		envelat_save_venue( envelat_ensure_venue( 'Annex' ), array( 'country' => 'ES', 'region' => 'ES-CT', 'town' => "Hospitalet de Llobregat, l'" ) );
		envelat_save_venue( envelat_ensure_venue( 'Central' ), array( 'town' => 'Barcelona' ) );
		$days = envelat_observances( '2026-09-24', '2026-09-24' );
		$this->assertCount( 2, $days );
		$this->assertStringContainsString( 'l%27%27', implode( ' ', $this->asked ) );
		$this->assertStringContainsString( 'Generalitat de Catalunya', envelat_calendar_view( array( 'month' => '2026-09' ) ) );
	}
}
