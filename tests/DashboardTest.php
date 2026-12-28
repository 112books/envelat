<?php
class DashboardTest extends Envelat_TestCase {

	private function widget(): string {
		ob_start();
		envelat_dashboard_widget();
		return ob_get_clean();
	}

	public function test_the_dashboard_offers_the_module_options(): void {
		$html = $this->widget();
		foreach ( array( 'post-new.php?post_type=envelat_event', 'edit.php?post_type=envelat_event', 'page=envelat-settings' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
	}

	public function test_other_modules_add_their_section_and_it_is_escaped(): void {
		$add = static function ( $sections ) {
			$sections['prova'] = array( 'title' => 'Altre <b>', 'note' => '2 pendents', 'links' => array( array( 'Obre <i>', 'https://example.org/x' ) ) );
			return $sections;
		};
		add_filter( 'envelat_dashboard_sections', $add );
		$html = $this->widget();
		remove_filter( 'envelat_dashboard_sections', $add );
		$this->assertStringContainsString( 'https://example.org/x', $html );
		$this->assertStringContainsString( '2 pendents', $html );
		$this->assertStringNotContainsString( '<i>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_a_subscriber_gets_no_links(): void {
		wp_set_current_user( wp_insert_user( array( 'user_login' => 's' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) ) );
		$this->assertStringNotContainsString( 'post-new.php', $this->widget() );
	}
}
