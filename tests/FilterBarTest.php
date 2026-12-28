<?php
class FilterBarTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		$_GET = array();
		delete_option( 'envelat_settings' );
		update_option( 'start_of_week', 1 );
	}

	private function first_day(): string {
		preg_match( '/<th scope="col" abbr="([^"]+)"/', do_shortcode( '[envelat_calendar month="2027-01"]' ), $m );
		return $m[1] ?? '';
	}

	public function test_search_is_named_inside_the_box(): void {
		$this->event();
		wp_set_object_terms( $this->event(), 'music', 'envelat_type' );
		$html = envelat_filters_form();
		$this->assertStringContainsString( 'placeholder="Search"', $html );
		$this->assertStringContainsString( '<span class="envelat-sr">Search</span>', $html );
		$this->assertStringContainsString( '<span class="envelat-sr">Event type</span>', $html );
		$this->assertStringContainsString( '<option value="">All types</option>', $html );
	}

	public function test_week_starts_on_monday_unless_changed(): void {
		$this->assertSame( 'Monday', $this->first_day() );
		update_option( 'start_of_week', 6 );
		$this->assertSame( 'Saturday', $this->first_day(), 'sense ajust propi, el del WordPress' );
		envelat_apply_setup( array( 'week_start' => '0' ) );
		$this->assertSame( 'Sunday', $this->first_day() );
		envelat_apply_setup( array() );
		$this->assertSame( 'Sunday', $this->first_day(), 'un desat parcial no el perd' );
		envelat_apply_setup( array( 'week_start' => '9' ) );
		$this->assertSame( 'Saturday', $this->first_day() );
	}
}
