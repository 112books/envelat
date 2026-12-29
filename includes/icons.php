<?php
/**
 * Icones opcionals dels tipus d'esdeveniment. Són de Lucide (llicència ISC, assets/icons/LICENSE.txt).
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> fitxer => nom que es veu al desplegable. */
function envelat_icons(): array {
	return array(
		'guitar'          => __( 'Music', 'envelat' ),
		'mic'             => __( 'Singing or talk', 'envelat' ),
		'drama'           => __( 'Theatre', 'envelat' ),
		'clapperboard'    => __( 'Cinema and video', 'envelat' ),
		'footprints'      => __( 'Dance or walks', 'envelat' ),
		'palette'         => __( 'Art and exhibitions', 'envelat' ),
		'camera'          => __( 'Photography', 'envelat' ),
		'book-open'       => __( 'Reading and books', 'envelat' ),
		'messages-square' => __( 'Debate and meetings', 'envelat' ),
		'megaphone'       => __( 'Campaigns and announcements', 'envelat' ),
		'graduation-cap'  => __( 'Courses and training', 'envelat' ),
		'hammer'          => __( 'Workshops and repairs', 'envelat' ),
		'scissors'        => __( 'Crafts and sewing', 'envelat' ),
		'monitor'         => __( 'Technology', 'envelat' ),
		'baby'            => __( 'Early childhood', 'envelat' ),
		'users'           => __( 'Family and community', 'envelat' ),
		'gamepad-2'       => __( 'Games', 'envelat' ),
		'dumbbell'        => __( 'Sport', 'envelat' ),
		'heart'           => __( 'Health and care', 'envelat' ),
		'leaf'            => __( 'Environment', 'envelat' ),
		'sprout'          => __( 'Gardening and allotments', 'envelat' ),
		'utensils'        => __( 'Food and cooking', 'envelat' ),
		'coffee'          => __( 'Social gathering', 'envelat' ),
		'store'           => __( 'Market or fair', 'envelat' ),
		'party-popper'    => __( 'Festival and celebration', 'envelat' ),
		'sparkles'        => __( 'Special event', 'envelat' ),
		'ticket'          => __( 'Ticketed show', 'envelat' ),
	);
}

/** El dibuix d'una icona de la llista, decoratiu; '' si no hi és. */
function envelat_icon_svg( string $key ): string {
	static $cache = array();
	if ( ! isset( envelat_icons()[ $key ] ) ) {
		return '';
	}
	if ( ! isset( $cache[ $key ] ) ) {
		$svg = (string) file_get_contents( ENVELAT_DIR . "assets/icons/$key.svg" );
		$svg = substr( $svg, (int) strpos( $svg, '<svg' ) );
		// La mida la dona el text que l'acompanya.
		$svg           = preg_replace( '/\s(width|height|class)="[^"]*"/', '', $svg );
		$cache[ $key ] = str_replace( '<svg', '<svg class="envelat-type-icon" width="1em" height="1em" aria-hidden="true" focusable="false"', $svg );
	}
	return $cache[ $key ];
}

function envelat_type_icon( int $term_id ): string {
	return envelat_icon_svg( (string) get_term_meta( $term_id, 'envelat_icon', true ) );
}

/** La icona del primer tipus d'un esdeveniment. */
function envelat_event_icon( int $post_id ): string {
	$types = get_the_terms( $post_id, 'envelat_type' );
	return $types && ! is_wp_error( $types ) ? envelat_type_icon( $types[0]->term_id ) : '';
}

/** Desplegable amb la mostra al costat; el guió dels ajustos la canvia en triar. */
function envelat_icon_select( string $name, string $value ): void {
	echo '<label>' . esc_html__( 'Icon', 'envelat' ) . ' <select name="' . esc_attr( $name ) . '" data-envelat-icon><option value="">' . esc_html__( 'No icon', 'envelat' ) . '</option>';
	foreach ( envelat_icons() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '" data-src="' . esc_url( plugins_url( "assets/icons/$key.svg", ENVELAT_FILE ) ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label> <span class="envelat-icon-preview" style="display:inline-block;font-size:22px;vertical-align:middle;min-width:1em">';
	echo '' === $value || ! isset( envelat_icons()[ $value ] ) ? '' : '<img alt="" width="22" height="22" src="' . esc_url( plugins_url( "assets/icons/$value.svg", ENVELAT_FILE ) ) . '">';
	echo '</span>';
}

/** La mateixa tria a la pantalla d'un tipus. */
function envelat_type_icon_field( $term = null ): void {
	$value = $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, 'envelat_icon', true ) : '';
	ob_start();
	envelat_icon_select( 'envelat_type_icon', $value );
	$field = ob_get_clean();
	echo $term instanceof WP_Term ? '<tr class="form-field"><th></th><td>' . $field . '</td></tr>' : '<div class="form-field">' . $field . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
}
add_action( 'envelat_type_add_form_fields', 'envelat_type_icon_field' );
add_action( 'envelat_type_edit_form_fields', 'envelat_type_icon_field' );

function envelat_save_type_icon( int $term_id ): void {
	// WordPress ja ha comprovat el nonce del formulari de termes.
	if ( isset( $_POST['envelat_type_icon'] ) && is_string( $_POST['envelat_type_icon'] ) && current_user_can( 'manage_categories' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$key = sanitize_key( $_POST['envelat_type_icon'] ); // phpcs:ignore WordPress.Security.NonceVerification
		update_term_meta( $term_id, 'envelat_icon', isset( envelat_icons()[ $key ] ) ? $key : '' );
	}
}
add_action( 'created_envelat_type', 'envelat_save_type_icon' );
add_action( 'edited_envelat_type', 'envelat_save_type_icon' );

function envelat_type_icon_assets( string $hook ): void {
	if ( in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) && 'envelat_type' === get_current_screen()->taxonomy ) {
		wp_enqueue_script( 'envelat-setup', plugins_url( 'assets/setup.js', ENVELAT_FILE ), array(), (string) filemtime( ENVELAT_DIR . 'assets/setup.js' ), true );
	}
}
add_action( 'admin_enqueue_scripts', 'envelat_type_icon_assets' );
