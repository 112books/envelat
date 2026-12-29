<?php
class OriginFilterTest extends Envelat_TestCase {

	public function test_the_filter_form_does_not_turn_the_front_page_into_an_archive(): void {
		$vars = array( 'envelat_type' => '', 'envelat_space' => 'sala' );
		$this->assertSame( $vars, apply_filters( 'request', $vars ), 'un enllaç d\'arxiu es queda com és' );
		$_GET = array( 'envelat_s' => '', 'envelat_type' => '', 'envelat_space' => 'sala' );
		$this->assertSame( array(), apply_filters( 'request', $vars ) );
		$this->assertSame( array( 'space' => 'sala' ), envelat_visitor_query(), 'el filtre es continua llegint' );
		$_GET = array();
	}

	public function test_visitors_can_filter_by_who_organises(): void {
		$own       = $this->event( array( 'envelat_start' => '2027-03-01 18:00', 'envelat_end' => '2027-03-01 20:00', 'envelat_until' => '2027-03-01 20:00' ), array( 'post_title' => 'Pròpia' ) );
		$asked     = static fn( $origin ) => array_column( envelat_events( array( 'from' => '2027-01-01', 'to' => '2027-12-31' ) + ( $origin ? array( 'origin' => $origin ) : array() ) ), 'id' );
		$this->assertStringNotContainsString( 'envelat_origin', envelat_filters_form(), 'sense entitats no hi ha res a triar' );
		$community = $this->event( array( 'envelat_start' => '2027-03-02 18:00', 'envelat_end' => '2027-03-02 20:00', 'envelat_until' => '2027-03-02 20:00', 'envelat_origin' => 'community' ), array( 'post_title' => 'Colla' ) );
		$this->assertStringContainsString( 'name="envelat_origin"', envelat_filters_form() );
		$this->assertEqualsCanonicalizing( array( $own, $community ), $asked( '' ) );
		$this->assertSame( array( $community ), $asked( 'community' ) );
		$this->assertSame( array( $own ), $asked( 'own' ) );
		$_GET = array( 'envelat_origin' => 'community' );
		$this->assertSame( array( 'origin' => 'community' ), envelat_visitor_query() );
		$_GET = array( 'envelat_origin' => 'hack' );
		$this->assertSame( array(), envelat_visitor_query() );
		$_GET = array();
	}
}
