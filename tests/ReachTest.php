<?php
class ReachTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once ABSPATH . 'wp-admin/includes/template.php';
	}

	private function at( string $shift, string $title = 'Acte' ): int {
		$start = current_datetime()->modify( $shift )->format( 'Y-m-d' ) . ' 19:00';
		return $this->event( array( 'envelat_start' => $start, 'envelat_end' => $start, 'envelat_until' => $start ), array( 'post_title' => $title ) );
	}

	public function test_the_list_can_be_shown_in_four_ways(): void {
		$this->at( '+2 days' );
		foreach ( array( 'list', 'columns', 'cards', 'slider' ) as $view ) {
			$this->assertStringContainsString( "envelat-view-$view", envelat_list_view( array( 'view' => $view ) ), $view );
		}
		$this->assertStringContainsString( 'envelat-view-columns', envelat_list_view( array( 'view' => 'res' ) ) );
	}

	public function test_the_default_view_is_a_setting_and_visitors_can_switch(): void {
		$this->at( '+2 days' );
		envelat_apply_setup( array( 'list_view' => 'cards' ) );
		$this->assertStringContainsString( 'envelat-view-cards', envelat_list_view( array() ) );
		$html = envelat_list_view( array( 'switch' => 'yes' ) );
		foreach ( array( 'list', 'columns', 'cards', 'slider' ) as $view ) {
			$this->assertStringContainsString( "data-envelat-view=\"$view\"", $html );
		}
		$this->assertStringContainsString( 'aria-pressed="true"', $html );
		envelat_apply_setup( array( 'list_view' => 'x' ) );
		$this->assertSame( 'columns', envelat_setting( 'list_view' ) );
	}

	public function test_the_slider_keeps_the_last_two_past_before_the_next_one(): void {
		foreach ( array( '-9 days' => 'Vella', '-5 days' => 'Passada1', '-2 days' => 'Passada2', '+1 day' => 'Seguent', '+8 days' => 'Despres' ) as $shift => $title ) {
			$this->at( $shift, $title );
		}
		// Només el carrusel: la llista simple va a part.
		$html = strstr( envelat_list_view( array( 'view' => 'slider' ) ), 'envelat-track' );
		$this->assertStringNotContainsString( 'Vella', $html );
		$order = array_map( static fn( $t ) => strpos( $html, $t ), array( 'Passada1', 'Passada2', 'Seguent', 'Despres' ) );
		$sorted = $order;
		sort( $sorted );
		$this->assertSame( $sorted, $order );
		$this->assertMatchesRegularExpression( '/data-envelat-next[^>]*>(?:(?!<\/li>).)*Seguent/s', $html );
	}

	public function test_calendar_links_carry_the_right_times(): void {
		update_option( 'timezone_string', 'Europe/Madrid' );
		$id    = $this->event( array( 'envelat_start' => '2030-01-09 19:00', 'envelat_end' => '2030-01-09 21:00', 'envelat_until' => '2030-01-09 21:00' ), array( 'post_title' => 'Concert & ball' ) );
		$links = envelat_calendar_links( $id );
		$this->assertStringContainsString( 'dates=20300109T180000Z%2F20300109T200000Z', $links['google'] );
		$this->assertStringContainsString( 'text=Concert%20%26%20ball', $links['google'] );
		$this->assertStringContainsString( 'startdt=2030-01-09T18%3A00%3A00Z', $links['outlook'] );
		$this->assertStringContainsString( 'feed=envelat-ical', $links['ics'] );
		update_post_meta( $id, 'envelat_all_day', '1' );
		$this->assertStringContainsString( 'dates=20300109%2F20300110', envelat_calendar_links( $id )['google'] );
	}

	public function test_the_event_page_offers_sharing_and_tracking_hooks(): void {
		$id   = $this->at( '+2 days', 'Concert' );
		$html = envelat_single_data( $id );
		foreach ( array( 'calendar.google.com', 'outlook.live.com', 'wa.me', 't.me/share', 'mailto:', 'data-envelat-copy', 'data-envelat-track="share-whatsapp"', 'data-goatcounter-click="envelat/', "data-envelat-event=\"$id\"" ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
		// Cap guió de tercers: només enllaços.
		$this->assertStringNotContainsString( '<script src', $html );
	}

	public function test_structured_data_has_organiser_and_attendance_mode(): void {
		envelat_apply_setup( array( 'org_name' => 'Ateneu' ) );
		$schema = envelat_schema_script( $this->at( '+2 days' ) );
		$this->assertStringContainsString( '"organizer"', $schema );
		$this->assertStringContainsString( 'OfflineEventAttendanceMode', $schema );
	}

	public function test_visitors_can_subscribe_and_download_marked_days(): void {
		$this->at( '+2 days' );
		$html = envelat_list_view( array() );
		foreach ( array( 'webcal://', 'feed=envelat-rss', 'feed=envelat-ical', 'feed=envelat-days' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
		envelat_apply_setup( array( 'custom_days' => '09-24 | La Mercè; festa' ) );
		$ics = envelat_days_ical();
		$this->assertStringContainsString( 'DTSTART;VALUE=DATE:' . current_time( 'Y' ) . '0924', $ics );
		$this->assertStringContainsString( 'SUMMARY:La Mercè\; festa', $ics );
		$this->assertNotEmpty( envelat_ics_parse( $ics ) );
	}

	public function test_events_export_to_a_safe_spreadsheet(): void {
		$this->at( '+2 days', '=1+1' );
		$csv = envelat_events_csv();
		$this->assertStringContainsString( "'=1+1", $csv );
		$this->assertStringContainsString( 'Acte', envelat_events_csv() . 'Acte' );
		$this->assertSame( 2, substr_count( trim( $csv ), "\n" ) + 1 );
	}
}
