<?php
/**
 * Festius oficials descarregats, opcional i apagat per defecte.
 *
 * Catalunya: dades obertes de la Generalitat (generals i de cada municipi). Fora de Catalunya, o si l'any encara
 * no hi és: Nager.Date (país i regió, sense municipis).
 */

defined( 'ABSPATH' ) || exit;

const ENVELAT_OPEN_DATA = 'https://analisi.transparenciacatalunya.cat/resource/';

/** @return array<int,array{country:string,region:string,town:string}> llocs de les seus o, si no en diuen cap, el de l'entitat. */
function envelat_holiday_places(): array {
	$default = array(
		'country' => (string) envelat_setting( 'holiday_country' ),
		'region'  => (string) envelat_setting( 'holiday_region' ),
		'town'    => (string) envelat_setting( 'holiday_town' ),
	);
	$places  = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => 20, 'fields' => 'ids' ) ) as $venue ) {
		$own = array();
		foreach ( array_keys( $default ) as $key ) {
			$own[ $key ] = (string) get_post_meta( $venue, "envelat_$key", true );
		}
		if ( array_filter( $own ) ) {
			$own              = array_merge( $default, array_filter( $own ) );
			$own['country']   = strtoupper( $own['country'] );
			$own['region']    = strtoupper( $own['region'] );
			$places[ implode( '|', $own ) ] = $own;
		}
	}
	if ( ! $places && $default['country'] ) {
		$places[] = $default;
	}
	return array_values( $places );
}

/** Demana un JSON; null si no s'ha pogut. */
function envelat_get_json( string $url ): ?array {
	$response = wp_remote_get( $url, array( 'timeout' => 4 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	return is_array( $data ) ? $data : null;
}

/** Els dies 'Y-m-d' d'un conjunt de dades obertes, sense repetits; null si ha fallat. */
function envelat_open_data_dates( string $set, array $where ): ?array {
	$query = array();
	foreach ( $where as $column => $value ) {
		// En SoQL una cometa dins d'un text s'escriu dues vegades.
		$query[] = "$column='" . str_replace( "'", "''", $value ) . "'";
	}
	$rows = envelat_get_json( ENVELAT_OPEN_DATA . "$set.json?\$limit=200&\$where=" . rawurlencode( implode( ' AND ', $query ) ) );
	if ( null === $rows ) {
		return null;
	}
	$dates = array();
	foreach ( $rows as $row ) {
		$date = envelat_clean_date( substr( (string) ( $row['data'] ?? '' ), 0, 10 ) );
		if ( $date ) {
			$dates[ $date ] = true;
		}
	}
	return array_keys( $dates );
}

/** El nom d'un festiu per la data, segons els calendaris inclosos; '' si no hi és. */
function envelat_known_day( string $date ): string {
	foreach ( envelat_calendars()['holidays_cat']['days'] as $rule => $name ) {
		if ( envelat_day_of( (string) $rule, (int) substr( $date, 0, 4 ) ) === $date ) {
			return $name;
		}
	}
	return '';
}

/**
 * Festius d'un lloc i un any, sense memòria.
 *
 * @return array{days:array<int,array{date:string,name:string}>,sources:string[]}|null null si no s'ha pogut demanar.
 */
function envelat_fetch_holidays( array $place, int $year ): ?array {
	$days    = array();
	$sources = array();
	$catalan = 'ES-CT' === $place['region'];
	if ( $catalan ) {
		$dates = envelat_open_data_dates( 'yf2b-mjr6', array( 'any_calendari' => (string) $year ) );
		foreach ( (array) $dates as $date ) {
			$days[]                              = array( 'date' => $date, 'name' => envelat_known_day( $date ) ?: __( 'Public holiday', 'envelat' ) );
			$sources['Generalitat de Catalunya'] = true;
		}
	}
	if ( ! $days && preg_match( '/^[A-Z]{2}$/', $place['country'] ) ) {
		$rows = envelat_get_json( "https://date.nager.at/api/v3/PublicHolidays/$year/{$place['country']}" );
		if ( null === $rows ) {
			return null;
		}
		foreach ( $rows as $row ) {
			$date = envelat_clean_date( (string) ( $row['date'] ?? '' ) );
			$here = ! empty( $row['global'] ) || in_array( $place['region'], (array) ( $row['counties'] ?? array() ), true );
			if ( $date && $here && in_array( 'Public', (array) ( $row['types'] ?? array() ), true ) ) {
				$days[]                = array( 'date' => $date, 'name' => envelat_known_day( $date ) ?: sanitize_text_field( (string) ( $row['localName'] ?? '' ) ) );
				$sources['Nager.Date'] = true;
			}
		}
	}
	if ( $catalan && $place['town'] ) {
		$dates = envelat_open_data_dates( 'b4eh-r8up', array( 'any_calendari' => (string) $year, 'ajuntament_o_nucli_municipal' => $place['town'], 'pedania' => '000' ) );
		foreach ( (array) $dates as $date ) {
			/* translators: %s: nom del municipi. */
			$days[]                              = array( 'date' => $date, 'name' => sprintf( __( 'Local holiday (%s)', 'envelat' ), $place['town'] ) );
			$sources['Generalitat de Catalunya'] = true;
		}
	}
	return array( 'days' => $days, 'sources' => array_keys( $sources ) );
}

/**
 * Festius descarregats d'un any, amb memòria d'una setmana. Si el servei falla, l'última dada bona.
 *
 * @return array{days:array,sources:string[]}
 */
function envelat_holidays( int $year ): array {
	$all  = array( 'days' => array(), 'sources' => array() );
	$now  = (int) current_datetime()->format( 'Y' );
	// Només anys propers: les adreces del calendari no han de poder fer demanar qualsevol any.
	if ( ! envelat_setting( 'holidays_auto' ) || $year < $now - 1 || $year > $now + 2 ) {
		return $all;
	}
	foreach ( envelat_holiday_places() as $place ) {
		$key  = 'envelat_hol_' . md5( implode( '|', $place ) . $year . determine_locale() );
		$data = get_transient( $key );
		if ( ! is_array( $data ) ) {
			$data = envelat_fetch_holidays( $place, $year );
			if ( $data && $data['days'] ) {
				update_option( "{$key}_last", $data, false );
				set_transient( $key, $data, WEEK_IN_SECONDS );
			} else {
				$data = (array) get_option( "{$key}_last", array( 'days' => array(), 'sources' => array() ) );
				set_transient( $key, $data, HOUR_IN_SECONDS );
			}
		}
		$all['days']    = array_merge( $all['days'], $data['days'] );
		$all['sources'] = array_values( array_unique( array_merge( $all['sources'], $data['sources'] ) ) );
	}
	return $all;
}

/** Els municipis de la llista oficial, per suggerir-los en escriure'n el nom. */
function envelat_town_list(): array {
	if ( ! envelat_setting( 'holidays_auto' ) ) {
		return array();
	}
	$towns = get_transient( 'envelat_hol_towns' );
	if ( ! is_array( $towns ) ) {
		$rows  = envelat_get_json( ENVELAT_OPEN_DATA . 'b4eh-r8up.json?$select=ajuntament_o_nucli_municipal&$group=ajuntament_o_nucli_municipal&$where=' . rawurlencode( "pedania='000'" ) . '&$limit=2000' );
		$towns = array_values( array_filter( array_column( (array) $rows, 'ajuntament_o_nucli_municipal' ), 'is_string' ) );
		sort( $towns );
		set_transient( 'envelat_hol_towns', $towns, $towns ? MONTH_IN_SECONDS : HOUR_IN_SECONDS );
	}
	return $towns;
}
