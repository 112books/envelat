<?php
/**
 * El temps, opcional i apagat per defecte. Dades d'Open-Meteo.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,array{min:int,max:int,rain:int,code:int}> previsió per dia 'Y-m-d'. */
function envelat_forecast(): array {
	$lat = (string) envelat_setting( 'lat' );
	$lon = (string) envelat_setting( 'lon' );
	if ( ! envelat_setting( 'weather' ) || '' === $lat || '' === $lon ) {
		return array();
	}
	$key    = 'envelat_forecast_' . md5( "$lat,$lon" );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$response = wp_remote_get(
		"https://api.open-meteo.com/v1/forecast?latitude=$lat&longitude=$lon&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max&timezone=auto&forecast_days=7",
		array( 'timeout' => 4 )
	);
	$data     = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
	$days     = array();
	foreach ( (array) ( $data['daily']['time'] ?? array() ) as $i => $day ) {
		$daily = $data['daily'];
		if ( isset( $daily['weather_code'][ $i ], $daily['temperature_2m_max'][ $i ], $daily['temperature_2m_min'][ $i ] ) ) {
			$days[ $day ] = array(
				'min'  => (int) round( $daily['temperature_2m_min'][ $i ] ),
				'max'  => (int) round( $daily['temperature_2m_max'][ $i ] ),
				'rain' => (int) ( $daily['precipitation_probability_max'][ $i ] ?? 0 ),
				'code' => (int) $daily['weather_code'][ $i ],
			);
		}
	}

	if ( $days ) {
		update_option( 'envelat_forecast_last', $days, false );
		set_transient( $key, $days, 3 * HOUR_IN_SECONDS );
		return $days;
	}
	// Ha fallat: es mostra l'última bona (sense dies passats) i es torna a provar d'aquí a un quart.
	$today = current_datetime()->format( 'Y-m-d' );
	$last  = array_filter( (array) get_option( 'envelat_forecast_last', array() ), static fn( $day ) => $day >= $today, ARRAY_FILTER_USE_KEY );
	set_transient( $key, $last, 15 * MINUTE_IN_SECONDS );
	return $last;
}

function envelat_sky( int $code ): string {
	return match ( true ) {
		0 === $code                                => __( 'Clear', 'envelat' ),
		$code <= 2                                 => __( 'Partly cloudy', 'envelat' ),
		3 === $code                                => __( 'Cloudy', 'envelat' ),
		$code <= 48                                => __( 'Fog', 'envelat' ),
		$code >= 95                                => __( 'Thunderstorm', 'envelat' ),
		( $code >= 71 && $code <= 77 ) || 85 === $code || 86 === $code => __( 'Snow', 'envelat' ),
		default                                    => __( 'Rain', 'envelat' ),
	};
}

function envelat_weather_view(): string {
	$days = envelat_forecast();
	if ( ! $days ) {
		return '';
	}
	$out = '<div class="envelat-weather"><ul>';
	foreach ( $days as $day => $f ) {
		/* translators: 1: dia, 2: cel, 3: mínima, 4: màxima, 5: probabilitat de pluja. */
		$out .= '<li>' . esc_html( sprintf( __( '%1$s: %2$s, %3$d° / %4$d°, rain %5$d%%', 'envelat' ), envelat_date( 'D j', "$day 12:00" ), envelat_sky( $f['code'] ), $f['min'], $f['max'], $f['rain'] ) ) . '</li>';
	}
	return $out . '</ul><p><small><a href="https://open-meteo.com/">' . esc_html__( 'Weather data by Open-Meteo.com', 'envelat' ) . '</a></small></p></div>';
}

function envelat_register_weather(): void {
	add_shortcode( 'envelat_weather', 'envelat_weather_view' );
	if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'envelat/weather' ) ) {
		register_block_type(
			'envelat/weather',
			array(
				'render_callback'       => 'envelat_weather_view',
				'editor_script_handles' => array( 'envelat-blocks' ),
			)
		);
	}
}
add_action( 'init', 'envelat_register_weather' );
