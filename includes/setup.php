<?php
/**
 * Assistent inicial i ajustos.
 */

defined( 'ABSPATH' ) || exit;

function envelat_setting( string $key ): mixed {
	$defaults = array(
		'org_name'    => '',
		'address'     => '',
		'slogan'      => '',
		'website'     => '',
		'services'    => '',
		'calendars'   => array(),
		'holidays_auto'   => false,
		'holiday_country' => 'ES',
		'holiday_region'  => 'ES-CT',
		'holiday_town'    => '',
		'look'        => '',
		'list_view'   => 'columns',
		'week_start'  => '',
		'accompanied_always' => false,
		'required'    => array(),
		'accent'      => '',
		'faq'         => '',
		'related_off' => false,
		'weather_footer_off' => false,
		'promo_text'  => '',
		'promo_link'  => '',
		'promo_from'  => '',
		'promo_until' => '',
		'custom_days' => '',
		'lat'         => '',
		'lon'         => '',
		'for_profit'  => false,
		'weather'     => false,
		'phone_prefix' => '',
		'weather_source' => 'auto',
		'meteocat_key' => '',
		'weather_key' => '',
		'credit'      => false,
		'delete_data' => false,
		'setup_done'  => false,
	);
	$saved    = get_option( 'envelat_settings', array() );
	return is_array( $saved ) && array_key_exists( $key, $saved ) ? $saved[ $key ] : ( $defaults[ $key ] ?? null );
}

/** Primer dia de la setmana (0 diumenge … 6 dissabte): el de l'Envelat o, si no s'ha triat, el del WordPress. */
function envelat_week_start(): int {
	$own = (string) envelat_setting( 'week_start' );
	return '' === $own ? (int) get_option( 'start_of_week', 1 ) : (int) $own;
}

function envelat_clean_coordinate( $value, float $limit ): string {
	$value = str_replace( ',', '.', trim( (string) $value ) );
	return is_numeric( $value ) && abs( (float) $value ) <= $limit ? $value : '';
}

