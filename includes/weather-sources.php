<?php
/**
 * D'on surt la previsió. Per defecte, automàtic: Meteocat (amb clau, a Catalunya), AEMET (a Espanya) o MET Norway.
 * També DWD (servei alemany, via Bright Sky) i Open-Meteo. Totes tornen els mateixos camps.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> les fonts, amb les condicions dites tal com són. */
function envelat_weather_sources(): array {
	return array(
		'auto'          => __( 'Automatic (recommended): Meteocat for venues in Catalonia if you have a key, AEMET in the rest of Spain, MET Norway everywhere else.', 'envelat' ),
		'meteocat'      => __( 'Meteocat (Meteorological Service of Catalonia). Catalonia only, with your own key. Free for public administrations, research and personal use; organisations with economic activity pay a monthly fee (from about 67 euros). Gives chance of rain, not millimetres or wind gusts.', 'envelat' ),
		'aemet'         => __( 'AEMET (Spanish State Meteorological Agency). Spain only. Free, also for commercial use, quoting the source. Gives chance of rain and wind gusts, not millimetres of rain.', 'envelat' ),
		'met'           => __( 'MET Norway (Norwegian Meteorological Institute). Free, also for commercial use, credited under CC BY 4.0. Outside the Nordic countries it gives no chance of rain or wind gusts: rain is shown in millimetres.', 'envelat' ),
		'dwd'           => __( 'DWD (German Weather Service) through Bright Sky. Free for any use, stations worldwide. Gives chance of rain, millimetres and wind gusts. Bright Sky is a community service with no guarantee.', 'envelat' ),
		'openmeteo'     => __( 'Open-Meteo, free service. Gives chance of rain and wind gusts, but it is only for non-commercial use: no subscriptions, advertising or commercial products.', 'envelat' ),
		'openmeteo_key' => __( 'Open-Meteo with your own paid key. For commercial use.', 'envelat' ),
	);
}

function envelat_weather_source(): string {
	$source = (string) envelat_setting( 'weather_source' );
	return array_key_exists( $source, envelat_weather_sources() ) ? $source : 'auto';
}

/** @return array{0:string,1:string} nom i enllaç per citar la font de les xifres que es mostren. */
function envelat_weather_credit( array $days = array() ): array {
	$first   = reset( $days );
	$credits = array(
		'meteocat' => array( '© Servei Meteorològic de Catalunya', 'https://www.meteo.cat' ),
		'aemet'    => array( '© AEMET', 'https://www.aemet.es/es/nota_legal' ),
		'dwd'      => array( 'Deutscher Wetterdienst (Bright Sky)', 'https://brightsky.dev/' ),
	);
	if ( is_array( $first ) && isset( $credits[ $first['source'] ?? '' ] ) ) {
		return $credits[ $first['source'] ];
	}
	return str_starts_with( envelat_weather_source(), 'openmeteo' )
		? array( 'Open-Meteo', 'https://open-meteo.com/' )
		: array( 'MET Norway (CC BY 4.0)', 'https://api.met.no/doc/License' );
}

/** @return array|null els dies 'Y-m-d' amb les xifres, o null si no s'ha pogut consultar. */
function envelat_fetch_forecast( string $lat, string $lon ): ?array {
	// Quatre decimals com a molt: MET Norway rebutja més precisió.
	$lat = (string) round( (float) $lat, 4 );
	$lon = (string) round( (float) $lon, 4 );
	$source = envelat_weather_source();
	if ( str_starts_with( $source, 'openmeteo' ) ) {
		return envelat_fetch_openmeteo( $lat, $lon );
	}
	if ( 'met' === $source ) {
		return envelat_fetch_met( $lat, $lon );
	}
	if ( 'dwd' === $source ) {
		return envelat_fetch_dwd( $lat, $lon );
	}
	$town = envelat_town_codes( $lat, $lon );
	$key  = trim( (string) envelat_setting( 'meteocat_key' ) );
	if ( 'aemet' !== $source && $key && $town['idescat'] ) {
		$days = envelat_fetch_meteocat( $town['idescat'], $key );
		if ( $days || 'meteocat' === $source ) {
			return $days;
		}
	}
	if ( 'meteocat' === $source ) {
		return null;
	}
	$days = $town['ine'] ? envelat_fetch_aemet( $town['ine'] ) : null;
	if ( $days || 'aemet' === $source ) {
		return $days;
	}
	return envelat_fetch_met( $lat, $lon );
}

/**
 * Els codis de municipi d'unes coordenades, via OpenStreetMap: INE (Espanya) i Idescat (Catalunya).
 * Es pregunta un sol cop.
 *
 * @return array{ine:string,idescat:string}
 */
