<?php
/**
 * Assistent inicial i ajustos.
 */

defined( 'ABSPATH' ) || exit;

function envelat_setting( string $key ): mixed {
	$defaults = array(
		'org_name'    => '',
		'address'     => '',
		'lat'         => '',
		'lon'         => '',
		'for_profit'  => false,
		'weather'     => false,
		'credit'      => false,
		'delete_data' => false,
		'setup_done'  => false,
	);
	$saved    = get_option( 'envelat_settings', array() );
	return is_array( $saved ) && array_key_exists( $key, $saved ) ? $saved[ $key ] : ( $defaults[ $key ] ?? null );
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
	// Són caselles: si no arriben, és que estan desmarcades.
	foreach ( array( 'for_profit', 'weather', 'credit', 'delete_data' ) as $key ) {
		$settings[ $key ] = ! empty( $input[ $key ] );
	}
	foreach ( array( 'text_privacy', 'text_terms', 'text_contact' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$settings[ $key ] = sanitize_textarea_field( $input[ $key ] );
		}
	}
	if ( isset( $input['brand_color'] ) ) {
		$settings['brand_color'] = (string) sanitize_hex_color( $input['brand_color'] );
	}
	if ( isset( $input['brand_theme'] ) ) {
		$settings['brand_theme'] = 'dark' === $input['brand_theme'] ? 'dark' : 'light';
	}
	if ( isset( $input['contact_email'] ) ) {
		$settings['contact_email'] = sanitize_email( $input['contact_email'] );
	}
	if ( isset( $input['contact_phone'] ) ) {
		$settings['contact_phone'] = sanitize_text_field( $input['contact_phone'] );
	}
	$settings['trust_words'] = ! empty( $input['trust_words'] );
	if ( isset( $input['brand_logo'] ) ) {
		$settings['brand_logo'] = absint( $input['brand_logo'] );
	}
	$settings['setup_done'] = true;
	update_option( 'envelat_settings', $settings );

	foreach ( (array) ( $input['types'] ?? array() ) as $type ) {
		$id    = envelat_ensure_term( (string) ( $type['name'] ?? '' ), 'envelat_type' );
		$color = sanitize_hex_color( $type['color'] ?? '' );
		if ( $id && $color ) {
			update_term_meta( $id, 'envelat_color', $color );
		}
	}
	$spaces = $input['spaces'] ?? array();
	foreach ( is_array( $spaces ) ? $spaces : preg_split( '/\R/', $spaces ) as $space ) {
		envelat_ensure_term( (string) $space, 'envelat_space' );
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

/** El logotip pujat (id), 0 si s'ha demanat treure'l, o null si no canvia. Només imatges; SVG no. */
function envelat_upload_logo(): ?int {
	// phpcs:disable WordPress.Security.NonceVerification -- ja comprovat per qui la crida.
	if ( ! empty( $_POST['envelat_remove_logo'] ) ) {
		return 0;
	}
	if ( empty( $_FILES['envelat_logo']['name'] ) || ! current_user_can( 'upload_files' ) ) {
		return null;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload(
		'envelat_logo',
		0,
		array(),
		array(
			'test_form' => false,
			'mimes'     => array(
				'png'      => 'image/png',
				'jpg|jpeg' => 'image/jpeg',
				'gif'      => 'image/gif',
				'webp'     => 'image/webp',
			),
		)
	);
	// phpcs:enable
	return is_wp_error( $id ) ? null : (int) $id;
}

function envelat_handle_setup(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat' ), 403 );
	}
	check_admin_referer( 'envelat_setup' );
	$input = (array) wp_unslash( $_POST['envelat'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$logo  = envelat_upload_logo();
	if ( null !== $logo ) {
		$input['brand_logo'] = $logo;
	}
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

function envelat_type_row( int $i, string $name, string $color ): void {
	printf(
		'<p><label>%s <input type="text" name="envelat[types][%d][name]" value="%s"></label> <label>%s <input type="color" name="envelat[types][%d][color]" value="%s"></label></p>',
		esc_html__( 'Name', 'envelat' ),
		(int) $i,
		esc_attr( $name ),
		esc_html__( 'Colour', 'envelat' ),
		(int) $i,
		esc_attr( $color )
	);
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

	echo '<h2>' . esc_html__( '1. Your organisation', 'envelat' ) . '</h2><table class="form-table" role="presentation">';
	$fields = array(
		'org_name' => __( 'Name', 'envelat' ),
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
	echo '</table>';

	echo '<h2>' . esc_html__( '2. Event types', 'envelat' ) . '</h2>';
	$terms = get_terms(
		array(
			'taxonomy'   => 'envelat_type',
			'hide_empty' => false,
		)
	);
	$i     = 0;
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		envelat_type_row( $i++, html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), sanitize_hex_color( get_term_meta( $term->term_id, 'envelat_color', true ) ) ?: '#555555' );
	}
	foreach ( array( '#8e3b63', '#1f5f8b', '#2f6b3a' ) as $color ) {
		envelat_type_row( $i++, '', $color );
	}

	echo '<h2><label for="envelat-spaces">' . esc_html__( '3. Spaces', 'envelat' ) . '</label></h2><p>' . esc_html__( 'One per line.', 'envelat' ) . '</p>';
	$spaces = get_terms(
		array(
			'taxonomy'   => 'envelat_space',
			'hide_empty' => false,
			'fields'     => 'names',
		)
	);
	echo '<textarea id="envelat-spaces" name="envelat[spaces]" rows="5" class="large-text">' . esc_textarea( is_array( $spaces ) ? html_entity_decode( implode( "\n", $spaces ), ENT_QUOTES, 'UTF-8' ) : '' ) . '</textarea>';

	echo '<h2>' . esc_html__( '4. Optional', 'envelat' ) . '</h2>';
	envelat_check( 'weather', __( 'Show the weather forecast. The coordinates are sent to Open-Meteo, whose free service is only for non-commercial use.', 'envelat' ) );
	envelat_check( 'credit', __( 'Show "Powered by LinuxBCN.com" under the calendar and the lists.', 'envelat' ) );
	envelat_check( 'for_profit', __( 'We are a for-profit organisation.', 'envelat' ) );
	envelat_check( 'delete_data', __( 'Delete all Envelat data when the plugin is deleted.', 'envelat' ) );
	if ( envelat_setting( 'for_profit' ) ) {
		echo '<p>' . esc_html__( 'Envelat is free software. If you make a profit, please consider a yearly contribution:', 'envelat' ) . ' <a href="https://linuxbcn.com">linuxbcn.com</a></p>';
	}

	echo '<h2>' . esc_html__( '5. Personal data texts', 'envelat' ) . '</h2><p>' . esc_html__( 'Shown to each person before they accept. Have them reviewed by your legal adviser. Empty uses the template.', 'envelat' ) . '</p>';
	$texts = array(
		'text_privacy' => __( 'Privacy information', 'envelat' ),
		'text_terms'   => __( 'Conditions for projects (optional)', 'envelat' ),
		'text_contact' => __( 'Sentence for the future contact checkbox', 'envelat' ),
	);
	foreach ( $texts as $key => $label ) {
		printf( '<p><label for="envelat-%1$s">%2$s</label><br><textarea id="envelat-%1$s" name="envelat[%1$s]" rows="%3$d" class="large-text">%4$s</textarea></p>', esc_attr( $key ), esc_html( $label ), 'text_contact' === $key ? 2 : 6, esc_textarea( (string) envelat_setting( $key ) ) );
	}

	$brand = envelat_brand();
	echo '<h2>' . esc_html__( '6. Look of emails and personal page', 'envelat' ) . '</h2>';
	echo '<p><label for="envelat-logo">' . esc_html__( 'Logo (PNG, JPG or WebP)', 'envelat' ) . '</label><br><input type="file" id="envelat-logo" name="envelat_logo" accept="image/png,image/jpeg,image/gif,image/webp"></p>';
	if ( $brand['logo'] ) {
		echo '<p><img src="' . esc_url( $brand['logo'] ) . '" alt="" style="max-height:60px;background:#ddd;padding:4px"><br><label><input type="checkbox" name="envelat_remove_logo" value="1"> ' . esc_html__( 'Remove the logo', 'envelat' ) . '</label></p>';
	}
	echo '<p><label for="envelat-brand_color">' . esc_html__( 'Brand colour', 'envelat' ) . '</label><br><input type="color" id="envelat-brand_color" name="envelat[brand_color]" value="' . esc_attr( $brand['color'] ) . '"></p>';
	echo '<p>';
	envelat_select(
		__( 'Profile', 'envelat' ),
		'envelat[brand_theme]',
		array(
			'light' => __( 'Light header', 'envelat' ),
			'dark'  => __( 'Dark header', 'envelat' ),
		),
		$brand['theme']
	);
	echo '</p><p><label for="envelat-contact_email">' . esc_html__( 'Contact email shown to people (required to send links)', 'envelat' ) . '</label><br><input type="email" id="envelat-contact_email" class="regular-text" name="envelat[contact_email]" value="' . esc_attr( (string) envelat_setting( 'contact_email' ) ) . '"></p>';

	echo '<p><label for="envelat-contact_phone">' . esc_html__( 'Phone to check an email is genuine (required to send links)', 'envelat' ) . '</label><br><input type="tel" id="envelat-contact_phone" class="regular-text" name="envelat[contact_phone]" value="' . esc_attr( (string) envelat_setting( 'contact_phone' ) ) . '"></p>';
	envelat_check( 'trust_words', __( 'Use a trust word for each person. Tell it to them before sending the link.', 'envelat' ) );

	submit_button( __( 'Save', 'envelat' ) );
	echo '</form></div>';
}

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
