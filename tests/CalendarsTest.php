<?php
class CalendarsTest extends Envelat_TestCase {

	private function names( string $from, string $to ): array {
		return array_column( envelat_observances( $from, $to ), 'name', 'date' );
	}

	public function test_nothing_is_shown_until_a_calendar_is_activated(): void {
		$this->assertSame( array(), envelat_observances( '2027-01-01', '2027-12-31' ) );
	}

	public function test_fixed_easter_and_weekday_days(): void {
		envelat_apply_setup( array( 'calendars' => array( 'holidays_cat', 'culture', 'popular', 'nope' ) ) );
		$this->assertSame( array( 'holidays_cat', 'culture', 'popular' ), envelat_setting( 'calendars' ) );
		$days = $this->names( '2027-01-01', '2027-12-31' );
		$this->assertArrayHasKey( '2027-03-26', $days ); // Divendres Sant.
		$this->assertArrayHasKey( '2027-02-09', $days ); // Carnaval.
		$this->assertArrayHasKey( '2027-04-25', $days ); // Darrer diumenge d'abril.
	}

	public function test_only_the_asked_range_across_years_and_in_order(): void {
		envelat_apply_setup( array( 'calendars' => array( 'social' ) ) );
		$dates = array_column( envelat_observances( '2027-12-01', '2028-03-31' ), 'date' );
		$this->assertSame( '2027-12-03', $dates[0] );
		$this->assertContains( '2028-03-08', $dates );
		$sorted = $dates;
		sort( $sorted );
		$this->assertSame( $sorted, $dates );
	}

	public function test_own_days_every_year_or_one_year_and_bad_lines_ignored(): void {
		envelat_apply_setup( array( 'custom_days' => "09-24 | La Mercè\n2027-05-17 | Segona Pasqua\n13-40 | res\nsense data\n10-01 |" ) );
		$this->assertSame( array( '2027-05-17' => 'Segona Pasqua', '2027-09-24' => 'La Mercè' ), $this->names( '2027-01-01', '2027-12-31' ) );
		$this->assertSame( array( '2028-09-24' => 'La Mercè' ), $this->names( '2028-01-01', '2028-12-31' ) );
	}

	public function test_unchecking_all_calendars_turns_them_off(): void {
		envelat_apply_setup( array( 'calendars' => array( 'social' ) ) );
		envelat_apply_setup( array( 'org_name' => 'x', 'calendars' => array( '' ) ) );
		$this->assertSame( array(), envelat_setting( 'calendars' ) );
	}
}
