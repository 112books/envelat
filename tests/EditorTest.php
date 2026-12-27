<?php
class EditorTest extends Envelat_TestCase {

	private function save( array $input, ?int $id = null ): int {
		$id ??= $this->event();
		envelat_save_fields( $id, $input );
		return $id;
	}

	private function meta( int $id, string $key ) {
		return get_post_meta( $id, $key, true );
	}

	public function test_saves_dates_from_datetime_local_inputs(): void {
		$id = $this->save( array( 'start' => '2027-01-09T19:00', 'end' => '2027-01-09T21:00' ) );
		$this->assertSame( '2027-01-09 19:00', $this->meta( $id, 'envelat_start' ) );
		$this->assertSame( '2027-01-09 21:00', $this->meta( $id, 'envelat_end' ) );
		$this->assertSame( '2027-01-09 21:00', $this->meta( $id, 'envelat_until' ) );
	}

	public function test_empty_or_earlier_end_becomes_start(): void {
		foreach ( array( '', '2027-01-09T10:00', 'demà' ) as $end ) {
			$id = $this->save( array( 'start' => '2027-01-09T19:00', 'end' => $end ) );
			$this->assertSame( '2027-01-09 19:00', $this->meta( $id, 'envelat_end' ), $end );
		}
	}

	public function test_malformed_start_keeps_previous_dates(): void {
		$id = $this->save( array( 'start' => '2027-01-09T19:00' ) );
		$this->save( array( 'start' => '2027-13-45T99:00' ), $id );
		$this->assertSame( '2027-01-09 19:00', $this->meta( $id, 'envelat_start' ) );
	}

	public function test_cleared_start_removes_dates(): void {
		$id = $this->save( array( 'start' => '2027-01-09T19:00' ) );
		$this->save( array( 'start' => '' ), $id );
		$this->assertSame( '', $this->meta( $id, 'envelat_start' ) );
		$this->assertSame( '', $this->meta( $id, 'envelat_until' ) );
	}

	public function test_dangerous_links_are_dropped(): void {
		$id = $this->save( array( 'links' => array(
			array( 'kind' => 'tickets', 'url' => 'javascript:alert(1)' ),
			array( 'kind' => 'bogus', 'url' => 'https://example.org/a?b=1&c=2' ),
			array( 'kind' => 'web', 'url' => '' ),
		) ) );
		$this->assertSame( array( array( 'kind' => 'web', 'url' => 'https://example.org/a?b=1&c=2' ) ), $this->meta( $id, 'envelat_links' ) );
	}

	public function test_text_fields_are_stripped_and_keep_accents_and_quotes(): void {
		$id = $this->save( array( 'price' => '<script>x()</script>5 €, "soci"', 'venue_text' => "Plaça de l'Om \\ 2" ) );
		$this->assertSame( '5 €, "soci"', $this->meta( $id, 'envelat_price' ) );
		$this->assertSame( "Plaça de l'Om \\ 2", $this->meta( $id, 'envelat_venue_text' ) );
	}

	public function test_until_with_and_without_repetition(): void {
		$base = array( 'start' => '2027-01-04T19:00', 'end' => '2027-01-04T21:00' );
		$id   = $this->save( $base + array( 'repeat' => array( 'freq' => 'weekly', 'interval' => '1', 'until' => '' ) ) );
		$this->assertSame( '9999-12-31 23:59', $this->meta( $id, 'envelat_until' ) );
		$this->save( $base + array( 'repeat' => array( 'freq' => 'weekly', 'interval' => '1', 'until' => '2027-01-18' ) ), $id );
		$this->assertSame( '2027-01-18 21:00', $this->meta( $id, 'envelat_until' ) );
		$this->save( $base + array( 'repeat' => array( 'freq' => '' ) ), $id );
		$this->assertSame( '2027-01-04 21:00', $this->meta( $id, 'envelat_until' ) );
	}

	public function test_exceptions_cancel_and_move(): void {
		$id = $this->save( array( 'start' => '2027-01-04T19:00', 'repeat' => array(
			'freq'   => 'weekly',
			'except' => array(
				array( 'date' => '2027-01-11', 'start' => '', 'end' => '' ),
				array( 'date' => '2027-01-18', 'start' => '2027-01-19T20:00', 'end' => '' ),
				array( 'date' => '', 'start' => '2027-01-19T20:00' ),
				array( 'date' => '2027-99-99' ),
			),
		) ) );
		$this->assertSame(
			array( '2027-01-11' => null, '2027-01-18' => array( 'start' => '2027-01-19 20:00', 'end' => '2027-01-19 20:00' ) ),
			$this->meta( $id, 'envelat_repeat' )['except']
		);
	}

	public function test_missing_on_empty_event(): void {
		$this->assertSame( array( 'date', 'space', 'type', 'image' ), envelat_missing( $this->event() ) );
	}

	public function test_missing_with_external_venue_and_date(): void {
		$id = $this->save( array( 'start' => '2027-01-09T19:00', 'venue_text' => 'Plaça' ) );
		wp_set_object_terms( $id, 'music', 'envelat_type' );
		$this->assertSame( array( 'image' ), envelat_missing( $id ) );
	}

	public function test_user_without_permission_saves_nothing(): void {
		$id   = $this->event();
		$user = wp_insert_user( array( 'user_login' => 'sub' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) );
		wp_set_current_user( $user );
		envelat_save_fields( $id, array( 'start' => '2027-01-09T19:00', 'price' => '5' ) );
		$this->assertSame( '', $this->meta( $id, 'envelat_start' ) );
		$this->assertSame( '', $this->meta( $id, 'envelat_price' ) );
	}

	public function test_form_post_needs_a_nonce(): void {
		$id    = $this->event();
		$_POST = array( 'envelat' => array( 'price' => '5' ) );
		envelat_save_post( $id );
		$this->assertSame( '', $this->meta( $id, 'envelat_price' ) );
		$_POST['envelat_nonce'] = wp_create_nonce( 'envelat_save' );
		envelat_save_post( $id );
		$this->assertSame( '5', $this->meta( $id, 'envelat_price' ) );
		$_POST = array();
	}

	public function test_meta_box_shows_saved_values_escaped(): void {
		$id = $this->save( array( 'start' => '2027-01-09T19:00', 'venue_text' => 'A "B" <' ) );
		ob_start();
		envelat_meta_box( get_post( $id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'value="2027-01-09T19:00"', $html );
		$this->assertStringContainsString( 'value="A &quot;B&quot; &lt;"', $html );
		$this->assertStringContainsString( '1600 x 1000 px', $html );
		$this->assertStringContainsString( 'name="envelat[repeat][except][0][date]"', $html );
	}
}
