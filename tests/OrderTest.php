<?php
class OrderTest extends Envelat_TestCase {

	public function test_the_description_comes_after_the_data_and_before_video_and_directions(): void {
		$id = $this->event( array( 'envelat_start' => '2030-01-09 19:00', 'envelat_video' => 'https://youtu.be/aqz-KE-bpKQ' ) );
		envelat_save_venue( envelat_ensure_venue( 'Casa' ), array( 'address' => 'Carrer 1' ) );
		$html = envelat_single_data( $id, '<p>De què va</p>' );
		$order = array( strpos( $html, 'envelat-fact' ), strpos( $html, 'De què va' ), strpos( $html, 'data-envelat-video' ) ?: strpos( $html, 'youtube-nocookie' ), strpos( $html, 'envelat-venue' ) );
		$sorted = $order;
		sort( $sorted );
		$this->assertNotContains( false, $order );
		$this->assertSame( $sorted, $order );
	}
}
