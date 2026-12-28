<?php
class MovingDateTest extends Envelat_TestCase {

	private function dates( string $start, string $freq, string $by, string $to ): array {
		return array_column( envelat_occurrences( $start, $start, array( 'freq' => $freq, 'by' => $by ), '2027-01-01', $to ), 'original' );
	}

	public function test_last_sunday_of_april(): void {
		$this->assertSame( array( '2027-04-25', '2028-04-30', '2029-04-29' ), $this->dates( '2027-04-25 11:00', 'yearly', 'last', '2029-12-31' ) );
	}

	public function test_second_saturday_of_each_month(): void {
		$this->assertSame( array( '2027-01-09', '2027-02-13', '2027-03-13' ), $this->dates( '2027-01-09 11:00', 'monthly', 'nth', '2027-03-31' ) );
	}

	public function test_a_fifth_weekday_is_skipped_when_the_month_has_none(): void {
		$this->assertSame( array( '2027-01-31', '2027-05-30' ), $this->dates( '2027-01-31 11:00', 'monthly', 'nth', '2027-05-31' ) );
	}

	public function test_nearest_saturday_to_the_date(): void {
		$this->assertSame( array( '2027-06-26', '2028-06-24', '2029-06-23' ), $this->dates( '2027-06-26 11:00', 'yearly', 'near', '2029-12-31' ) );
	}

	public function test_carnival_follows_easter(): void {
		$this->assertSame( array( '2027-02-09', '2028-02-29' ), $this->dates( '2027-02-09 17:00', 'yearly', 'easter', '2028-12-31' ) );
	}

	public function test_easter_rule_is_ignored_unless_yearly(): void {
		$this->assertSame( array( '2027-02-09', '2027-03-09' ), $this->dates( '2027-02-09 17:00', 'monthly', 'easter', '2027-03-31' ) );
	}

	public function test_the_rule_is_saved_and_unknown_values_are_dropped(): void {
		$this->assertSame( 'last', envelat_clean_repeat( array( 'freq' => 'yearly', 'by' => 'last' ) )['by'] );
		$this->assertSame( '', envelat_clean_repeat( array( 'freq' => 'yearly', 'by' => 'x' ) )['by'] );
	}
}
