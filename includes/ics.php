<?php
/**
 * Calendaris .ics afegits per l'entitat: per adreça (es tornen a llegir cada dia) o d'un fitxer pujat.
 * Són dies assenyalats, no activitats.
 */

defined( 'ABSPATH' ) || exit;

const ENVELAT_ICS_BYTES = 1048576;

/**
 * @return array<int,array{start:string,end:string,name:string,yearly:bool,until:string}> dies 'Y-m-d', final inclòs.
 */
function envelat_ics_parse( string $text ): array {
	if ( ! str_contains( $text, 'BEGIN:VCALENDAR' ) ) {
		return array();
	}
	// Una línia que comença amb espai continua l'anterior.
	$lines  = preg_split( '/\r\n|\n|\r/', (string) preg_replace( '/(\r\n|\n|\r)[ \t]/', '', $text ) );
	$events = array();
	$event  = null;
	foreach ( $lines as $line ) {
		if ( 'BEGIN:VEVENT' === $line ) {
			$event = array();
		} elseif ( 'END:VEVENT' === $line && null !== $event ) {
			$start = envelat_ics_day( $event['DTSTART'] ?? null );
			$name  = sanitize_text_field( str_replace( array( '\\,', '\\;', '\\n', '\\N', '\\\\' ), array( ',', ';', ' ', ' ', '\\' ), $event['SUMMARY'][1] ?? '' ) );
			if ( $start && '' !== $name && 'CANCELLED' !== ( $event['STATUS'][1] ?? '' ) ) {
				$end = envelat_ics_day( $event['DTEND'] ?? null );
				// Als dies sencers el final no hi compta.
				if ( $end && 8 === strlen( $event['DTEND'][1] ) && $end > $start ) {
					$end = gmdate( 'Y-m-d', strtotime( "$end UTC" ) - DAY_IN_SECONDS );
				}
				$rule     = $event['RRULE'][1] ?? '';
				$events[] = array(
					'start'  => $start,
					'end'    => $end && $end >= $start ? $end : $start,
					'name'   => $name,
					'yearly' => str_contains( $rule, 'FREQ=YEARLY' ),
					'until'  => preg_match( '/UNTIL=(\d{4})(\d\d)(\d\d)/', $rule, $m ) ? "$m[1]-$m[2]-$m[3]" : '',
				);
			}
			$event = null;
			if ( count( $events ) >= 2000 ) {
				break;
			}
		} elseif ( null !== $event && preg_match( '/^(DTSTART|DTEND|SUMMARY|STATUS|RRULE)((?:;[^:]*)?):(.*)$/', $line, $m ) ) {
			$event[ $m[1] ] = array( $m[2], $m[3] );
		}
	}
	return $events;
}

