<?php
class FeaturesAccessTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'any', 'numberposts' => -1 ) ) as $venue ) {
			wp_delete_post( $venue->ID, true );
		}
	}

	private function in_room( array $features ): int {
		$id = $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) );
		wp_set_object_terms( $id, 'Sala gran', 'envelat_space' );
		$term = get_term_by( 'name', 'Sala gran', 'envelat_space' );
		update_term_meta( $term->term_id, 'envelat_features', $features );
		return $id;
	}

	public function test_room_and_event_features_are_listed_and_unknown_ones_ignored(): void {
		$id = $this->in_room( array( 'step_free', 'toilet', 'mentida' ) );
		envelat_save_fields( $id, array( 'start' => '2030-01-09T19:00', 'access_extras' => array( 'sign', 'x' ) ) );
		$html = envelat_single_data( $id );
		$this->assertStringContainsString( '<li>Step-free entrance</li>', $html );
		$this->assertStringContainsString( '<li>Adapted toilet</li>', $html );
		$this->assertStringContainsString( '<li>Sign language interpretation</li>', $html );
		$this->assertStringNotContainsString( 'mentida', $html );
		$this->assertStringNotContainsString( '100%', $html );
	}

	public function test_a_contact_to_ask_for_help_is_offered(): void {
		$venue = envelat_ensure_venue( 'Casa' );
		envelat_save_venue( $venue, array( 'access_level' => 'none', 'access' => 'Hi ha deu esglaons.', 'access_contact' => 'acces@example.org' ) );
		$html = envelat_single_data( $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) ) );
		$this->assertStringContainsString( 'Not wheelchair accessible', $html );
		$this->assertStringContainsString( 'mailto:acces@example.org', $html );
		$this->assertStringContainsString( 'Ask us about access', $html );
	}

	public function test_without_any_data_no_section_is_shown(): void {
		$this->assertStringNotContainsString( 'Accessibility', envelat_single_data( $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) ) ) );
	}
}
