<?php
/**
 * Els blocs de seus i sales de la pàgina d'ajustos, i les ajudes dels codis i les coordenades.
 */

defined( 'ABSPATH' ) || exit;

/** Una fila de sala: en blanc per a una de nova, o amb l'id de la que ja hi és (i es pot reanomenar). */
function envelat_setup_space_row( string $base, int $i, int $id, string $name ): void {
	echo '<div data-envelat-space style="margin:0 0 6px"><input type="hidden" name="' . esc_attr( "{$base}[$i][id]" ) . '" value="' . ( $id ?: '' ) . '">';
	echo '<label><span class="screen-reader-text">' . esc_html__( 'Space name', 'envelat' ) . '</span><input type="text" class="regular-text" name="' . esc_attr( "{$base}[$i][name]" ) . '" value="' . esc_attr( $name ) . '" placeholder="' . esc_attr__( 'Space name', 'envelat' ) . '"></label>';
	if ( $id ) {
		echo ' <a href="' . esc_url( admin_url( "term.php?taxonomy=envelat_space&post_type=envelat_event&tag_ID=$id" ) ) . '">' . esc_html__( 'Capacity, photo and access', 'envelat' ) . '</a>';
	}
	echo '</div>';
}

/** @param WP_Term[] $spaces */
function envelat_setup_space_list( string $base, array $spaces ): void {
	echo '<div data-envelat-spaces>';
	$i = 0;
	foreach ( $spaces as $space ) {
		envelat_setup_space_row( $base, $i++, (int) $space->term_id, html_entity_decode( $space->name, ENT_QUOTES, 'UTF-8' ) );
	}
	envelat_setup_space_row( $base, $i, 0, '' );
	echo '</div><p><button type="button" class="button" data-envelat-add-space>' . esc_html__( 'Add a space', 'envelat' ) . '</button></p>';
}

/** @param WP_Term[] $spaces */
function envelat_setup_venue_block( int $row, ?WP_Post $venue, array $spaces ): void {
	$get  = static fn( $key ) => $venue ? (string) get_post_meta( $venue->ID, "envelat_$key", true ) : '';
	$base = "envelat[venues][$row]";
	echo '<fieldset data-envelat-venue style="border:1px solid #c3c4c7;background:#fff;padding:12px 16px;margin:0 0 16px;max-width:60em">';
	echo '<legend style="font-weight:600;padding:0 6px">' . esc_html( $venue ? html_entity_decode( $venue->post_title, ENT_QUOTES, 'UTF-8' ) : __( 'New venue', 'envelat' ) ) . '</legend>';
	echo '<input type="hidden" name="' . esc_attr( $base ) . '[id]" value="' . ( $venue ? (int) $venue->ID : '' ) . '"><p>';
	envelat_field( __( 'Venue name', 'envelat' ), "{$base}[name]", $venue ? html_entity_decode( $venue->post_title, ENT_QUOTES, 'UTF-8' ) : '', 'text', 'class="regular-text"' );
	envelat_field( __( 'Address', 'envelat' ), "{$base}[address]", $get( 'address' ), 'text', 'class="regular-text"' );
	envelat_field( __( 'How to get there', 'envelat' ), "{$base}[directions]", $get( 'directions' ), 'text', 'class="regular-text"' );
	echo '</p><p>';
	envelat_field( __( 'Latitude', 'envelat' ), "{$base}[lat]", $get( 'lat' ), 'text', 'size="12"' );
	envelat_field( __( 'Longitude', 'envelat' ), "{$base}[lon]", $get( 'lon' ), 'text', 'size="12"' );
	envelat_map_link( $get( 'lat' ), $get( 'lon' ), $get( 'address' ) );
	echo '</p><p><strong>' . esc_html__( 'Spaces of this venue', 'envelat' ) . '</strong></p>';
	envelat_setup_space_list( "{$base}[spaces]", $spaces );
	if ( $venue ) {
		echo '<p><a href="' . esc_url( (string) get_edit_post_link( $venue->ID ) ) . '">' . esc_html__( 'Transport, parking and access of this venue', 'envelat' ) . '</a></p>';
	}
	echo '</fieldset>';
}

/** La secció sencera: cada seu amb les seves sales, i a part les que no en tenen cap. */
function envelat_setup_venues_section(): void {
	$venues = get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	$terms  = get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) );
	$by     = array();
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		$venue          = (int) get_term_meta( $term->term_id, 'envelat_venue', true );
		$by[ $venue && 'publish' === get_post_status( $venue ) ? $venue : 0 ][] = $term;
	}
	echo '<h2>' . esc_html__( '3. Venues and their spaces', 'envelat' ) . '</h2><p>' . esc_html__( 'A venue is an address; its spaces are the rooms where things happen. With a single address, one venue is enough.', 'envelat' ) . '</p><div data-envelat-venues data-envelat-new="' . esc_attr__( 'New venue', 'envelat' ) . '">';
	$row = 0;
	foreach ( $venues as $venue ) {
		envelat_setup_venue_block( $row++, $venue, $by[ $venue->ID ] ?? array() );
	}
	if ( ! $venues ) {
		envelat_setup_venue_block( $row, null, array() );
	}
	echo '</div><p><button type="button" class="button" data-envelat-add-venue>' . esc_html__( 'Add another venue', 'envelat' ) . '</button></p>';
	if ( ! empty( $by[0] ) ) {
		echo '<div style="max-width:60em"><h3>' . esc_html__( 'Spaces without a venue', 'envelat' ) . '</h3><p>' . esc_html__( 'Assign each one from its own screen, under Events > Spaces.', 'envelat' ) . '</p>';
		envelat_setup_space_list( 'envelat[orphans]', $by[0] );
		echo '</div>';
	}
}

