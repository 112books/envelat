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

wp_clear_scheduled_hook( 'envelat_daily' );

foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('envelat_event','envelat_person','envelat_record')" ) as $envelat_id ) {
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
$envelat_options = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'envelat\\_%' OR option_name LIKE '\\_transient\\_envelat\\_%' OR option_name LIKE '\\_transient\\_timeout\\_envelat\\_%'" );
foreach ( $envelat_options as $envelat_option ) {
	delete_option( $envelat_option );
}
