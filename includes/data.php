<?php
/**
 * Tipus de contingut, taxonomies i camps.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_data(): void {
	$slug = _x( 'events', 'URL slug', 'envelat' );

	register_post_type(
		'envelat_event',
		array(
			'labels'       => array(
				'name'          => __( 'Events', 'envelat' ),
				'singular_name' => __( 'Event', 'envelat' ),
				'add_new_item'  => __( 'Add New Event', 'envelat' ),
				'edit_item'     => __( 'Edit Event', 'envelat' ),
				'all_items'     => __( 'All Events', 'envelat' ),
				'search_items'  => __( 'Search Events', 'envelat' ),
				'not_found'     => __( 'No events found.', 'envelat' ),
			),
			'public'       => true,
			'show_in_rest' => true,
			'menu_icon'    => 'dashicons-calendar-alt',
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', ),
			'has_archive'  => $slug,
			'rewrite'      => array( 'slug' => $slug ),
		)
	);

	$taxonomies = array(
		'envelat_type'  => array( __( 'Event types', 'envelat' ), __( 'Event type', 'envelat' ), _x( 'event-type', 'URL slug', 'envelat' ) ),
		'envelat_space' => array( __( 'Spaces', 'envelat' ), __( 'Space', 'envelat' ), _x( 'space', 'URL slug', 'envelat' ) ),
	);
	foreach ( $taxonomies as $name => list( $plural, $singular, $url ) ) {
		register_taxonomy(
			$name,
			'envelat_event',
			array(
				'labels'            => array(
					'name'          => $plural,
					'singular_name' => $singular,
				),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => $url ),
			)
		);
	}

	register_term_meta(
		'envelat_type',
		'envelat_color',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_hex_color',
		)
	);

	// Les dates són en hora local del web, format 'Y-m-d H:i'. S'editen només des de la caixa pròpia.
	$fields = array(
		'envelat_start'      => 'string',
		'envelat_end'        => 'string',
		'envelat_until'      => 'string',
		'envelat_venue_text' => 'string',
		'envelat_price'      => 'string',
		'envelat_links'      => 'array',
		'envelat_repeat'     => 'object',
	);
	foreach ( $fields as $key => $type ) {
		register_post_meta(
			'envelat_event',
			$key,
			array(
				'type'   => $type,
				'single' => true,
			)
		);
	}
}
add_action( 'init', 'envelat_register_data' );

/** Els camps propis no surten al quadre de camps personalitzats. */
function envelat_protect_meta( bool $protected, string $key ): bool {
	return $protected || str_starts_with( $key, 'envelat_' );
}
add_filter( 'is_protected_meta', 'envelat_protect_meta', 10, 2 );

function envelat_activate(): void {
	envelat_register_feeds();
	envelat_register_data();
	flush_rewrite_rules();
	add_option( 'envelat_redirect', 1 );
}
register_activation_hook( ENVELAT_FILE, 'envelat_activate' );
register_deactivation_hook( ENVELAT_FILE, 'flush_rewrite_rules' );

/** Lloc d'una activitat: el lloc extern o els noms dels espais. */
function envelat_place( int $post_id ): string {
	$external = (string) get_post_meta( $post_id, 'envelat_venue_text', true );
	if ( $external ) {
		return $external;
	}
	$spaces = get_the_terms( $post_id, 'envelat_space' );
	return is_array( $spaces ) ? html_entity_decode( implode( ', ', wp_list_pluck( $spaces, 'name' ) ), ENT_QUOTES, 'UTF-8' ) : '';
}
