<?php
/**
 * En esborrar l'extensió: les dades només s'esborren si s'ha demanat als ajustos.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$envelat_settings = get_option( 'envelat_settings' );
if ( empty( $envelat_settings['delete_data'] ) ) {
	return;
}

global $wpdb;

foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('envelat_event','envelat_venue')" ) as $envelat_id ) {
	wp_delete_post( (int) $envelat_id, true );
}

foreach ( array( 'envelat_type', 'envelat_space' ) as $envelat_taxonomy ) {
	// En desinstal·lar l'extensió no està carregada.
	register_taxonomy( $envelat_taxonomy, 'envelat_event' );
	foreach ( get_terms( array( 'taxonomy' => $envelat_taxonomy, 'hide_empty' => false, 'fields' => 'ids' ) ) as $envelat_term ) {
		wp_delete_term( $envelat_term, $envelat_taxonomy );
	}
}

// Opcions i memòries temporals pròpies.
// Els calendaris afegits són l'opció envelat_ics: la neteja de sota ja la inclou.
$envelat_options = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'envelat\\_%' OR option_name LIKE '\\_transient\\_envelat\\_%' OR option_name LIKE '\\_transient\\_timeout\\_envelat\\_%'" );
foreach ( $envelat_options as $envelat_option ) {
	delete_option( $envelat_option );
}
