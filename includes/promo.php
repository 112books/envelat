<?php
/**
 * Suggeriments d'altres activitats i l'avís de darrera hora.
 */

defined( 'ABSPATH' ) || exit;

/** Fins a tres activitats properes semblants: tipus, etiquetes i edat. Res si encara n'hi ha poques. */
function envelat_related( int $post_id, int $limit = 3 ): array {
	$now   = current_datetime()->format( 'Y-m-d H:i' );
	$other = array();
	foreach ( envelat_events( array( 'from' => substr( $now, 0, 10 ), 'to' => '9999-12-31', 'limit' => 200 ) ) as $event ) {
		// Una sèrie hi surt una vegada, amb la propera data.
		if ( (int) $event['id'] !== $post_id && $event['end'] >= $now && ! isset( $other[ $event['id'] ] ) ) {
			$other[ $event['id'] ] = $event;
		}
	}
	// Amb poques activitats, les suggerències serien la mateixa llista.
	if ( count( $other ) <= $limit ) {
		return array();
	}
	$terms = static fn( int $id, string $taxonomy ) => array_map( 'intval', wp_list_pluck( (array) ( get_the_terms( $id, $taxonomy ) ?: array() ), 'term_id' ) );
	$types = $terms( $post_id, 'envelat_type' );
	$tags  = $terms( $post_id, 'envelat_tag' );
	$age   = (string) get_post_meta( $post_id, 'envelat_age', true );
	$score = array();
	foreach ( $other as $id => $event ) {
		$points = 3 * count( array_intersect( $types, $terms( $id, 'envelat_type' ) ) )
			+ 2 * count( array_intersect( $tags, $terms( $id, 'envelat_tag' ) ) )
			+ ( '' !== $age && (string) get_post_meta( $id, 'envelat_age', true ) === $age ? 1 : 0 );
		if ( $points ) {
			$score[ $id ] = $points;
		}
	}
	// A igual puntuació, la més propera: l'ordre d'entrada ja és per data.
	arsort( $score );
	return array_map( static fn( $id ) => $other[ $id ], array_slice( array_keys( $score ), 0, $limit ) );
}

function envelat_related_html( int $post_id ): string {
	$events = envelat_setting( 'related_off' ) ? array() : envelat_related( $post_id );
	return $events ? '<div class="envelat-related"><h2>' . esc_html__( 'You may also like', 'envelat' ) . '</h2><ul class="envelat-list">' . envelat_items( $events ) . '</ul></div>' : '';
}

/** L'avís de darrera hora, si n'hi ha un i avui toca. No tapa la pàgina i es pot tancar. */
function envelat_promo_html(): string {
	$text  = trim( (string) envelat_setting( 'promo_text' ) );
	$from  = (string) envelat_setting( 'promo_from' );
	$until = (string) envelat_setting( 'promo_until' );
	$today = current_datetime()->format( 'Y-m-d' );
	if ( '' === $text || ( $from && $today < $from ) || ( $until && $today > $until ) ) {
		return '';
	}
	$link = (string) envelat_setting( 'promo_link' );
	// Un text nou torna a sortir a qui havia tancat l'anterior.
	return '<aside class="envelat envelat-promo" data-envelat-promo="' . esc_attr( md5( $text . $link ) ) . '" aria-label="' . esc_attr__( 'Last-minute notice', 'envelat' ) . '" hidden><p>' . esc_html( $text ) . '</p>'
		. ( $link ? '<p><a href="' . esc_url( $link, array( 'http', 'https' ) ) . '" data-envelat-track="promo" data-goatcounter-click="envelat/promo">' . esc_html__( 'See more', 'envelat' ) . '</a></p>' : '' )
		. '<button type="button" data-envelat-promo-close aria-label="' . esc_attr__( 'Close', 'envelat' ) . '">&times;</button></aside>';
}

function envelat_promo_footer(): void {
	$html = envelat_promo_html();
	if ( $html ) {
		envelat_enqueue_assets();
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
	}
}
add_action( 'wp_footer', 'envelat_promo_footer', 5 );
