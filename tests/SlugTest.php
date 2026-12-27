<?php
class SlugTest extends Envelat_TestCase {

	public function test_space_address_uses_the_saved_language_without_warnings(): void {
		delete_option( 'envelat_slugs' );
		envelat_slugs();
		update_option( 'envelat_slugs', array( 'events' => 'events', 'type' => 'tipus', 'space' => 'espai' ) );
		envelat_register_data();
		$this->assertSame( 'espai', get_taxonomy( 'envelat_space' )->rewrite['slug'] );
		delete_option( 'envelat_slugs' );
		envelat_register_data();
	}
}
