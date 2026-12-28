<?php
class WeatherAemetTest extends Envelat_TestCase {

	private array $requests = array();
	private string $ine     = '08019';
	private bool $aemet_up  = true;

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat_forecast%' OR option_name LIKE '%envelat_town%'" );
		wp_cache_flush();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
		envelat_apply_setup( array( 'weather' => '1', 'lat' => '41.4', 'lon' => '2.2' ) );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ) );
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = $url;
		$ok               = static fn( string $body ) => array( 'response' => array( 'code' => 200 ), 'body' => $body );
		if ( str_contains( $url, 'nominatim' ) ) {
			return $ok( wp_json_encode( $this->ine ? array( 'extratags' => array( 'ine:municipio' => $this->ine ) ) : array( 'address' => array( 'country_code' => 'fr' ) ) ) );
		}
		if ( str_contains( $url, 'aemet' ) ) {
			if ( ! $this->aemet_up ) {
				return new WP_Error( 'x', 'caigut' );
			}
			$day = current_datetime()->format( 'Y-m-d' );
			$xml = '<?xml version="1.0" encoding="ISO-8859-15"?><root><prediccion><dia fecha="' . $day . '">'
				. '<prob_precipitacion periodo="00-24"></prob_precipitacion><prob_precipitacion periodo="12-18">70</prob_precipitacion>'
				. '<estado_cielo periodo="06-12" descripcion="Despejado">11</estado_cielo><estado_cielo periodo="12-18" descripcion="Tormenta">51n</estado_cielo>'
				. '<racha_max periodo="12-18">75</racha_max><temperatura><maxima>15</maxima><minima>7</minima></temperatura></dia></prediccion></root>';
			return $ok( mb_convert_encoding( $xml, 'ISO-8859-15', 'UTF-8' ) );
		}
		return $ok( wp_json_encode( array( 'properties' => array( 'timeseries' => array( array( 'time' => current_datetime()->format( 'Y-m-d' ) . 'T12:00:00Z', 'data' => array( 'instant' => array( 'details' => array( 'air_temperature' => 10, 'wind_speed' => 1 ) ) ) ) ) ) ) ) );
	}

	public function test_spain_uses_aemet_with_the_municipality_found_once(): void {
		$day = current_datetime()->format( 'Y-m-d' );
		$got = envelat_forecast()[ $day ];
		$this->assertSame( array( 'min' => 7, 'max' => 15, 'rain' => 70, 'code' => 95, 'gust' => 75, 'source' => 'aemet' ), $got );
		$this->assertStringContainsString( 'localidad_08019.xml', $this->requests[1] );
		$this->assertStringContainsString( 'aemet.es', do_shortcode( '[envelat_weather view="bar"]' ) );
		delete_transient( 'envelat_forecast_' . md5( 'auto:41.4,2.2' ) );
		envelat_forecast();
		$this->assertCount( 1, array_filter( $this->requests, static fn( $u ) => str_contains( $u, 'nominatim' ) ) );
	}

	public function test_outside_spain_or_when_aemet_is_down_met_norway_answers(): void {
		$this->ine = '';
		$this->assertNotSame( array(), envelat_forecast() );
		$this->assertStringContainsString( 'api.met.no', end( $this->requests ) );
		$this->assertStringContainsString( 'MET Norway', do_shortcode( '[envelat_weather view="bar"]' ) );
		$this->ine      = '08019';
		$this->aemet_up = false;
		envelat_apply_setup( array( 'weather' => '1', 'lat' => '41.5', 'lon' => '2.3' ) );
		$this->assertNotSame( array(), envelat_forecast() );
		$this->assertStringContainsString( 'api.met.no', end( $this->requests ) );
	}

	public function test_a_municipality_code_must_be_five_digits(): void {
		$this->ine = '../../x';
		envelat_forecast();
		$this->assertStringNotContainsString( 'aemet', implode( ' ', array_filter( $this->requests, static fn( $u ) => ! str_contains( $u, 'nominatim' ) ) ) );
	}
}
