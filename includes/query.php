<?php
/**
 * Consulta d'aparicions en un interval.
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param array $args from, to ('Y-m-d'), type, space (slug), order ('ASC'|'DESC'), limit (100).
 * @return array<int,array{id:int,start:string,end:string,original:string}> només activitats publicades.
 */
function envelat_events( array $args ): array {
	$from  = ! empty( $args['from'] ) ? $args['from'] : '0000-01-01';
	$to    = ! empty( $args['to'] ) ? $args['to'] : '9999-12-31';
	$desc  = 'DESC' === strtoupper( $args['order'] ?? '' );
	$limit = max( 1, (int) ( $args['limit'] ?? 100 ) );

	$query = array(
		'post_type'      => 'envelat_event',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array(
			array(
				'key'     => 'envelat_from',
				'value'   => "$to 23:59",
				'compare' => '<=',
			),
			array(
				'key'     => 'envelat_until',
				'value'   => "$from 00:00",
				'compare' => '>=',
			),
		),
	);
	foreach ( array( 'type' => 'envelat_type', 'space' => 'envelat_space' ) as $arg => $taxonomy ) {
		if ( ! empty( $args[ $arg ] ) ) {
			$query['tax_query'][] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => sanitize_title( $args[ $arg ] ),
			);
		}
	}

	// Sense res apuntat, l'activitat és pròpia.
	if ( 'community' === ( $args['origin'] ?? '' ) ) {
		$query['meta_query'][] = array( 'key' => 'envelat_origin', 'value' => 'community' );
	} elseif ( 'own' === ( $args['origin'] ?? '' ) ) {
		$query['meta_query'][] = array(
			'relation' => 'OR',
			array( 'key' => 'envelat_origin', 'compare' => 'NOT EXISTS' ),
			array( 'key' => 'envelat_origin', 'value' => 'community', 'compare' => '!=' ),
		);
	}

	if ( ! empty( $args['event'] ) ) {
		$query['post__in'] = array( (int) $args['event'] );
	}

	if ( ! empty( $args['s'] ) ) {
		$query['s'] = $args['s'];
	}

	$found = array();
	$ids   = get_posts( $query );
	// Sense això es fa una consulta per cada activitat.
	_prime_post_caches( $ids, true, true );
	foreach ( $ids as $id ) {
		$occurrences = envelat_occurrences(
			(string) get_post_meta( $id, 'envelat_start', true ),
			(string) get_post_meta( $id, 'envelat_end', true ),
			(array) ( get_post_meta( $id, 'envelat_repeat', true ) ?: array() ),
			$from,
			$to,
			// En ordre invers calen les últimes, no les primeres 500.
			$desc ? PHP_INT_MAX : 500
		);
		if ( $desc ) {
			$occurrences = array_slice( $occurrences, -$limit );
		}
		foreach ( $occurrences as $occurrence ) {
			$found[] = array( 'id' => $id ) + $occurrence;
		}
	}
	usort( $found, static fn( $a, $b ) => ( $desc ? -1 : 1 ) * ( strcmp( $a['start'], $b['start'] ) ?: $a['id'] <=> $b['id'] ) );
	return array_slice( $found, 0, $limit );
}
