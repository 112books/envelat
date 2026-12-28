<?php
/**
 * Seus de l'entitat: adreça, com arribar-hi i els espais de cadascuna.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_venues(): void {
	register_post_type(
		'envelat_venue',
		array(
			'labels'       => array(
				'name'          => __( 'Venues', 'envelat' ),
				'singular_name' => __( 'Venue', 'envelat' ),
				'add_new_item'  => __( 'Add New Venue', 'envelat' ),
				'edit_item'     => __( 'Edit Venue', 'envelat' ),
				'all_items'     => __( 'Venues', 'envelat' ),
			),
			'public'       => false,
			// Com les pàgines: només editors i administradors.
			'capability_type' => 'page',
			'map_meta_cap'    => true,
			'show_ui'      => true,
			'show_in_menu' => 'edit.php?post_type=envelat_event',
			'supports'     => array( 'title' ),
		)
	);
}
add_action( 'init', 'envelat_register_venues' );

/** @return array<string,string> clau del camp => etiqueta. */
function envelat_venue_fields(): array {
	return array(
		'address'    => __( 'Address', 'envelat' ),
		'lat'        => __( 'Latitude', 'envelat' ),
		'lon'        => __( 'Longitude', 'envelat' ),
		'metro'      => __( 'Metro', 'envelat' ),
		'bus'        => __( 'Bus', 'envelat' ),
		'train'      => __( 'Train', 'envelat' ),
		'bikeshare'  => __( 'Shared public bikes', 'envelat' ),
		'bike_parking' => __( 'Bike parking', 'envelat' ),
		'bike_parking_note' => __( 'About bike parking', 'envelat' ),
		'car_parking' => __( 'Car parking', 'envelat' ),
		'car_parking_note' => __( 'About car parking', 'envelat' ),
		'car_parking_contact' => __( 'Where to request parking or loading', 'envelat' ),
		'transit_note' => __( 'Message about public transport', 'envelat' ),
		'directions' => __( 'Other directions', 'envelat' ),
		'access_level' => __( 'Wheelchair access', 'envelat' ),
		'access'     => __( 'Accessibility details', 'envelat' ),
		'access_contact' => __( 'Who to ask about access', 'envelat' ),
		'capacity'   => __( 'Capacity', 'envelat' ),
		'town'       => __( 'Town, as in the official list', 'envelat' ),
		'region'     => __( 'Region code (Catalonia: ES-CT)', 'envelat' ),
		'country'    => __( 'Country (two letters)', 'envelat' ),
	);
}

/** @return array<string,array<string,string>> camps del lloc que es trien d'una llista. */
function envelat_venue_choices(): array {
	return array(
		'access_level' => envelat_access_levels(),
		'bike_parking' => array(
			'inside'  => __( 'Bike parking inside', 'envelat' ),
			'outside' => __( 'Bike parking outside', 'envelat' ),
			'both'    => __( 'Bike parking inside and outside', 'envelat' ),
			'none'    => __( 'No bike parking', 'envelat' ),
		),
		'car_parking'  => array(
			'no'      => __( 'No car parking inside', 'envelat' ),
			'yes'     => __( 'Car parking available', 'envelat' ),
			'limited' => __( 'Limited car parking', 'envelat' ),
		),
	);
}

/** Camps amb una explicació a sota, a l'administració. */
function envelat_venue_help(): array {
	$lines = __( 'One per line: lines, a colon and the stop. Example: L1, L5: Main Square', 'envelat' );
	return array(
		'metro'        => $lines,
		'bus'          => $lines,
		'train'        => $lines,
		'bikeshare'    => __( 'Example: station 120 m away, on High Street', 'envelat' ),
		'access_contact' => __( 'An email, a phone number or a form address, for people who need help or an alternative.', 'envelat' ),
		'car_parking_contact' => __( 'An email, a phone number or the address of your form. It is shown to the public as a link.', 'envelat' ),
		'transit_note' => __( 'Empty shows: We recommend coming by public transport, by bike or on foot.', 'envelat' ),
	);
}

/** @return array<string,string> nivell d'accés amb cadira de rodes o mobilitat reduïda. */
function envelat_access_levels(): array {
	return array(
		'full'    => __( 'Wheelchair accessible', 'envelat' ),
		'partial' => __( 'Accessible with help', 'envelat' ),
		'none'    => __( 'Not wheelchair accessible', 'envelat' ),
	);
}

