<?php
class VisitorTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		$_GET = array();
		delete_option( 'envelat_import_map' );
		delete_option( 'envelat_import_failed' );
	}

	protected function tearDown(): void {
		$_GET = array();
	}

	private function at( string $start, string $end, array $post = array() ): int {
		return $this->event( array( 'envelat_start' => $start, 'envelat_end' => $end, 'envelat_until' => $end ), $post );
	}

	private function soon( int $days, string $time = '10:00' ): string {
		return current_datetime()->modify( "$days days" )->format( 'Y-m-d' ) . " $time";
	}

	public function test_list_says_until_when_a_multi_day_event_lasts(): void {
		$this->at( $this->soon( -3 ), $this->soon( 5 ), array( 'post_title' => 'Exposició' ) );
		$this->at( $this->soon( 2 ), $this->soon( 2, '12:00' ), array( 'post_title' => 'Curt' ) );
		$html = do_shortcode( '[envelat_list]' );
		$this->assertSame( 1, substr_count( $html, 'Until ' ) );
		$this->assertStringContainsString( 'Exposició', $html );
	}

	public function test_calendar_shows_later_days_of_an_event_compactly(): void {
		$this->at( '2027-01-09 10:00', '2027-01-11 20:00', array( 'post_title' => 'Fira' ) );
		$html = do_shortcode( '[envelat_calendar month="2027-01"]' );
		$this->assertSame( 2, substr_count( $html, 'envelat-cont' ) );
		$this->assertSame( 1, substr_count( $html, '<b>10:00 am</b>' ) );
	}

	public function test_day_link_of_an_event_from_the_previous_month_has_a_target(): void {
		$this->at( '2026-12-30 10:00', '2027-01-02 20:00' );
		$html = do_shortcode( '[envelat_calendar month="2027-01"]' );
		$this->assertStringContainsString( 'href="#envelat-2027-01-01"', $html );
		$this->assertStringContainsString( 'id="envelat-2027-01-01"', $html );
	}

	public function test_filters_are_off_unless_asked(): void {
		$this->assertStringNotContainsString( '<form', do_shortcode( '[envelat_list]' ) );
		$this->assertStringNotContainsString( '<form', do_shortcode( '[envelat_calendar]' ) );
		$html = do_shortcode( '[envelat_list filters="yes"]' );
		$this->assertStringContainsString( 'name="envelat_s"', $html );
		$this->assertStringContainsString( 'role="search"', $html );
	}

	public function test_search_and_filter_by_the_visitor(): void {
		$a = $this->at( $this->soon( 2 ), $this->soon( 2 ), array( 'post_title' => 'Jazz al pati' ) );
		$this->at( $this->soon( 3 ), $this->soon( 3 ), array( 'post_title' => 'Teatre' ) );
		wp_set_object_terms( $a, 'music', 'envelat_type' );
		wp_set_object_terms( $a, 'hall', 'envelat_space' );
		foreach ( array( array( 'envelat_s' => 'jazz' ), array( 'envelat_type' => 'music' ), array( 'envelat_space' => 'hall' ) ) as $query ) {
			$_GET = $query;
			$html = do_shortcode( '[envelat_list filters="yes"]' );
			$this->assertStringContainsString( 'Jazz al pati', $html, key( $query ) );
			$this->assertStringNotContainsString( '>Teatre</a>', $html, key( $query ) );
		}
		$_GET = array( 'envelat_s' => 'jazz' );
		$this->assertStringContainsString( '>Teatre</a>', do_shortcode( '[envelat_list]' ), 'sense filtres, la llista no canvia' );
	}

	public function test_search_text_is_escaped_and_arrays_ignored(): void {
		$_GET = array( 'envelat_s' => wp_slash( '"><script>x()</script>' ) );
		$this->assertStringNotContainsString( '<script>x', do_shortcode( '[envelat_list filters="yes"]' ) );
		$_GET = array( 'envelat_s' => array( 'a' ), 'envelat_type' => array( 'b' ) );
		$this->assertStringContainsString( 'envelat', do_shortcode( '[envelat_list filters="yes"]' ) );
	}

	public function test_archive_line_has_date_place_and_price(): void {
		$id = $this->at( '2027-01-09 19:00', '2027-01-09 21:00' );
		update_post_meta( $id, 'envelat_venue_text', 'Sala <x>' );
		$line = envelat_archive_line( $id );
		$this->assertStringContainsString( 'January 9, 2027', $line );
		$this->assertStringContainsString( 'Free', $line );
		$this->assertStringNotContainsString( '<x>', $line );
		$this->assertSame( '', envelat_archive_line( $this->event() ) );
	}

	public function test_import_can_rename_merge_and_drop_categories(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'" );
		$id = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'post_title' => 'A' ) );
		update_post_meta( $id, '_EventStartDate', '2027-01-09 19:00:00' );
		foreach ( array( 'CONCERT', 'MUSICA EN DIRECTE', 'INTERN' ) as $name ) {
			$wpdb->insert( $wpdb->terms, array( 'name' => $name, 'slug' => sanitize_title( $name ) ) );
			$wpdb->insert( $wpdb->term_taxonomy, array( 'term_id' => $wpdb->insert_id, 'taxonomy' => 'tribe_events_cat', 'description' => '' ) );
			$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $id, 'term_taxonomy_id' => $wpdb->insert_id ) );
		}
		$categories = envelat_import_categories();
		$this->assertSame( array( 'CONCERT' => 1, 'INTERN' => 1, 'MUSICA EN DIRECTE' => 1 ), $categories );
		envelat_import_save_map( array( 'CONCERT' => 'Música', 'MUSICA EN DIRECTE' => 'Música', 'INTERN' => '' ) );
		envelat_import_run();
		$copy = get_posts( array( 'post_type' => 'envelat_event', 'post_status' => 'any' ) )[0];
		$this->assertSame( array( 'Música' ), wp_list_pluck( get_the_terms( $copy->ID, 'envelat_type' ), 'name' ) );
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'" );
	}

	public function test_repetition_fields_are_folded_until_used(): void {
		$box = function ( int $id ) {
			ob_start();
			envelat_meta_box( get_post( $id ) );
			return ob_get_clean();
		};
		$id = $this->event();
		$this->assertStringContainsString( '<details class="envelat-repeat">', $box( $id ) );
		envelat_save_fields( $id, array( 'start' => '2027-01-09T19:00', 'repeat' => array( 'freq' => 'weekly' ) ) );
		$this->assertStringContainsString( '<details class="envelat-repeat" open>', $box( $id ) );
	}

	public function test_block_themes_get_the_archive_line_too(): void {
		global $wp_query, $post;
		$id = $this->at( '2027-01-09 19:00', '2027-01-09 21:00' );
		$keep = $wp_query;
		$wp_query = new WP_Query( array( 'post_type' => 'envelat_event' ) );
		$post = get_post( $id );
		setup_postdata( $post );
		$html = apply_filters( 'render_block_core/post-excerpt', '<div>Resum</div>', array( 'blockName' => 'core/post-excerpt' ) );
		$wp_query = $keep;
		wp_reset_postdata();
		$this->assertStringContainsString( 'envelat-archive-line', $html );
		$this->assertStringContainsString( 'Resum', $html );
	}

	public function test_archive_line_is_not_repeated_inside_the_automatic_excerpt(): void {
		global $wp_query, $post;
		$id = $this->at( '2027-01-09 19:00', '2027-01-09 21:00', array( 'post_content' => 'Text.' ) );
		$keep = $wp_query;
		$wp_query = new WP_Query( array( 'post_type' => 'envelat_event' ) );
		$post = get_post( $id );
		setup_postdata( $post );
		$excerpt = get_the_excerpt( $post );
		$wp_query = $keep;
		wp_reset_postdata();
		$this->assertSame( 'Text.', $excerpt );
	}

	public function test_month_list_names_a_long_event_once_and_days_point_to_it(): void {
		$this->at( '2027-01-09 10:00', '2027-01-12 20:00', array( 'post_title' => 'Fira' ) );
		$html = do_shortcode( '[envelat_calendar month="2027-01"]' );
		$this->assertSame( 1, substr_count( $html, 'class="envelat-item"' ) );
		$this->assertStringNotContainsString( 'envelat-still', $html );
		$this->assertSame( 4, substr_count( $html, 'href="#envelat-2027-01-09"' ) );
	}
}
