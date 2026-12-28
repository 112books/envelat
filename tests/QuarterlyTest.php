<?php
class QuarterlyTest extends Envelat_TestCase {

	public function test_quarterly_repeats_every_three_months_and_skips_missing_days(): void {
		$dates = array_column( envelat_occurrences( '2027-01-31 19:00', '2027-01-31 21:00', array( 'freq' => 'quarterly' ), '2027-01-01', '2028-01-31' ), 'original' );
		// Abril no té dia 31.
		$this->assertSame( array( '2027-01-31', '2027-07-31', '2027-10-31', '2028-01-31' ), $dates );
	}

	public function test_quarterly_is_kept_on_save_and_has_an_end(): void {
		$event = $this->event();
		envelat_save_fields( $event, array( 'start' => '2027-01-10 19:00', 'repeat' => array( 'freq' => 'quarterly', 'until' => '2027-08-01' ) ) );
		$this->assertSame( 'quarterly', get_post_meta( $event, 'envelat_repeat', true )['freq'] );
		$this->assertSame( '2027-07-10 19:00', get_post_meta( $event, 'envelat_until', true ) );
	}
}