/** Per comprovar les coordenades, o trobar-les a mà. */
function envelat_map_link( string $lat, string $lon, string $address ): void {
	if ( '' !== $lat && '' !== $lon ) {
		$url = "https://www.openstreetmap.org/?mlat=$lat&mlon=$lon#map=18/$lat/$lon";
		$text = __( 'Check on the map', 'envelat' );
	} else {
		$url  = 'https://www.openstreetmap.org/search?query=' . rawurlencode( $address );
		$text = __( 'Look it up on the map', 'envelat' );
	}
	echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . ' (openstreetmap.org)</a>';
}

/** Coordenades d'una adreça: es calculen si falten, o si l'adreça canvia i no s'han tocat a mà. */
function envelat_fill_coordinates( array $now, array $before, string $town = '' ): array {
	$moved = ( $now['address'] ?? '' ) !== ( $before['address'] ?? '' ) && ( $now['lat'] ?? '' ) === ( $before['lat'] ?? '' ) && ( $now['lon'] ?? '' ) === ( $before['lon'] ?? '' );
	$what  = trim( (string) ( $now['address'] ?? '' ) ) ?: $town;
	if ( $what && ( $moved || '' === (string) ( $now['lat'] ?? '' ) ) ) {
		$found = envelat_geocode( $what );
		if ( $found ) {
			return $found + $now;
		}
	}
	return $now;
}

/** @return array<string,string> codis de país de dues lletres amb el nom en l'idioma del web si el servidor el sap. */
function envelat_countries(): array {
	$codes = 'AD AL AR AT AU AX BA BB BE BG BJ BO BR BS BW BY BZ CA CD CG CH CL CN CO CR CU CY CZ DE DK DO DZ EC EE EG ES FI FO FR GA GB GD GE GG GI GL GM GR GT GY HK HN HR HT HU ID IE IM IS IT JE JM JP KE KR KZ LI LS LT LU LV MA MC MD ME MG MK MN MS MT MX MZ NA NE NG NI NL NO NZ PA PE PG PH PL PR PT PY RO RS RU SC SE SG SI SJ SK SM SN SR SV TG TN TR TZ UA US UY VA VE VN ZA ZW';
	$out   = array();
	foreach ( explode( ' ', $codes ) as $code ) {
		$name         = class_exists( 'Locale' ) ? \Locale::getDisplayRegion( "-$code", get_locale() ) : '';
		$out[ $code ] = $name && $name !== $code ? $name : $code;
	}
	return $out;
}

/** @return array<string,string> codis ISO 3166-2 de les comunitats autònomes. */
function envelat_regions(): array {
	return array(
		'ES-AN' => 'Andalucía', 'ES-AR' => 'Aragón', 'ES-AS' => 'Asturias', 'ES-CB' => 'Cantabria', 'ES-CE' => 'Ceuta', 'ES-CL' => 'Castilla y León', 'ES-CM' => 'Castilla-La Mancha', 'ES-CN' => 'Canarias', 'ES-CT' => 'Catalunya', 'ES-EX' => 'Extremadura', 'ES-GA' => 'Galicia', 'ES-IB' => 'Illes Balears', 'ES-MC' => 'Región de Murcia', 'ES-MD' => 'Comunidad de Madrid', 'ES-ML' => 'Melilla', 'ES-NC' => 'Navarra', 'ES-PV' => 'Euskadi', 'ES-RI' => 'La Rioja', 'ES-VC' => 'Comunitat Valenciana',
	);
}

/** Les llistes que es despleguen en escriure un codi, i on consultar-los tots. */
function envelat_code_help(): void {
	foreach ( array( 'envelat-countries' => envelat_countries(), 'envelat-regions' => envelat_regions() ) as $id => $list ) {
		echo '<datalist id="' . esc_attr( $id ) . '">';
		foreach ( $list as $code => $name ) {
			echo '<option value="' . esc_attr( $code ) . '">' . esc_html( $name ) . '</option>';
		}
		echo '</datalist>';
	}
	echo '<p class="description">' . esc_html__( 'Start typing to choose the country or region code. All countries, their codes and regions:', 'envelat' ) . ' <a href="https://date.nager.at/Country" target="_blank" rel="noopener">date.nager.at/Country</a></p>';
}