/** Desa els ajustos i crea els tipus i espais que encara no existeixen. */
function envelat_apply_setup( array $input ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings             = (array) get_option( 'envelat_settings', array() );
	$settings['org_name'] = sanitize_text_field( $input['org_name'] ?? envelat_setting( 'org_name' ) );
	$settings['address']  = sanitize_text_field( $input['address'] ?? envelat_setting( 'address' ) );
	$settings['lat']      = envelat_clean_coordinate( $input['lat'] ?? envelat_setting( 'lat' ), 90 );
	$settings['lon']      = envelat_clean_coordinate( $input['lon'] ?? envelat_setting( 'lon' ), 180 );
	$settings['slogan']   = sanitize_text_field( $input['slogan'] ?? envelat_setting( 'slogan' ) );
	$settings['website']  = esc_url_raw( $input['website'] ?? envelat_setting( 'website' ), array( 'http', 'https' ) );
	$settings['services'] = sanitize_textarea_field( $input['services'] ?? envelat_setting( 'services' ) );
	// El formulari envia sempre una entrada buida: així es poden desmarcar tots.
	if ( isset( $input['calendars'] ) ) {
		$settings['calendars'] = array_values( array_intersect( array_keys( envelat_calendars() ), (array) $input['calendars'] ) );
	}
	foreach ( array( 'holiday_country', 'holiday_region', 'holiday_town' ) as $key ) {
		$value            = sanitize_text_field( $input[ $key ] ?? envelat_setting( $key ) );
		$settings[ $key ] = 'holiday_town' === $key ? $value : strtoupper( $value );
	}
	$settings['holidays_auto'] = ! empty( $input['holidays_auto'] );
	$settings['custom_days'] = sanitize_textarea_field( $input['custom_days'] ?? envelat_setting( 'custom_days' ) );
	if ( isset( $input['look'] ) ) {
		$settings['look'] = in_array( $input['look'], array( 'light', 'dark' ), true ) ? $input['look'] : '';
	}
	if ( isset( $input['list_view'] ) ) {
		$settings['list_view'] = array_key_exists( $input['list_view'], envelat_views() ) ? $input['list_view'] : 'columns';
	}
	if ( isset( $input['week_start'] ) ) {
		$settings['week_start'] = preg_match( '/^[0-6]$/', (string) $input['week_start'] ) ? (string) $input['week_start'] : '';
	}
	// El formulari envia sempre una entrada buida: així es poden desmarcar tots.
	if ( isset( $input['required'] ) ) {
		$settings['required'] = array_values( array_intersect( array_keys( envelat_missing_labels() ), (array) $input['required'] ) );
	}
	if ( isset( $input['accent'] ) ) {
		$settings['accent'] = empty( $input['own_accent'] ) ? '' : (string) sanitize_hex_color( (string) $input['accent'] );
	}
	if ( isset( $input['faq'] ) ) {
		$settings['faq'] = sanitize_textarea_field( (string) $input['faq'] );
	}
	if ( isset( $input['promo_text'] ) ) {
		$settings['promo_text'] = sanitize_text_field( (string) $input['promo_text'] );
		$settings['promo_link'] = esc_url_raw( trim( (string) ( $input['promo_link'] ?? '' ) ), array( 'http', 'https' ) );
		foreach ( array( 'promo_from', 'promo_until' ) as $key ) {
			$settings[ $key ] = envelat_clean_date( $input[ $key ] ?? '' );
		}
	}
	// Són caselles: si no arriben, és que estan desmarcades.
	foreach ( array( 'for_profit', 'weather', 'credit', 'delete_data', 'accompanied_always', 'related_off', 'weather_footer_off' ) as $key ) {
		$settings[ $key ] = ! empty( $input[ $key ] );
	}
	if ( isset( $input['weather_source'] ) ) {
		$settings['weather_source'] = array_key_exists( $input['weather_source'], envelat_weather_sources() ) ? $input['weather_source'] : 'auto';
	}
	if ( isset( $input['meteocat_key'] ) ) {
		$settings['meteocat_key'] = sanitize_text_field( $input['meteocat_key'] );
	}
	if ( isset( $input['weather_key'] ) ) {
		$settings['weather_key'] = sanitize_text_field( $input['weather_key'] );
	}
	if ( isset( $input['contact_email'] ) ) {
		$settings['contact_email'] = sanitize_email( $input['contact_email'] );
	}
	if ( isset( $input['phone_prefix'] ) ) {
		$settings['phone_prefix'] = in_array( ltrim( (string) $input['phone_prefix'], '+' ), envelat_dial_codes(), true ) ? '+' . ltrim( $input['phone_prefix'], '+' ) : '';
	}
	if ( isset( $input['contact_phone'] ) ) {
		$settings['contact_phone'] = sanitize_text_field( $input['contact_phone'] );
	}
	// Les coordenades surten soles de l'adreça (o de la població): una consulta a OpenStreetMap.
	if ( isset( $input['address'] ) || ! empty( $settings['weather'] ) ) {
		$before   = array(
			'address' => (string) envelat_setting( 'address' ),
			'lat'     => (string) envelat_setting( 'lat' ),
			'lon'     => (string) envelat_setting( 'lon' ),
		);
		$settings = envelat_fill_coordinates( $settings, $before, (string) $settings['holiday_town'] );
	}
	$settings['setup_done'] = true;
	$settings             = (array) apply_filters( 'envelat_apply_settings', $settings, $input );
	update_option( 'envelat_settings', $settings );
	// Després de desar, perquè el número prengui el país i el prefix d'aquest mateix formulari.
	if ( ! empty( $settings['contact_phone'] ) ) {
		$settings['contact_phone'] = envelat_phone_format( $settings['contact_phone'] );
		update_option( 'envelat_settings', $settings );
	}

	foreach ( (array) ( $input['types'] ?? array() ) as $type ) {
		$id    = envelat_ensure_term( (string) ( $type['name'] ?? '' ), 'envelat_type' );
		$color = sanitize_hex_color( $type['color'] ?? '' );
		if ( $id && $color ) {
			update_term_meta( $id, 'envelat_color', $color );
		}
		if ( $id && isset( $type['icon'] ) ) {
			update_term_meta( $id, 'envelat_icon', isset( envelat_icons()[ $type['icon'] ] ) ? $type['icon'] : '' );
		}
	}
	$spaces = $input['spaces'] ?? array();
	foreach ( is_array( $spaces ) ? $spaces : preg_split( '/\R/', $spaces ) as $space ) {
		envelat_ensure_term( (string) $space, 'envelat_space' );
	}
	envelat_apply_spaces( (array) ( $input['orphans'] ?? array() ), 0 );
	foreach ( (array) ( $input['venues'] ?? array() ) as $row ) {
		$id    = absint( $row['id'] ?? 0 );
		$known = $id && 'envelat_venue' === get_post_type( $id );
		$name  = sanitize_text_field( $row['name'] ?? '' );
		$venue = $known ? $id : envelat_ensure_venue( $name );
		$rooms = $row['spaces'] ?? array();
		if ( ! $venue ) {
			// Sales escrites sense posar nom a la seu: es creen igualment.
			envelat_apply_spaces( $rooms, 0 );
			continue;
		}
		if ( $known && '' !== $name && html_entity_decode( get_post_field( 'post_title', $venue ), ENT_QUOTES, 'UTF-8' ) !== $name ) {
			wp_update_post( wp_slash( array( 'ID' => $venue, 'post_title' => $name ) ) );
		}
		$fields = array_intersect_key( (array) $row, envelat_venue_fields() );
		// En una seu que ja hi és, buidar un camp l'esborra; en una d'escrita pel nom, un camp buit no toca res.
		if ( ! $known ) {
			$fields = array_filter( $fields, static fn( $value ) => '' !== $value );
		}
		$old = array(
			'address' => (string) get_post_meta( $venue, 'envelat_address', true ),
			'lat'     => (string) get_post_meta( $venue, 'envelat_lat', true ),
			'lon'     => (string) get_post_meta( $venue, 'envelat_lon', true ),
		);
		// El formulari envia sempre l'id (buit si la seu és nova): només llavors es pregunta a OpenStreetMap.
		if ( array_key_exists( 'id', (array) $row ) ) {
			$fields = envelat_fill_coordinates( $fields + ( $known ? array() : $old ), $old );
		}
		envelat_save_venue( $venue, $fields );
		envelat_apply_spaces( $rooms, $venue );
	}
}

