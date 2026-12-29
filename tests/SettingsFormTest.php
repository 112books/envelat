<?php
class SettingsFormTest extends Envelat_TestCase {

	private array $requests = array();

	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'numberposts' => -1, 'post_status' => 'any' ) ) as $v ) {
			wp_delete_post( $v->ID, true );
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat_geo_%'" );
		wp_cache_flush();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ) );
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = $url;
		return array( 'response' => array( 'code' => 200 ), 'body' => '[{"lat":"41.4225","lon":"2.187"}]' );
	}

	private function space( string $name ): WP_Term {
		return get_term_by( 'name', $name, 'envelat_space' );
	}

	private function page(): string {
		ob_start();
		envelat_setup_page();
		return ob_get_clean();
	}

	public function test_venues_hold_their_spaces_and_can_be_renamed(): void {
		envelat_apply_setup( array( 'venues' => array( array( 'id' => '', 'name' => 'Casa gran', 'address' => 'Carrer A 1', 'spaces' => array( array( 'id' => '', 'name' => 'Sala' ), array( 'id' => '', 'name' => 'Pati' ) ) ) ) ) );
		$venue = envelat_ensure_venue( 'Casa gran' );
		$sala  = $this->space( 'Sala' );
		$this->assertSame( $venue, (int) get_term_meta( $sala->term_id, 'envelat_venue', true ) );
		$this->assertSame( '41.4225', get_post_meta( $venue, 'envelat_lat', true ), 'calculada de l\'adreça' );
		envelat_apply_setup( array( 'venues' => array( array( 'id' => (string) $venue, 'name' => 'Casa nova', 'address' => '', 'spaces' => array( array( 'id' => (string) $sala->term_id, 'name' => 'Sala petita' ), array( 'id' => '', 'name' => '' ) ) ) ) ) );
		$this->assertSame( 'Casa nova', get_the_title( $venue ) );
		$this->assertSame( 'Sala petita', get_term( $sala->term_id )->name );
		$this->assertSame( '', get_post_meta( $venue, 'envelat_address', true ), 'buidar un camp d\'una seu que ja hi és l\'esborra' );
		$this->assertNotFalse( $this->space( 'Pati' ), 'no escriure una sala no l\'esborra' );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'envelat_venue', 'numberposts' => -1 ) ) );
	}

	public function test_the_page_shows_one_block_per_venue_with_its_spaces(): void {
		envelat_apply_setup( array( 'venues' => array( array( 'name' => 'Seu 1', 'spaces' => "Aula" ) ), 'spaces' => 'Solta' ) );
		$html = $this->page();
		foreach ( array( 'value="Seu 1"', 'value="Aula"', 'value="Solta"', 'data-envelat-add-venue', 'data-envelat-add-space', 'Spaces without a venue' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
	}

	public function test_help_for_days_codes_and_coordinates(): void {
		$html = $this->page();
		foreach ( array( '05-01 | ', 'list="envelat-countries"', 'value="ES"', 'value="ES-CT"', 'date.nager.at/Country', 'openstreetmap.org' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
	}

	public function test_coordinates_follow_the_address_of_the_organisation(): void {
		envelat_apply_setup( array( 'address' => 'Carrer A 1' ) );
		$this->assertSame( '41.4225', envelat_setting( 'lat' ) );
		envelat_apply_setup( array( 'address' => 'Carrer A 1', 'lat' => '40', 'lon' => '1' ) );
		$this->assertSame( '40', envelat_setting( 'lat' ), 'les posades a mà es respecten' );
		envelat_apply_setup( array( 'address' => 'Carrer B 2', 'lat' => '40', 'lon' => '1' ) );
		$this->assertSame( '41.4225', envelat_setting( 'lat' ), 'si canvia l\'adreça i no les toques, es tornen a calcular' );
	}

	public function test_type_icons_are_chosen_from_the_list_and_shown(): void {
		envelat_apply_setup( array( 'types' => array( array( 'name' => 'Música', 'color' => '#112233', 'icon' => 'guitar' ), array( 'name' => 'Cine', 'color' => '#112233', 'icon' => '../../x' ) ) ) );
		$music = get_term_by( 'name', 'Música', 'envelat_type' )->term_id;
		$this->assertSame( 'guitar', get_term_meta( $music, 'envelat_icon', true ) );
		$this->assertSame( '', envelat_type_icon( get_term_by( 'name', 'Cine', 'envelat_type' )->term_id ) );
		$this->assertStringContainsString( '<svg', envelat_type_icon( $music ) );
		$this->assertStringContainsString( 'aria-hidden="true"', envelat_type_icon( $music ) );
		foreach ( array_keys( envelat_icons() ) as $key ) {
			$this->assertFileExists( ENVELAT_DIR . "assets/icons/$key.svg" );
		}
		$event = wp_insert_post( array( 'post_type' => 'envelat_event', 'post_status' => 'publish', 'post_title' => 'x' ) );
		envelat_save_fields( $event, array( 'start' => current_datetime()->modify( '+1 day' )->format( 'Y-m-d' ) . ' 18:00' ) );
		wp_set_object_terms( $event, $music, 'envelat_type' );
		$this->assertStringContainsString( 'envelat-type-icon', envelat_list_view( array() ) );
		$this->assertStringContainsString( 'envelat-type-icon', envelat_calendar_view( array( 'month' => substr( get_post_meta( $event, 'envelat_start', true ), 0, 7 ) ) ) );
		envelat_apply_setup( array( 'types' => array( array( 'name' => 'Música', 'color' => '#112233', 'icon' => '' ) ) ) );
		$this->assertSame( '', envelat_type_icon( $music ), 'es pot treure' );
	}
}
