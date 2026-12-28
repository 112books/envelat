<?php
class TagsFaqPrintTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'envelat_settings' );
	}

	private function acte(): int {
		return $this->event( array( 'envelat_start' => '2030-01-09 19:00', 'envelat_end' => '2030-01-09 21:00', 'envelat_until' => '2030-01-09 21:00' ) );
	}

	public function test_tags_are_a_second_taxonomy_shown_on_the_page(): void {
		$this->assertTrue( taxonomy_exists( 'envelat_tag' ) );
		$this->assertFalse( is_taxonomy_hierarchical( 'envelat_tag' ) );
		$id = $this->acte();
		wp_set_object_terms( $id, array( 'en família', 'gratuït' ), 'envelat_tag' );
		$html = envelat_single_data( $id );
		$this->assertStringContainsString( 'class="envelat-tags"', $html );
		$this->assertStringContainsString( '>en família</a>', $html );
		$this->assertStringContainsString( '"keywords"', envelat_schema_script( $id ) );
		$this->assertStringNotContainsString( 'envelat-tags', envelat_single_data( $this->acte() ) );
	}

	public function test_general_questions_and_those_of_the_event_are_folded_and_escaped(): void {
		$this->assertStringNotContainsString( 'envelat-faq', envelat_single_data( $this->acte() ) );
		envelat_apply_setup( array( 'faq' => "Puc portar beguda o menjar?\nSí, menys a la sala <b>gran</b>.\n\n\nSense resposta?\n\nHi ha guarda-roba?\nNo." ) );
		$id = $this->acte();
		envelat_save_fields( $id, array( 'start' => '2030-01-09T19:00', 'faq' => "Cal portar material?\nNo." ) );
		$html = envelat_single_data( $id );
		$this->assertSame( 3, substr_count( $html, '<details>' ) );
		$this->assertStringContainsString( '<summary>Puc portar beguda o menjar?</summary>', $html );
		$this->assertStringNotContainsString( '<b>gran', $html );
		$this->assertStringNotContainsString( 'Sense resposta', $html );
		$this->assertLessThan( strpos( $html, 'Puc portar' ), strpos( $html, 'Cal portar material' ), 'primer les de l\'acte' );
		$this->assertStringContainsString( 'Puc portar', do_shortcode( '[envelat_faq]' ) );
	}

	public function test_the_page_can_be_printed_and_carries_its_address(): void {
		$html = envelat_single_data( $this->acte() );
		$this->assertStringContainsString( 'data-envelat-print', $html );
		$this->assertStringContainsString( 'class="envelat-print-url"', $html );
	}
}
