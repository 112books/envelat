<?php
class RecurrenceTest extends PHPUnit\Framework\TestCase {

	private function weekly( array $extra = array() ): array {
		return $extra + array( 'freq' => 'weekly', 'interval' => 1 );
	}

	private function originals( string $start, array $rule, string $from, string $to ): array {
		return array_column( envelat_occurrences( $start, $start, $rule, $from, $to ), 'original' );
	}

	public function test_single_event_inside_and_outside_range(): void {
		$in = envelat_occurrences( '2027-01-09 19:00', '2027-01-09 21:00', array( 'freq' => '' ), '2027-01-01', '2027-01-31' );
		$this->assertSame( array( array( 'start' => '2027-01-09 19:00', 'end' => '2027-01-09 21:00', 'original' => '2027-01-09' ) ), $in );
		$this->assertSame( array(), envelat_occurrences( '2027-01-09 19:00', '2027-01-09 21:00', array( 'freq' => '' ), '2027-02-01', '2027-02-28' ) );
	}

	public function test_multi_day_event_overlapping_range_is_included(): void {
		$this->assertCount( 1, envelat_occurrences( '2027-01-30 10:00', '2027-02-02 20:00', array(), '2027-02-01', '2027-02-28' ) );
	}

	public function test_weekly_keeps_local_time_after_dst_change(): void {
		$r = envelat_occurrences( '2027-03-21 19:00', '2027-03-21 20:00', $this->weekly(), '2027-03-28', '2027-03-28' );
		$this->assertSame( '2027-03-28 19:00', $r[0]['start'] );
		$this->assertSame( '2027-03-28 20:00', $r[0]['end'] );
	}

	public function test_weekly_interval(): void {
		$this->assertSame( array( '2027-01-04', '2027-01-18' ), $this->originals( '2027-01-04 19:00', $this->weekly( array( 'interval' => 2 ) ), '2027-01-01', '2027-01-31' ) );
	}

	public function test_monthly_on_31st_skips_short_months(): void {
		$rule = array( 'freq' => 'monthly', 'interval' => 1 );
		$this->assertSame( array( '2027-01-31', '2027-03-31' ), $this->originals( '2027-01-31 18:00', $rule, '2027-01-01', '2027-04-30' ) );
	}

	public function test_yearly_on_leap_day_only_in_leap_years(): void {
		$rule = array( 'freq' => 'yearly', 'interval' => 1 );
		$this->assertSame( array( '2028-02-29', '2032-02-29' ), $this->originals( '2028-02-29 18:00', $rule, '2028-01-01', '2033-12-31' ) );
	}

	public function test_cancelled_exception(): void {
		$rule = $this->weekly( array( 'except' => array( '2027-01-11' => null ) ) );
		$this->assertSame( array( '2027-01-04', '2027-01-18' ), $this->originals( '2027-01-04 19:00', $rule, '2027-01-01', '2027-01-18' ) );
	}

	public function test_moved_exception_uses_new_time_and_new_date_for_range(): void {
		$rule = $this->weekly( array( 'except' => array( '2027-01-11' => array( 'start' => '2027-02-02 20:00', 'end' => '2027-02-02 22:00' ) ) ) );
		$this->assertSame( array( '2027-01-04' ), $this->originals( '2027-01-04 19:00', $rule, '2027-01-01', '2027-01-12' ) );
		$r = envelat_occurrences( '2027-01-04 19:00', '2027-01-04 21:00', $rule, '2027-02-02', '2027-02-02' );
		$this->assertSame( array( array( 'start' => '2027-02-02 20:00', 'end' => '2027-02-02 22:00', 'original' => '2027-01-11' ) ), $r );
	}

	public function test_exception_for_a_date_outside_the_rule_is_ignored(): void {
		$rule = $this->weekly( array( 'except' => array( '2027-01-12' => array( 'start' => '2027-01-13 19:00', 'end' => '2027-01-13 20:00' ) ) ) );
		$this->assertSame( array( '2027-01-04', '2027-01-11' ), $this->originals( '2027-01-04 19:00', $rule, '2027-01-01', '2027-01-17' ) );
	}

	public function test_without_until_is_capped_at_500(): void {
		$this->assertCount( 500, envelat_occurrences( '2027-01-04 19:00', '2027-01-04 20:00', $this->weekly(), '2027-01-01', '2126-12-31' ) );
	}

	public function test_cap_counts_only_results_not_past_repetitions(): void {
		$this->assertSame( array( '2040-01-02' ), $this->originals( '2020-01-06 19:00', $this->weekly(), '2040-01-02', '2040-01-02' ) );
	}

	public function test_until_is_inclusive_and_last_end(): void {
		$rule = $this->weekly( array( 'until' => '2027-01-18' ) );
		$this->assertSame( array( '2027-01-04', '2027-01-11', '2027-01-18' ), $this->originals( '2027-01-04 19:00', $rule, '2027-01-01', '2027-12-31' ) );
		$this->assertSame( '2027-01-18 21:00', envelat_last_end( '2027-01-04 19:00', '2027-01-04 21:00', $rule ) );
		$this->assertSame( '9999-12-31 23:59', envelat_last_end( '2027-01-04 19:00', '2027-01-04 21:00', $this->weekly() ) );
		$this->assertSame( '2027-01-04 21:00', envelat_last_end( '2027-01-04 19:00', '2027-01-04 21:00', array( 'freq' => '' ) ) );
	}

	public function test_last_end_includes_moved_date(): void {
		$rule = $this->weekly( array( 'until' => '2027-01-11', 'except' => array( '2027-01-11' => array( 'start' => '2027-03-01 19:00', 'end' => '2027-03-01 21:00' ) ) ) );
		$this->assertSame( '2027-03-01 21:00', envelat_last_end( '2027-01-04 19:00', '2027-01-04 21:00', $rule ) );
	}

	public function test_invalid_start_gives_nothing(): void {
		$this->assertSame( array(), envelat_occurrences( '', '', $this->weekly(), '2027-01-01', '2027-12-31' ) );
	}
}
