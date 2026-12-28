<?php
/**
 * Estat, tot el dia, dades estructurades i duplicat.
 */

defined( 'ABSPATH' ) || exit;

function envelat_statuses(): array {
	return array(
		''          => __( 'Scheduled', 'envelat' ),
		'cancelled' => __( 'Cancelled', 'envelat' ),
		'postponed' => __( 'Postponed', 'envelat' ),
		'soldout'   => __( 'Sold out', 'envelat' ),
	);
}

function envelat_status_of( int $post_id ): string {
	$status = (string) get_post_meta( $post_id, 'envelat_status', true );
	return array_key_exists( $status, envelat_statuses() ) ? $status : '';
}

/** Etiqueta pública; '' si l'activitat se celebra com estava previst. */
function envelat_status_label( int $post_id ): string {
	$status = envelat_status_of( $post_id );
	return $status ? ' <span class="envelat-status envelat-status-' . esc_attr( $status ) . '">' . esc_html( envelat_statuses()[ $status ] ) . '</span>' : '';
}

/** L'hora d'una aparició tal com s'ensenya. */
function envelat_time_label( int $post_id, string $local ): string {
	return get_post_meta( $post_id, 'envelat_all_day', true ) ? __( 'All day', 'envelat' ) : envelat_date( get_option( 'time_format' ), $local );
}

/** Dades estructurades per als cercadors; '' si no n'hi ha o no és pública. */
function envelat_schema_script( int $post_id ): string {
	$post  = get_post( $post_id );
	$start = (string) get_post_meta( $post_id, 'envelat_start', true );
	if ( ! $post || 'publish' !== $post->post_status || $post->post_password || ! $start ) {
		return '';
	}
	$end    = (string) get_post_meta( $post_id, 'envelat_end', true ) ?: $start;
	$repeat = (array) ( get_post_meta( $post_id, 'envelat_repeat', true ) ?: array() );
	if ( ! empty( $repeat['freq'] ) ) {
		$next = envelat_occurrences( $start, $end, $repeat, current_datetime()->format( 'Y-m-d' ), '9999-12-31', 1 );
		if ( $next ) {
			$start = $next[0]['start'];
			$end   = $next[0]['end'];
		}
	}
	$format = get_post_meta( $post_id, 'envelat_all_day', true ) ? 'Y-m-d' : 'c';
	$time   = static fn( $local ) => ( new DateTimeImmutable( $local, wp_timezone() ) )->format( $format );
	$status = array(
		'cancelled' => 'EventCancelled',
		'postponed' => 'EventPostponed',
	);
	$data   = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Event',
		'name'        => envelat_plain( $post->post_title ),
		'startDate'   => $time( $start ),
		'endDate'     => $time( $end ),
		'eventStatus' => 'https://schema.org/' . ( $status[ envelat_status_of( $post_id ) ] ?? 'EventScheduled' ),
		'url'         => get_permalink( $post ),
	);
	$place  = envelat_place( $post_id );
	if ( $place ) {
		$data['location'] = array(
			'@type'   => 'Place',
			'name'    => $place,
			// Un lloc extern no és a l'adreça de l'entitat.
			'address' => get_post_meta( $post_id, 'envelat_venue_text', true ) ? $place : ( (string) envelat_setting( 'address' ) ?: $place ),
		);
	}
	$venue = $place ? envelat_event_venue( $post_id ) : 0;
	if ( $venue ) {
		$address = (string) get_post_meta( $venue, 'envelat_address', true );
		if ( $address ) {
			$data['location']['address'] = $address;
		}
		$lat = (string) get_post_meta( $venue, 'envelat_lat', true );
		$lon = (string) get_post_meta( $venue, 'envelat_lon', true );
		if ( '' !== $lat && '' !== $lon ) {
			$data['location']['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => $lat,
				'longitude' => $lon,
			);
		}
	}
	foreach ( (array) ( get_post_meta( $post_id, 'envelat_artists', true ) ?: array() ) as $artist ) {
		$data['performer'][] = array_filter(
			array(
				'@type' => 'PerformingGroup',
				'name'  => $artist['name'],
				'url'   => $artist['url'],
			)
		);
	}
	$text = envelat_summary_text( $post );
	if ( $text ) {
		$data['description'] = $text;
	}
	$image = get_the_post_thumbnail_url( $post, 'large' );
	if ( $image ) {
		$data['image'] = $image;
	}
	// El preu és text lliure: només s'anuncia si s'entén com un número.
	$price = (string) get_post_meta( $post_id, 'envelat_price', true );
	$free  = '' === $price && ! get_post_meta( $post_id, 'envelat_price_unknown', true );
	if ( $free || preg_match( '/^\s*(\d+(?:[.,]\d{1,2})?)\s*€?\s*$/u', $price, $match ) ) {
		$data['offers'] = array(
			'@type'         => 'Offer',
			'price'         => $free ? '0' : str_replace( ',', '.', $match[1] ),
			'priceCurrency' => 'EUR',
			'availability'  => 'https://schema.org/' . ( 'soldout' === envelat_status_of( $post_id ) ? 'SoldOut' : 'InStock' ),
			'validFrom'     => get_post_time( 'c', false, $post ),
			'url'           => get_permalink( $post ),
		);
	}
	return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
}

