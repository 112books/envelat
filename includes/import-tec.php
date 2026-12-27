<?php
/**
 * Importador des de The Events Calendar. Llegeix de la base de dades i no toca mai l'original.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cada activitat per importar. Les sèries amb taula d'aparicions donen una unitat per data.
 *
 * @return array<string,array{post:int,start:string,end:string}> indexat per clau d'origen.
 */
function envelat_import_units(): array {
	global $wpdb;
	$ids   = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tribe_events' AND post_status IN ('publish','future','draft','pending','private') ORDER BY ID" );
	$table = $wpdb->prefix . 'tec_occurrences';
	$dates = array();
	// phpcs:disable WordPress.DB.PreparedSQL -- el nom de la taula ve del prefix.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
		foreach ( $wpdb->get_results( "SELECT post_id, start_date, end_date FROM $table ORDER BY start_date" ) as $row ) {
			$dates[ $row->post_id ][] = array( $row->start_date, $row->end_date );
		}
	}
	// phpcs:enable

	$units = array();
	foreach ( $ids as $id ) {
		$series = isset( $dates[ $id ] ) && count( $dates[ $id ] ) > 1;
		foreach ( $series ? $dates[ $id ] : array( array( get_post_meta( $id, '_EventStartDate', true ), get_post_meta( $id, '_EventEndDate', true ) ) ) as list( $start, $end ) ) {
			$key           = $series ? $id . ':' . substr( $start, 0, 16 ) : (string) $id;
			$units[ $key ] = array(
				'post'  => (int) $id,
				'start' => substr( (string) $start, 0, 16 ),
				'end'   => substr( (string) $end, 0, 16 ),
			);
		}
	}
	return $units;
}

/** Claus d'origen que ja tenen còpia, encara que sigui a la paperera. */
function envelat_imported_keys(): array {
	global $wpdb;
	return $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'envelat_imported_from'" );
}

function envelat_import_preview(): array {
	global $wpdb;
	$units = envelat_import_units();
	$count = static fn( $type ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $type ) );
	return array(
		'events'     => count( $units ),
		'venues'     => $count( 'tribe_venue' ),
		'organizers' => $count( 'tribe_organizer' ),
		'types'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'" ),
		'already'    => count( array_intersect( array_keys( $units ), envelat_imported_keys() ) ),
	);
}

/** Treu els blocs de l'extensió d'origen, a qualsevol nivell. */
function envelat_strip_tribe_blocks( array $blocks ): array {
	$kept = array();
	foreach ( $blocks as $block ) {
		if ( str_starts_with( (string) $block['blockName'], 'tribe/' ) ) {
			continue;
		}
		if ( $block['innerBlocks'] ) {
			$inner   = array();
			$content = array();
			$i       = 0;
			foreach ( $block['innerContent'] as $chunk ) {
				if ( null !== $chunk ) {
					$content[] = $chunk;
					continue;
				}
				$child = envelat_strip_tribe_blocks( array( $block['innerBlocks'][ $i++ ] ) );
				if ( $child ) {
					$inner[]   = $child[0];
					$content[] = null;
				}
			}
			$block['innerBlocks']  = $inner;
			$block['innerContent'] = $content;
		}
		$kept[] = $block;
	}
	return $kept;
}

function envelat_import_price( int $id ): string {
	$cost = trim( (string) get_post_meta( $id, '_EventCost', true ) );
	if ( '' === $cost || '0' === $cost ) {
		return '';
	}
	$symbol = (string) get_post_meta( $id, '_EventCurrencySymbol', true );
	if ( ! is_numeric( str_replace( ',', '.', $cost ) ) || ! $symbol ) {
		return $cost;
	}
	return 'suffix' === get_post_meta( $id, '_EventCurrencyPosition', true ) ? "$cost $symbol" : "$symbol$cost";
}

