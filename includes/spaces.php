<?php
/**
 * La fitxa de cada sala: aforament, història, material i què es permet.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,array{0:string,1:string}> camp => etiqueta i mena (line, long o image). */
function envelat_space_fields(): array {
	return array(
		'photo'      => array( __( 'Photograph', 'envelat' ), 'image' ),
		'capacity'   => array( __( 'Capacity', 'envelat' ), 'line' ),
		'size'       => array( __( 'Size and measurements', 'envelat' ), 'line' ),
		'history'    => array( __( 'History and character', 'envelat' ), 'long' ),
		'sound'      => array( __( 'Sound equipment', 'envelat' ), 'long' ),
		'lighting'   => array( __( 'Lighting', 'envelat' ), 'long' ),
		'projection' => array( __( 'Projection and screen', 'envelat' ), 'long' ),
		'backline'   => array( __( 'Backline', 'envelat' ), 'long' ),
		'included'   => array( __( 'Services included', 'envelat' ), 'long' ),
		'allowed'    => array( __( 'What is allowed and what is not', 'envelat' ), 'long' ),
	);
}

/** Desa només els camps coneguts que arriben. */
function envelat_save_space_fields( int $term_id, array $input ): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	foreach ( array_intersect_key( $input, envelat_space_fields() ) as $key => $value ) {
		$kind  = envelat_space_fields()[ $key ][1];
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = 'image' === $kind ? (string) ( absint( $value ) ?: '' ) : ( 'long' === $kind ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) );
		if ( '' === $value ) {
			delete_term_meta( $term_id, "envelat_$key" );
		} else {
			update_term_meta( $term_id, "envelat_$key", wp_slash( $value ) );
		}
	}
}

function envelat_space_has_sheet( int $term_id ): bool {
	foreach ( array_keys( envelat_space_fields() ) as $key ) {
		if ( '' !== (string) get_term_meta( $term_id, "envelat_$key", true ) ) {
			return true;
		}
	}
	return false;
}

/** La fitxa pública: només el que s'ha omplert, i l'accessibilitat que ja consta a la sala. */
function envelat_space_sheet_html( WP_Term $term ): string {
	if ( ! envelat_space_has_sheet( $term->term_id ) ) {
		return '';
	}
	$photo = '';
	$rows  = '';
	foreach ( envelat_space_fields() as $key => list( $label, $kind ) ) {
		$value = (string) get_term_meta( $term->term_id, "envelat_$key", true );
		if ( '' === $value ) {
			continue;
		}
		if ( 'image' === $kind ) {
			$photo = wp_get_attachment_image( (int) $value, 'large', false, array( 'class' => 'envelat-space-photo' ) );
		} else {
			$rows .= '<dt>' . esc_html( $label ) . '</dt><dd>' . ( 'long' === $kind ? nl2br( esc_html( $value ) ) : esc_html( $value ) ) . '</dd>';
		}
	}
	$level    = (string) get_term_meta( $term->term_id, 'envelat_access_level', true );
	$details  = (string) get_term_meta( $term->term_id, 'envelat_access', true );
	$features = envelat_access_list( (array) get_term_meta( $term->term_id, 'envelat_features', true ), envelat_access_features() );
	$access   = ( isset( envelat_access_levels()[ $level ] ) ? '<p>' . esc_html( envelat_access_levels()[ $level ] ) . '</p>' : '' ) . ( $details ? '<p>' . nl2br( esc_html( $details ) ) . '</p>' : '' ) . $features;
	$rows    .= $access ? '<dt>' . esc_html__( 'Accessibility', 'envelat' ) . '</dt><dd>' . $access . '</dd>' : '';
	envelat_enqueue_assets();
	return '<div class="' . esc_attr( envelat_wrap_class( 'envelat-space' ) ) . '">' . $photo . ( $rows ? '<dl>' . $rows . '</dl>' : '' ) . '</div>';
}

