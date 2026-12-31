<?php
class AdminHeaderTest extends Envelat_TestCase {
	/** Sense el connector de Memòries, el botó hi és igualment i porta a la comanda. */
	public function test_reports_is_offered_even_when_it_is_not_installed(): void {
		wp_set_current_user( 1 );
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'envelat_event_page_envelat-settings' );
		$nav = array_column( envelat_admin_nav(), null, 0 );
		$this->assertSame( 'https://linuxbcn.com/en/comanda-envelat/', $nav['Reports'][1] );
		ob_start();
		envelat_admin_header();
		$head = ob_get_clean();
		$this->assertStringContainsString( '>vPRO<', $head );
		$this->assertStringContainsString( 'href="https://envelat.linuxbcn.com/en/"', $head );
		$this->assertMatchesRegularExpression( '/comanda-envelat\/" target="_blank" rel="noopener"/', $head );
	}
}
