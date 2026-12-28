<?php
class ContactTest extends Envelat_TestCase {

	public function test_an_email_a_phone_or_an_address_become_a_link(): void {
		foreach ( array(
			'reserves@example.org'        => 'href="mailto:reserves@example.org"',
			'930 00 00 00'                => 'href="tel:930000000"',
			'+34 930-000-000'             => 'href="tel:+34930000000"',
			'https://example.org/formulari' => 'href="https://example.org/formulari"',
		) as $value => $href ) {
			$this->assertStringContainsString( $href, envelat_request_link( $value ), $value );
		}
	}

	public function test_anything_else_is_not_linked(): void {
		foreach ( array( '', 'javascript:alert(1)', 'pregunteu a consergeria', 'data:text/html,x' ) as $value ) {
			$this->assertSame( '', envelat_request_link( $value ), $value );
		}
	}

	public function test_the_parking_row_offers_to_request_it(): void {
		$venue = envelat_ensure_venue( 'Contacte' );
		envelat_save_venue( $venue, array( 'car_parking' => 'no', 'car_parking_contact' => 'reserves@example.org' ) );
		$this->assertStringContainsString( 'Request it', envelat_transport_html( $venue ) );
		$this->assertStringContainsString( 'mailto:reserves@example.org', envelat_transport_html( $venue ) );
	}
}