/** Fets concrets d'una sala: el que una persona necessita saber abans de venir. */
function envelat_access_features(): array {
	return array(
		'step_free' => __( 'Step-free entrance', 'envelat' ),
		'lift'      => __( 'Lift', 'envelat' ),
		'toilet'    => __( 'Adapted toilet', 'envelat' ),
		'seats'     => __( 'Reserved wheelchair spaces', 'envelat' ),
		'loop'      => __( 'Magnetic hearing loop', 'envelat' ),
		'quiet'     => __( 'Quiet area', 'envelat' ),
	);
}

/** El que s'afegeix a una activitat concreta. */
function envelat_access_extras(): array {
	return array(
		'sign'      => __( 'Sign language interpretation', 'envelat' ),
		'subtitles' => __( 'Subtitles', 'envelat' ),
		'audio'     => __( 'Audio description', 'envelat' ),
		'relaxed'   => __( 'Relaxed session', 'envelat' ),
	);
}

/** El de l'activitat i, si no en diu cap, el de la seva seu. '' si no consta. */
function envelat_access_level( int $post_id ): string {
	$level = (string) get_post_meta( $post_id, 'envelat_access_level', true );
	$spaces = '' === $level && ! get_post_meta( $post_id, 'envelat_venue_text', true ) ? get_the_terms( $post_id, 'envelat_space' ) : false;
	foreach ( is_array( $spaces ) ? $spaces : array() as $space ) {
		$level = (string) get_term_meta( $space->term_id, 'envelat_access_level', true );
		if ( '' !== $level ) {
			break;
		}
	}
	if ( '' === $level ) {
		$venue = envelat_event_venue( $post_id );
		$level = $venue ? (string) get_post_meta( $venue, 'envelat_access_level', true ) : '';
	}
	return array_key_exists( $level, envelat_access_levels() ) ? $level : '';
}

/** Desa només els camps que arriben. */
function envelat_save_venue( int $id, array $input ): void {
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	foreach ( array_intersect_key( $input, envelat_venue_fields() ) as $key => $value ) {
		if ( 'lat' === $key || 'lon' === $key ) {
			$value = envelat_clean_coordinate( $value, 'lat' === $key ? 90 : 180 );
		} elseif ( in_array( $key, array( 'directions', 'access', 'metro', 'bus', 'train' ), true ) ) {
			$value = sanitize_textarea_field( (string) $value );
		} elseif ( isset( envelat_venue_choices()[ $key ] ) ) {
			$value = array_key_exists( (string) $value, envelat_venue_choices()[ $key ] ) ? (string) $value : '';
		} else {
			$value = sanitize_text_field( (string) $value );
		}
		if ( '' === $value ) {
			delete_post_meta( $id, "envelat_$key" );
		} else {
			update_post_meta( $id, "envelat_$key", wp_slash( $value ) );
		}
	}
}

/**
 * Coordenades d'una adreça segons Nominatim (OpenStreetMap): una sola consulta, només quan es demana, i desada.
 *
 * @return array{lat?:string,lon?:string} buit si no es troben.
 */
function envelat_geocode( string $address ): array {
	$address = trim( $address );
	if ( '' === $address ) {
		return array();
	}
	$key    = 'envelat_geo_' . md5( $address );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$url      = apply_filters( 'envelat_geocoder_url', 'https://nominatim.openstreetmap.org/search' );
	$response = wp_remote_get(
		add_query_arg( array( 'format' => 'jsonv2', 'limit' => 1, 'q' => rawurlencode( $address ) ), $url ),
		array( 'timeout' => 8, 'user-agent' => 'Envelat/' . ENVELAT_VERSION . ' (' . home_url( '/' ) . ')' )
	);
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}
	$found  = json_decode( wp_remote_retrieve_body( $response ), true );
	$lat    = envelat_clean_coordinate( $found[0]['lat'] ?? '', 90 );
	$lon    = envelat_clean_coordinate( $found[0]['lon'] ?? '', 180 );
	$result = '' !== $lat && '' !== $lon ? array( 'lat' => $lat, 'lon' => $lon ) : array();
	set_transient( $key, $result, MONTH_IN_SECONDS );
	return $result;
}

/** Retorna l'id de la seu amb aquest nom, creant-la si cal; 0 si no es pot. */
function envelat_ensure_venue( string $name ): int {
	$name = sanitize_text_field( $name );
	if ( '' === $name ) {
		return 0;
	}
	$found = get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'title' => $name, 'numberposts' => 1, 'fields' => 'ids' ) );
	return $found ? (int) $found[0] : (int) wp_insert_post( wp_slash( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'post_title' => $name ) ) );
}

