<?php
class HelpTest extends Envelat_TestCase {

	private function shown( string $screen, string $page = '' ): string {
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( $screen );
		$_GET = $page ? array( 'page' => $page ) : array();
		ob_start();
		envelat_screen_help();
		$out  = ob_get_clean();
		$_GET = array();
		unset( $GLOBALS['current_screen'] );
		return $out;
	}

	public function test_each_screen_says_what_it_is_for(): void {
		foreach ( array( 'edit-envelat_event', 'envelat_event', 'edit-envelat_type', 'edit-envelat_space', 'edit-envelat_tag', 'edit-envelat_venue', 'envelat_venue' ) as $screen ) {
			$this->assertStringContainsString( 'envelat-screen-help', $this->shown( $screen ), $screen );
		}
		foreach ( array( 'envelat-settings', 'envelat-calendars', 'envelat-export' ) as $page ) {
			$this->assertStringContainsString( 'envelat-screen-help', $this->shown( 'envelat_event_page_' . $page, $page ), $page );
		}
		$this->assertSame( '', $this->shown( 'edit-post' ) );
	}

	public function test_other_modules_add_their_texts(): void {
		$add = static fn( $help ) => $help + array( 'edit-post' => 'Text <b>' );
		add_filter( 'envelat_screen_help', $add );
		$out = $this->shown( 'edit-post' );
		remove_filter( 'envelat_screen_help', $add );
		$this->assertStringContainsString( 'Text &lt;b&gt;', $out );
	}
}
