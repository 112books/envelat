<?php
class ShareTest extends Envelat_TestCase {

	private function photo( int $event ): void {
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_title' => 'Cartell' ), '2027/01/cartell.jpg', $event );
		wp_update_attachment_metadata( $id, array( 'width' => 1600, 'height' => 1000, 'file' => '2027/01/cartell.jpg' ) );
		update_post_meta( $id, '_wp_attachment_image_alt', 'Cartell del concert' );
		update_post_meta( $event, '_thumbnail_id', $id );
	}

	public function test_shares_the_main_photo_with_its_alt_text(): void {
		$event = $this->event( array( 'envelat_start' => '2027-01-09 19:00' ), array( 'post_title' => 'Concert "d\'hivern"' ) );
		$this->photo( $event );
		$html = envelat_share_tags( $event );
		$this->assertStringContainsString( 'property="og:image" content="', $html );
		$this->assertStringContainsString( 'cartell.jpg', $html );
		$this->assertStringContainsString( 'property="og:image:alt" content="Cartell del concert"', $html );
		$this->assertStringContainsString( 'name="twitter:card" content="summary_large_image"', $html );
		$this->assertStringContainsString( 'property="og:title" content="Concert', $html );
		$this->assertStringNotContainsString( '"d\'hivern"', $html );
		$this->assertStringContainsString( 'name="description"', $html );
	}

	public function test_without_a_photo_there_is_no_image_tag(): void {
		$html = envelat_share_tags( $this->event( array( 'envelat_start' => '2027-01-09 19:00' ) ) );
		$this->assertStringNotContainsString( 'og:image', $html );
		$this->assertStringContainsString( 'name="twitter:card" content="summary"', $html );
	}

	public function test_private_or_protected_events_are_not_described(): void {
		$this->assertSame( '', envelat_share_tags( $this->event( array(), array( 'post_status' => 'draft' ) ) ) );
		$this->assertSame( '', envelat_share_tags( $this->event( array(), array( 'post_password' => 'x', 'post_excerpt' => 'secret' ) ) ) );
	}
}