/** El dia 'Y-m-d' d'un DTSTART o DTEND; les hores en UTC es passen a l'hora del web. */
function envelat_ics_day( ?array $field ): string {
	if ( ! $field || ! preg_match( '/^(\d{4})(\d\d)(\d\d)(?:T(\d\d)(\d\d)\d\d(Z?))?$/', $field[1], $m ) ) {
		return '';
	}
	$date = envelat_clean_date( "$m[1]-$m[2]-$m[3]" );
	if ( $date && 'Z' === ( $m[6] ?? '' ) ) {
		$date = ( new DateTimeImmutable( "$date $m[4]:$m[5]", new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}
	return $date;
}

/** @return array<string,array{name:string,url:string,color:string,events:array}> */
function envelat_ics_calendars(): array {
	return (array) get_option( 'envelat_ics', array() );
}

/**
 * @param string $text contingut d'un fitxer pujat; buit si el calendari és per adreça.
 * @return string identificador; '' si no s'ha pogut afegir.
 */
function envelat_add_ics( string $name, string $url, string $color, string $text = '' ): string {
	$name = sanitize_text_field( $name );
	// webcal:// és la mateixa adreça per a subscripcions.
	$url    = esc_url_raw( (string) preg_replace( '#^webcal://#i', 'https://', trim( $url ) ), array( 'http', 'https' ) );
	$events = '' !== $text ? envelat_ics_parse( $text ) : array();
	if ( ! current_user_can( 'manage_options' ) || '' === $name || ( '' !== $text ? ! $events : '' === $url ) ) {
		return '';
	}
	$all        = envelat_ics_calendars();
	$id         = substr( md5( $name . $url . microtime() ), 0, 10 );
	$all[ $id ] = array(
		'name'   => $name,
		'url'    => '' !== $text ? '' : $url,
		'color'  => sanitize_hex_color( $color ) ?: '#7a4f9a',
		'events' => $events,
	);
	update_option( 'envelat_ics', $all, false );
	return $id;
}

function envelat_remove_ics( string $id ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$all = envelat_ics_calendars();
	unset( $all[ $id ] );
	update_option( 'envelat_ics', $all, false );
	delete_option( "envelat_ics_last_$id" );
	delete_transient( "envelat_ics_$id" );
}

/** Els dies d'un calendari: els del fitxer, o els de l'adreça amb memòria d'un dia. */
function envelat_ics_events( string $id, array $calendar ): array {
	if ( '' === $calendar['url'] ) {
		return $calendar['events'];
	}
	$events = get_transient( "envelat_ics_$id" );
	if ( is_array( $events ) ) {
		return $events;
	}
	// wp_safe_remote_get no deixa demanar adreces internes del servidor.
	$response = wp_safe_remote_get( $calendar['url'], array( 'timeout' => 5, 'limit_response_size' => ENVELAT_ICS_BYTES ) );
	$events   = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ? envelat_ics_parse( wp_remote_retrieve_body( $response ) ) : array();
	if ( $events ) {
		update_option( "envelat_ics_last_$id", $events, false );
		set_transient( "envelat_ics_$id", $events, DAY_IN_SECONDS );
		return $events;
	}
	$last = (array) get_option( "envelat_ics_last_$id", array() );
	set_transient( "envelat_ics_$id", $last, HOUR_IN_SECONDS );
	return $last;
}

/** Els dies d'un any de tots els calendaris afegits. */
function envelat_ics_days( int $year ): array {
	$days = array();
	foreach ( envelat_ics_calendars() as $id => $calendar ) {
		foreach ( envelat_ics_events( (string) $id, $calendar ) as $event ) {
			$start = $event['start'];
			$end   = $event['end'];
			if ( $event['yearly'] && $year > (int) substr( $start, 0, 4 ) ) {
				$start = $year . substr( $start, 4 );
				$end   = $year . substr( $end, 4 );
				if ( ! envelat_clean_date( $start ) || ! envelat_clean_date( $end ) || ( $event['until'] && $start > $event['until'] ) ) {
					continue;
				}
			}
			// Un període llarg no ha d'omplir tot el calendari.
			$day = new DateTimeImmutable( $start, new DateTimeZone( 'UTC' ) );
			for ( $i = 0; $i < 31 && $day->format( 'Y-m-d' ) <= $end; $i++, $day = $day->modify( '+1 day' ) ) {
				if ( (int) $day->format( 'Y' ) === $year ) {
					$days[] = array(
						'date'     => $day->format( 'Y-m-d' ),
						'name'     => $event['name'],
						'calendar' => "ics:$id",
					);
				}
			}
		}
	}
	return $days;
}

function envelat_ics_menu(): void {
	add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Calendars', 'envelat' ), __( 'Calendars', 'envelat' ), 'manage_options', 'envelat-calendars', 'envelat_ics_page' );
}
add_action( 'admin_menu', 'envelat_ics_menu' );

function envelat_ics_page(): void {
	echo '<div class="wrap"><h1>' . esc_html__( 'Calendars', 'envelat' ) . '</h1><p>' . esc_html__( 'Add the .ics calendar of your town hall or of an organisation by its address, or upload your own file. Their days are marked in the agenda, apart from the events.', 'envelat' ) . '</p>';
	// phpcs:ignore WordPress.Security.NonceVerification -- només mostra un avís.
	$state = sanitize_key( $_GET['state'] ?? '' );
	if ( $state ) {
		echo '<div class="notice notice-' . ( 'error' === $state ? 'error' : 'success' ) . '"><p>' . esc_html( 'error' === $state ? __( 'The calendar could not be added: give a name and an address or a valid .ics file.', 'envelat' ) : __( 'Saved.', 'envelat' ) ) . '</p></div>';
	}
	$form = '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="envelat_ics">';
	if ( envelat_ics_calendars() ) {
		echo $form; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
		wp_nonce_field( 'envelat_ics' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'envelat' ) . '</th><th>' . esc_html__( 'Source', 'envelat' ) . '</th><th>' . esc_html__( 'Days read', 'envelat' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( envelat_ics_calendars() as $id => $calendar ) {
			echo '<tr><td><span style="display:inline-block;width:12px;height:12px;margin-right:6px;background:' . esc_attr( $calendar['color'] ) . '"></span>' . esc_html( $calendar['name'] ) . '</td><td>' . esc_html( $calendar['url'] ?: __( 'Uploaded file', 'envelat' ) ) . '</td><td>' . count( envelat_ics_events( (string) $id, $calendar ) ) . '</td><td><button class="button-link-delete" name="remove" value="' . esc_attr( $id ) . '">' . esc_html__( 'Remove', 'envelat' ) . '</button></td></tr>';
		}
		echo '</tbody></table></form>';
	}
	echo '<h2>' . esc_html__( 'Add a calendar', 'envelat' ) . '</h2>' . $form; // phpcs:ignore WordPress.Security.EscapeOutput
	wp_nonce_field( 'envelat_ics' );
	echo '<p><label>' . esc_html__( 'Name', 'envelat' ) . '<br><input name="name" class="regular-text" required></label></p>';
	echo '<p><label>' . esc_html__( 'Address of the calendar (.ics)', 'envelat' ) . '<br><input name="url" type="text" class="large-text" placeholder="https://"></label></p>';
	echo '<p><label>' . esc_html__( 'Or upload a file', 'envelat' ) . '<br><input name="ics" type="file" accept=".ics,text/calendar"></label></p>';
	echo '<p><label>' . esc_html__( 'Colour', 'envelat' ) . '<br><input name="color" type="color" value="#7a4f9a"></label></p>';
	submit_button( __( 'Add calendar', 'envelat' ) );
	echo '</form></div>';
}

function envelat_handle_ics(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat' ), 403 );
	}
	check_admin_referer( 'envelat_ics' );
	$state = 'saved';
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja a envelat_add_ics.
	if ( ! empty( $post['remove'] ) ) {
		envelat_remove_ics( sanitize_key( $post['remove'] ) );
	} else {
		$text = '';
		$file = $_FILES['ics'] ?? array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $file['tmp_name'] ) && is_uploaded_file( $file['tmp_name'] ) && $file['size'] <= ENVELAT_ICS_BYTES ) {
			// Només es llegeix: el fitxer no es desa a la mediateca.
			$text = (string) file_get_contents( $file['tmp_name'] );
		}
		if ( ! envelat_add_ics( (string) ( $post['name'] ?? '' ), (string) ( $post['url'] ?? '' ), (string) ( $post['color'] ?? '' ), $text ) ) {
			$state = 'error';
		}
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_event&page=envelat-calendars&state=' . $state ) );
	exit;
}
add_action( 'admin_post_envelat_ics', 'envelat_handle_ics' );