function envelat_space_view( $atts ): string {
	$atts = shortcode_atts( array( 'slug' => '' ), $atts, 'envelat_space' );
	$term = $atts['slug'] ? get_term_by( 'slug', sanitize_title( $atts['slug'] ), 'envelat_space' ) : get_queried_object();
	return $term instanceof WP_Term && 'envelat_space' === $term->taxonomy ? envelat_space_sheet_html( $term ) : '';
}
add_shortcode( 'envelat_space', 'envelat_space_view' );

/** A la pàgina de la sala la fitxa surt sola, sota el títol, amb temes clàssics i de blocs. */
function envelat_space_in_archive( string $html ): string {
	static $done = false;
	if ( $done || is_admin() || ! is_tax( 'envelat_space' ) ) {
		return $html;
	}
	$done = true;
	return $html . envelat_space_view( array() );
}
add_filter( 'get_the_archive_description', 'envelat_space_in_archive' );
add_filter( 'render_block_core/query-title', 'envelat_space_in_archive' );

function envelat_space_sheet_form( $term = null ): void {
	foreach ( envelat_space_fields() as $key => list( $label, $kind ) ) {
		$value = $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, "envelat_$key", true ) : '';
		$id    = 'envelat-space-' . $key;
		$name  = 'envelat_space_sheet[' . $key . ']';
		if ( 'image' === $kind ) {
			$input = '<input type="hidden" id="' . $id . '" name="' . $name . '" value="' . esc_attr( $value ) . '"><span data-envelat-preview>' . ( $value ? wp_get_attachment_image( (int) $value, 'thumbnail' ) : '' ) . '</span> <button type="button" class="button" data-envelat-media="' . $id . '">' . esc_html__( 'Choose image', 'envelat' ) . '</button> <button type="button" class="button-link" data-envelat-media-clear="' . $id . '">' . esc_html__( 'Remove', 'envelat' ) . '</button>';
		} elseif ( 'long' === $kind ) {
			$input = '<textarea id="' . $id . '" name="' . $name . '" rows="3">' . esc_textarea( $value ) . '</textarea>';
		} else {
			$input = '<input type="text" id="' . $id . '" name="' . $name . '" value="' . esc_attr( $value ) . '">';
		}
		$label = '<label for="' . $id . '">' . esc_html( $label ) . '</label>';
		echo $term instanceof WP_Term ? '<tr class="form-field"><th>' . $label . '</th><td>' . $input . '</td></tr>' : '<div class="form-field">' . $label . $input . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
	}
}
add_action( 'envelat_space_add_form_fields', 'envelat_space_sheet_form', 20 );
add_action( 'envelat_space_edit_form_fields', 'envelat_space_sheet_form', 20 );

function envelat_save_space_sheet( int $term_id ): void {
	// phpcs:ignore WordPress.Security -- WordPress ja ha comprovat el nonce del formulari de termes; es neteja camp a camp.
	if ( isset( $_POST['envelat_space_sheet'] ) && is_array( $_POST['envelat_space_sheet'] ) ) {
		envelat_save_space_fields( $term_id, wp_unslash( $_POST['envelat_space_sheet'] ) ); // phpcs:ignore WordPress.Security
	}
}
add_action( 'created_envelat_space', 'envelat_save_space_sheet' );
add_action( 'edited_envelat_space', 'envelat_save_space_sheet' );

function envelat_space_media( string $hook ): void {
	if ( in_array( $hook, array( 'term.php', 'edit-tags.php' ), true ) && 'envelat_space' === get_current_screen()->taxonomy ) {
		wp_enqueue_media();
		wp_enqueue_script( 'envelat-space', plugins_url( 'assets/space.js', ENVELAT_FILE ), array( 'media-editor' ), ENVELAT_VERSION, true );
	}
}
add_action( 'admin_enqueue_scripts', 'envelat_space_media' );
