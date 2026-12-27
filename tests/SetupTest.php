<?php
class SetupTest extends Envelat_TestCase {

	private function input(): array {
		return array(
			'org_name' => "Ateneu de l'Om",
			'address'  => 'Carrer Major 1',
			'lat'      => '41,3874',
			'lon'      => '2.1686',
			'types'    => array( array( 'name' => 'Música', 'color' => '#8e3b63' ), array( 'name' => '', 'color' => '#000000' ) ),
			'spaces'   => "Sala gran\n\n Aula 1 \r\n",
		);
	}

	private function names( string $taxonomy ): array {
		return wp_list_pluck( get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) ), 'name' );
	}

	public function test_creates_types_with_colour_and_spaces_once(): void {
		envelat_apply_setup( $this->input() );
		envelat_apply_setup( $this->input() );
		$this->assertSame( array( 'Música' ), $this->names( 'envelat_type' ) );
		$this->assertEqualsCanonicalizing( array( 'Sala gran', 'Aula 1' ), $this->names( 'envelat_space' ) );
		$term = get_term_by( 'name', 'Música', 'envelat_type' );
		$this->assertSame( '#8e3b63', get_term_meta( $term->term_id, 'envelat_color', true ) );
		$this->assertSame( "Ateneu de l'Om", envelat_setting( 'org_name' ) );
		$this->assertSame( '41.3874', envelat_setting( 'lat' ) );
		$this->assertTrue( envelat_setting( 'setup_done' ) );
	}

	public function test_weather_and_credit_are_off_by_default(): void {
		foreach ( array( 'weather', 'credit', 'for_profit', 'delete_data', 'setup_done' ) as $key ) {
			$this->assertFalse( envelat_setting( $key ), $key );
		}
		$this->assertSame( '', envelat_setting( 'org_name' ) );
	}

	public function test_empty_input_does_not_fail_and_keeps_nothing_on(): void {
		envelat_apply_setup( array() );
		$this->assertFalse( envelat_setting( 'weather' ) );
		$this->assertSame( array(), $this->names( 'envelat_type' ) );
	}

	public function test_bad_coordinates_are_emptied(): void {
		envelat_apply_setup( array( 'lat' => '200', 'lon' => 'aquí' ) );
		$this->assertSame( '', envelat_setting( 'lat' ) );
		$this->assertSame( '', envelat_setting( 'lon' ) );
	}

	public function test_without_manage_options_nothing_happens(): void {
		$user = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
		wp_set_current_user( $user );
		envelat_apply_setup( $this->input() );
		$this->assertFalse( envelat_setting( 'setup_done' ) );
		$this->assertSame( array(), $this->names( 'envelat_type' ) );
	}

	public function test_page_asks_contribution_only_to_for_profit(): void {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		ob_start();
		envelat_setup_page();
		$this->assertStringNotContainsString( 'yearly contribution', ob_get_clean() );
		envelat_apply_setup( array( 'for_profit' => '1' ) );
		ob_start();
		envelat_setup_page();
		$this->assertStringContainsString( 'yearly contribution', ob_get_clean() );
	}

	public function test_public_credit_only_when_enabled(): void {
		$this->assertStringNotContainsString( 'LinuxBCN', do_shortcode( '[envelat_list]' ) );
		envelat_apply_setup( array( 'credit' => '1' ) );
		$this->assertStringContainsString( 'LinuxBCN', do_shortcode( '[envelat_list]' ) );
	}
}