/** La seu d'una activitat: la del seu espai o, si només n'hi ha una, aquella. 0 en un lloc extern. */
function envelat_event_venue( int $post_id ): int {
	if ( get_post_meta( $post_id, 'envelat_venue_text', true ) ) {
		return 0;
	}
	$spaces = get_the_terms( $post_id, 'envelat_space' );
	foreach ( is_array( $spaces ) ? $spaces : array() as $space ) {
		$venue = (int) get_term_meta( $space->term_id, 'envelat_venue', true );
		if ( $venue && 'publish' === get_post_status( $venue ) ) {
			return $venue;
		}
	}
	$all = get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => 2, 'fields' => 'ids' ) );
	return 1 === count( $all ) ? (int) $all[0] : 0;
}

function envelat_venue_meta_box( WP_Post $post ): void {
	wp_nonce_field( 'envelat_venue', 'envelat_venue_nonce' );
	$choices = envelat_venue_choices();
	$help    = envelat_venue_help();
	foreach ( envelat_venue_fields() as $key => $label ) {
		$value = (string) get_post_meta( $post->ID, "envelat_$key", true );
		$id    = 'envelat-venue-' . $key;
		$name  = 'envelat_venue[' . $key . ']';
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br>';
		if ( isset( $choices[ $key ] ) ) {
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( array( '' => __( 'Not stated', 'envelat' ) ) + $choices[ $key ] as $option => $text ) {
				echo '<option value="' . esc_attr( $option ) . '"' . selected( $value, $option, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select>';
		} elseif ( in_array( $key, array( 'directions', 'access', 'metro', 'bus', 'train' ), true ) ) {
			echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="3" class="large-text">' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="large-text">';
		}
		echo isset( $help[ $key ] ) ? '<br><span class="description">' . esc_html( $help[ $key ] ) . '</span></p>' : '</p>';
	}
}

function envelat_venue_geocode_field( WP_Post $post ): void {
	if ( 'envelat_venue' === $post->post_type ) {
		echo '<p><label><input type="checkbox" name="envelat_geocode" value="1"> ' . esc_html__( 'Find the coordinates from the address when saving (sends the address to OpenStreetMap)', 'envelat' ) . '</label></p>';
	}
}
add_action( 'edit_form_after_title', 'envelat_venue_geocode_field' );

function envelat_add_venue_box(): void {
	add_meta_box( 'envelat-venue', __( 'Venue details', 'envelat' ), 'envelat_venue_meta_box', 'envelat_venue', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_add_venue_box' );

function envelat_venue_save_post( int $post_id ): void {
	if ( ! isset( $_POST['envelat_venue_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_venue_nonce'] ), 'envelat_venue' ) ) {
		return;
	}
	$input = (array) wp_unslash( $_POST['envelat_venue'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! empty( $_POST['envelat_geocode'] ) ) {
		$input = envelat_geocode( sanitize_text_field( $input['address'] ?? '' ) ) + $input;
	}
	envelat_save_venue( $post_id, $input );
}
add_action( 'save_post_envelat_venue', 'envelat_venue_save_post' );

/** El desplegable de seu a la pantalla d'un espai. */
function envelat_space_venue_field( $term = null ): void {
	$value = $term instanceof WP_Term ? (int) get_term_meta( $term->term_id, 'envelat_venue', true ) : 0;
	$field = '<select id="envelat-space-venue" name="envelat_space_venue"><option value="0">—</option>';
	foreach ( get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $venue ) {
		$field .= '<option value="' . (int) $venue->ID . '"' . selected( $value, $venue->ID, false ) . '>' . esc_html( get_the_title( $venue ) ) . '</option>';
	}
	$field .= '</select>';
	$label  = '<label for="envelat-space-venue">' . esc_html__( 'Venue', 'envelat' ) . '</label>';
	echo $term instanceof WP_Term ? '<tr class="form-field"><th>' . $label . '</th><td>' . $field . '</td></tr>' : '<div class="form-field">' . $label . $field . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
}
add_action( 'envelat_space_add_form_fields', 'envelat_space_venue_field' );
add_action( 'envelat_space_edit_form_fields', 'envelat_space_venue_field' );

/** Com s'arriba a la sala: surt en posar-se sobre el nom, a la pàgina de l'activitat. */
function envelat_space_note_field( $term = null ): void {
	$value = $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, 'envelat_note', true ) : '';
	$field = '<textarea id="envelat-space-note" name="envelat_space_note" rows="3">' . esc_textarea( $value ) . '</textarea><p class="description">' . esc_html__( 'Shown when someone points at or touches the name of the space. Example: enter through the main building, on the right.', 'envelat' ) . '</p>';
	$label = '<label for="envelat-space-note">' . esc_html__( 'How to find this space', 'envelat' ) . '</label>';
	echo $term instanceof WP_Term ? '<tr class="form-field"><th>' . $label . '</th><td>' . $field . '</td></tr>' : '<div class="form-field">' . $label . $field . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
}
add_action( 'envelat_space_add_form_fields', 'envelat_space_note_field' );
add_action( 'envelat_space_edit_form_fields', 'envelat_space_note_field' );

function envelat_save_space_note( int $term_id ): void {
	// WordPress ja ha comprovat el nonce del formulari de termes.
	if ( isset( $_POST['envelat_space_note'] ) && is_string( $_POST['envelat_space_note'] ) && current_user_can( 'manage_categories' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		update_term_meta( $term_id, 'envelat_note', wp_slash( sanitize_textarea_field( wp_unslash( $_POST['envelat_space_note'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}
}
add_action( 'created_envelat_space', 'envelat_save_space_note' );
add_action( 'edited_envelat_space', 'envelat_save_space_note' );

/** Accés amb cadira de rodes de cada sala, i com és. */
function envelat_space_access_field( $term = null ): void {
	$level = $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, 'envelat_access_level', true ) : '';
	$text  = $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, 'envelat_access', true ) : '';
	$field = '<select id="envelat-space-level" name="envelat_space_level">';
	foreach ( array( '' => __( 'The one of the venue', 'envelat' ) ) + envelat_access_levels() as $option => $label ) {
		$field .= '<option value="' . esc_attr( $option ) . '"' . selected( $level, $option, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$field .= '</select>';
	$have   = $term instanceof WP_Term ? (array) get_term_meta( $term->term_id, 'envelat_features', true ) : array();
	// El camp ocult fa que es puguin desmarcar totes.
	$boxes  = '<input type="hidden" name="envelat_space_features[]" value="">';
	foreach ( envelat_access_features() as $key => $label ) {
		$boxes .= '<label style="display:block"><input type="checkbox" name="envelat_space_features[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $have, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	foreach ( array(
		array( 'envelat-space-features', __( 'What this space has', 'envelat' ), '<fieldset id="envelat-space-features">' . $boxes . '</fieldset>' ),
		array( 'envelat-space-level', __( 'Wheelchair access', 'envelat' ), $field ),
		array( 'envelat-space-access', __( 'Accessibility details', 'envelat' ), '<textarea id="envelat-space-access" name="envelat_space_access" rows="3">' . esc_textarea( $text ) . '</textarea>' ),
	) as list( $id, $label, $input ) ) {
		$label = '<label for="' . $id . '">' . esc_html( $label ) . '</label>';
		echo $term instanceof WP_Term ? '<tr class="form-field"><th>' . $label . '</th><td>' . $input . '</td></tr>' : '<div class="form-field">' . $label . $input . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
	}
}
add_action( 'envelat_space_add_form_fields', 'envelat_space_access_field' );
add_action( 'envelat_space_edit_form_fields', 'envelat_space_access_field' );

function envelat_save_space_access( int $term_id ): void {
	// phpcs:disable WordPress.Security.NonceVerification -- WordPress ja ha comprovat el nonce del formulari de termes.
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	if ( isset( $_POST['envelat_space_level'] ) && is_string( $_POST['envelat_space_level'] ) ) {
		$level = sanitize_key( $_POST['envelat_space_level'] );
		update_term_meta( $term_id, 'envelat_access_level', array_key_exists( $level, envelat_access_levels() ) ? $level : '' );
	}
	if ( isset( $_POST['envelat_space_features'] ) && is_array( $_POST['envelat_space_features'] ) ) {
		$chosen = array_map( 'sanitize_key', wp_unslash( $_POST['envelat_space_features'] ) );
		update_term_meta( $term_id, 'envelat_features', array_values( array_intersect( array_keys( envelat_access_features() ), $chosen ) ) );
	}
	if ( isset( $_POST['envelat_space_access'] ) && is_string( $_POST['envelat_space_access'] ) ) {
		update_term_meta( $term_id, 'envelat_access', wp_slash( sanitize_textarea_field( wp_unslash( $_POST['envelat_space_access'] ) ) ) );
	}
	// phpcs:enable
}
add_action( 'created_envelat_space', 'envelat_save_space_access' );
add_action( 'edited_envelat_space', 'envelat_save_space_access' );

function envelat_save_space_venue( int $term_id ): void {
	// WordPress ja ha comprovat el nonce del formulari de termes.
	if ( isset( $_POST['envelat_space_venue'] ) && current_user_can( 'manage_categories' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		update_term_meta( $term_id, 'envelat_venue', absint( $_POST['envelat_space_venue'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}
}
add_action( 'created_envelat_space', 'envelat_save_space_venue' );
add_action( 'edited_envelat_space', 'envelat_save_space_venue' );
