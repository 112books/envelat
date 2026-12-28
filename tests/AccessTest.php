<?php
class AccessTest extends Envelat_TestCase {

	private function event_at(): int {
		return $this->event( array( 'envelat_start' => '2030-01-09 19:00', 'envelat_end' => '2030-01-09 21:00', 'envelat_until' => '2030-01-09 21:00' ) );
	}

	protected function setUp(): void {
		parent::setUp();
		foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'any', 'numberposts' => -1 ) ) as $venue ) {
			wp_delete_post( $venue->ID, true );
		}
	}

	public function test_the_event_takes_the_venue_level_unless_it_says_otherwise(): void {
		$venue = envelat_ensure_venue( 'Casa' );
		envelat_save_venue( $venue, array( 'access_level' => 'full' ) );
		$id = $this->event_at();
		$this->assertSame( 'full', envelat_access_level( $id ) );
		$this->assertStringContainsString( 'Wheelchair accessible', envelat_single_data( $id ) );
		envelat_save_fields( $id, array( 'start' => '2030-01-09T19:00', 'access_level' => 'none' ) );
		$this->assertSame( 'none', envelat_access_level( $id ) );
		$this->assertStringContainsString( 'Not wheelchair accessible', envelat_single_data( $id ) );
		envelat_save_fields( $id, array( 'start' => '2030-01-09T19:00', 'access_level' => 'mentida' ) );
		$this->assertSame( 'full', envelat_access_level( $id ) );
	}

	public function test_nothing_is_claimed_when_not_stated_or_outside(): void {
		$venue = envelat_ensure_venue( 'Casa' );
		$id    = $this->event_at();
		$this->assertStringNotContainsString( 'envelat-access', envelat_single_data( $id ) );
		envelat_save_venue( $venue, array( 'access_level' => 'full' ) );
		update_post_meta( $id, 'envelat_venue_text', 'Plaça' );
		$this->assertSame( '', envelat_access_level( $id ), 'un lloc extern no hereta la seu' );
	}

	public function test_search_engines_get_the_wheelchair_feature(): void {
		envelat_save_venue( envelat_ensure_venue( 'Casa' ), array( 'access_level' => 'full' ) );
		$id = $this->event_at();
		wp_set_object_terms( $id, 'Sala', 'envelat_space' );
		$this->assertStringContainsString( 'LocationFeatureSpecification', envelat_schema_script( $id ) );
	}
}
