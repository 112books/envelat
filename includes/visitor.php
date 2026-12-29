<?php
/**
 * Cercador per al visitant i dades als arxius.
 */

defined( 'ABSPATH' ) || exit;

/** El que demana el visitant a l'adreça, ja net. */
function envelat_visitor_query(): array {
	$out = array();
	foreach ( array( 's', 'type', 'space' ) as $key ) {
		// phpcs:ignore WordPress.Security -- lectura pública, netejada a la línia següent.
		$value = isset( $_GET[ "envelat_$key" ] ) && is_string( $_GET[ "envelat_$key" ] ) ? wp_unslash( $_GET[ "envelat_$key" ] ) : '';
		$value = 's' === $key ? mb_substr( sanitize_text_field( $value ), 0, 80 ) : sanitize_title( $value );
		if ( '' !== $value ) {
			$out[ $key ] = $value;
		}
	}
	// phpcs:ignore WordPress.Security -- lectura pública, només s'admeten dos valors.
	$origin = $_GET['envelat_origin'] ?? '';
	if ( in_array( $origin, array( 'own', 'community' ), true ) ) {
		$out['origin'] = $origin;
	}
	return $out;
}

function envelat_filters_form(): string {
	$asked = envelat_visitor_query();
	$out   = '<form class="envelat-filters" role="search" method="get">';
	// Els altres paràmetres de la pàgina (mes, enllaços sense adreces netes) es mantenen.
	foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security
		if ( is_string( $value ) && ! str_starts_with( (string) $key, 'envelat_s' ) && ! in_array( $key, array( 'envelat_type', 'envelat_space', 'envelat_origin' ), true ) ) {
			$out .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( wp_unslash( $value ) ) . '">';
		}
	}
	$out .= '<label class="envelat-search">' . envelat_icon( 'search' ) . '<span class="envelat-sr">' . esc_html__( 'Search', 'envelat' ) . '</span><input type="search" name="envelat_s" placeholder="' . esc_attr__( 'Search', 'envelat' ) . '" value="' . esc_attr( $asked['s'] ?? '' ) . '"></label>';
	$lists = array(
		'type'  => array( 'envelat_type', __( 'Event type', 'envelat' ), __( 'All types', 'envelat' ) ),
		'space' => array( 'envelat_space', __( 'Space', 'envelat' ), __( 'All spaces', 'envelat' ) ),
	);
	foreach ( $lists as $key => list( $taxonomy, $label, $all ) ) {
		$terms = get_terms( array( 'taxonomy' => $taxonomy ) );
		if ( ! is_array( $terms ) || ! $terms ) {
			continue;
		}
		$out .= '<label><span class="envelat-sr">' . esc_html( $label ) . '</span><select name="envelat_' . $key . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( $terms as $term ) {
			$out .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $asked[ $key ] ?? '', $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		$out .= '</select></label>';
	}
	// Qui organitza: només si hi ha alguna activitat d'entitats o col·lectius que distingir.
	if ( get_posts( array( 'post_type' => 'envelat_event', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => 'envelat_origin', 'meta_value' => 'community' ) ) ) {
		$out .= '<label><span class="envelat-sr">' . esc_html__( 'Organised by', 'envelat' ) . '</span><select name="envelat_origin"><option value="">' . esc_html__( 'All organisers', 'envelat' ) . '</option>';
		foreach ( array( 'own' => __( 'Our own programme', 'envelat' ), 'community' => __( 'Organisations and groups', 'envelat' ) ) as $value => $label ) {
			$out .= '<option value="' . $value . '"' . selected( $asked['origin'] ?? '', $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$out .= '</select></label>';
	}
	return $out . '<button type="submit" class="wp-element-button">' . esc_html__( 'Filter', 'envelat' ) . '</button></form>';
}

/** Quan, on i quant, per als llistats del tema. '' si no hi ha data. */
function envelat_archive_line( int $post_id ): string {
	$start = (string) get_post_meta( $post_id, 'envelat_start', true );
	if ( ! $start ) {
		return '';
	}
	$end  = (string) get_post_meta( $post_id, 'envelat_end', true ) ?: $start;
	$when = envelat_date( get_option( 'date_format' ), $start ) . ', ' . envelat_time_label( $post_id, $start );
	if ( substr( $start, 0, 10 ) !== substr( $end, 0, 10 ) ) {
		$when = envelat_date( get_option( 'date_format' ), $start ) . ' – ' . envelat_date( get_option( 'date_format' ), $end );
	}
	$parts = array_filter( array( $when, envelat_place( $post_id ), envelat_price_label( $post_id ) ) );
	return '<p class="envelat envelat-archive-line">' . esc_html( implode( ' · ', $parts ) ) . envelat_status_label( $post_id ) . '</p>';
}

function envelat_archive_text( string $text ): string {
	// El resum automàtic es fa a partir del contingut: la línia no hi ha d'entrar.
	if ( doing_filter( 'get_the_excerpt' ) || is_admin() || 'envelat_event' !== get_post_type() || ! ( is_post_type_archive( 'envelat_event' ) || is_tax( array( 'envelat_type', 'envelat_space', 'envelat_tag' ) ) ) || str_contains( $text, 'envelat-archive-line' ) ) {
		return $text;
	}
	envelat_enqueue_assets();
	return envelat_archive_line( (int) get_the_ID() ) . $text;
}
add_filter( 'the_excerpt', 'envelat_archive_text', 20 );
add_filter( 'the_content', 'envelat_archive_text', 21 );
// Els temes de blocs pinten el resum sense passar pel filtre the_excerpt.
add_filter( 'render_block_core/post-excerpt', 'envelat_archive_text', 20 );

/**
 * El formulari de filtres envia camps que es diuen com les taxonomies: sense això, el WordPress els
 * pren per un arxiu i, a la portada, el calendari desapareix. «envelat_s» només l'envia el formulari.
 */
function envelat_filter_request( array $vars ): array {
	if ( isset( $_GET['envelat_s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- lectura pública.
		unset( $vars['envelat_type'], $vars['envelat_space'] );
	}
	return $vars;
}
add_filter( 'request', 'envelat_filter_request' );

