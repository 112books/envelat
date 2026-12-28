<?php
/**
 * El temps, opcional i apagat per defecte. Dades d'Open-Meteo.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,array{min:int,max:int,rain:int,code:int}> previsió per dia 'Y-m-d'. */
function envelat_forecast( string $lat = '', string $lon = '' ): array {
	$lat = '' !== $lat ? $lat : (string) envelat_setting( 'lat' );
	$lon = '' !== $lon ? $lon : (string) envelat_setting( 'lon' );
	if ( ! envelat_setting( 'weather' ) || '' === $lat || '' === $lon ) {
		return array();
	}
	$hash   = md5( "$lat,$lon" );
	$key    = "envelat_forecast_$hash";
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$response = wp_remote_get(
		"https://api.open-meteo.com/v1/forecast?latitude=$lat&longitude=$lon&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,precipitation_sum,wind_gusts_10m_max&timezone=auto&forecast_days=7",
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
			// Només per als avisos; si el servei no els dona, no n'hi ha.
			foreach ( array( 'mm' => 'precipitation_sum', 'gust' => 'wind_gusts_10m_max' ) as $extra => $field ) {
				if ( isset( $daily[ $field ][ $i ] ) ) {
					$days[ $day ][ $extra ] = (int) round( $daily[ $field ][ $i ] );
				}
			}
		}
	}

	if ( $days ) {
		update_option( "envelat_forecast_last_$hash", $days, false );
		set_transient( $key, $days, 3 * HOUR_IN_SECONDS );
		return $days;
	}
	// Ha fallat: es mostra l'última bona (sense dies passats) i es torna a provar d'aquí a un quart.
	$today = current_datetime()->format( 'Y-m-d' );
	$last  = array_filter( (array) get_option( "envelat_forecast_last_$hash", array() ), static fn( $day ) => $day >= $today, ARRAY_FILTER_USE_KEY );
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

/** Dibuix del cel. Els mateixos dibuixos que la franja de Nau Bostik. */
function envelat_sky_icon( int $code ): string {
	$sun   = '<g stroke="#f5a800" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4.5" fill="#f5a800"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/></g>';
	$small = '<g stroke="#f5a800" stroke-width="1.8" stroke-linecap="round"><circle cx="8" cy="8" r="3.5" fill="#f5a800"/><path d="M8 1v2M1 8h2M3 3l1.5 1.5M13 3l-1.5 1.5"/></g>';
	$cloud = static fn( string $color, int $y ) => '<path transform="translate(0 ' . $y . ')" fill="' . $color . '" d="M7 19a4.5 4.5 0 0 1-.6-8.96A6 6 0 0 1 18 11.2 3.9 3.9 0 0 1 17.5 19Z"/>';
	$paths = match ( true ) {
		$code <= 1  => $sun,
		2 === $code => $small . $cloud( '#c4c0b7', 1 ),
		3 === $code => $cloud( '#a8a39a', 0 ),
		$code <= 48 => '<path stroke="#a8a39a" stroke-width="2.4" stroke-linecap="round" d="M4 8h14M6 12h15M3 16h14M8 20h11"/>',
		$code >= 95 => $cloud( '#8d877c', -4 ) . '<path fill="#f5a800" d="M13 13l-5 7h3l-1 4 6-8h-3l2-3z"/>',
		( $code >= 71 && $code <= 77 ) || 85 === $code || 86 === $code => $cloud( '#c4c0b7', -4 ) . '<g fill="#8aa9c9"><circle cx="7" cy="19" r="1.6"/><circle cx="12" cy="22" r="1.6"/><circle cx="17" cy="19" r="1.6"/></g>',
		default     => $cloud( '#a8a39a', -4 ) . '<path stroke="#3d8fd6" stroke-width="2" stroke-linecap="round" d="M8 18l-1.5 4M13 18l-1.5 4M18 18l-1.5 4"/>',
	};
	return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">' . $paths . '</svg>';
}