/** Crea la còpia d'una activitat; retorna el text de l'error o ''. */
function envelat_import_one( string $key, array $unit ): string {
	global $wpdb;
	$source = get_post( $unit['post'] );
	/* translators: %s: títol de l'activitat. */
	$error = sprintf( __( '"%s" has no valid date and was not imported.', 'envelat' ), $source->post_title );
	if ( ! envelat_local_time( $unit['start'] ) ) {
		return $error;
	}

	$content = serialize_blocks( envelat_strip_tribe_blocks( parse_blocks( $source->post_content ) ) );
	$names   = array();
	foreach ( get_post_meta( $source->ID, '_EventOrganizerID' ) as $organizer ) {
		if ( $organizer && get_post( $organizer ) ) {
			$names[] = get_post( $organizer )->post_title;
		}
	}
	if ( $names ) {
		$content .= "\n\n<!-- wp:paragraph -->\n<p>" . esc_html( __( 'Organiser', 'envelat' ) . ': ' . implode( ', ', $names ) ) . "</p>\n<!-- /wp:paragraph -->";
	}

	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'     => 'envelat_event',
				'post_status'   => $source->post_status,
				'post_title'    => $source->post_title,
				'post_content'  => trim( $content ),
				'post_excerpt'  => $source->post_excerpt,
				'post_name'     => $source->post_name,
				'post_author'   => $source->post_author,
				'post_date'     => $source->post_date,
				'post_password' => $source->post_password,
			)
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $source->post_title . ': ' . $id->get_error_message();
	}
	update_post_meta( $id, 'envelat_imported_from', $key );
	update_post_meta( $id, 'envelat_old_slug', $source->post_name );

	$url = (string) get_post_meta( $source->ID, '_EventURL', true );
	envelat_save_fields(
		$id,
		array(
			'start' => $unit['start'],
			'end'   => $unit['end'],
			'price' => envelat_import_price( $source->ID ),
			'links' => $url ? array(
				array(
					'kind' => 'web',
					'url'  => $url,
				),
			) : array(),
		)
	);

	$thumbnail = get_post_meta( $source->ID, '_thumbnail_id', true );
	if ( $thumbnail ) {
		update_post_meta( $id, '_thumbnail_id', $thumbnail );
	}

	$venue = get_post( (int) get_post_meta( $source->ID, '_EventVenueID', true ) );
	if ( $venue && 'tribe_venue' === $venue->post_type ) {
		$space = envelat_ensure_term( $venue->post_title, 'envelat_space' );
		if ( $space ) {
			wp_set_object_terms( $id, array( $space ), 'envelat_space' );
			$address = implode( ', ', array_filter( array( get_post_meta( $venue->ID, '_VenueAddress', true ), get_post_meta( $venue->ID, '_VenueCity', true ) ) ) );
			if ( $address && ! term_description( $space ) ) {
				wp_update_term( $space, 'envelat_space', array( 'description' => wp_slash( $address ) ) );
			}
		}
	}

	$categories = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT t.name FROM {$wpdb->terms} t
			JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
			JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			WHERE tt.taxonomy = 'tribe_events_cat' AND tr.object_id = %d",
			$source->ID
		)
	);
	$types      = array();
	foreach ( $categories as $name ) {
		$types[] = envelat_ensure_term( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ), 'envelat_type' );
	}
	wp_set_object_terms( $id, array_values( array_filter( $types ) ), 'envelat_type' );
	return '';
}

/** Importa un lot. Les que fallen s'aparten perquè no encallin les següents. */
function envelat_import_run( int $batch = 50 ): array {
	$failed  = (array) get_option( 'envelat_import_failed', array() );
	$pending = array_diff_key( envelat_import_units(), array_flip( array_merge( envelat_imported_keys(), $failed ) ) );
	$done    = 0;
	$errors  = array();
	foreach ( array_slice( $pending, 0, max( 1, $batch ), true ) as $key => $unit ) {
		$error = envelat_import_one( (string) $key, $unit );
		if ( $error ) {
			$errors[] = $error;
			$failed[] = (string) $key;
		} else {
			++$done;
		}
	}
	update_option( 'envelat_import_failed', $failed, false );
	return array(
		'done'      => $done,
		'remaining' => count( $pending ) - $done - count( $errors ),
		'errors'    => $errors,
	);
}

