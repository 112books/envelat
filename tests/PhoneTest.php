<?php
class PhoneTest extends Envelat_TestCase {

	public function test_numbers_get_the_prefix_of_the_country_unless_they_have_one(): void {
		envelat_apply_setup( array( 'holiday_country' => 'ES' ) );
		$this->assertSame( '+34', envelat_phone_prefix() );
		$this->assertSame( '+34 600 11 22 33', envelat_phone_format( '600 11 22 33' ) );
		$this->assertSame( '+33 1 23 45 67 89', envelat_phone_format( '+33 1 23 45 67 89' ) );
		$this->assertSame( '+44 20 7946 0000', envelat_phone_format( '0044 20 7946 0000' ) );
		$this->assertSame( '112', envelat_phone_format( '112' ), 'els curts no en porten' );
		$this->assertSame( '', envelat_phone_format( '  ' ) );
		envelat_apply_setup( array( 'holiday_country' => 'FR' ) );
		$this->assertSame( '+33 1 23 45 67 89', envelat_phone_format( '01 23 45 67 89' ), 'el zero nacional cau' );
		envelat_apply_setup( array( 'holiday_country' => 'IT' ) );
		$this->assertSame( '+39 06 1234 5678', envelat_phone_format( '06 1234 5678' ), 'a Itàlia el zero es marca' );
		envelat_apply_setup( array( 'holiday_country' => 'ES', 'phone_prefix' => '+54' ) );
		$this->assertSame( '+54 11 4000 0000', envelat_phone_format( '11 4000 0000' ), 'el triat mana' );
		envelat_apply_setup( array( 'phone_prefix' => '+999<b>' ) );
		$this->assertSame( '+34', envelat_phone_prefix(), 'un prefix inventat no val' );
	}

	public function test_the_organisation_phone_is_saved_international_and_the_page_offers_the_prefixes(): void {
		envelat_apply_setup( array( 'holiday_country' => 'ES', 'contact_phone' => '933 000 000' ) );
		$this->assertSame( '+34 933 000 000', envelat_setting( 'contact_phone' ) );
		ob_start();
		envelat_setup_page();
		$page = ob_get_clean();
		$this->assertStringContainsString( 'name="envelat[phone_prefix]"', $page );
		$this->assertStringContainsString( 'value="+376"', $page );
	}
}
