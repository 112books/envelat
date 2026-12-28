<?php
class RelatedPromoTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'envelat_settings' );
		foreach ( get_posts( array( 'post_type' => 'envelat_event', 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) {
			wp_delete_post( $post->ID, true );
		}
	}

	private function acte( string $title, int $days, array $types = array(), array $tags = array(), string $age = '' ): int {
		$day = current_datetime()->modify( "$days days" )->format( 'Y-m-d' );
		$id  = $this->event( array( 'envelat_start' => "$day 19:00", 'envelat_end' => "$day 20:00", 'envelat_until' => "$day 20:00", 'envelat_age' => $age ), array( 'post_title' => $title ) );
		wp_set_object_terms( $id, $types, 'envelat_type' );
		wp_set_object_terms( $id, $tags, 'envelat_tag' );
		return $id;
	}

	public function test_the_closest_ones_by_type_tags_and_age_come_first(): void {
		$me = $this->acte( 'Jo', 5, array( 'Música' ), array( 'família' ), '6' );
		$this->acte( 'Res', 2 );
		$this->acte( 'Mateix tipus', 9, array( 'Música' ) );
		$this->acte( 'Tot', 20, array( 'Música' ), array( 'família' ), '6' );
		$this->acte( 'Etiqueta', 3, array(), array( 'família' ) );
		$this->acte( 'Passat', -5, array( 'Música' ), array( 'família' ) );
		$titles = array_map( static fn( $event ) => get_the_title( $event['id'] ), envelat_related( $me ) );
		$this->assertSame( array( 'Tot', 'Mateix tipus', 'Etiqueta' ), $titles );
		$this->assertStringContainsString( 'envelat-related', envelat_single_data( $me ) );
		envelat_apply_setup( array( 'related_off' => '1' ) );
		$this->assertStringNotContainsString( 'envelat-related', envelat_single_data( $me ) );
	}

	public function test_no_suggestions_while_there_are_few_events(): void {
		$me = $this->acte( 'Jo', 5, array( 'Música' ) );
		$this->acte( 'Un', 6, array( 'Música' ) );
		$this->assertSame( array(), envelat_related( $me ) );
	}

	public function test_the_notice_shows_only_between_its_dates_and_is_escaped(): void {
		$today = current_datetime()->format( 'Y-m-d' );
		$this->assertSame( '', envelat_promo_html() );
		envelat_apply_setup( array( 'promo_text' => 'Últimes entrades <script>x</script>', 'promo_link' => 'https://example.org/e', 'promo_from' => $today, 'promo_until' => $today ) );
		$html = envelat_promo_html();
		$this->assertStringContainsString( 'Últimes entrades', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( 'href="https://example.org/e"', $html );
		$this->assertStringContainsString( 'data-envelat-promo-close', $html );
		envelat_apply_setup( array( 'promo_text' => 'x', 'promo_from' => '', 'promo_until' => '2000-01-01' ) );
		$this->assertSame( '', envelat_promo_html() );
		envelat_apply_setup( array( 'promo_text' => 'x', 'promo_from' => '2999-01-01', 'promo_until' => '' ) );
		$this->assertSame( '', envelat_promo_html() );
		envelat_apply_setup( array( 'promo_text' => 'x', 'promo_link' => 'javascript:alert(1)', 'promo_from' => '', 'promo_until' => '' ) );
		$this->assertStringNotContainsString( 'javascript:', envelat_promo_html() );
	}
}