/** Adreça nova per a una adreça antiga d'activitat, o ''. */
function envelat_old_address_target( string $request ): string {
	// Mentre l'extensió d'origen hi sigui, les seves adreces són seves.
	if ( post_type_exists( 'tribe_events' ) ) {
		return '';
	}
	$options = (array) get_option( 'tribe_events_calendar_options', array() );
	$base    = preg_quote( $options['singleEventsSlug'] ?? 'event', '#' );
	$path    = (string) wp_parse_url( $request, PHP_URL_PATH );
	if ( ! preg_match( "#/$base/([^/]+)(/\\d{4}-\\d{2}-\\d{2}(/\\d+)?)?/?$#", $path, $match ) ) {
		return '';
	}
	$found = get_posts(
		array(
			'post_type'      => 'envelat_event',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_query'     => array(
				array(
					'key'   => 'envelat_old_slug',
					'value' => sanitize_title( $match[1] ),
				),
			),
		)
	);
	return $found ? (string) get_permalink( $found[0] ) : '';
}

function envelat_redirect_old_address(): void {
	if ( ! is_404() || empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$target = envelat_old_address_target( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
	if ( $target ) {
		wp_safe_redirect( $target, 301 );
		exit;
	}
}
// Abans que WordPress intenti endevinar l'adreça.
add_action( 'template_redirect', 'envelat_redirect_old_address', 9 );

function envelat_handle_import(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat' ), 403 );
	}
	check_admin_referer( 'envelat_import' );
	set_transient( 'envelat_import_result', envelat_import_run(), HOUR_IN_SECONDS );
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_event&page=envelat-import&done=1' ) );
	exit;
}
add_action( 'admin_post_envelat_import', 'envelat_handle_import' );

function envelat_import_page(): void {
	echo '<div class="wrap"><h1>' . esc_html__( 'Import from The Events Calendar', 'envelat' ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification -- només mostra el resultat.
	if ( isset( $_GET['done'] ) ) {
		$result = get_transient( 'envelat_import_result' );
		if ( $result ) {
			/* translators: 1: importades, 2: pendents. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Imported: %1$d. Still to import: %2$d.', 'envelat' ), $result['done'], $result['remaining'] ) ) . '</p>';
			foreach ( $result['errors'] as $error ) {
				echo '<p>' . esc_html( $error ) . '</p>';
			}
			echo '</div>';
		}
	} else {
		// En tornar a entrar es reintenten les que havien fallat.
		delete_option( 'envelat_import_failed' );
	}

	$preview = envelat_import_preview();
	$labels  = array(
		'events'     => __( 'Events', 'envelat' ),
		'venues'     => __( 'Venues', 'envelat' ),
		'organizers' => __( 'Organisers', 'envelat' ),
		'types'      => __( 'Categories', 'envelat' ),
		'already'    => __( 'Events already imported', 'envelat' ),
	);
	echo '<table class="widefat striped" style="max-width:30em"><tbody>';
	foreach ( $labels as $key => $label ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . (int) $preview[ $key ] . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p>' . esc_html__( 'Nothing is deleted or changed in the original events. Make a backup of your site before importing. Each click imports up to 50 events.', 'envelat' ) . '</p>';
	if ( $preview['events'] > $preview['already'] ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="envelat_import">';
		wp_nonce_field( 'envelat_import' );
		submit_button( __( 'Import', 'envelat' ) );
		echo '</form>';
	}
	echo '</div>';
}

function envelat_import_menu(): void {
	add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Import from The Events Calendar', 'envelat' ), __( 'Import', 'envelat' ), 'manage_options', 'envelat-import', 'envelat_import_page' );
}
add_action( 'admin_menu', 'envelat_import_menu' );
