<?php
class WeatherTest extends Envelat_TestCase {

	private array $requests = array();
	private $response;

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'envelat_forecast_last_' . md5( 'openmeteo:41.4,2.2' ) );
		delete_option( 'envelat_settings' );
		$this->forget();
		$this->requests = array();
		$today          = current_datetime()->format( 'Y-m-d' );
		$this->response = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( array( 'daily' => array(
				'time'                          => array( $today ),
				'weather_code'                  => array( 61 ),
				'temperature_2m_max'            => array( 14.6 ),
				'temperature_2m_min'            => array( 7.2 ),
				'precipitation_probability_max' => array( 80 ),
			) ) ),
		);
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ) );
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = $url;
		return $this->response;
	}

	private function forget(): void {
		delete_transient( 'envelat_forecast_' . md5( 'openmeteo:41.4,2.2' ) );
	}

	private function enable(): void {
		envelat_apply_setup( array( 'weather' => '1', 'lat' => '41.4', 'lon' => '2.2', 'weather_source' => 'openmeteo' ) );
	}

	public function test_off_or_without_coordinates_makes_no_request(): void {
		$this->assertSame( array(), envelat_forecast() );
		$this->assertSame( '', do_shortcode( '[envelat_weather]' ) );
		envelat_apply_setup( array( 'weather' => '1' ) );
		$this->assertSame( array(), envelat_forecast() );
		envelat_apply_setup( array( 'lat' => '41.4', 'lon' => '2.2' ) );
		$this->assertSame( array(), envelat_forecast() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_returns_data_cached_and_attributed(): void {
		$this->enable();
		$today = current_datetime()->format( 'Y-m-d' );
		$this->assertSame( array( $today => array( 'min' => 7, 'max' => 15, 'rain' => 80, 'code' => 61 ) ), envelat_forecast() );
		envelat_forecast();
		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( 'latitude=41.4&longitude=2.2', $this->requests[0] );
		$html = do_shortcode( '[envelat_weather]' );
		$this->assertStringContainsString( 'open-meteo.com', $html );
		$this->assertStringContainsString( '15', $html );
		$this->assertStringContainsString( 'Rain', $html );
	}

	public function test_on_error_keeps_the_last_good_forecast(): void {
		$this->enable();
		$good = envelat_forecast();
		$this->forget();
		$this->response = new WP_Error( 'x', 'sense xarxa' );
		$this->assertSame( $good, envelat_forecast() );
		envelat_forecast();
		$this->assertCount( 2, $this->requests, 'no s\'insisteix després d\'un error' );
	}

	public function test_error_without_history_gives_nothing(): void {
		$this->enable();
		$this->response = array( 'response' => array( 'code' => 500 ), 'body' => 'no' );
		$this->assertSame( array(), envelat_forecast() );
		$this->assertSame( '', do_shortcode( '[envelat_weather]' ) );
	}

	public function test_strip_shows_today_with_icons_for_the_footer(): void {
		$this->enable();
		$html = do_shortcode( '[envelat_weather view="bar"]' );
		$this->assertStringContainsString( 'envelat-weather-bar', $html );
		$this->assertStringContainsString( '<svg', $html );
		$this->assertStringContainsString( 'Rain', $html );
		$this->assertStringContainsString( '7°', $html );
		$this->assertStringContainsString( '15°', $html );
		$this->assertStringContainsString( '80%', $html );
		$this->assertStringContainsString( 'open-meteo.com', $html );
	}

	public function test_strip_is_empty_without_a_forecast_for_today(): void {
		$this->enable();
		$this->response['body'] = str_replace( current_datetime()->format( 'Y-m-d' ), '2000-01-01', $this->response['body'] );
		$this->assertSame( '', do_shortcode( '[envelat_weather view="bar"]' ) );
	}
}
