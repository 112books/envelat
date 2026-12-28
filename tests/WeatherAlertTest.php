<?php
class WeatherAlertTest extends Envelat_TestCase {

	private array $requests = array();

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		delete_option( 'envelat_settings' );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat_forecast%'" );
		wp_cache_flush();
		foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'any', 'numberposts' => -1 ) ) as $venue ) {
			wp_delete_post( $venue->ID, true );
		}
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ) );
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = $url;
		$today    = current_datetime();
		$windy    = str_contains( $url, 'latitude=42' );
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( array( 'daily' => array(
				'time'                          => array( $today->format( 'Y-m-d' ), $today->modify( '+1 day' )->format( 'Y-m-d' ) ),
				'weather_code'                  => array( 1, 95 ),
				'temperature_2m_max'            => array( 20, 36 ),
				'temperature_2m_min'            => array( 10, 22 ),
				'precipitation_probability_max' => array( 0, 90 ),
				'precipitation_sum'             => array( 0, 45 ),
				'wind_gusts_10m_max'            => array( $windy ? 85 : 20, 20 ),
			) ) ),
		);
	}

	private function venue( string $name, string $lat ): int {
		$id = envelat_ensure_venue( $name );
		envelat_save_venue( $id, array( 'lat' => $lat, 'lon' => '2.1' ) );
		return $id;
	}

	public function test_alerts_come_from_the_thresholds(): void {
		$this->assertSame( array(), envelat_weather_alerts( array( 'code' => 1, 'max' => 20, 'min' => 10, 'rain' => 0, 'mm' => 0, 'gust' => 20 ) ) );
		$all = envelat_weather_alerts( array( 'code' => 95, 'max' => 36, 'min' => 0, 'rain' => 90, 'mm' => 45, 'gust' => 85 ) );
		foreach ( array( 'Strong wind', 'Heavy rain', 'Thunderstorm', 'Extreme heat', 'Frost' ) as $word ) {
			$this->assertContains( $word, $all );
		}
	}

	public function test_the_footer_shows_only_the_main_venue_and_only_when_on(): void {
		$this->venue( 'Centre', '41' );
		$this->venue( 'Muntanya', '42' );
		ob_start();
		envelat_weather_footer();
		$this->assertSame( '', ob_get_clean(), 'apagat per defecte' );
		$this->assertSame( array(), $this->requests );
		envelat_apply_setup( array( 'weather' => '1', 'weather_source' => 'openmeteo' ) );
		ob_start();
		envelat_weather_footer();
		$html = ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'envelat-weather-bar' ) );
		$this->assertStringNotContainsString( 'Muntanya', $html );
		$this->assertStringNotContainsString( 'strong wind', $html, 'el vent és a l\'altra seu' );
		$this->assertStringContainsString( 'not an official warning', $html );
		$this->assertCount( 1, $this->requests );
	}

	public function test_an_event_elsewhere_shows_the_weather_there(): void {
		$this->venue( 'Centre', '41' );
		$other = $this->venue( 'Muntanya', '42' );
		envelat_apply_setup( array( 'weather' => '1', 'weather_source' => 'openmeteo' ) );
		$term = term_exists( 'Refugi', 'envelat_space' ) ?: wp_insert_term( 'Refugi', 'envelat_space' );
		update_term_meta( (int) $term['term_id'], 'envelat_venue', $other );
		$day = current_datetime()->format( 'Y-m-d' );
		$id  = $this->event( array( 'envelat_start' => "$day 23:00", 'envelat_end' => "$day 23:30", 'envelat_until' => "$day 23:30" ) );
		wp_set_object_terms( $id, (int) $term['term_id'], 'envelat_space' );
		$html = envelat_single_data( $id );
		$this->assertStringContainsString( 'Weather at Muntanya', $html );
		$this->assertStringContainsString( 'strong wind', $html );
	}

	public function test_the_event_of_an_affected_day_carries_the_alert(): void {
		$this->venue( 'Centre', '41' );
		envelat_apply_setup( array( 'weather' => '1', 'weather_source' => 'openmeteo' ) );
		$day = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );
		$id  = $this->event( array( 'envelat_start' => "$day 19:00", 'envelat_end' => "$day 20:00", 'envelat_until' => "$day 20:00" ) );
		$this->assertStringContainsString( 'envelat-weather-alert', envelat_single_data( $id ) );
		$far = $this->event( array( 'envelat_start' => '2031-01-01 19:00', 'envelat_until' => '2031-01-01 20:00' ) );
		$this->assertStringNotContainsString( 'envelat-weather-alert', envelat_single_data( $far ) );
	}
}
