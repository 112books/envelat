<?php
class VenueAccessTest extends Envelat_TestCase {

	public function test_only_editors_and_administrators_manage_venues(): void {
		$cap = get_post_type_object( 'envelat_venue' )->cap;
		foreach ( array( 'author' => false, 'contributor' => false, 'editor' => true, 'administrator' => true ) as $role => $allowed ) {
			$this->assertSame( $allowed, get_role( $role )->has_cap( $cap->publish_posts ), $role );
		}
	}
}
