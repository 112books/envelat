<?php
/**
 * RSS i calendari subscrivible iCal.
 */

defined( 'ABSPATH' ) || exit;

/** Aparicions dels propers 12 mesos (o de l'interval donat). */
function envelat_feed_events( array $args ): array {
	$today = current_datetime();
	return envelat_events(
		$args + array(
			'from'  => $today->format( 'Y-m-d' ),
			// Una sola activitat es baixa encara que sigui d'aquí a més d'un any.
			'to'    => $today->modify( empty( $args['event'] ) ? '+12 months' : '+10 years' )->format( 'Y-m-d' ),
			'limit' => 1000,
		)
	);
}

/** Text pla, sense etiquetes, entitats ni caràcters de control. */
function envelat_plain( string $text ): string {
	// Un '<' solt (com a "<3") no és cap etiqueta i no s'ha de menjar la resta del text.
	$text = (string) preg_replace( '/<(?![a-zA-Z\/!])/', '&lt;', strip_shortcodes( $text ) );
	$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( (string) preg_replace( '/[^\P{C}\n]/u', '', str_replace( "\r", '', $text ) ) );
}

function envelat_uid( array $event ): string {
	return sprintf( '%d-%s@%s', $event['id'], str_replace( '-', '', $event['original'] ), wp_parse_url( home_url(), PHP_URL_HOST ) );
}

function envelat_summary_text( WP_Post $post ): string {
	return envelat_plain( $post->post_excerpt ?: wp_trim_words( strip_shortcodes( $post->post_content ), 55 ) );
}

/** Data local convertida a UTC en format iCal. */
function envelat_ical_time( string $local ): string {
	return ( new DateTimeImmutable( $local, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
}

function envelat_ical_line( string $name, string $value ): string {
	$line = "$name:$value";
	$out  = '';
	$size = 75;
	// Plegat a 75 octets sense partir cap caràcter.
	while ( strlen( $line ) > $size ) {
		$cut = $size;
		while ( $cut > 1 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
			--$cut;
		}
		$out .= substr( $line, 0, $cut ) . "\r\n ";
		$line = substr( $line, $cut );
		$size = 74;
	}
	return "$out$line\r\n";
}

function envelat_ical_text( string $text ): string {
	return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), envelat_plain( $text ) );
}

function envelat_ical( array $args ): string {
	$out = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//LinuxBCN//Envelat//CA\r\nCALSCALE:GREGORIAN\r\n";
	$out .= envelat_ical_line( 'X-WR-CALNAME', envelat_ical_text( get_bloginfo( 'name' ) ) );
	foreach ( envelat_feed_events( $args ) as $event ) {
		$post = get_post( $event['id'] );
		$out .= "BEGIN:VEVENT\r\n";
		$out .= envelat_ical_line( 'UID', envelat_uid( $event ) );
		$out .= envelat_ical_line( 'DTSTAMP', gmdate( 'Ymd\THis\Z', (int) get_post_modified_time( 'U', true, $post ) ) );
		if ( get_post_meta( $post->ID, 'envelat_all_day', true ) ) {
			$out .= envelat_ical_line( 'DTSTART;VALUE=DATE', str_replace( '-', '', substr( $event['start'], 0, 10 ) ) );
			// El final d'un dia sencer és l'endemà.
			$out .= envelat_ical_line( 'DTEND;VALUE=DATE', ( new DateTimeImmutable( substr( $event['end'], 0, 10 ), new DateTimeZone( 'UTC' ) ) )->modify( '+1 day' )->format( 'Ymd' ) );
		} else {
			$out .= envelat_ical_line( 'DTSTART', envelat_ical_time( $event['start'] ) );
			$out .= envelat_ical_line( 'DTEND', envelat_ical_time( $event['end'] ) );
		}
		if ( 'cancelled' === envelat_status_of( $post->ID ) ) {
			$out .= envelat_ical_line( 'STATUS', 'CANCELLED' );
		}
		$out .= envelat_ical_line( 'SUMMARY', envelat_ical_text( $post->post_title ) );
		$place = envelat_place( $post->ID );
		if ( $place ) {
			$out .= envelat_ical_line( 'LOCATION', envelat_ical_text( $place ) );
		}
		$text = envelat_summary_text( $post );
		if ( $text ) {
			$out .= envelat_ical_line( 'DESCRIPTION', envelat_ical_text( $text ) );
		}
		$out .= envelat_ical_line( 'URL', esc_url_raw( get_permalink( $post ) ) );
		$out .= "END:VEVENT\r\n";
	}
	return $out . "END:VCALENDAR\r\n";
}

function envelat_xml( string $text ): string {
	return htmlspecialchars( envelat_plain( $text ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
}

function envelat_rss( array $args ): string {
	$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<rss version=\"2.0\"><channel>";
	$out .= '<title>' . envelat_xml( get_bloginfo( 'name' ) ) . '</title>';
	$out .= '<link>' . esc_xml( home_url( '/' ) ) . '</link>';
	$out .= '<description>' . envelat_xml( __( 'Upcoming events', 'envelat' ) ) . '</description>';
	foreach ( envelat_feed_events( $args ) as $event ) {
		$post  = get_post( $event['id'] );
		$when  = ( new DateTimeImmutable( $event['start'], wp_timezone() ) )->getTimestamp();
		$title = $post->post_title . ' – ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when );
		$out  .= '<item><title>' . envelat_xml( $title ) . '</title>';
		$out  .= '<link>' . esc_xml( get_permalink( $post ) ) . '</link>';
		$out  .= '<guid isPermaLink="false">' . esc_xml( envelat_uid( $event ) ) . '</guid>';
		$out  .= '<pubDate>' . gmdate( 'r', (int) get_post_time( 'U', true, $post ) ) . '</pubDate>';
		$types = get_the_terms( $post, 'envelat_type' );
		foreach ( is_array( $types ) ? $types : array() as $type ) {
			$out .= '<category>' . envelat_xml( $type->name ) . '</category>';
		}
		$out .= '<description>' . envelat_xml( envelat_summary_text( $post ) ) . '</description></item>';
	}
	return $out . "</channel></rss>\n";
}

function envelat_serve_feed( string $type, callable $build ): void {
	$args = array();
	foreach ( array( 'type', 'space' ) as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- lectura pública.
		if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
			$args[ $key ] = sanitize_title( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security
		}
	}
	if ( isset( $_GET['event'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- lectura pública.
		$args['event'] = absint( $_GET['event'] ); // phpcs:ignore WordPress.Security
	}
	header( "Content-Type: $type; charset=UTF-8" );
	echo $build( $args ); // phpcs:ignore WordPress.Security.EscapeOutput -- cada camp ja s'escapa.
}

function envelat_register_feeds(): void {
	add_feed( 'envelat-ical', static fn() => envelat_serve_feed( 'text/calendar', 'envelat_ical' ) );
	add_feed( 'envelat-rss', static fn() => envelat_serve_feed( 'application/rss+xml', 'envelat_rss' ) );
}
add_action( 'init', 'envelat_register_feeds' );
