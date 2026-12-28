<?php
class OfferTest extends Envelat_TestCase {

	public function test_offers_have_the_fields_search_engines_ask_for(): void {
		$html = envelat_schema_script( $this->event( array( 'envelat_start' => '2027-01-09 19:00', 'envelat_price' => '8 €' ) ) );
		foreach ( array( '"endDate"', '"availability"', '"validFrom"' ) as $field ) {
			$this->assertStringContainsString( $field, $html );
		}
	}
}
