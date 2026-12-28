<?php
/**
 * Calendaris de festius i celebracions que l'entitat activa.
 *
 * Regles: 'MM-DD' (cada any), 'easter±N' (dies respecte de Pasqua) o 'last:MM:N' (darrer dia N de la setmana del mes).
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,array{label:string,days:array<string,string>}> */
function envelat_calendars(): array {
	return apply_filters(
		'envelat_calendars',
		array(
			'holidays_cat' => array(
				'label' => __( 'Public holidays in Catalonia (check the official calendar every year)', 'envelat' ),
				'days'  => array(
					'01-01'    => __( "New Year's Day", 'envelat' ),
					'01-06'    => __( 'Epiphany', 'envelat' ),
					'easter-2' => __( 'Good Friday', 'envelat' ),
					'easter+1' => __( 'Easter Monday', 'envelat' ),
					'05-01'    => __( "International Workers' Day", 'envelat' ),
					'06-24'    => __( "Saint John's Day", 'envelat' ),
					'08-15'    => __( 'Assumption Day', 'envelat' ),
					'09-11'    => __( 'National Day of Catalonia', 'envelat' ),
					'10-12'    => __( '12 October holiday', 'envelat' ),
					'11-01'    => __( "All Saints' Day", 'envelat' ),
					'12-06'    => __( 'Constitution Day', 'envelat' ),
					'12-08'    => __( 'Immaculate Conception', 'envelat' ),
					'12-25'    => __( 'Christmas Day', 'envelat' ),
					'12-26'    => __( "Saint Stephen's Day", 'envelat' ),
				),
			),
			'social'       => array(
				'label' => __( 'Social and civic days', 'envelat' ),
				'days'  => array(
					'01-30' => __( 'School Day of Non-violence and Peace', 'envelat' ),
					'02-11' => __( 'Women and Girls in Science Day', 'envelat' ),
					'03-08' => __( "International Women's Day", 'envelat' ),
					'03-21' => __( 'Day against Racial Discrimination', 'envelat' ),
					'04-07' => __( 'World Health Day', 'envelat' ),
					'05-01' => __( "International Workers' Day", 'envelat' ),
					'05-17' => __( 'Day against LGBTI-phobia', 'envelat' ),
					'06-05' => __( 'World Environment Day', 'envelat' ),
					'06-28' => __( 'LGBTI Pride Day', 'envelat' ),
					'10-01' => __( 'International Day of Older Persons', 'envelat' ),
					'11-20' => __( "Universal Children's Day", 'envelat' ),
					'11-25' => __( 'Day for the Elimination of Violence against Women', 'envelat' ),
					'12-03' => __( 'Day of Persons with Disabilities', 'envelat' ),
					'12-10' => __( 'Human Rights Day', 'envelat' ),
				),
			),
			'culture'      => array(
				'label' => __( 'Cultural and artistic celebrations', 'envelat' ),
				'days'  => array(
					'03-21'     => __( 'World Poetry Day', 'envelat' ),
					'03-27'     => __( 'World Theatre Day', 'envelat' ),
					'04-23'     => __( "Saint George's Day (books and roses)", 'envelat' ),
					'last:04:7' => __( 'Worldwide Pinhole Photography Day', 'envelat' ),
					'04-29'     => __( 'International Dance Day', 'envelat' ),
					'04-30'     => __( 'International Jazz Day', 'envelat' ),
					'05-18'     => __( 'International Museum Day', 'envelat' ),
					'06-21'     => __( 'World Music Day', 'envelat' ),
					'08-19'     => __( 'World Photography Day', 'envelat' ),
					'10-24'     => __( 'Library Day', 'envelat' ),
					'10-27'     => __( 'Day for Audiovisual Heritage', 'envelat' ),
				),
			),
			'popular'      => array(
				'label' => __( 'Popular festivities', 'envelat' ),
				'days'  => array(
					'01-05'     => __( "Three Kings' parade", 'envelat' ),
					'01-17'     => __( "Saint Anthony's Day", 'envelat' ),
					'easter-52' => __( 'Fat Thursday', 'envelat' ),
					'easter-47' => __( 'Carnival', 'envelat' ),
					'easter+60' => __( 'Corpus Christi', 'envelat' ),
					'06-23'     => __( "Saint John's Eve", 'envelat' ),
					'10-31'     => __( 'Castanyada', 'envelat' ),
					'12-13'     => __( "Saint Lucy's Day", 'envelat' ),
				),
			),
		)
	);
}

/** La data d'una regla en un any; '' si la regla no s'entén. */
function envelat_day_of( string $rule, int $year ): string {
	if ( preg_match( '/^easter([+-]\d+)$/', $rule, $m ) ) {
		return envelat_easter( $year )->modify( "{$m[1]} days" )->format( 'Y-m-d' );
	}
	if ( preg_match( '/^last:(\d\d):([1-7])$/', $rule, $m ) ) {
		$date = ( new DateTimeImmutable( "$year-{$m[1]}-01", new DateTimeZone( 'UTC' ) ) )->modify( 'last day of this month' );
		return $date->modify( '-' . ( ( (int) $date->format( 'N' ) - (int) $m[2] + 7 ) % 7 ) . ' days' )->format( 'Y-m-d' );
	}
	return preg_match( '/^(\d\d)-(\d\d)$/', $rule, $m ) && checkdate( (int) $m[1], (int) $m[2], $year ) ? "$year-$rule" : '';
}

/** Dies propis, un per línia: "MM-DD | nom" (cada any) o "AAAA-MM-DD | nom" (festes locals). */
function envelat_custom_days( int $year ): array {
	$days = array();
	foreach ( preg_split( '/\R/', (string) envelat_setting( 'custom_days' ) ) as $line ) {
		if ( ! preg_match( '/^\s*(?:(\d{4})-)?(\d\d-\d\d)\s*\|\s*(\S.*?)\s*$/', $line, $m ) || ( $m[1] && (int) $m[1] !== $year ) ) {
			continue;
		}
		$date = envelat_day_of( $m[2], $year );
		if ( $date ) {
			$days[] = array( 'date' => $date, 'name' => $m[3], 'calendar' => 'custom' );
		}
	}
	return $days;
}

/** @return array<int,array{date:string,name:string,calendar:string}> dies dels calendaris actius, per data. */
function envelat_observances( string $from, string $to ): array {
	$calendars = array_intersect_key( envelat_calendars(), array_flip( (array) envelat_setting( 'calendars' ) ) );
	$found     = array();
	for ( $year = (int) substr( $from, 0, 4 ); $year <= (int) substr( $to, 0, 4 ); $year++ ) {
		$days       = envelat_custom_days( $year );
		$days       = array_merge( $days, envelat_ics_days( $year ) );
		$downloaded = envelat_holidays( $year )['days'];
		foreach ( $downloaded as $day ) {
			$days[] = $day + array( 'calendar' => 'official' );
		}
		foreach ( $calendars as $id => $calendar ) {
			// Amb els festius oficials de l'any, la llista fixa sobra i podria contradir-los.
			if ( 'holidays_cat' === $id && $downloaded ) {
				continue;
			}
			foreach ( $calendar['days'] as $rule => $name ) {
				$days[] = array( 'date' => envelat_day_of( (string) $rule, $year ), 'name' => $name, 'calendar' => $id );
			}
		}
		foreach ( $days as $day ) {
			if ( $day['date'] >= $from && $day['date'] <= $to ) {
				// El mateix dia i nom en dos calendaris només surt una vegada.
				$found[ $day['date'] . '|' . $day['name'] ] ??= $day;
			}
		}
	}
	ksort( $found );
	return array_values( $found );
}
