<?php
class SettingsHooksTest extends Envelat_TestCase {

	public function test_an_add_on_can_save_its_own_settings(): void {
		$add = static fn( array $settings, array $input ) => $settings + array( 'extra' => $input['extra'] ?? '' );
		add_filter( 'envelat_apply_settings', $add, 10, 2 );
		envelat_apply_setup( array( 'extra' => 'x' ) );
		remove_filter( 'envelat_apply_settings', $add, 10 );
		$this->assertSame( 'x', envelat_setting( 'extra' ) );
	}

	public function test_saving_without_the_add_on_keeps_its_stored_settings(): void {
		update_option( 'envelat_settings', array( 'text_privacy' => 'Meu', 'trust_words' => true ) );
		envelat_apply_setup( array( 'org_name' => 'Ateneu' ) );
		$this->assertSame( 'Meu', envelat_setting( 'text_privacy' ) );
		$this->assertTrue( envelat_setting( 'trust_words' ) );
	}

	public function test_the_form_has_a_place_for_add_on_sections(): void {
		$print = static function () { echo 'SECCIO-EXTRA'; };
		require_once ABSPATH . 'wp-admin/includes/template.php';
		add_action( 'envelat_settings_sections', $print );
		ob_start();
		envelat_setup_page();
		$html = ob_get_clean();
		remove_action( 'envelat_settings_sections', $print );
		$this->assertStringContainsString( 'SECCIO-EXTRA', $html );
	}
}
