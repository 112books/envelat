<?php
class RequiredTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'envelat_settings' );
		$_POST = array();
		wp_set_current_user( 1 );
	}

	protected function tearDown(): void {
		$_POST = array();
		parent::tearDown();
	}

	private function submit( int $id, array $fields ): string {
		$_POST = array( 'envelat_nonce' => wp_create_nonce( 'envelat_save' ), 'envelat' => wp_slash( $fields ) );
		envelat_save_post( $id );
		return (string) get_post_status( $id );
	}

	public function test_nothing_is_required_by_default(): void {
		$id = $this->event( array(), array( 'post_status' => 'publish' ) );
		$this->assertSame( 'publish', $this->submit( $id, array() ) );
	}

	public function test_an_event_missing_a_required_field_stays_a_draft(): void {
		envelat_apply_setup( array( 'required' => array( '', 'title', 'date', 'price', 'mentida' ) ) );
		$this->assertSame( array( 'title', 'date', 'price' ), envelat_required() );
		$id = $this->event( array(), array( 'post_status' => 'publish' ) );
		$this->assertSame( 'draft', $this->submit( $id, array( 'start' => '2030-01-09T19:00' ) ) );
		$_POST = array();
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$this->assertSame( 'publish', $this->submit( $id, array( 'start' => '2030-01-09T19:00', 'price' => '0' ) ) );
	}

	public function test_the_settings_can_be_emptied_again(): void {
		envelat_apply_setup( array( 'required' => array( '', 'image' ) ) );
		envelat_apply_setup( array( 'required' => array( '' ) ) );
		$this->assertSame( array(), envelat_required() );
	}

	public function test_an_accent_colour_reaches_the_public_styles_with_readable_text(): void {
		$this->assertSame( '', envelat_accent_css() );
		envelat_apply_setup( array( 'accent' => '#1d4ed8', 'own_accent' => '1' ) );
		$this->assertStringContainsString( '#1d4ed8', envelat_accent_css() );
		$this->assertStringContainsString( 'color:#ffffff', envelat_accent_css() );
		envelat_apply_setup( array( 'accent' => '#ffd400', 'own_accent' => '1' ) );
		$this->assertStringContainsString( 'color:#111110', envelat_accent_css() );
		envelat_apply_setup( array( 'accent' => 'red;}body{display:none', 'own_accent' => '1' ) );
		$this->assertSame( '', envelat_accent_css() );
		envelat_apply_setup( array( 'accent' => '#1d4ed8' ) );
		$this->assertSame( '', envelat_accent_css(), 'sense la casella, mana el tema' );
	}
}
