<?php
class QueryTest extends Envelat_TestCase {

	private function at( string $start, array $meta = array(), array $post = array() ): int {
		return $this->event(
			$meta + array( 'envelat_start' => $start, 'envelat_end' => $start, 'envelat_until' => $start ),
			$post
		);
	}

	private function weekly( string $start ): int {
		return $this->at( $start, array( 'envelat_repeat' => array( 'freq' => 'weekly', 'interval' => 1 ), 'envelat_until' => '9999-12-31 23:59' ) );
	}

	public function test_weekly_gives_four_occurrences_in_four_weeks(): void {
		$id = $this->weekly( '2027-01-04 19:00' );
		$r  = envelat_events( array( 'from' => '2027-01-04', 'to' => '2027-01-31' ) );
		$this->assertCount( 4, $r );
		$this->assertSame( array( 'id' => $id, 'start' => '2027-01-04 19:00', 'end' => '2027-01-04 19:00', 'original' => '2027-01-04' ), $r[0] );
	}

	public function test_desc_order_and_limit(): void {
		$this->at( '2027-01-01 10:00' );
		$this->at( '2027-01-02 10:00' );
		$this->at( '2027-01-03 10:00' );
		$r = envelat_events( array( 'from' => '2027-01-01', 'to' => '2027-01-31', 'order' => 'DESC', 'limit' => 2 ) );
		$this->assertSame( array( '2027-01-03 10:00', '2027-01-02 10:00' ), array_column( $r, 'start' ) );
	}

	public function test_filters_by_type_and_space(): void {
		$music = $this->at( '2027-01-01 10:00' );
		$other = $this->at( '2027-01-02 10:00' );
		wp_set_object_terms( $music, 'music', 'envelat_type' );
		wp_set_object_terms( $other, 'hall', 'envelat_space' );
		$range = array( 'from' => '2027-01-01', 'to' => '2027-01-31' );
		$this->assertSame( array( $music ), array_column( envelat_events( $range + array( 'type' => 'music' ) ), 'id' ) );
		$this->assertSame( array( $other ), array_column( envelat_events( $range + array( 'space' => 'hall' ) ), 'id' ) );
		$this->assertSame( array(), envelat_events( $range + array( 'type' => 'nothing' ) ) );
	}

	public function test_drafts_and_passwords_are_excluded(): void {
		$this->at( '2027-01-01 10:00', array(), array( 'post_status' => 'draft' ) );
		$this->at( '2027-01-02 10:00', array(), array( 'post_password' => 'x' ) );
		$this->assertSame( array(), envelat_events( array( 'from' => '2027-01-01', 'to' => '2027-01-31' ) ) );
	}

	public function test_endless_repetition_appears_years_later(): void {
		$this->weekly( '2020-01-06 19:00' );
		$this->assertCount( 1, envelat_events( array( 'from' => '2030-01-07', 'to' => '2030-01-13' ) ) );
	}

	public function test_without_range_it_is_bounded(): void {
		$this->weekly( '2027-01-04 19:00' );
		$this->assertCount( 100, envelat_events( array() ) );
	}
}
