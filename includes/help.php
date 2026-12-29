<?php
/**
 * Una frase a dalt de cada pantalla que diu què és i per a què serveix.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> pantalla (o pàgina) => explicació. Cada mòdul hi afegeix les seves. */
function envelat_screen_texts(): array {
	$events = __( 'Events are everything you organise: each one with its date, space, price and description. What you fill in here is what the public sees in the calendar.', 'envelat' );
	$venues = __( 'A venue is an address of your organisation: how to get there, transport, parking and accessibility. Its spaces are the rooms inside it.', 'envelat' );
	$texts  = array(
		'edit-envelat_event' => $events,
		'envelat_event'      => __( 'Fill in the event sheet and write the description below. Only the fields you fill in are shown on the website.', 'envelat' ),
		'edit-envelat_type'  => __( 'Types classify events (workshop, concert, talk). Each has a colour in the calendar and, if you like, an icon. Visitors can filter by type.', 'envelat' ),
		'edit-envelat_space' => __( 'Spaces are the rooms or places where events happen. Each can have its own public sheet (capacity, photo, sound, access) and belongs to a venue.', 'envelat' ),
		'edit-envelat_tag'   => __( 'Tags are free words to group events across types: for families, outdoors, in the neighbourhood.', 'envelat' ),
		'edit-envelat_venue' => $venues,
		'envelat_venue'      => $venues,
		'envelat-settings'   => __( 'General settings of your agenda: who you are, types, venues, holidays, look and weather. Everything can be changed later.', 'envelat' ),
		'envelat-calendars'  => __( 'Calendars add marked days (holidays, celebrations, the town calendar) to yours. They are not your events and are painted differently.', 'envelat' ),
		'envelat-export'     => __( 'Download your events to keep a copy, to open them in a spreadsheet or to load them into another calendar.', 'envelat' ),
		'envelat-import'     => __( 'Bring in the events you had in The Events Calendar. Your originals are not changed.', 'envelat' ),
	);
	return (array) apply_filters( 'envelat_screen_help', $texts );
}

function envelat_screen_help(): void {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	// Les pàgines pròpies es reconeixen per l'adreça: el nom de la pantalla canvia amb l'idioma.
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria quina explicació es mostra.
	$key  = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : $screen->id;
	$text = envelat_screen_texts()[ $key ] ?? '';
	if ( $text ) {
		echo '<div class="envelat-screen-help" style="margin:12px 20px 0 2px;padding:10px 14px;background:#fff;border-left:4px solid #2271b1;max-width:62em"><p style="margin:0">' . esc_html( $text ) . '</p></div>';
	}
}
add_action( 'all_admin_notices', 'envelat_screen_help' );
