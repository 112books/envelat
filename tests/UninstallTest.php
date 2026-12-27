<?php
class UninstallTest extends Envelat_TestCase {

	private function uninstall(): void {
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'envelat/envelat.php' );
		require dirname( __DIR__ ) . '/uninstall.php';
	}

	private function data(): array {
		$event = $this->event( array( 'envelat_start' => '2027-01-09 19:00' ) );
		$page  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'P' ) );
		envelat_apply_setup( array( 'types' => array( array( 'name' => 'Música', 'color' => '#8e3b63' ) ), 'spaces' => 'Sala' ) );
		return array( $event, $page );
	}

	public function test_keeps_data_by_default(): void {
		list( $event ) = $this->data();
		$this->uninstall();
		$this->assertNotNull( get_post( $event ) );
		$this->assertNotEmpty( get_option( 'envelat_settings' ) );
		$this->assertNotNull( term_exists( 'Sala', 'envelat_space' ) );
	}

	public function test_deletes_only_envelat_data_when_asked(): void {
		global $wpdb;
		list( $event, $page ) = $this->data();
		envelat_apply_setup( array( 'delete_data' => '1' ) );
		update_option( 'envelat_forecast_last', array( 1 ) );
		$this->uninstall();
		wp_cache_flush();
		$this->assertNull( get_post( $event ) );
		$this->assertNotNull( get_post( $page ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ('envelat_type','envelat_space')" ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%envelat\\_%'" ) );
	}
}