/**
 * Sales d'una seu: llista de files amb id i nom, o text amb una per línia.
 * No escriure'n una no l'esborra.
 */
function envelat_apply_spaces( $rooms, int $venue ): void {
	$rooms = is_array( $rooms ) ? $rooms : preg_split( '/\R/', (string) $rooms );
	foreach ( $rooms as $room ) {
		$id   = is_array( $room ) ? absint( $room['id'] ?? 0 ) : 0;
		$name = sanitize_text_field( is_array( $room ) ? ( $room['name'] ?? '' ) : (string) $room );
		if ( '' === $name ) {
			continue;
		}
		$known = $id ? get_term( $id, 'envelat_space' ) : null;
		if ( $known instanceof WP_Term ) {
			if ( html_entity_decode( $known->name, ENT_QUOTES, 'UTF-8' ) !== $name ) {
				wp_update_term( $id, 'envelat_space', wp_slash( array( 'name' => $name ) ) );
			}
			$term = $id;
		} else {
			$term = envelat_ensure_term( $name, 'envelat_space' );
		}
		if ( $term && $venue ) {
			update_term_meta( $term, 'envelat_venue', $venue );
		}
	}
}

/** Retorna l'id del terme amb aquest nom, creant-lo si cal; 0 si no es pot. */
function envelat_ensure_term( string $name, string $taxonomy ): int {
	$name = sanitize_text_field( $name );
	if ( '' === $name ) {
		return 0;
	}
	$found = term_exists( wp_slash( $name ), $taxonomy );
	$term  = $found ?: wp_insert_term( wp_slash( $name ), $taxonomy );
	return is_wp_error( $term ) ? 0 : (int) $term['term_id'];
}

