<?php
class SplitTest extends Envelat_TestCase {

	private function weekly(): int {
		$id = $this->event( array(), array( 'post_title' => 'Taller', 'post_content' => 'Text' ) );
		envelat_save_fields( $id, array( 'start' => '2027-01-04 18:00', 'end' => '2027-01-04 19:30', 'price' => '5 €', 'repeat' => array( 'freq' => 'weekly', 'until' => '2027-01-31', 'except' => array( array( 'date' => '2027-01-11' ), array( 'date' => '2027-01-25' ) ) ) ) );
		wp_set_object_terms( $id, envelat_ensure_term( 'Aula', 'envelat_space' ), 'envelat_space' );
		update_post_meta( $id, 'envelat_people', array( 7 ) );
		return $id;
	}

	private function dates( int $id ): array {
		return array_column( envelat_events( array( 'event' => $id, 'from' => '2027-01-01', 'to' => '2027-12-31' ) ), 'start' );
	}

	public function test_splits_the_series_keeping_the_past_as_it_was(): void {
		$old   = $this->weekly();
		$heard = array();
		add_action( 'envelat_series_split', static function ( ...$args ) use ( &$heard ) { $heard = $args; }, 10, 3 );
		$new = envelat_split_series( $old, '2027-01-18' );
		$this->assertGreaterThan( 0, $new );
		$this->assertSame( array( '2027-01-04 18:00' ), $this->dates( $old ) );
		$this->assertSame( array( '2027-01-18 18:00' ), $this->dates( $new ) );
		$this->assertSame( '2027-01-18 19:30', get_post_meta( $new, 'envelat_end', true ) );
		$this->assertSame( 'publish', get_post_status( $new ) );
		$this->assertSame( 'Text', get_post( $new )->post_content );
		$this->assertSame( '5 €', get_post_meta( $new, 'envelat_price', true ) );
		$this->assertSame( array( 7 ), get_post_meta( $new, 'envelat_people', true ) );
		$this->assertTrue( has_term( 'Aula', 'envelat_space', $new ) );
		$this->assertSame( array( '2027-01-25' ), array_keys( get_post_meta( $new, 'envelat_repeat', true )['except'] ) );
		$this->assertSame( array( $old, $new, '2027-01-18' ), $heard );
	}

	public function test_only_splits_on_a_later_session_of_a_repeating_event(): void {
		$old = $this->weekly();
		foreach ( array( '2027-01-04', '2027-01-19', '2027-01-11', '2028-01-03', 'res' ) as $date ) {
			$this->assertSame( 0, envelat_split_series( $old, $date ), $date );
		}
		$this->assertSame( 0, envelat_split_series( $this->event( array( 'envelat_start' => '2027-01-09 19:00' ) ), '2027-01-09' ) );
		wp_set_current_user( 0 );
		$this->assertSame( 0, envelat_split_series( $old, '2027-01-18' ) );
	}

	public function test_saving_with_a_split_date_does_it_once(): void {
		$old   = $this->weekly();
		$_POST = array( 'envelat_nonce' => wp_create_nonce( 'envelat_save' ), 'envelat' => wp_slash( array( 'start' => '2027-01-04 18:00', 'end' => '2027-01-04 19:30', 'split_from' => '2027-01-18', 'repeat' => array( 'freq' => 'weekly', 'until' => '2027-01-31' ) ) ) );
		envelat_save_post( $old );
		$_POST = array();
		$this->assertCount( 2, get_posts( array( 'post_type' => 'envelat_event', 'numberposts' => -1 ) ) );
		$this->assertSame( '2027-01-17', get_post_meta( $old, 'envelat_repeat', true )['until'] );
	}

	public function test_saving_the_same_stale_form_again_changes_nothing(): void {
		$old  = $this->weekly();
		$form = array( 'start' => '2027-01-04 18:00', 'end' => '2027-01-04 19:30', 'split_from' => '2027-01-18', 'repeat' => array( 'freq' => 'weekly', 'until' => '2027-01-31' ) );
		// L'editor de blocs no refresca la caixa: torna a enviar els valors d'abans de partir.
		foreach ( array( 1, 2, 3 ) as $time ) {
			$_POST = array( 'envelat_nonce' => wp_create_nonce( 'envelat_save' ), 'envelat' => wp_slash( $form ) );
			envelat_save_post( $old );
		}
		unset( $form['split_from'] );
		$_POST = array( 'envelat_nonce' => wp_create_nonce( 'envelat_save' ), 'envelat' => wp_slash( $form ) );
		envelat_save_post( $old );
		$_POST = array();
		$this->assertCount( 2, get_posts( array( 'post_type' => 'envelat_event', 'numberposts' => -1 ) ) );
		$this->assertSame( '2027-01-17', get_post_meta( $old, 'envelat_repeat', true )['until'] );
	}

	public function test_a_copy_can_be_made_longer_than_where_the_original_was_cut(): void {
		$new = envelat_split_series( $this->weekly(), '2027-01-18' );
		envelat_save_fields( $new, array( 'start' => '2027-01-18 18:00', 'repeat' => array( 'freq' => 'weekly', 'until' => '2027-03-31' ) ) );
		$this->assertSame( '2027-03-31', get_post_meta( $new, 'envelat_repeat', true )['until'] );
	}
}
