<?php
/**
 * Arrenca WordPress i l'extensió per a les proves.
 */
require '/wordpress/wp-load.php';
require_once dirname( __DIR__ ) . '/envelat.php';

if ( ! did_action( 'envelat_loaded' ) ) {
	exit( 'Envelat no s\'ha carregat.' );
}
// WordPress ja ha passat per init: cal registrar-ho a mà.
envelat_register_data();
envelat_register_venues();
envelat_register_feeds();
envelat_register_days_feed();
envelat_register_views();
envelat_register_weather();

abstract class Envelat_TestCase extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		global $wpdb;
		foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts}" ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( get_terms( array( 'taxonomy' => array( 'envelat_type', 'envelat_space' ), 'hide_empty' => false ) ) as $term ) {
			wp_delete_term( $term->term_id, $term->taxonomy );
		}
		delete_option( 'envelat_settings' );
		delete_option( 'envelat_test_no_contact' );
		wp_set_current_user( 1 );
	}

	/** Crea una activitat amb els camps donats. */
	protected function event( array $meta = array(), array $post = array() ): int {
		$id = wp_insert_post( $post + array( 'post_type' => 'envelat_event', 'post_status' => 'publish', 'post_title' => 'Acte' ) );
		if ( isset( $meta['envelat_start'] ) ) {
			$meta += array( 'envelat_from' => $meta['envelat_start'] );
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
		return $id;
	}
}
