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

/** La propera data d'una activitat (o la seva, si ja ha passat). */
function envelat_next_dates( int $post_id ): array {
	$start  = (string) get_post_meta( $post_id, 'envelat_start', true );
	$end    = (string) get_post_meta( $post_id, 'envelat_end', true ) ?: $start;
	$repeat = (array) ( get_post_meta( $post_id, 'envelat_repeat', true ) ?: array() );
	if ( $start && ! empty( $repeat['freq'] ) ) {
		$next = envelat_occurrences( $start, $end, $repeat, current_datetime()->format( 'Y-m-d' ), '9999-12-31', 1 );
		if ( $next ) {
			return array( $next[0]['start'], $next[0]['end'] );
		}
	}
	return array( $start, $end );
}

/** @return array{google:string,outlook:string,ics:string} */
function envelat_calendar_links( int $post_id ): array {
	list( $start, $end ) = envelat_next_dates( $post_id );
	$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$place = envelat_place( $post_id );
	$url   = (string) get_permalink( $post_id );
	if ( get_post_meta( $post_id, 'envelat_all_day', true ) ) {
		$after   = ( new DateTimeImmutable( substr( $end, 0, 10 ), new DateTimeZone( 'UTC' ) ) )->modify( '+1 day' );
		$dates   = str_replace( '-', '', substr( $start, 0, 10 ) ) . '/' . $after->format( 'Ymd' );
		$outlook = array( 'allday' => 'true', 'startdt' => substr( $start, 0, 10 ), 'enddt' => $after->format( 'Y-m-d' ) );
	} else {
		$dates   = envelat_ical_time( $start ) . '/' . envelat_ical_time( $end );
		$utc     = static fn( $local ) => ( new DateTimeImmutable( $local, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
		$outlook = array( 'startdt' => $utc( $start ), 'enddt' => $utc( $end ) );
	}
	$encode = static fn( array $args ) => http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	return array(
		'google'  => 'https://calendar.google.com/calendar/render?' . $encode( array( 'action' => 'TEMPLATE', 'text' => $title, 'dates' => $dates, 'details' => $url, 'location' => $place ) ),
		'outlook' => 'https://outlook.live.com/calendar/0/deeplink/compose?' . $encode( array( 'path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $title, 'body' => $url, 'location' => $place ) + $outlook ),
		'ics'     => home_url( "/?feed=envelat-ical&event=$post_id" ),
	);
}

/** Els botons d'afegir al calendari i de compartir de la pàgina d'una activitat. */
function envelat_reach_html( int $post_id, bool $upcoming ): string {
	$url   = (string) get_permalink( $post_id );
	$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$out   = '';
	$item  = static function ( string $href, string $icon, string $text, string $action ) use ( $post_id ) {
		return '<a href="' . esc_url( $href, array( 'http', 'https', 'mailto' ) ) . '" rel="noopener"' . ( str_starts_with( $href, home_url() ) || str_starts_with( $href, 'mailto:' ) ? '' : ' target="_blank"' ) . envelat_track( $action, $post_id ) . '>' . envelat_icon( $icon ) . '<span>' . esc_html( $text ) . '</span></a>';
	};
	if ( $upcoming ) {
		$links = envelat_calendar_links( $post_id );
		$out  .= '<div class="envelat-row"><strong>' . esc_html__( 'Add to my calendar', 'envelat' ) . '</strong>'
			. $item( $links['google'], 'calendar', 'Google', 'calendar-google' )
			. $item( $links['outlook'], 'calendar', 'Outlook', 'calendar-outlook' )
			. $item( $links['ics'], 'download', __( 'Apple and others (.ics)', 'envelat' ), 'calendar-ics' )
			. '</div>';
	}
	$out .= '<div class="envelat-row"><strong>' . esc_html__( 'Share', 'envelat' ) . '</strong>'
		. $item( 'https://wa.me/?text=' . rawurlencode( "$title $url" ), 'message', 'WhatsApp', 'share-whatsapp' )
		. $item( 'https://t.me/share/url?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title ), 'send', 'Telegram', 'share-telegram' )
		. $item( 'mailto:?subject=' . rawurlencode( $title ) . '&body=' . rawurlencode( $url ), 'mail', __( 'Email', 'envelat' ), 'share-email' )
		. '<button type="button" data-envelat-copy="' . esc_url( $url ) . '" data-done="' . esc_attr__( 'Link copied', 'envelat' ) . '"' . envelat_track( 'share-copy', $post_id ) . '>' . envelat_icon( 'link' ) . '<span>' . esc_html__( 'Copy link', 'envelat' ) . '</span></button>'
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
		. $link( home_url( '/?feed=envelat-days' ), 'download', __( 'Holidays and marked days (.ics)', 'envelat' ) )
		. '</div>';
}

/** Els dies assenyalats actius d'aquest any i el vinent, com a calendari .ics. */
function envelat_days_ical(): string {
	$year = (int) current_datetime()->format( 'Y' );
	$out  = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//LinuxBCN//Envelat//CA\r\nCALSCALE:GREGORIAN\r\n";
	$out .= envelat_ical_line( 'X-WR-CALNAME', envelat_ical_text( get_bloginfo( 'name' ) . ' - ' . __( 'Marked days', 'envelat' ) ) );
	foreach ( envelat_observances( "$year-01-01", ( $year + 1 ) . '-12-31' ) as $day ) {
		$date = new DateTimeImmutable( $day['date'], new DateTimeZone( 'UTC' ) );
		$out .= "BEGIN:VEVENT\r\n";
		$out .= envelat_ical_line( 'UID', md5( $day['date'] . $day['name'] ) . '@' . wp_parse_url( home_url(), PHP_URL_HOST ) );
		$out .= envelat_ical_line( 'DTSTAMP', gmdate( 'Ymd\THis\Z' ) );
		$out .= envelat_ical_line( 'DTSTART;VALUE=DATE', $date->format( 'Ymd' ) );
		$out .= envelat_ical_line( 'DTEND;VALUE=DATE', $date->modify( '+1 day' )->format( 'Ymd' ) );
		$out .= envelat_ical_line( 'SUMMARY', envelat_ical_text( $day['name'] ) );
		$out .= "END:VEVENT\r\n";
	}
	return $out . "END:VCALENDAR\r\n";
}

function envelat_register_days_feed(): void {
	add_feed( 'envelat-days', static fn() => envelat_serve_feed( 'text/calendar', static fn() => envelat_days_ical() ) );
}
add_action( 'init', 'envelat_register_days_feed' );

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
	echo '<div class="wrap"><h1>' . esc_html__( 'Export', 'envelat' ) . '</h1><p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'All events (CSV)', 'envelat' ) . '</a> <a class="button" href="' . esc_url( home_url( '/?feed=envelat-ical' ) ) . '">' . esc_html__( 'Download events (.ics)', 'envelat' ) . '</a> <a class="button" href="' . esc_url( home_url( '/?feed=envelat-days' ) ) . '">' . esc_html__( 'Holidays and marked days (.ics)', 'envelat' ) . '</a></p></div>';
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
