<?php
/**
 * Que les activitats surtin del web: calendaris de tothom, compartir, subscripcions, exportació i estadístiques.
 * Només enllaços: cap guió de tercers i cap petició fins que el visitant clica.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Atributs per mesurar un clic. GoatCounter els llegeix sol; qualsevol altre programa pot escoltar
 * l'esdeveniment JavaScript "envelat:track" (detail: action, id, name).
 */
function envelat_track( string $action, int $post_id ): string {
	$slug = (string) get_post_field( 'post_name', $post_id );
	return ' data-envelat-track="' . esc_attr( $action ) . '" data-envelat-id="' . (int) $post_id . '" data-goatcounter-click="' . esc_attr( "envelat/$slug/$action" ) . '" data-goatcounter-title="' . esc_attr( get_post_field( 'post_title', $post_id ) ) . '"';
}

/** Icones pròpies, dibuixades aquí: cap logotip de tercers. */
function envelat_icon( string $name ): string {
	$paths = array(
		'print'    => '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/>',
		'info'     => '<path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v6M12 7.5h.01"/>',
		'metro'    => '<path d="M6 3h12v14H6zM6 11h12M9 14h.01M15 14h.01M9 17l-3 4M15 17l3 4"/>',
		'bus'      => '<path d="M4 5h16v12H4zM4 11h16M7 17v3M17 17v3M8 14h.01M16 14h.01"/>',
		'train'    => '<path d="M7 3h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM5 10h14M12 3v7M8 17l-2 4M16 17l2 4M8 19h8"/>',
		'bike'     => '<path d="M5.5 20a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM18.5 20a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM5.5 16.500L9 9h7l2.5 7.5M9 9l4 7.500L16 9M8 6h3M15 6h2"/>',
		'car'      => '<path d="M3 16v-4l2-5h14l2 5v4zM3 12h18M7 16v3M17 16v3"/>',
		'access'   => '<path d="M11 4.5h.01M10 8v7h6l3 5M10 11h5M8 12.5a5 5 0 1 0 6.5 6.5"/>',
		'search'   => '<path d="M10.5 4a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13zM15.5 15.5L21 21"/>',
		'calendar' => '<path d="M4 6h16v15H4zM4 10h16M8 3v5M16 3v5"/>',
		'share'    => '<path d="M12 4v11M8 8l4-4 4 4M5 13v7h14v-7"/>',
		'message'  => '<path d="M4 5h16v12H9l-5 4z"/>',
		'send'     => '<path d="M3 11l18-8-7 18-3-8z"/>',
		'mail'     => '<path d="M3 6h18v12H3zM3 7l9 7 9-7"/>',
		'link'     => '<path d="M10 14l4-4M8 13l-2 2a3.5 3.5 0 0 0 5 5l2-2M16 11l2-2a3.5 3.5 0 0 0-5-5l-2 2"/>',
		'rss'      => '<path d="M5 19h.01M5 12a7 7 0 0 1 7 7M5 5a14 14 0 0 1 14 14"/>',
		'download' => '<path d="M12 4v11M8 11l4 4 4-4M5 20h14"/>',
	);
	return '<svg class="envelat-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/** Els botons d'afegir al calendari i de compartir de la pàgina d'una activitat. */
function envelat_reach_html( int $post_id, bool $upcoming ): string {
	$url   = (string) get_permalink( $post_id );
	$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$out   = '';
	$item  = static function ( string $href, string $icon, string $text, string $action ) use ( $post_id ) {
		return '<a href="' . esc_url( $href, array( 'http', 'https', 'mailto' ) ) . '" rel="noopener"' . ( str_starts_with( $href, home_url() ) || str_starts_with( $href, 'mailto:' ) ? '' : ' target="_blank"' ) . envelat_track( $action, $post_id ) . ' class="envelat-ico" title="' . esc_attr( $text ) . '">' . envelat_icon( $icon ) . '<span class="envelat-sr">' . esc_html( $text ) . '</span></a>';
	};
	if ( $upcoming ) {
		// Un sol fitxer .ics que entenen tots els calendaris: sense noms ni enllaços d'empreses.
		$out .= '<div class="envelat-row"><strong>' . esc_html__( 'Add to my calendar', 'envelat' ) . '</strong>'
			. $item( home_url( "/?feed=envelat-ical&event=$post_id" ), 'calendar', __( 'Add to my calendar', 'envelat' ) . ' (.ics)', 'calendar-ics' )
			. '</div>';
	}
	$out .= '<div class="envelat-row"><strong>' . esc_html__( 'Share', 'envelat' ) . '</strong>'
		. $item( 'https://wa.me/?text=' . rawurlencode( "$title $url" ), 'message', 'WhatsApp', 'share-whatsapp' )
		. $item( 'https://t.me/share/url?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title ), 'send', 'Telegram', 'share-telegram' )
		. $item( 'mailto:?subject=' . rawurlencode( $title ) . '&body=' . rawurlencode( $url ), 'mail', __( 'Email', 'envelat' ), 'share-email' )
		. '<button type="button" class="envelat-ico" title="' . esc_attr__( 'Copy link', 'envelat' ) . '" data-envelat-copy="' . esc_url( $url ) . '" data-done="' . esc_attr__( 'Link copied', 'envelat' ) . '"' . envelat_track( 'share-copy', $post_id ) . '>' . envelat_icon( 'link' ) . '<span class="envelat-sr">' . esc_html__( 'Copy link', 'envelat' ) . '</span></button>'
		. '<button type="button" class="envelat-ico" title="' . esc_attr__( 'Print', 'envelat' ) . '" data-envelat-print' . envelat_track( 'print', $post_id ) . '>' . envelat_icon( 'print' ) . '<span class="envelat-sr">' . esc_html__( 'Print', 'envelat' ) . '</span></button>'
		. '</div>';
	return $out;
}

/** Subscripcions i descàrregues, sota les llistes. */
function envelat_subscribe_html(): string {
	// Amb calendari i llista a la mateixa pàgina, la barra només surt una vegada.
	static $shown = false;
	if ( in_the_loop() && ! doing_filter( 'get_the_excerpt' ) ) {
		if ( $shown ) {
			return '';
		}
		$shown = true;
	}
	$ical = home_url( '/?feed=envelat-ical' );
	$link = static fn( string $href, string $icon, string $text ) => '<a href="' . esc_url( $href, array( 'http', 'https', 'webcal' ) ) . '" data-envelat-track="subscribe" data-goatcounter-click="envelat/subscribe">' . envelat_icon( $icon ) . '<span>' . esc_html( $text ) . '</span></a>';
	return '<div class="envelat-row envelat-subscribe"><strong>' . esc_html__( 'Follow the agenda', 'envelat' ) . '</strong>'
		. $link( (string) preg_replace( '#^https?://#', 'webcal://', $ical ), 'calendar', __( 'Subscribe in your calendar', 'envelat' ) )
		. $link( home_url( '/?feed=envelat-rss' ), 'rss', 'RSS' )
		. $link( $ical, 'download', __( 'Download events (.ics)', 'envelat' ) )
		. '</div>';
}

/** Totes les activitats publicades, per a un full de càlcul. */
function envelat_events_csv(): string {
	$cell = static fn( $value ) => preg_match( '/^[=+\-@\t\r]/', (string) $value ) ? "'$value" : (string) $value;
	$file = fopen( 'php://temp', 'w+' );
	fputcsv( $file, array( __( 'Title', 'envelat' ), __( 'Starts', 'envelat' ), __( 'Ends', 'envelat' ), __( 'Repeats', 'envelat' ), __( 'Event type', 'envelat' ), __( 'Where', 'envelat' ), __( 'Price', 'envelat' ), __( 'Address', 'envelat' ) ), ';', '"', '' );
	foreach ( get_posts( array( 'post_type' => 'envelat_event', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'meta_key' => 'envelat_start', 'orderby' => 'meta_value', 'order' => 'ASC' ) ) as $post ) {
		$repeat = (array) ( get_post_meta( $post->ID, 'envelat_repeat', true ) ?: array() );
		$types  = get_the_terms( $post, 'envelat_type' );
		fputcsv(
			$file,
			array_map(
				$cell,
				array(
					html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
					get_post_meta( $post->ID, 'envelat_start', true ),
					get_post_meta( $post->ID, 'envelat_end', true ),
					$repeat['freq'] ?? '',
					is_array( $types ) ? implode( ', ', wp_list_pluck( $types, 'name' ) ) : '',
					envelat_place( $post->ID ),
					get_post_meta( $post->ID, 'envelat_price', true ),
					get_permalink( $post ),
				)
			),
			';',
			'"',
			''
		);
	}
	rewind( $file );
	// Marca UTF-8 perquè el full de càlcul llegeixi bé els accents.
	return "\xEF\xBB\xBF" . stream_get_contents( $file );
}

function envelat_export_menu(): void {
	add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Export', 'envelat' ), __( 'Export', 'envelat' ), 'edit_others_posts', 'envelat-export', 'envelat_export_page' );
}
add_action( 'admin_menu', 'envelat_export_menu' );

function envelat_export_page(): void {
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=envelat_csv' ), 'envelat_csv' );
	echo '<div class="wrap"><h1>' . esc_html__( 'Export', 'envelat' ) . '</h1><p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'All events (CSV)', 'envelat' ) . '</a> <a class="button" href="' . esc_url( home_url( '/?feed=envelat-ical' ) ) . '">' . esc_html__( 'Download events (.ics)', 'envelat' ) . '</a></p></div>';
}

function envelat_handle_csv(): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat' ), 403 );
	}
	check_admin_referer( 'envelat_csv' );
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="events.csv"' );
	echo envelat_events_csv(); // phpcs:ignore WordPress.Security.EscapeOutput -- full de càlcul, cel·les neutralitzades.
	exit;
}
add_action( 'admin_post_envelat_csv', 'envelat_handle_csv' );