function envelat_print_schema(): void {
	if ( is_singular( 'envelat_event' ) ) {
		echo envelat_schema_script( (int) get_queried_object_id() ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON codificat.
	}
}
add_action( 'wp_head', 'envelat_print_schema' );

/** Còpia d'una activitat com a esborrany; 0 si no es pot. */
function envelat_duplicate( int $post_id ): int {
	$post = get_post( $post_id );
	if ( ! $post || 'envelat_event' !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'edit_posts' ) ) {
		return 0;
	}
	$copy = (int) wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'envelat_event',
				'post_status'  => 'draft',
				'post_title'   => $post->post_title,
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
			)
		)
	);
	if ( ! $copy ) {
		return 0;
	}
	// Les marques d'importació no es copien: la còpia és una activitat nova.
	$skip = array( 'envelat_imported_from', 'envelat_old_slug', 'envelat_people' );
	foreach ( get_post_meta( $post_id ) as $key => $values ) {
		if ( ( str_starts_with( $key, 'envelat_' ) && ! in_array( $key, $skip, true ) ) || '_thumbnail_id' === $key ) {
			update_post_meta( $copy, $key, wp_slash( maybe_unserialize( $values[0] ) ) );
		}
	}
	foreach ( array( 'envelat_type', 'envelat_space' ) as $taxonomy ) {
		$terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		wp_set_object_terms( $copy, is_array( $terms ) ? $terms : array(), $taxonomy );
	}
	return $copy;
}

function envelat_duplicate_link( array $actions, WP_Post $post ): array {
	if ( 'envelat_event' === $post->post_type && current_user_can( 'edit_post', $post->ID ) ) {
		$url                  = wp_nonce_url( admin_url( 'admin-post.php?action=envelat_duplicate&post=' . $post->ID ), "envelat_duplicate_$post->ID" );
		$actions['duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'envelat' ) . '</a>';
	}
	return $actions;
}
add_filter( 'post_row_actions', 'envelat_duplicate_link', 10, 2 );

function envelat_handle_duplicate(): void {
	$id = absint( $_GET['post'] ?? 0 );
	check_admin_referer( "envelat_duplicate_$id" );
	$copy = envelat_duplicate( $id );
	if ( ! $copy ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat' ), 403 );
	}
	wp_safe_redirect( admin_url( "post.php?action=edit&post=$copy" ) );
	exit;
}
add_action( 'admin_post_envelat_duplicate', 'envelat_handle_duplicate' );
