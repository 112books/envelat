<?php
class AgeTest extends Envelat_TestCase {

	private function saved( array $input ): int {
		$id = $this->event();
		envelat_save_fields( $id, array( 'start' => '2030-01-09T19:00' ) + $input );
		return $id;
	}

	public function test_age_and_company_rule_show_and_reach_search_engines(): void {
		$id   = $this->saved( array( 'age' => '6', 'accompanied' => '1' ) );
		$html = envelat_single_data( $id );
		$this->assertStringContainsString( 'Recommended from age 6', $html );
		$this->assertStringContainsString( 'Minors must always be accompanied by their legal guardians', $html );
		$this->assertStringContainsString( '"typicalAgeRange":"6-"', envelat_schema_script( $id ) );
		$this->assertStringContainsString( 'All ages', envelat_single_data( $this->saved( array( 'age' => '0' ) ) ) );
		$this->assertStringContainsString( 'Adults only', envelat_single_data( $this->saved( array( 'age' => '18' ) ) ) );
	}

	public function test_nothing_is_said_when_not_stated_or_invalid(): void {
		foreach ( array( array(), array( 'age' => '' ), array( 'age' => '7x' ) ) as $input ) {
			$id = $this->saved( $input );
			$this->assertStringNotContainsString( 'Recommended from', envelat_single_data( $id ) );
			$this->assertStringNotContainsString( 'typicalAgeRange', envelat_schema_script( $id ) );
		}
	}
}