function envelat_handle_setup(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat' ), 403 );
	}
	check_admin_referer( 'envelat_setup' );
	$input = (array) wp_unslash( $_POST['envelat'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	envelat_apply_setup( $input );
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_event&page=envelat-settings&saved=1' ) );
	exit;
}
add_action( 'admin_post_envelat_setup', 'envelat_handle_setup' );

function envelat_check( string $key, string $label ): void {
	printf(
		'<p><label><input type="checkbox" name="envelat[%s]" value="1"%s> %s</label></p>',
		esc_attr( $key ),
		checked( (bool) envelat_setting( $key ), true, false ),
		esc_html( $label )
	);
}

function envelat_type_row( int $i, string $name, string $color, string $icon = '' ): void {
	printf(
		'<p><label>%s <input type="text" name="envelat[types][%d][name]" value="%s"></label> <label>%s <input type="color" name="envelat[types][%d][color]" value="%s"></label> ',
		esc_html__( 'Name', 'envelat' ),
		(int) $i,
		esc_attr( $name ),
		esc_html__( 'Colour', 'envelat' ),
		(int) $i,
		esc_attr( $color )
	);
	envelat_icon_select( "envelat[types][$i][icon]", $icon );
	echo '</p>';
}

function envelat_setup_page(): void {
	$done = envelat_setting( 'setup_done' );
	echo '<div class="wrap"><h1>' . esc_html( $done ? __( 'Envelat settings', 'envelat' ) : __( 'Set up Envelat', 'envelat' ) ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification -- només mostra un avís.
	if ( isset( $_GET['saved'] ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'envelat' ) . '</p></div>';
	}
	echo '<p>' . esc_html__( 'Everything here is optional and can be changed later.', 'envelat' ) . '</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="envelat_setup">';
	wp_nonce_field( 'envelat_setup' );

	echo '<h2 data-icon="admin-home" data-desc="' . esc_attr__( 'Name, address and contact', 'envelat' ) . '" data-tab="' . esc_attr__( 'Organisation', 'envelat' ) . '">' . esc_html__( '1. Your organisation', 'envelat' ) . '</h2><table class="form-table" role="presentation">';
	$fields = array(
		'org_name' => __( 'Name', 'envelat' ),
		'slogan'   => __( 'Slogan', 'envelat' ),
		'website'  => __( 'Website', 'envelat' ),
		'address'  => __( 'Address', 'envelat' ),
		'lat'      => __( 'Latitude (only for the weather)', 'envelat' ),
		'lon'      => __( 'Longitude (only for the weather)', 'envelat' ),
	);
	foreach ( $fields as $key => $label ) {
		printf(
			'<tr><th scope="row"><label for="envelat-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="envelat-%1$s" name="envelat[%1$s]" value="%3$s"></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( (string) envelat_setting( $key ) )
		);
	}
	echo '<tr><th></th><td><p class="description">' . esc_html__( 'Leave latitude and longitude empty: they are calculated from the address (or the town) when saving, asking OpenStreetMap.', 'envelat' ) . ' ';
	envelat_map_link( (string) envelat_setting( 'lat' ), (string) envelat_setting( 'lon' ), (string) envelat_setting( 'address' ) );
	echo '</p></td></tr>';
	printf(
		'<tr><th scope="row"><label for="envelat-contact_email">%s</label></th><td><input type="email" class="regular-text" id="envelat-contact_email" name="envelat[contact_email]" value="%s"></td></tr>',
		esc_html__( 'Contact email', 'envelat' ),
		esc_attr( (string) envelat_setting( 'contact_email' ) )
	);
	printf(
		'<tr><th scope="row"><label for="envelat-contact_phone">%s</label></th><td>',
		esc_html__( 'Contact phone', 'envelat' )
	);
	envelat_prefix_select();
	printf(
		'<input type="tel" id="envelat-contact_phone" name="envelat[contact_phone]" value="%s" placeholder="600 000 000"><p class="description">%s</p></td></tr>',
		esc_attr( (string) envelat_setting( 'contact_phone' ) ),
		esc_html__( 'Numbers written without a prefix get this one, here and on the screens of the team. Numbers starting with + are left as they are.', 'envelat' )
	);
	printf(
		'<tr><th scope="row"><label for="envelat-services">%s</label></th><td><textarea id="envelat-services" name="envelat[services]" rows="4" class="large-text">%s</textarea><p class="description">%s</p></td></tr>',
		esc_html__( 'Services you offer', 'envelat' ),
		esc_textarea( (string) envelat_setting( 'services' ) ),
		esc_html__( 'One per line.', 'envelat' )
	);
	echo '</table>';

	echo '<h2 data-icon="location" data-desc="' . esc_attr__( 'Kinds of event, venues and rooms', 'envelat' ) . '" data-tab="' . esc_attr__( 'Types and venues', 'envelat' ) . '">' . esc_html__( '2. Event types', 'envelat' ) . '</h2>';
	$terms = get_terms(
		array(
			'taxonomy'   => 'envelat_type',
			'hide_empty' => false,
		)
	);
	$i     = 0;
	echo '<div>';
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		envelat_type_row( $i++, html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), sanitize_hex_color( get_term_meta( $term->term_id, 'envelat_color', true ) ) ?: '#555555', (string) get_term_meta( $term->term_id, 'envelat_icon', true ) );
	}
	foreach ( array( '#8e3b63', '#1f5f8b', '#2f6b3a' ) as $color ) {
		envelat_type_row( $i++, '', $color );
	}
	echo '</div><p><button type="button" class="button" data-envelat-add-type>' . esc_html__( 'Add a type', 'envelat' ) . '</button></p>';

	envelat_setup_venues_section();

	echo '<h2 data-icon="calendar-alt" data-desc="' . esc_attr__( 'Public holidays and your own days', 'envelat' ) . '" data-tab="' . esc_attr__( 'Holidays', 'envelat' ) . '">' . esc_html__( '4. Holidays and celebrations', 'envelat' ) . '</h2><p>' . esc_html__( 'Choose the calendars that matter to you.', 'envelat' ) . '</p><input type="hidden" name="envelat[calendars][]" value="">';
	foreach ( envelat_calendars() as $id => $calendar ) {
		printf( '<p><label><input type="checkbox" name="envelat[calendars][]" value="%s"%s> %s</label></p>', esc_attr( $id ), checked( in_array( $id, (array) envelat_setting( 'calendars' ), true ), true, false ), esc_html( $calendar['label'] ) );
	}
	envelat_check( 'holidays_auto', __( 'Download the official public holidays. The year and the town are sent to the Catalan open data portal and, outside Catalonia or if the year is not there yet, the year and country to date.nager.at.', 'envelat' ) );
	echo '<p>';
	envelat_field( __( 'Country (two letters)', 'envelat' ), 'envelat[holiday_country]', (string) envelat_setting( 'holiday_country' ), 'text', 'maxlength="2" size="5" list="envelat-countries"' );
	envelat_field( __( 'Region code (Catalonia: ES-CT)', 'envelat' ), 'envelat[holiday_region]', (string) envelat_setting( 'holiday_region' ), 'text', 'size="8" list="envelat-regions"' );
	envelat_field( __( 'Town, as in the official list', 'envelat' ), 'envelat[holiday_town]', (string) envelat_setting( 'holiday_town' ), 'text', 'list="envelat-towns" class="regular-text"' );
	echo '</p><datalist id="envelat-towns">';
	foreach ( envelat_town_list() as $town ) {
		echo '<option value="' . esc_attr( $town ) . '">';
	}
	echo '</datalist><p class="description">' . esc_html__( 'A venue with its own town uses it instead.', 'envelat' ) . '</p>';
	envelat_code_help();
	$example = __( "05-01 | Labour Day\n2027-05-17 | Neighbourhood festival", 'envelat' );
	echo '<p><label for="envelat-custom_days">' . esc_html__( 'Local holidays and your own days, one per line: 09-24 | Name (every year) or 2027-05-17 | Name (that year only)', 'envelat' ) . '</label><br><textarea id="envelat-custom_days" name="envelat[custom_days]" rows="4" class="large-text" placeholder="' . esc_attr( $example ) . '">' . esc_textarea( (string) envelat_setting( 'custom_days' ) ) . '</textarea></p>';
	echo '<p class="description">' . esc_html__( 'Example: "05-01 | Labour Day" shows it every 1 May; "2027-05-17 | Neighbourhood festival" only in 2027.', 'envelat' ) . '</p>';

	echo '<h2 data-icon="admin-appearance" data-desc="' . esc_attr__( 'Look, notices, weather and required fields', 'envelat' ) . '" data-tab="' . esc_attr__( 'Website and agenda', 'envelat' ) . '">' . esc_html__( '5. Optional', 'envelat' ) . '</h2>';
	echo '<p>';
	envelat_select( __( 'How event lists are shown by default', 'envelat' ), 'envelat[list_view]', envelat_views(), (string) envelat_setting( 'list_view' ) );
	echo '</p><p>';
	global $wp_locale;
	envelat_select( __( 'First day of the week in the calendar', 'envelat' ), 'envelat[week_start]', array_map( array( $wp_locale, 'get_weekday' ), array_combine( range( 0, 6 ), range( 0, 6 ) ) ), (string) envelat_week_start() );
	echo '</p><p>';
	envelat_select(
		__( 'Look of the agenda', 'envelat' ),
		'envelat[look]',
		array(
			''      => __( 'Same as the theme', 'envelat' ),
			'light' => __( 'White', 'envelat' ),
			'dark'  => __( 'Dark', 'envelat' ),
		),
		(string) envelat_setting( 'look' )
	);
	echo '</p>';
	echo '<p><label for="envelat-faq">' . esc_html__( 'Frequently asked questions, shown on every event: question on one line, answer below, a blank line between them', 'envelat' ) . '</label><br><textarea id="envelat-faq" name="envelat[faq]" rows="8" class="large-text" placeholder="' . esc_attr__( 'Can I bring food or drink?', 'envelat' ) . '">' . esc_textarea( (string) envelat_setting( 'faq' ) ) . '</textarea></p>';
	echo '<fieldset><legend><strong>' . esc_html__( 'Last-minute notice: a small closable box on the whole website', 'envelat' ) . '</strong></legend><p>';
	envelat_field( __( 'Text (empty: no notice)', 'envelat' ), 'envelat[promo_text]', (string) envelat_setting( 'promo_text' ), 'text', 'class="large-text"' );
	envelat_field( __( 'Link', 'envelat' ), 'envelat[promo_link]', (string) envelat_setting( 'promo_link' ), 'url', 'class="regular-text"' );
	envelat_field( __( 'From', 'envelat' ), 'envelat[promo_from]', (string) envelat_setting( 'promo_from' ), 'date' );
	envelat_field( __( 'Until (included)', 'envelat' ), 'envelat[promo_until]', (string) envelat_setting( 'promo_until' ), 'date' );
	echo '</p></fieldset>';
	envelat_check( 'related_off', __( 'Do not suggest other events on the event page.', 'envelat' ) );
	$accent = (string) envelat_setting( 'accent' );
	echo '<p><label><input type="checkbox" name="envelat[own_accent]" value="1"' . checked( '' !== $accent, true, false ) . '> ' . esc_html__( 'Use our own accent colour for buttons and bands', 'envelat' ) . '</label> <input type="color" name="envelat[accent]" value="' . esc_attr( $accent ?: '#ff7a00' ) . '" aria-label="' . esc_attr__( 'Accent colour', 'envelat' ) . '"></p>';
	echo '<fieldset><legend><strong>' . esc_html__( 'Required fields: without them an event cannot be published', 'envelat' ) . '</strong></legend><input type="hidden" name="envelat[required][]" value="">';
	foreach ( envelat_missing_labels() as $key => $label ) {
		echo '<label style="display:inline-block;margin:0 1.2em .5em 0"><input type="checkbox" name="envelat[required][]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, envelat_required(), true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	echo '</fieldset>';
	envelat_check( 'accompanied_always', __( 'Say on every event that minors must come with their legal guardians (not on adults-only events).', 'envelat' ) );
	envelat_check( 'weather', __( 'Show the weather forecast. Your server sends the coordinates of your venues to the service chosen below.', 'envelat' ) );
	echo '<fieldset style="margin:0 0 1em 1.8em"><legend>' . esc_html__( 'Where the forecast comes from', 'envelat' ) . '</legend>';
	foreach ( envelat_weather_sources() as $key => $label ) {
		echo '<p><label><input type="radio" name="envelat[weather_source]" value="' . esc_attr( $key ) . '"' . checked( envelat_weather_source(), $key, false ) . '> ' . esc_html( $label ) . '</label></p>';
	}
	echo '<p><label>' . esc_html__( 'Meteocat key (ask for it at apidocs.meteocat.gencat.cat)', 'envelat' ) . ' <input type="password" autocomplete="off" name="envelat[meteocat_key]" value="' . esc_attr( (string) envelat_setting( 'meteocat_key' ) ) . '"></label></p>';
	echo '<p><label>' . esc_html__( 'Open-Meteo key (only for the paid service)', 'envelat' ) . ' <input type="password" autocomplete="off" name="envelat[weather_key]" value="' . esc_attr( (string) envelat_setting( 'weather_key' ) ) . '"></label></p>';
	if ( 'openmeteo' === envelat_weather_source() && envelat_setting( 'for_profit' ) ) {
		echo '<p><strong>' . esc_html__( 'You have marked your organisation as for-profit: the free Open-Meteo service is not for you. Choose another option.', 'envelat' ) . '</strong></p>';
	}
	echo '</fieldset>';
	envelat_check( 'weather_footer_off', __( 'Do not add the weather strip at the foot of the website. Without coordinates, they are looked up from the address in OpenStreetMap.', 'envelat' ) );
	envelat_check( 'credit', __( 'Show "Powered by LinuxBCN.com" under the calendar and the lists.', 'envelat' ) );
	envelat_check( 'for_profit', __( 'We are a for-profit organisation.', 'envelat' ) );
	envelat_check( 'delete_data', __( 'Delete all Envelat data when the plugin is deleted.', 'envelat' ) );
	if ( envelat_setting( 'for_profit' ) ) {
		echo '<p>' . esc_html__( 'Envelat is free software. If you make a profit, please consider a yearly contribution:', 'envelat' ) . ' <a href="https://linuxbcn.com">linuxbcn.com</a></p>';
	}

	do_action( 'envelat_settings_sections' );

	submit_button( __( 'Save', 'envelat' ) );
	echo '</form></div>';
}

function envelat_setup_assets(): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només decideix quin guió es carrega.
	if ( 'envelat-settings' === sanitize_key( $_GET['page'] ?? '' ) ) {
		wp_enqueue_style( 'envelat-setup', plugins_url( 'assets/setup.css', ENVELAT_FILE ), array( 'dashicons' ), (string) filemtime( ENVELAT_DIR . 'assets/setup.css' ) );
		wp_enqueue_script( 'envelat-setup', plugins_url( 'assets/setup.js', ENVELAT_FILE ), array(), (string) filemtime( ENVELAT_DIR . 'assets/setup.js' ), true );
	}
}
add_action( 'admin_enqueue_scripts', 'envelat_setup_assets' );

function envelat_setup_menu(): void {
	add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Envelat settings', 'envelat' ), __( 'Settings', 'envelat' ), 'manage_options', 'envelat-settings', 'envelat_setup_page' );
}
add_action( 'admin_menu', 'envelat_setup_menu' );

/** Porta a l'assistent el primer cop després d'activar. */
function envelat_setup_redirect(): void {
	if ( ! get_option( 'envelat_redirect' ) || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	delete_option( 'envelat_redirect' );
	// phpcs:ignore WordPress.Security.NonceVerification -- activació en bloc: no es mou l'usuari.
	if ( ! isset( $_GET['activate-multi'] ) && ! envelat_setting( 'setup_done' ) ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_event&page=envelat-settings' ) );
		exit;
	}
}
add_action( 'admin_init', 'envelat_setup_redirect' );
