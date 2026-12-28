<?php
class TransportTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'any', 'numberposts' => -1 ) ) as $venue ) {
			wp_delete_post( $venue->ID, true );
		}
	}

	private function box( array $fields ): string {
		envelat_save_venue( envelat_ensure_venue( 'Casa' ), $fields );
		return envelat_venue_box( $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) ) );
	}

	public function test_lines_stops_parking_and_the_public_transport_message(): void {
		$html = $this->box( array(
			'metro'        => "L1, L5: Plaça Major\nL10N: Fàbrica",
			'bus'          => 'H8, 62: Carrer Gran',
			'train'        => 'R3 R4: Estació Nord',
			'bikeshare'    => 'Estació a 120 m',
			'bike_parking' => 'both',
			'car_parking'  => 'no',
		) );
		foreach ( array( '<li>L1</li>', '<li>L5</li>', 'Plaça Major', '<li>L10N</li>', '<li>H8</li>', '<li>62</li>', 'Carrer Gran', '<li>R4</li>', 'Estació a 120 m', 'Bike parking inside and outside', 'No car parking inside', 'We recommend coming by public transport' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
	}

	public function test_only_what_is_filled_in_shows(): void {
		$html = $this->box( array( 'address' => 'Carrer 1' ) );
		$this->assertStringNotContainsString( 'envelat-transport', $html );
		$this->assertStringNotContainsString( 'We recommend', $html );
	}

	public function test_the_organisation_writes_its_own_words_and_they_are_escaped(): void {
		$html = $this->box( array( 'bus' => '<b>9</b>', 'transit_note' => 'Veniu a peu <script>x</script>', 'car_parking' => 'mentida', 'car_parking_note' => 'Només càrrega i descàrrega' ) );
		$this->assertStringContainsString( 'Veniu a peu', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'We recommend', $html );
		$this->assertStringContainsString( 'Només càrrega i descàrrega', $html );
		$this->assertStringNotContainsString( 'car parking inside', $html );
	}
}
