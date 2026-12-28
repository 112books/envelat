<?php
class LayoutTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'envelat_settings' );
		foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'any', 'numberposts' => -1 ) ) as $venue ) {
			wp_delete_post( $venue->ID, true );
		}
	}

	private function full(): int {
		envelat_save_venue( envelat_ensure_venue( 'Casa' ), array( 'address' => 'Carrer 1', 'access' => 'Text de la seu' ) );
		$id = $this->event( array(
			'envelat_start'   => '2030-01-09 21:00',
			'envelat_end'     => '2030-01-09 22:30',
			'envelat_until'   => '2030-01-09 22:30',
			'envelat_price'   => '6 €',
			'envelat_age'     => '12',
			'envelat_video'   => 'https://youtu.be/aqz-KE-bpKQ',
			'envelat_artists' => array( array( 'name' => 'Ana', 'url' => 'https://example.org/a' ), array( 'name' => 'Bet', 'url' => '' ) ),
		) );
		wp_set_object_terms( $id, 'Sala gran', 'envelat_space' );
		return $id;
	}

	public function test_the_page_follows_the_agreed_order(): void {
		$id   = $this->full();
		$term = get_term_by( 'name', 'Sala gran', 'envelat_space' );
		update_term_meta( $term->term_id, 'envelat_access', 'Rampa a la porta lateral' );
		$html  = envelat_single_data( $id, '<p>Sinopsi</p>' );
		$order = array_map( static fn( $piece ) => strpos( $html, $piece ), array( 'Price:', 'When:', 'Where:', 'Artists:', 'Sinopsi', 'youtube-nocookie', 'envelat-band', 'Share', 'Recommended from age 12', 'Rampa a la porta lateral', 'envelat-venue' ) );
		$this->assertNotContains( false, $order );
		$sorted = $order;
		sort( $sorted );
		$this->assertSame( $sorted, $order );
		$this->assertStringContainsString( 'Wed, 9 Jan 30, 9:00 pm to 10:30 pm', $html );
		$this->assertStringContainsString( '>Ana</a>, Bet', $html );
		$this->assertStringNotContainsString( 'Text de la seu', $html, 'si la sala ho explica, no cal el text de la seu' );
	}

	public function test_without_room_text_the_venue_one_is_used(): void {
		$this->assertSame( 1, substr_count( envelat_single_data( $this->full() ), 'Text de la seu' ) );
	}

	public function test_the_level_of_the_room_wins_over_the_venue(): void {
		$id = $this->full();
		envelat_save_venue( envelat_ensure_venue( 'Casa' ), array( 'access_level' => 'full' ) );
		update_term_meta( get_term_by( 'name', 'Sala gran', 'envelat_space' )->term_id, 'envelat_access_level', 'none' );
		$this->assertSame( 'none', envelat_access_level( $id ) );
		update_post_meta( $id, 'envelat_access_level', 'partial' );
		$this->assertSame( 'partial', envelat_access_level( $id ) );
	}

	public function test_the_guardians_note_can_be_shown_on_every_event_except_adults_only(): void {
		$id   = $this->full();
		$note = 'Minors must always be accompanied by their legal guardians';
		$this->assertStringNotContainsString( $note, envelat_single_data( $id ) );
		envelat_apply_setup( array( 'accompanied_always' => '1' ) );
		$this->assertStringContainsString( $note, envelat_single_data( $id ) );
		update_post_meta( $id, 'envelat_age', '18' );
		$this->assertStringNotContainsString( $note, envelat_single_data( $id ) );
	}
}
