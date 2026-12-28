<?php
/**
 * El giny del Tauler: les opcions de cada mòdul instal·lat, en un sol lloc.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,array{title:string,note?:string,links:array}> cada mòdul hi afegeix la seva part. */
function envelat_dashboard_sections(): array {
	$links = array();
	if ( current_user_can( 'edit_posts' ) ) {
		$links[] = array( __( 'Add an event', 'envelat' ), admin_url( 'post-new.php?post_type=envelat_event' ) );
		$links[] = array( __( 'All events', 'envelat' ), admin_url( 'edit.php?post_type=envelat_event' ) );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$links[] = array( __( 'Calendars', 'envelat' ), admin_url( 'edit.php?post_type=envelat_event&page=envelat-calendars' ) );
		$links[] = array( __( 'Settings', 'envelat' ), admin_url( 'edit.php?post_type=envelat_event&page=envelat-settings' ) );
	}
	$next = envelat_events( array( 'from' => current_datetime()->format( 'Y-m-d' ), 'limit' => 3 ) );
	$note = array();
	foreach ( $next as $item ) {
		$note[] = envelat_date( 'j/n', $item['start'] ) . ' ' . html_entity_decode( get_the_title( $item['id'] ), ENT_QUOTES, 'UTF-8' );
	}
	$sections = $links ? array(
		'agenda' => array(
			'title' => __( 'Agenda', 'envelat' ),
			'note'  => $note ? implode( ' · ', $note ) : __( 'No upcoming events.', 'envelat' ),
			'links' => $links,
		),
	) : array();
	return (array) apply_filters( 'envelat_dashboard_sections', $sections );
}

function envelat_dashboard_widget(): void {
	foreach ( envelat_dashboard_sections() as $section ) {
		echo '<h3><strong>' . esc_html( $section['title'] ) . '</strong></h3>';
		if ( ! empty( $section['note'] ) ) {
			echo '<p>' . esc_html( $section['note'] ) . '</p>';
		}
		echo '<p>';
		foreach ( $section['links'] as list( $label, $url ) ) {
			echo '<a class="button" style="margin:0 6px 6px 0" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</p>';
	}
}

function envelat_dashboard_setup(): void {
	// Sense cap opció per oferir, no cal la caixa.
	if ( envelat_dashboard_sections() ) {
		wp_add_dashboard_widget( 'envelat_dashboard', 'Envelat', 'envelat_dashboard_widget' );
	}
}
add_action( 'wp_dashboard_setup', 'envelat_dashboard_setup' );
