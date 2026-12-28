<?php
class EditScreenTest extends Envelat_TestCase {

	public function test_events_use_the_screen_with_the_sheet_under_the_title(): void {
		$this->assertFalse( apply_filters( 'use_block_editor_for_post_type', true, 'envelat_event' ) );
		$this->assertTrue( apply_filters( 'use_block_editor_for_post_type', true, 'page' ) );
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/post.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		$post = get_post( wp_insert_post( array( 'post_type' => 'envelat_event', 'post_status' => 'draft', 'post_title' => 'x' ) ) );
		set_current_screen( 'envelat_event' );
		envelat_add_meta_box();
		ob_start();
		do_action( 'edit_form_after_title', $post );
		$html = ob_get_clean();
		foreach ( array( 'Event sheet', 'envelat[start]', 'envelat[price]' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
		ob_start();
		do_action( 'edit_form_after_title', get_post( wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'p' ) ) ) );
		$this->assertStringNotContainsString( 'envelat[start]', ob_get_clean() );
		// La pantalla d'administració no s'ha de quedar posada per a les altres proves.
		unset( $GLOBALS['current_screen'] );
	}
}
