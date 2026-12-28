<?php
class WeatherSourceTest extends Envelat_TestCase {

	private array $requests = array();
	private array $args     = array();
	private $response;

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', 'Europe/Madrid' );
		foreach ( array( 'met', 'openmeteo', 'openmeteo_key' ) as $source ) {
			delete_transient( 'envelat_forecast_' . md5( "$source:41.4,2.2" ) );
			delete_option( 'envelat_forecast_last_' . md5( "$source:41.4,2.2" ) );
		}
		$this->requests = array();
		$day            = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );
		$entry          = static fn( $time, $temp, $wind, $data = array() ) => array(
			'time' => ( new DateTimeImmutable( "$day $time", wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
			'data' => array( 'instant' => array( 'details' => array( 'air_temperature' => $temp, 'wind_speed' => $wind ) ) ) + $data,
		);
		$this->response = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( array( 'properties' => array( 'timeseries' => array(
				$entry( '01:00', 6.4, 2, array( 'next_1_hours' => array( 'summary' => array( 'symbol_code' => 'clearsky_night' ), 'details' => array( 'precipitation_amount' => 0.4 ) ) ) ),
				$entry( '13:00', 17.6, 15.0, array( 'next_1_hours' => array( 'summary' => array( 'symbol_code' => 'heavyrainandthunder' ), 'details' => array( 'precipitation_amount' => 31.2 ) ) ) ),
				$entry( '19:00', 12.0, 3, array( 'next_6_hours' => array( 'summary' => array( 'symbol_code' => 'partlycloudy_night' ), 'details' => array( 'precipitation_amount' => 1.0, 'air_temperature_max' => 12.4, 'air_temperature_min' => 5.2 ) ) ) ),
			) ) ) ),
		);
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ) );
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = $url;
		$this->args[]     = $args;
		return $this->response;
	}

	private function enable( array $extra = array() ): void {
		envelat_apply_setup( array( 'weather' => '1', 'lat' => '41.4', 'lon' => '2.2' ) + $extra );
	}

	public function test_met_norway_hours_become_days(): void {
		$this->enable( array( 'weather_source' => 'met' ) );
		$day = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );
		$got = envelat_forecast()[ $day ];
		$this->assertStringContainsString( 'api.met.no/weatherapi/locationforecast/2.0/compact?lat=41.4&lon=2.2', $this->requests[0] );
		$this->assertStringContainsString( 'Envelat/', $this->args[0]['user-agent'] );
		$this->assertStringContainsString( home_url(), $this->args[0]['user-agent'] );
		$this->assertSame( array( 5, 18, 95, 33, 54 ), array( $got['min'], $got['max'], $got['code'], $got['mm'], $got['wind'] ) );
		$this->assertArrayNotHasKey( 'rain', $got, 'MET no dona probabilitat aquí' );
		$this->assertSame( array( 'Strong wind', 'Heavy rain', 'Thunderstorm' ), envelat_weather_alerts( $got ) );
		$html = do_shortcode( '[envelat_weather]' );
		$this->assertStringContainsString( 'MET Norway', $html );
		$this->assertStringContainsString( '33 mm', $html );
		$this->assertStringNotContainsString( 'Open-Meteo', $html );
	}

	public function test_open_meteo_with_a_paid_key_uses_the_customer_address(): void {
		$this->enable( array( 'weather_source' => 'openmeteo_key', 'weather_key' => 'abc 123' ) );
		envelat_forecast();
		$this->assertStringContainsString( 'customer-api.open-meteo.com', $this->requests[0] );
		$this->assertStringContainsString( 'apikey=abc%20123', $this->requests[0] );
		$this->assertSame( 'https://open-meteo.com/', envelat_weather_credit()[1] );
	}

	public function test_unknown_sources_and_a_missing_key(): void {
		$this->enable( array( 'weather_source' => 'inventada' ) );
		$this->assertSame( 'auto', envelat_weather_source() );
		$this->enable( array( 'weather_source' => 'openmeteo_key', 'weather_key' => '' ) );
		$this->assertSame( array(), envelat_forecast(), 'sense clau no es consulta res' );
		$this->assertSame( array(), $this->requests );
	}

	public function test_changing_source_does_not_reuse_the_other_cache(): void {
		$this->enable( array( 'weather_source' => 'met' ) );
		envelat_forecast();
		$this->enable( array( 'weather_source' => 'openmeteo' ) );
		envelat_forecast();
		$this->assertCount( 2, $this->requests );
	}
}
