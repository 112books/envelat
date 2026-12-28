<?php
/**
 * Tipus de contingut, taxonomies i camps.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adreces en l'idioma del web (no en el de qui té el tauler obert). Es decideixen un sol cop.
 */
function envelat_slugs(): array {
	$saved = get_option( 'envelat_slugs' );
	if ( is_array( $saved ) && isset( $saved['tag'] ) ) {
		return $saved;
	}
	$locale = get_locale();
	$mo     = new MO();
	foreach ( array( WP_LANG_DIR . "/plugins/envelat-$locale.mo", ENVELAT_DIR . "languages/envelat-$locale.mo" ) as $file ) {
		if ( is_readable( $file ) && $mo->import_from_file( $file ) ) {
			break;
		}
	}
	// Els textos han de constar al fitxer de traduccions.
	$words = array(
		'events' => array( 'events', _x( 'events', 'URL slug', 'envelat' ) ),
		'type'   => array( 'event-type', _x( 'event-type', 'URL slug', 'envelat' ) ),
		'space'  => array( 'space', _x( 'space', 'URL slug', 'envelat' ) ),
		'tag'    => array( 'event-tag', _x( 'event-tag', 'URL slug', 'envelat' ) ),
	);
	$slugs = array();
	foreach ( $words as $key => list( $original ) ) {
		$slugs[ $key ] = sanitize_title( $mo->translate( $original, 'URL slug' ) );
	}
	if ( is_array( $saved ) ) {
		// Les que ja estaven publicades no canvien; les noves demanen refer les adreces.
		$slugs = $saved + $slugs;
		delete_option( 'rewrite_rules' );
	}
	update_option( 'envelat_slugs', $slugs );
	return $slugs;
}

/** Si el web ja té una pàgina amb aquesta adreça, mana la pàgina. */
function envelat_archive_slug(): string|false {
	$slug = envelat_slugs()['events'];
	$page = get_page_by_path( $slug );
	return $page && 'publish' === $page->post_status ? false : $slug;
}

/** En publicar o treure aquesta pàgina cal refer les adreces. */
function envelat_page_changed( int $post_id, WP_Post $post ): void {
	if ( 'page' === $post->post_type && str_starts_with( $post->post_name, envelat_slugs()['events'] ) ) {
		delete_option( 'rewrite_rules' );
	}
}
add_action( 'save_post', 'envelat_page_changed', 10, 2 );

function envelat_register_data(): void {
	$slugs = envelat_slugs();

	register_taxonomy(
		'envelat_tag',
		'envelat_event',
		array(
			'labels'            => array(
				'name'          => __( 'Tags', 'envelat' ),
				'singular_name' => __( 'Tag', 'envelat' ),
				'add_new_item'  => __( 'Add New Tag', 'envelat' ),
			),
			'public'            => true,
			'hierarchical'      => false,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => $slugs['tag'] ),
		)
	);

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
			'menu_icon'    => 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( ENVELAT_DIR . 'assets/menu-icon.svg' ) ),
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', ),
			'has_archive'  => envelat_archive_slug(),
			'rewrite'      => array( 'slug' => $slugs['events'] ),
		)
	);

	$taxonomies = array(
		'envelat_type'  => array( __( 'Event types', 'envelat' ), __( 'Event type', 'envelat' ), $slugs['type'] ),
		'envelat_space' => array( __( 'Spaces', 'envelat' ), __( 'Space', 'envelat' ), $slugs['space'] ),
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
		'envelat_from'       => 'string',
		'envelat_status'     => 'string',
		'envelat_all_day'    => 'string',
		'envelat_price_unknown' => 'boolean',
		'envelat_end'        => 'string',
		'envelat_until'      => 'string',
		'envelat_venue_text' => 'string',
		'envelat_access_level' => 'string',
		'envelat_age'        => 'string',
		'envelat_access_extras' => 'array',
		'envelat_faq'        => 'string',
		'envelat_accompanied' => 'string',
		'envelat_price'      => 'string',
		'envelat_links'      => 'array',
		'envelat_artists'    => 'array',
		'envelat_video'      => 'string',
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
/** @return array<int|string,string> edat recomanada => com es diu. */
function envelat_ages(): array {
	$ages = array( '0' => __( 'All ages', 'envelat' ) );
	foreach ( array( 3, 6, 12, 14, 16 ) as $age ) {
		/* translators: %d: edat. */
		$ages[ (string) $age ] = sprintf( __( 'Recommended from age %d', 'envelat' ), $age );
	}
	return $ages + array( '18' => __( 'Adults only (18 and over)', 'envelat' ) );
}

function envelat_place( int $post_id ): string {
	$external = (string) get_post_meta( $post_id, 'envelat_venue_text', true );
	if ( $external ) {
		return $external;
	}
	$spaces = get_the_terms( $post_id, 'envelat_space' );
	return is_array( $spaces ) ? html_entity_decode( implode( ', ', wp_list_pluck( $spaces, 'name' ) ), ENT_QUOTES, 'UTF-8' ) : '';
}