/**
 * Avisos propis a partir de la previsió. No són els oficials: serveixen per preparar-se.
 *
 * @return string[]
 */
function envelat_weather_alerts( array $day ): array {
	$snow   = ( $day['code'] >= 71 && $day['code'] <= 77 ) || 85 === $day['code'] || 86 === $day['code'];
	$alerts = array(
		__( 'Strong wind', 'envelat' )  => ( $day['gust'] ?? 0 ) >= 70,
		__( 'Heavy rain', 'envelat' )   => ( $day['mm'] ?? 0 ) >= 30,
		__( 'Thunderstorm', 'envelat' ) => $day['code'] >= 95,
		__( 'Snow', 'envelat' )         => $snow,
		__( 'Extreme heat', 'envelat' ) => $day['max'] >= 35,
		__( 'Frost', 'envelat' )        => $day['min'] <= 0,
	);
	return array_keys( array_filter( $alerts ) );
}

/**
 * Els llocs amb previsió: les seus amb coordenades o, si no n'hi ha cap, l'adreça de l'entitat.
 *
 * @return array<int,array{0:string,1:string,2:string}> seu (0: l'entitat) => nom, latitud, longitud.
 */
function envelat_weather_places(): array {
	$places = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $venue ) {
		$lat = (string) get_post_meta( $venue->ID, 'envelat_lat', true );
		$lon = (string) get_post_meta( $venue->ID, 'envelat_lon', true );
		if ( '' !== $lat && '' !== $lon ) {
			$places[ $venue->ID ] = array( html_entity_decode( $venue->post_title, ENT_QUOTES, 'UTF-8' ), $lat, $lon );
		}
	}
	if ( ! $places && '' !== (string) envelat_setting( 'lat' ) && '' !== (string) envelat_setting( 'lon' ) ) {
		$places[0] = array( '', (string) envelat_setting( 'lat' ), (string) envelat_setting( 'lon' ) );
	}
	return $places;
}

function envelat_alert_html( array $alerts, string $when ): string {
	/* translators: 1: dia, 2: avisos separats per comes. */
	$text = sprintf( __( 'Weather forecast for %1$s: %2$s. It is not an official warning.', 'envelat' ), $when, implode( ', ', array_map( 'mb_strtolower', $alerts ) ) );
	return '<p class="envelat-weather-alert" role="note">' . esc_html( $text ) . '</p>';
}

/**
 * A la pàgina d'un esdeveniment dels pròxims dies: els avisos de la seva seu i, si no és la central, el temps
 * d'aquell dia allà (el de la central ja és al peu).
 */
function envelat_event_alert( int $post_id, string $start ): string {
	if ( ! envelat_setting( 'weather' ) || get_post_meta( $post_id, 'envelat_venue_text', true ) ) {
		return '';
	}
	$places = envelat_weather_places();
	$venue  = envelat_event_venue( $post_id );
	$main   = array_key_first( $places );
	$key    = isset( $places[ $venue ] ) ? $venue : $main;
	$date   = substr( $start, 0, 10 );
	if ( null === $key || $date < current_datetime()->format( 'Y-m-d' ) ) {
		return '';
	}
	$day = envelat_forecast( $places[ $key ][1], $places[ $key ][2] )[ $date ] ?? null;
	if ( ! $day ) {
		return '';
	}
	$out = '';
	if ( $key !== $main ) {
		/* translators: 1: seu, 2: dia, 3: cel, 4: mínima, 5: màxima, 6: probabilitat de pluja. */
		$out = '<p class="envelat-weather-day">' . envelat_sky_icon( $day['code'] ) . ' ' . esc_html( sprintf( __( 'Weather at %1$s on %2$s: %3$s, %4$d° / %5$d°, rain %6$d%%', 'envelat' ), $places[ $key ][0], envelat_date( 'l j', "$date 12:00" ), mb_strtolower( envelat_sky( $day['code'] ) ), $day['min'], $day['max'], $day['rain'] ) ) . '</p>';
	}
	$alerts = envelat_weather_alerts( $day );
	return $out . ( $alerts ? envelat_alert_html( $alerts, envelat_date( 'l j', "$date 12:00" ) ) : '' );
}

