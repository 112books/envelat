<?php
/**
 * Càlcul de repeticions. Sense WordPress: tot són hores locals 'Y-m-d H:i'.
 */

defined( 'ABSPATH' ) || exit;

/** Interpreta una hora local en UTC, perquè el canvi d'hora no mogui res. */
function envelat_local_time( string $value ): ?DateTimeImmutable {
	$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, new DateTimeZone( 'UTC' ) );
	return $date && $date->format( 'Y-m-d H:i' ) === $value ? $date : null;
}

function envelat_step_months( string $freq ): int {
	return array(
		'quarterly' => 3,
		'yearly'    => 12,
	)[ $freq ] ?? 1;
}

/** Diumenge de Pasqua (calendari gregorià), sense dependre de l'extensió calendar de PHP. */
function envelat_easter( int $year ): DateTimeImmutable {
	$a = $year % 19;
	$b = intdiv( $year, 100 );
	$c = $year % 100;
	$h = ( 19 * $a + $b - intdiv( $b, 4 ) - intdiv( $b - intdiv( $b + 8, 25 ) + 1, 3 ) + 15 ) % 30;
	$l = ( 32 + 2 * ( $b % 4 ) + 2 * intdiv( $c, 4 ) - $h - $c % 4 ) % 7;
	$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
	$n = $h + $l - 7 * $m + 114;
	return new DateTimeImmutable( sprintf( '%04d-%02d-%02d', $year, intdiv( $n, 31 ), $n % 31 + 1 ), new DateTimeZone( 'UTC' ) );
}

/** Inici de la repetició número $step segons la regla, o null si aquell mes no té el dia. */
function envelat_nth_start( DateTimeImmutable $first, string $freq, int $step, string $by = '' ): ?DateTimeImmutable {
	if ( 'weekly' === $freq ) {
		return $first->modify( '+' . $step . ' weeks' );
	}
	$months = (int) $first->format( 'n' ) - 1 + envelat_step_months( $freq ) * $step;
	$year   = (int) $first->format( 'Y' ) + intdiv( $months, 12 );
	$month  = $months % 12 + 1;
	$day    = (int) $first->format( 'j' );
	$wday   = (int) $first->format( 'N' );
	if ( 'yearly' === $freq && 'easter' === $by ) {
		$offset = (int) envelat_easter( (int) $first->format( 'Y' ) )->diff( $first->setTime( 0, 0 ) )->format( '%r%a' );
		$date   = envelat_easter( $year )->modify( "$offset days" );
		return $first->setDate( (int) $date->format( 'Y' ), (int) $date->format( 'n' ), (int) $date->format( 'j' ) );
	}
	if ( 'yearly' === $freq && 'near' === $by ) {
		// El mateix dia de la setmana, el més proper a la data (29 de febrer: el 28).
		$date  = $first->setDate( $year, $month, checkdate( $month, $day, $year ) ? $day : 28 );
		$delta = ( $wday - (int) $date->format( 'N' ) + 7 ) % 7;
		return $date->modify( ( $delta > 3 ? $delta - 7 : $delta ) . ' days' );
	}
	if ( 'weekly' !== $freq && 'last' === $by ) {
		$date = $first->setDate( $year, $month + 1, 0 );
		return $date->modify( '-' . ( ( (int) $date->format( 'N' ) - $wday + 7 ) % 7 ) . ' days' );
	}
	if ( 'weekly' !== $freq && 'nth' === $by ) {
		$date = $first->setDate( $year, $month, 1 );
		$date = $date->modify( '+' . ( ( $wday - (int) $date->format( 'N' ) + 7 ) % 7 + 7 * intdiv( $day - 1, 7 ) ) . ' days' );
		return (int) $date->format( 'n' ) === $month ? $date : null;
	}
	return checkdate( $month, $day, $year ) ? $first->setDate( $year, $month, $day ) : null;
}

/**
 * Aparicions que toquen l'interval [$from, $to] (dies 'Y-m-d', inclosos).
 *
 * @return array<int,array{start:string,end:string,original:string}> ordenades per inici.
 */
function envelat_occurrences( string $start, string $end, array $rule, string $from, string $to, int $max = 500 ): array {
	$first = envelat_local_time( $start );
	if ( ! $first ) {
		return array();
	}
	$duration = ( envelat_local_time( $end ) ?? $first )->getTimestamp() - $first->getTimestamp();
	$freq     = $rule['freq'] ?? '';
	$freq     = in_array( $freq, array( 'weekly', 'monthly', 'quarterly', 'yearly' ), true ) ? $freq : '';
	$interval = max( 1, (int) ( $rule['interval'] ?? 1 ) );
	$until    = $rule['until'] ?? '';
	$except   = $freq ? (array) ( $rule['except'] ?? array() ) : array();

	// Les excepcions poden moure una data fora o dins de l'interval: cal arribar-hi igualment.
	$last_needed = $except ? max( $to, max( array_keys( $except ) ) ) : $to;
	$found       = array();
	$moved       = array();

	// El límit de voltes només protegeix d'intervals desorbitats.
	for ( $i = 0; $i < 60000 && count( $found ) < $max; $i++ ) {
		$date = $freq ? envelat_nth_start( $first, $freq, $i * $interval, (string) ( $rule['by'] ?? '' ) ) : $first;
		if ( $date ) {
			$original = $date->format( 'Y-m-d' );
			if ( $original > $last_needed || ( $until && $freq && $original > $until ) ) {
				break;
			}
			if ( array_key_exists( $original, $except ) ) {
				if ( isset( $except[ $original ]['start'], $except[ $original ]['end'] ) ) {
					$moved[] = $except[ $original ] + array( 'original' => $original );
				}
			} else {
				$occurrence = array(
					'start'    => $date->format( 'Y-m-d H:i' ),
					'end'      => $date->modify( "+$duration seconds" )->format( 'Y-m-d H:i' ),
					'original' => $original,
				);
				if ( envelat_overlaps( $occurrence, $from, $to ) ) {
					$found[] = $occurrence;
				}
			}
		} elseif ( $first->format( 'Y' ) + intdiv( envelat_step_months( $freq ) * $i * $interval, 12 ) > (int) substr( $last_needed, 0, 4 ) ) {
			break;
		}
		if ( ! $freq ) {
			break;
		}
	}

	foreach ( $moved as $occurrence ) {
		if ( envelat_overlaps( $occurrence, $from, $to ) ) {
			$found[] = array(
				'start'    => $occurrence['start'],
				'end'      => $occurrence['end'],
				'original' => $occurrence['original'],
			);
		}
	}
	usort( $found, static fn( $a, $b ) => strcmp( $a['start'], $b['start'] ) );
	return array_slice( $found, 0, $max );
}

function envelat_overlaps( array $occurrence, string $from, string $to ): bool {
	return substr( $occurrence['start'], 0, 10 ) <= $to && substr( $occurrence['end'], 0, 10 ) >= $from;
}

/** Final de l'última aparició; '9999-12-31 23:59' si la repetició no s'acaba. */
function envelat_last_end( string $start, string $end, array $rule ): string {
	if ( ! in_array( $rule['freq'] ?? '', array( 'weekly', 'monthly', 'quarterly', 'yearly' ), true ) ) {
		return $end;
	}
	if ( empty( $rule['until'] ) ) {
		return '9999-12-31 23:59';
	}
	$all = envelat_occurrences( $start, $end, $rule, '0000-01-01', '9999-12-31', PHP_INT_MAX );
	return $all ? max( array_column( $all, 'end' ) ) : $end;
}
