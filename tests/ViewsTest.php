<?php
class ViewsTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		$_GET = array();
		wp_dequeue_style( 'envelat' );
		wp_dequeue_script( 'envelat' );
	}

	private function at( string $start, array $meta = array(), array $post = array() ): int {
		return $this->event(
			$meta + array( 'envelat_start' => $start, 'envelat_end' => $start, 'envelat_until' => $start ),
			$post
		);
	}

	private function future(): string {
		return current_datetime()->modify( '+10 days' )->format( 'Y-m-d' ) . ' 19:00';
	}

	public function test_list_shows_escaped_title_date_price_and_place(): void {
		$this->at( $this->future(), array( 'envelat_price' => '8 €', 'envelat_venue_text' => 'Plaça <x>' ), array( 'post_title' => 'Gran <b>nit</b> "A"' ) );
		$html = do_shortcode( '[envelat_list]' );
		$this->assertStringNotContainsString( '<b>nit', $html );
		$this->assertStringNotContainsString( '<x>', $html );
		$this->assertStringContainsString( 'nit', $html );
		$this->assertMatchesRegularExpression( '/19:00|7:00 pm/', $html );
		$this->assertStringContainsString( '8 €', $html );
	}

	public function test_empty_price_is_free(): void {
		$this->at( $this->future() );
		$this->assertStringContainsString( 'Free', do_shortcode( '[envelat_list]' ) );
	}

	public function test_list_without_events_says_so(): void {
		$this->assertStringContainsString( 'No events scheduled', do_shortcode( '[envelat_list]' ) );
	}

	public function test_upcoming_and_past_are_separate(): void {
		$this->at( $this->future(), array(), array( 'post_title' => 'Demà' ) );
		$this->at( '2020-01-01 10:00', array(), array( 'post_title' => 'Antic' ) );
		$this->assertStringNotContainsString( 'Antic', do_shortcode( '[envelat_list when="upcoming"]' ) );
		$past = do_shortcode( '[envelat_list when="past"]' );
		$this->assertStringContainsString( 'Antic', $past );
		$this->assertStringNotContainsString( 'Demà', $past );
	}

	public function test_calendar_is_a_table_with_caption_and_linked_days(): void {
		$this->at( '2027-01-09 19:00', array(), array( 'post_title' => 'Concert' ) );
		$html = do_shortcode( '[envelat_calendar month="2027-01"]' );
		$this->assertStringContainsString( '<table', $html );
		$this->assertMatchesRegularExpression( '#<caption[^>]*>January 2027</caption>#', $html );
		$this->assertStringContainsString( 'href="#envelat-2027-01-09"', $html );
		$this->assertStringContainsString( 'id="envelat-2027-01-09"', $html );
		$this->assertStringContainsString( 'envelat_month=2027-02', $html );
		$this->assertStringContainsString( 'envelat_month=2026-12', $html );
		$this->assertStringContainsString( 'Concert', $html );
	}

	public function test_calendar_month_from_address_and_garbage_ignored(): void {
		$_GET['envelat_month'] = '2028-03';
		$this->assertStringContainsString( 'March 2028', do_shortcode( '[envelat_calendar]' ) );
		$_GET['envelat_month'] = '2028-99<';
		$this->assertStringContainsString( 'January 2027', do_shortcode( '[envelat_calendar month="2027-01"]' ) );
	}

	public function test_calendar_without_events_says_so(): void {
		$this->assertStringContainsString( 'No events scheduled', do_shortcode( '[envelat_calendar month="2027-01"]' ) );
	}

	public function test_type_colour_is_used(): void {
		$id   = $this->at( $this->future() );
		$term = wp_insert_term( 'Music', 'envelat_type' );
		update_term_meta( $term['term_id'], 'envelat_color', '#8e3b63' );
		wp_set_object_terms( $id, $term['term_id'], 'envelat_type' );
		$this->assertStringContainsString( '--envelat-c:#8e3b63', do_shortcode( '[envelat_list]' ) );
	}

	public function test_single_data_shows_when_where_price_and_links(): void {
		$id   = $this->at( '2027-01-09 19:00', array(
			'envelat_end'        => '2027-01-09 21:00',
			'envelat_until'      => '2027-01-09 21:00',
			'envelat_venue_text' => 'Sala gran',
			'envelat_links'      => array( array( 'kind' => 'tickets', 'url' => 'https://example.org/e' ) ),
		) );
		$html = envelat_single_data( $id );
		foreach ( array( 'January 9, 2027', '19:00', '21:00', 'Sala gran', 'Free', 'href="https://example.org/e"', 'Tickets' ) as $text ) {
			$this->assertStringContainsString( $text, str_replace( array( '7:00 pm', '9:00 pm' ), array( '19:00', '21:00' ), $html ), $text );
		}
	}

	public function test_video_becomes_a_button_without_external_requests(): void {
		$html = envelat_video_facade( '<figure><iframe title="T" src="https://www.youtube.com/embed/abc" allowfullscreen></iframe></figure>' );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringContainsString( '<button', $html );
		$this->assertStringContainsString( 'youtube.com', $html );
		$this->assertSame( 0, preg_match( '/\s(src|poster)=/', $html ) );
		$local = '<iframe src="' . home_url( '/x' ) . '"></iframe>';
		$this->assertSame( $local, envelat_video_facade( $local ) );
		$this->assertStringNotContainsString( '<iframe', envelat_video_facade( '<iframe src="//player.vimeo.com/video/1"></iframe>' ) );
	}

	public function test_assets_only_when_a_view_is_rendered(): void {
		$this->assertFalse( wp_style_is( 'envelat' ) );
		do_shortcode( '[envelat_list]' );
		$this->assertTrue( wp_style_is( 'envelat' ) );
		$this->assertTrue( wp_script_is( 'envelat' ) );
	}

	public function test_blocks_render_like_shortcodes(): void {
		$this->at( $this->future(), array(), array( 'post_title' => 'Bloc' ) );
		$this->assertStringContainsString( 'Bloc', do_blocks( '<!-- wp:envelat/list {"limit":3} /-->' ) );
		$this->assertStringContainsString( 'January 2027', do_blocks( '<!-- wp:envelat/calendar {"month":"2027-01"} /-->' ) );
	}
}