/** Al peu de tot el web, sense haver de posar res enlloc: el temps i els avisos de la seu central (la primera). */
function envelat_weather_footer(): void {
	if ( ! envelat_setting( 'weather' ) || envelat_setting( 'weather_footer_off' ) ) {
		return;
	}
	$places = envelat_weather_places();
	$place  = reset( $places );
	$days   = $place ? envelat_forecast( $place[1], $place[2] ) : array();
	$out    = envelat_weather_bar( $days );
	if ( ! $out ) {
		return;
	}
	$soon = 0;
	foreach ( $days as $date => $day ) {
		$alerts = $date >= current_datetime()->format( 'Y-m-d' ) && $soon++ < 3 ? envelat_weather_alerts( $day ) : array();
		if ( $alerts ) {
			$out .= envelat_alert_html( $alerts, envelat_date( 'l j', "$date 12:00" ) );
		}
	}
	envelat_enqueue_assets();
	echo '<aside class="envelat-weather-footer" aria-label="' . esc_attr__( 'Weather', 'envelat' ) . '">' . $out . '</aside>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
}
add_action( 'wp_footer', 'envelat_weather_footer', 3 );

/** Franja d'una línia: avui amb detall i els cinc dies següents, per posar al peu. */
function envelat_weather_bar( array $days ): string {
	$today = current_datetime()->format( 'Y-m-d' );
	$f     = $days[ $today ] ?? null;
	if ( ! $f ) {
		return '';
	}
	$out  = '<div class="envelat envelat-weather-bar" role="group" aria-label="' . esc_attr__( 'Weather forecast', 'envelat' ) . '">';
	$out .= '<span>' . envelat_sky_icon( $f['code'] ) . esc_html( envelat_date( 'l, ' . get_option( 'date_format' ), "$today 12:00" ) ) . '</span><span>' . esc_html( envelat_sky( $f['code'] ) ) . '</span>';
	$out .= '<span><b>' . (int) $f['min'] . '°</b> ' . esc_html__( 'min.', 'envelat' ) . '</span><span><b>' . (int) $f['max'] . '°</b> ' . esc_html__( 'max.', 'envelat' ) . '</span>';
	/* translators: %s: probabilitat de pluja, p. ex. 80%. */
	$out .= '<span>' . esc_html( sprintf( __( '%s chance of rain', 'envelat' ), (int) $f['rain'] . '%' ) ) . '</span>';
	$next = '';
	foreach ( array_slice( array_filter( $days, static fn( $day ) => $day > $today, ARRAY_FILTER_USE_KEY ), 0, 5, true ) as $day => $n ) {
		$next .= '<li>' . envelat_sky_icon( $n['code'] ) . '<b aria-hidden="true">' . esc_html( envelat_date( 'j', "$day 12:00" ) ) . '</b><span class="envelat-sr">' . esc_html( envelat_date( 'l j', "$day 12:00" ) . ': ' . envelat_sky( $n['code'] ) . ', ' . $n['min'] . '° / ' . $n['max'] . '°' ) . '</span></li>';
	}
	return $out . ( $next ? '<ul>' . $next . '</ul>' : '' ) . '<a href="https://open-meteo.com/">Open-Meteo</a></div>';
}

function envelat_weather_view( $atts = array() ): string {
	$days = envelat_forecast();
	if ( ! $days ) {
		return '';
	}
	if ( 'bar' === ( $atts['view'] ?? '' ) ) {
		envelat_enqueue_assets();
		return envelat_weather_bar( $days );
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
				'attributes'            => array(
					'view' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback'       => 'envelat_weather_view',
				'editor_script_handles' => array( 'envelat-blocks' ),
			)
		);
	}
}
add_action( 'init', 'envelat_register_weather' );
