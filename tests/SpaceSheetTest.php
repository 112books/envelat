<?php
class SpaceSheetTest extends Envelat_TestCase {

	private function room( array $meta, string $name = 'Sala fitxa' ): WP_Term {
		$term = term_exists( $name, 'envelat_space' ) ?: wp_insert_term( $name, 'envelat_space' );
		$id   = (int) $term['term_id'];
		foreach ( array_keys( envelat_space_fields() ) as $key ) {
			delete_term_meta( $id, "envelat_$key" );
		}
		envelat_save_space_fields( $id, $meta );
		return get_term( $id, 'envelat_space' );
	}

	public function test_the_sheet_shows_only_what_is_filled_in_and_is_escaped(): void {
		$html = envelat_space_sheet_html( $this->room( array( 'capacity' => '120', 'sound' => "Taula <b>16</b> canals\n2 monitors", 'backline' => '', 'allowed' => 'Aigua', 'mentida' => 'x' ) ) );
		$this->assertStringContainsString( '<dt>Capacity</dt><dd>120</dd>', $html );
		$this->assertStringContainsString( '2 monitors', $html );
		$this->assertStringNotContainsString( '<b>16</b>', $html );
		$this->assertStringNotContainsString( 'Backline', $html );
		$this->assertStringNotContainsString( 'mentida', $html );
		$this->assertSame( '', envelat_space_sheet_html( $this->room( array(), 'Buida' ) ) );
	}

	public function test_the_event_page_links_to_the_room_only_when_it_has_a_sheet(): void {
		$id   = $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) );
		$term = $this->room( array( 'capacity' => '80' ) );
		wp_set_object_terms( $id, $term->term_id, 'envelat_space' );
		$this->assertStringContainsString( 'href="' . get_term_link( $term ) . '"', envelat_place_html( $id ) );
		$this->room( array() );
		$this->assertStringNotContainsString( 'href=', envelat_place_html( $id ) );
		$this->assertStringContainsString( 'Sala fitxa', envelat_place_html( $id ) );
	}

	public function test_the_shortcode_shows_the_sheet_by_name(): void {
		$term = $this->room( array( 'history' => 'Antiga nau tèxtil.' ) );
		$this->assertStringContainsString( 'Antiga nau tèxtil.', do_shortcode( '[envelat_space slug="' . $term->slug . '"]' ) );
		$this->assertSame( '', do_shortcode( '[envelat_space slug="no-existeix"]' ) );
	}
}
