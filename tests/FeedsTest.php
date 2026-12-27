<?php
class FeedsTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', 'Europe/Madrid' );
	}

	private function at( string $start, string $end, array $meta = array(), array $post = array() ): int {
		return $this->event(
			$meta + array( 'envelat_start' => $start, 'envelat_end' => $end, 'envelat_until' => $end ),
			$post
		);
	}

	private function ical( array $args = array() ): string {
		return envelat_ical( $args + array( 'from' => '2027-01-01', 'to' => '2027-12-31' ) );
	}

	private function unfold( string $ical ): string {
		return str_replace( "\r\n ", '', $ical );
	}

	public function test_wraps_a_calendar_with_crlf(): void {
		$this->at( '2027-01-09 19:00', '2027-01-09 21:00' );
		$ical = $this->ical();
		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ical );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $ical );
		$this->assertSame( 0, preg_match( '/(?<!\r)\n/', $ical ) );
		$this->assertSame( 1, substr_count( $ical, 'BEGIN:VEVENT' ) );
	}

	public function test_times_are_utc_in_winter_and_summer(): void {
		$this->at( '2027-01-09 19:00', '2027-01-09 21:00' );
		$this->at( '2027-07-09 19:00', '2027-07-09 21:00' );
		$ical = $this->ical();
		$this->assertStringContainsString( 'DTSTART:20270109T180000Z', $ical );
		$this->assertStringContainsString( 'DTEND:20270109T200000Z', $ical );
		$this->assertStringContainsString( 'DTSTART:20270709T170000Z', $ical );
	}

	public function test_escapes_and_folds_long_lines_with_accents(): void {
		$title = 'Música, dansa; i "més" \\ ' . str_repeat( 'àèíòú ', 30 );
		$this->at( '2027-01-09 19:00', '2027-01-09 21:00', array( 'envelat_venue_text' => "Plaça\nMajor" ), array( 'post_title' => wp_slash( $title ) ) );
		$ical = $this->ical();
		foreach ( explode( "\r\n", $ical ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ), $line );
			$this->assertSame( 1, preg_match( '//u', $line ), 'UTF-8 partit' );
		}
		$this->assertStringContainsString( 'SUMMARY:Música\, dansa\; i "més" \\\\ àè', $this->unfold( $ical ) );
		$this->assertStringContainsString( 'LOCATION:Plaça', $this->unfold( $ical ) );
	}

	public function test_each_occurrence_has_its_own_stable_uid(): void {
		$this->at( '2027-01-04 19:00', '2027-01-04 21:00', array(
			'envelat_repeat' => array( 'freq' => 'weekly', 'interval' => 1, 'until' => '2027-01-18' ),
			'envelat_until'  => '2027-01-18 21:00',
		) );
		preg_match_all( '/^UID:(.*)$/m', $this->ical(), $a );
		preg_match_all( '/^UID:(.*)$/m', $this->ical(), $b );
		$this->assertCount( 3, array_unique( $a[1] ) );
		$this->assertSame( $a[1], $b[1] );
		$this->assertStringNotContainsString( 'RRULE', $this->ical() );
	}

	public function test_filters_by_type(): void {
		$id = $this->at( '2027-01-09 19:00', '2027-01-09 21:00' );
		$this->at( '2027-01-10 19:00', '2027-01-10 21:00' );
		wp_set_object_terms( $id, 'music', 'envelat_type' );
		$this->assertSame( 1, substr_count( $this->ical( array( 'type' => 'music' ) ), 'BEGIN:VEVENT' ) );
	}

	public function test_rss_is_valid_xml(): void {
		$id = $this->at( '2027-01-09 19:00', '2027-01-09 21:00', array(), array( 'post_title' => 'Cant & ball <3', 'post_content' => 'Text ]]> &nbsp; final' ) );
		wp_set_object_terms( $id, 'música', 'envelat_type' );
		$rss = envelat_rss( array( 'from' => '2027-01-01', 'to' => '2027-12-31' ) );
		$xml = simplexml_load_string( $rss );
		$this->assertNotFalse( $xml );
		$this->assertCount( 1, $xml->channel->item );
		$this->assertStringContainsString( 'Cant & ball', (string) $xml->channel->item[0]->title );
		$this->assertStringContainsString( '2027', (string) $xml->channel->item[0]->title );
		$this->assertSame( 'música', (string) $xml->channel->item[0]->category );
	}

	public function test_feeds_are_registered(): void {
		global $wp_rewrite;
		$this->assertContains( 'envelat-ical', $wp_rewrite->feeds );
		$this->assertContains( 'envelat-rss', $wp_rewrite->feeds );
	}
}
