<?php
class IcsTest extends Envelat_TestCase {

	private int $asked = 0;
	public $down       = false;

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		delete_option( 'envelat_ics' );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat\\_ics%'" );
		wp_cache_flush();
		$this->asked = 0;
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
	}

	public function answer( $pre, $args, $url ) {
		++$this->asked;
		return array( 'response' => array( 'code' => $this->down ? 500 : 200 ), 'body' => $this->down ? '' : $this->ics(), 'headers' => array(), 'cookies' => array(), 'filename' => null );
	}

	private function ics(): string {
		return implode( "\r\n", array(
			'BEGIN:VCALENDAR',
			'BEGIN:VEVENT', 'DTSTART;VALUE=DATE:20270212', 'DTEND;VALUE=DATE:20270215', 'SUMMARY:Festa major\\, barri d', ' e la Sagrera', 'END:VEVENT',
			'BEGIN:VEVENT', 'DTSTART;VALUE=DATE:20200430', 'RRULE:FREQ=YEARLY', 'SUMMARY:Aniversari <b>', 'END:VEVENT',
			'BEGIN:VEVENT', 'DTSTART:20270601T230000Z', 'SUMMARY:Nit', 'END:VEVENT',
			'BEGIN:VEVENT', 'DTSTART;VALUE=DATE:20270701', 'STATUS:CANCELLED', 'SUMMARY:Anul·lat', 'END:VEVENT',
			'BEGIN:VEVENT', 'DTSTART:res', 'SUMMARY:Trencat', 'END:VEVENT',
			'END:VCALENDAR',
		) );
	}

	private function names(): array {
		return array_column( envelat_observances( '2027-01-01', '2027-12-31' ), 'name', 'date' );
	}

	public function test_reads_all_day_folded_yearly_and_utc_events(): void {
		update_option( 'timezone_string', 'Europe/Madrid' );
		$events = envelat_ics_parse( $this->ics() );
		$this->assertCount( 3, $events );
		envelat_add_ics( 'Barri', '', '#336699', $this->ics() );
		$days = $this->names();
		$this->assertSame( 'Festa major, barri de la Sagrera', $days['2027-02-12'] );
		$this->assertArrayHasKey( '2027-02-14', $days );
		$this->assertArrayNotHasKey( '2027-02-15', $days );
		$this->assertSame( 'Aniversari', $days['2027-04-30'] );
		$this->assertArrayHasKey( '2027-06-02', $days );
		$this->assertSame( 0, $this->asked );
	}

	public function test_a_calendar_by_address_is_asked_once_and_survives_a_failure(): void {
		global $wpdb;
		$id = envelat_add_ics( 'Ajuntament', 'webcal://example.org/festes.ics', '#336699' );
		$this->assertNotSame( '', $id );
		$good = $this->names();
		$this->assertArrayHasKey( '2027-04-30', $good );
		$this->names();
		$this->assertSame( 1, $this->asked );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%envelat\\_ics%'" );
		wp_cache_flush();
		$this->down = true;
		$this->assertSame( $good, $this->names() );
	}

	public function test_refuses_what_is_not_a_calendar_and_who_may_not(): void {
		$this->assertSame( '', envelat_add_ics( 'x', 'javascript:alert(1)', '#000000' ) );
		$this->assertSame( '', envelat_add_ics( 'x', '', '#000000', 'no és un calendari' ) );
		$this->assertSame( '', envelat_add_ics( '', 'https://example.org/a.ics', '#000000' ) );
		wp_set_current_user( 0 );
		$this->assertSame( '', envelat_add_ics( 'x', 'https://example.org/a.ics', '#000000' ) );
	}

	public function test_can_be_removed(): void {
		$id = envelat_add_ics( 'Barri', '', '#336699', $this->ics() );
		envelat_remove_ics( $id );
		$this->assertSame( array(), $this->names() );
	}

	public function test_the_calendar_paints_holidays_celebrations_and_imported_days_apart(): void {
		envelat_apply_setup( array( 'calendars' => array( 'holidays_cat', 'social' ) ) );
		envelat_add_ics( 'Barri <x>', '', '#336699', $this->ics() );
		$html = envelat_calendar_view( array( 'month' => '2027-02' ) );
		$this->assertStringContainsString( 'envelat-observance envelat-imported" style="--envelat-o:#336699"', $html );
		$this->assertStringContainsString( 'envelat-observance envelat-celebration', $html );
		$this->assertStringContainsString( 'envelat-key', $html );
		$this->assertStringNotContainsString( 'Barri <x>', $html );
		$this->assertStringContainsString( 'class="envelat-holiday-day"', envelat_calendar_view( array( 'month' => '2027-01' ) ) );
	}
}
