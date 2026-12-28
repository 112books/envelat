<?php
class WeatherRegionTest extends Envelat_TestCase {

	private array $requests = array();
	private array $headers  = array();
	private array $town     = array( 'ine:municipio' => '08019', 'ref:idescat' => '080193' );
	private bool $cat_up    = true;

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat_forecast%' OR option_name LIKE '%envelat_town%' OR option_name LIKE '%envelat_meteocat%'" );
		wp_cache_flush();
		$this->requests = array();
		$this->headers  = array();
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ) );
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = $url;
		$this->headers[]  = $args['headers'] ?? array();
		$ok               = static fn( $body ) => array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $body ) );
		$day              = current_datetime()->format( 'Y-m-d' );
		if ( str_contains( $url, 'nominatim' ) ) {
			return $ok( array( 'extratags' => $this->town ) );
		}
		if ( str_contains( $url, 'referencia/v1/simbols' ) ) {
			return $ok( array( array( 'nom' => 'cel', 'valors' => array( array( 'codi' => '1', 'nom' => 'Cel ser&egrave;' ), array( 'codi' => '8', 'nom' => 'Xàfecs amb tempesta' ), array( 'codi' => '20', 'nom' => 'Cel molt ennuvolat' ) ) ) ) );
		}
		if ( str_contains( $url, 'api.meteo.cat/pronostic' ) ) {
			return $this->cat_up ? $ok( array( 'codiMunicipi' => '080193', 'dies' => array( array( 'data' => $day . 'Z', 'variables' => array( 'tmax' => array( 'valor' => 22.6 ), 'tmin' => array( 'valor' => 5.6 ), 'precipitacio' => array( 'valor' => 9.5 ), 'estatCel' => array( 'valor' => 8 ) ) ) ) ) ) : new WP_Error( 'x', 'quota' );
		}
		if ( str_contains( $url, 'brightsky' ) ) {
			$hour = static fn( $h, $t, $extra ) => array( 'timestamp' => "{$day}T$h:00:00+00:00", 'temperature' => $t ) + $extra;
			return $ok( array( 'weather' => array(
				$hour( '09', 4.4, array( 'precipitation' => 0.6, 'precipitation_probability' => 20, 'wind_gust_speed' => 30, 'icon' => 'partly-cloudy-day' ) ),
				$hour( '12', 16.2, array( 'precipitation' => 2.0, 'precipitation_probability' => 65, 'wind_gust_speed' => 72.4, 'icon' => 'rain' ) ),
			) ) );
		}
		if ( str_contains( $url, 'aemet' ) ) {
			return array( 'response' => array( 'code' => 404 ), 'body' => '' );
		}
		return $ok( array( 'properties' => array( 'timeseries' => array() ) ) );
	}

	private function enable( array $extra ): void {
		envelat_apply_setup( array( 'weather' => '1', 'lat' => '41.4', 'lon' => '2.2' ) + $extra );
	}

	public function test_meteocat_comes_first_in_catalonia_when_there_is_a_key(): void {
		$this->enable( array( 'meteocat_key' => 'clau-secreta' ) );
		$got = envelat_forecast()[ current_datetime()->format( 'Y-m-d' ) ];
		$this->assertSame( array( 'min' => 6, 'max' => 23, 'rain' => 10, 'code' => 95, 'source' => 'meteocat' ), $got );
		$i = array_key_first( preg_grep( '#pronostic/v1/municipal/080193#', $this->requests ) );
		$this->assertSame( 'clau-secreta', $this->headers[ $i ]['x-api-key'] );
		$this->assertStringNotContainsString( 'clau-secreta', implode( ' ', $this->requests ) );
		$this->assertStringContainsString( 'meteo.cat', do_shortcode( '[envelat_weather view="bar"]' ) );
	}

	public function test_without_key_meteocat_is_not_asked(): void {
		$this->enable( array() );
		envelat_forecast();
		$this->assertSame( array(), preg_grep( '/meteo\.cat/', $this->requests ) );
		$this->assertNotSame( array(), preg_grep( '/aemet/', $this->requests ) );
	}

	public function test_if_meteocat_fails_the_automatic_choice_goes_on(): void {
		$this->cat_up = false;
		$this->enable( array( 'meteocat_key' => 'k' ) );
		envelat_forecast();
		$this->assertNotSame( array(), preg_grep( '/aemet/', $this->requests ) );
		$this->assertNotSame( array(), preg_grep( '/api\.met\.no/', $this->requests ), 'si l\'AEMET tampoc respon, MET' );
	}

	public function test_the_german_service_sums_hours_into_days(): void {
		$this->enable( array( 'weather_source' => 'dwd' ) );
		$got = envelat_forecast()[ current_datetime()->format( 'Y-m-d' ) ];
		$this->assertSame( array( 'min' => 4, 'max' => 16, 'rain' => 65, 'code' => 61, 'mm' => 3, 'gust' => 72, 'source' => 'dwd' ), $got );
		$this->assertSame( array( 'Strong wind' ), envelat_weather_alerts( $got ) );
		$this->assertStringContainsString( 'brightsky.dev', do_shortcode( '[envelat_weather]' ) );
	}
}
