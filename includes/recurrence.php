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

/** Inici de la repetició número $step segons la regla, o null si aquell mes no té el dia. */
function envelat_nth_start( DateTimeImmutable $first, string $freq, int $step ): ?DateTimeImmutable {
	if ( 'weekly' === $freq ) {
		return $first->modify( '+' . $step . ' weeks' );
	}
	$months = (int) $first->format( 'n' ) - 1 + envelat_step_months( $freq ) * $step;
	$year   = (int) $first->format( 'Y' ) + intdiv( $months, 12 );
	$month  = $months % 12 + 1;
	$day    = (int) $first->format( 'j' );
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
		$date = $freq ? envelat_nth_start( $first, $freq, $i * $interval ) : $first;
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
