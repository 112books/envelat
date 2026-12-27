<?php
class DataTest extends Envelat_TestCase {

	public function test_registers_types(): void {
		$this->assertTrue( post_type_exists( 'envelat_event' ) );
		$this->assertTrue( taxonomy_exists( 'envelat_type' ) );
		$this->assertTrue( taxonomy_exists( 'envelat_space' ) );
		$this->assertTrue( registered_meta_key_exists( 'post', 'envelat_start', 'envelat_event' ) );
	}

	public function test_registers_all_fields(): void {
		foreach ( array( 'envelat_start', 'envelat_end', 'envelat_venue_text', 'envelat_price', 'envelat_links', 'envelat_repeat', 'envelat_until' ) as $key ) {
			$this->assertTrue( registered_meta_key_exists( 'post', $key, 'envelat_event' ), $key );
		}
		$this->assertTrue( registered_meta_key_exists( 'term', 'envelat_color', 'envelat_type' ) );
	}
}
