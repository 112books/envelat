<?php
class LandmarkTest extends Envelat_TestCase {

	public function test_lists_have_a_heading_above_their_items(): void {
		$day  = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );
		$id   = wp_insert_post( array( 'post_type' => 'envelat_event', 'post_status' => 'publish', 'post_title' => 'Taller' ) );
		envelat_save_fields( $id, array( 'start' => "$day 18:00" ) );
		foreach ( array( envelat_calendar_view( array( 'month' => substr( $day, 0, 7 ) ) ), envelat_list_view( array() ) ) as $html ) {
			$this->assertMatchesRegularExpression( '/<h2 class="envelat-sr">.*<\/h2>.*<ul class="envelat-list/s', $html );
		}
	}
}