function envelat_town_codes( string $lat, string $lon ): array {
	$none   = array( 'ine' => '', 'idescat' => '' );
	$option = 'envelat_town_' . md5( "$lat,$lon" );
	$saved  = get_option( $option );
	if ( is_array( $saved ) ) {
		return $saved;
	}
	$data = envelat_fetch_json( "https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=10&extratags=1&lat=$lat&lon=$lon" );
	if ( null === $data ) {
		return $none;
	}
	$ine     = (string) ( $data['extratags']['ine:municipio'] ?? '' );
	$idescat = (string) ( $data['extratags']['ref:idescat'] ?? '' );
	$codes   = array(
		'ine'     => preg_match( '/^\d{5}$/', $ine ) ? $ine : '',
		'idescat' => preg_match( '/^\d{6}$/', $idescat ) ? $idescat : '',
	);
	update_option( $option, $codes, false );
	return $codes;
}

/** Els símbols del cel del Meteocat, traduïts als nostres codis pel seu nom. Es demanen un cop. */
function envelat_meteocat_symbols( string $key ): array {
	$saved = get_option( 'envelat_meteocat_symbols' );
	if ( is_array( $saved ) && $saved ) {
		return $saved;
	}
	$map = array();
	foreach ( (array) envelat_fetch_json( 'https://api.meteo.cat/referencia/v1/simbols', array( 'x-api-key' => $key ) ) as $group ) {
		if ( 'cel' !== ( $group['nom'] ?? '' ) ) {
			continue;
		}
		foreach ( (array) ( $group['valors'] ?? array() ) as $value ) {
			$name = mb_strtolower( html_entity_decode( (string) ( $value['nom'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$map[ (string) ( $value['codi'] ?? '' ) ] = match ( true ) {
				(bool) preg_match( '/tempesta|calamarsa|pedra/', $name )   => 95,
				str_contains( $name, 'neu' )                               => 71,
				(bool) preg_match( '/pluja|plugim|ruixat|xàfec/', $name )  => 61,
				(bool) preg_match( '/boira|boirina/', $name )              => 45,
				str_contains( $name, 'serè' )                              => 0,
				str_contains( $name, 'poc ' )                              => 1,
				(bool) preg_match( '/molt ennuvolat|cobert|tapat/', $name ) => 3,
				default                                                    => 2,
			};
		}
	}
	if ( $map ) {
		update_option( 'envelat_meteocat_symbols', $map, false );
	}
	return $map;
}

/** Predicció municipal a 8 dies. La clau va a la capçalera, mai a l'adreça. */
function envelat_fetch_meteocat( string $town, string $key ): ?array {
	$data = envelat_fetch_json( "https://api.meteo.cat/pronostic/v1/municipal/$town", array( 'x-api-key' => $key ) );
	if ( null === $data ) {
		return null;
	}
	$symbols = envelat_meteocat_symbols( $key );
	$days    = array();
	foreach ( (array) ( $data['dies'] ?? array() ) as $day ) {
		$date = envelat_clean_date( substr( (string) ( $day['data'] ?? '' ), 0, 10 ) );
		$v    = $day['variables'] ?? array();
		if ( $date && isset( $v['tmax']['valor'], $v['tmin']['valor'] ) ) {
			$days[ $date ] = array(
				'min'    => (int) round( (float) $v['tmin']['valor'] ),
				'max'    => (int) round( (float) $v['tmax']['valor'] ),
				'rain'   => (int) round( (float) ( $v['precipitacio']['valor'] ?? 0 ) ),
				'code'   => $symbols[ (string) ( $v['estatCel']['valor'] ?? '' ) ] ?? 2,
				'source' => 'meteocat',
			);
		}
	}
	return array_slice( $days, 0, 7, true );
}

/** Previsió del servei meteorològic alemany, hora a hora, via Bright Sky. Sense clau. */
function envelat_fetch_dwd( string $lat, string $lon ): ?array {
	$from = gmdate( 'Y-m-d' );
	$to   = gmdate( 'Y-m-d', time() + 8 * DAY_IN_SECONDS );
	$data = envelat_fetch_json( "https://api.brightsky.dev/weather?lat=$lat&lon=$lon&date=$from&last_date=$to" );
	if ( null === $data ) {
		return null;
	}
	$found = array();
	foreach ( (array) ( $data['weather'] ?? array() ) as $hour ) {
		$time = strtotime( (string) ( $hour['timestamp'] ?? '' ) );
		if ( ! $time || ! isset( $hour['temperature'] ) ) {
			continue;
		}
		$day           = wp_date( 'Y-m-d', $time );
		$found[ $day ] = $found[ $day ] ?? array( 'temps' => array(), 'codes' => array( 0 ), 'mm' => 0.0, 'rain' => 0, 'gust' => 0 );
		$sky           = (string) ( $hour['icon'] ?? '' ) . ' ' . (string) ( $hour['condition'] ?? '' );
		$found[ $day ]['temps'][] = $hour['temperature'];
		$found[ $day ]['mm']     += (float) ( $hour['precipitation'] ?? 0 );
		$found[ $day ]['rain']    = max( $found[ $day ]['rain'], (int) ( $hour['precipitation_probability'] ?? 0 ) );
		$found[ $day ]['gust']    = max( $found[ $day ]['gust'], (float) ( $hour['wind_gust_speed'] ?? 0 ) );
		$found[ $day ]['codes'][] = match ( true ) {
			str_contains( $sky, 'thunder' ) || str_contains( $sky, 'hail' )  => 95,
			str_contains( $sky, 'snow' ) || str_contains( $sky, 'sleet' )    => 71,
			str_contains( $sky, 'rain' )                                     => 61,
			str_contains( $sky, 'fog' )                                      => 45,
			str_starts_with( $sky, 'cloudy' )                                => 3,
			str_contains( $sky, 'partly' )                                   => 2,
			default                                                          => 0,
		};
	}
	$days = array();
	foreach ( array_slice( $found, 0, 7, true ) as $day => $sum ) {
		$days[ $day ] = array(
			'min'    => (int) round( min( $sum['temps'] ) ),
			'max'    => (int) round( max( $sum['temps'] ) ),
			'rain'   => $sum['rain'],
			'code'   => max( $sum['codes'] ),
			'mm'     => (int) round( $sum['mm'] ),
			'gust'   => (int) round( $sum['gust'] ),
			'source' => 'dwd',
		);
	}
	return $days;
}

/** Els codis de cel de l'AEMET ('11', '51n'...) en els que fem servir. */
function envelat_aemet_code( string $sky ): int {
	$n = (int) $sky;
	return match ( true ) {
		$n >= 51 && $n <= 64                              => 95,
		( $n >= 33 && $n <= 36 ) || ( $n >= 71 && $n <= 74 ) => 71,
		( $n >= 23 && $n <= 26 ) || ( $n >= 43 && $n <= 46 ) => 61,
		$n >= 81                                          => 45,
		$n >= 14 && $n <= 16                              => 3,
		13 === $n || 17 === $n                            => 2,
		12 === $n                                         => 1,
		default                                           => 0,
	};
}

/** La previsió pública per municipi, en XML, sense clau. */
function envelat_fetch_aemet( string $town ): ?array {
	if ( ! function_exists( 'simplexml_load_string' ) ) {
		return null;
	}
	$response = wp_remote_get( "https://www.aemet.es/xml/municipios/localidad_$town.xml", array( 'timeout' => 4, 'user-agent' => 'Envelat/' . ENVELAT_VERSION . ' ' . home_url() ) );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$before = libxml_use_internal_errors( true );
	$xml    = simplexml_load_string( wp_remote_retrieve_body( $response ), 'SimpleXMLElement', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $before );
	if ( ! $xml || ! isset( $xml->prediccion->dia ) ) {
		return null;
	}
	// Els primers dies venen per trams i alguns de buits: compta el valor més alt de cada cosa.
	$values = static function ( $nodes ): array {
		$out = array();
		foreach ( $nodes as $node ) {
			if ( '' !== trim( (string) $node ) ) {
				$out[] = trim( (string) $node );
			}
		}
		return $out;
	};
	$days = array();
	foreach ( $xml->prediccion->dia as $node ) {
		$date = envelat_clean_date( (string) $node['fecha'] );
		$max  = $values( $node->temperatura->maxima ?? array() );
		$min  = $values( $node->temperatura->minima ?? array() );
		if ( ! $date || ! $max || ! $min ) {
			continue;
		}
		$codes         = array_map( 'envelat_aemet_code', $values( $node->estado_cielo ) );
		$rain          = $values( $node->prob_precipitacion );
		$gust          = $values( $node->racha_max );
		$days[ $date ] = array(
			'min'  => (int) $min[0],
			'max'  => (int) $max[0],
			'rain' => $rain ? (int) max( $rain ) : 0,
			'code' => $codes ? max( $codes ) : 0,
		) + ( $gust ? array( 'gust' => (int) max( $gust ) ) : array() ) + array( 'source' => 'aemet' );
	}
	return $days;
}

function envelat_fetch_json( string $url, array $headers = array() ): ?array {
	// MET Norway exigeix saber quin web pregunta; no s'hi envia res del visitant.
	$response = wp_remote_get( $url, array( 'timeout' => 4, 'headers' => $headers, 'user-agent' => 'Envelat/' . ENVELAT_VERSION . ' ' . home_url() ) );
	$data     = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
	return is_array( $data ) ? $data : null;
}

function envelat_fetch_openmeteo( string $lat, string $lon ): ?array {
	$host = 'api.open-meteo.com';
	$key  = '';
	if ( 'openmeteo_key' === envelat_weather_source() ) {
		$key = trim( (string) envelat_setting( 'weather_key' ) );
		if ( '' === $key ) {
			return null;
		}
		$host = 'customer-api.open-meteo.com';
		$key  = '&apikey=' . rawurlencode( $key );
	}
	$data = envelat_fetch_json( "https://$host/v1/forecast?latitude=$lat&longitude=$lon&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,precipitation_sum,wind_gusts_10m_max&timezone=auto&forecast_days=7$key" );
	if ( null === $data ) {
		return null;
	}
	$days = array();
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
	return $days;
}

/** El nom del símbol de MET en els codis que ja fem servir; el més sever té el número més alt. */
function envelat_met_code( string $symbol ): int {
	return match ( true ) {
		str_contains( $symbol, 'thunder' )                                 => 95,
		str_contains( $symbol, 'snow' ) || str_contains( $symbol, 'sleet' ) => 71,
		str_contains( $symbol, 'rain' )                                    => 61,
		str_starts_with( $symbol, 'fog' )                                  => 45,
		str_starts_with( $symbol, 'cloudy' )                               => 3,
		str_starts_with( $symbol, 'partlycloudy' )                         => 2,
		str_starts_with( $symbol, 'fair' )                                 => 1,
		default                                                            => 0,
	};
}

/** MET dona hores: es resumeixen per dies del fus del web. Els primers dies cada hora, després cada sis. */
function envelat_fetch_met( string $lat, string $lon ): ?array {
	$data = envelat_fetch_json( "https://api.met.no/weatherapi/locationforecast/2.0/compact?lat=$lat&lon=$lon" );
	if ( null === $data ) {
		return null;
	}
	$found = array();
	foreach ( (array) ( $data['properties']['timeseries'] ?? array() ) as $entry ) {
		$time = strtotime( (string) ( $entry['time'] ?? '' ) );
		$now  = $entry['data']['instant']['details'] ?? array();
		if ( ! $time || ! isset( $now['air_temperature'] ) ) {
			continue;
		}
		$day  = wp_date( 'Y-m-d', $time );
		$hour = isset( $entry['data']['next_1_hours'] );
		// Cada tram es compta un sol cop: l'hora si hi és; si no, les sis hores.
		$span = $entry['data'][ $hour ? 'next_1_hours' : 'next_6_hours' ] ?? array();
		$found[ $day ]         = $found[ $day ] ?? array( 'temps' => array(), 'codes' => array( 0 ), 'mm' => 0.0, 'wind' => 0.0 );
		$found[ $day ]['temps'][] = $now['air_temperature'];
		if ( ! $hour ) {
			foreach ( array( 'air_temperature_max', 'air_temperature_min' ) as $key ) {
				if ( isset( $span['details'][ $key ] ) ) {
					$found[ $day ]['temps'][] = $span['details'][ $key ];
				}
			}
		}
		$found[ $day ]['mm']   += (float) ( $span['details']['precipitation_amount'] ?? 0 );
		$found[ $day ]['wind']  = max( $found[ $day ]['wind'], (float) ( $now['wind_speed'] ?? 0 ) );
		if ( isset( $span['summary']['symbol_code'] ) ) {
			$found[ $day ]['codes'][] = envelat_met_code( $span['summary']['symbol_code'] );
		}
	}
	$days = array();
	foreach ( array_slice( $found, 0, 7, true ) as $day => $sum ) {
		$days[ $day ] = array(
			'min'  => (int) round( min( $sum['temps'] ) ),
			'max'  => (int) round( max( $sum['temps'] ) ),
			'code' => max( $sum['codes'] ),
			'mm'   => (int) round( $sum['mm'] ),
			// De metres per segon a quilòmetres per hora.
			'wind' => (int) round( $sum['wind'] * 3.6 ),
		);
	}
	return $days;
}

/** «80 % de probabilitat de pluja» o, si la font no la dona, els mil·límetres previstos. */
function envelat_rain_text( array $day ): string {
	if ( isset( $day['rain'] ) ) {
		/* translators: %s: probabilitat de pluja, p. ex. 80%. */
		return sprintf( __( '%s chance of rain', 'envelat' ), (int) $day['rain'] . '%' );
	}
	/* translators: %d: mil·límetres de pluja. */
	return sprintf( __( '%d mm of rain', 'envelat' ), (int) ( $day['mm'] ?? 0 ) );
}
