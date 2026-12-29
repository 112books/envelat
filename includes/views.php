<?php
/**
 * Llistats, calendari, fitxa, blocs i codis curts.
 */

defined( 'ABSPATH' ) || exit;

/** Format d'una hora local segons l'idioma del web. */
function envelat_date( string $format, string $local ): string {
	return (string) wp_date( $format, ( new DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp() );
}

function envelat_price_label( int $post_id ): string {
	$price = (string) get_post_meta( $post_id, 'envelat_price', true );
	if ( '' !== $price ) {
		return $price;
	}
	// Importada sense preu: no es pot anunciar com a gratuïta.
	return get_post_meta( $post_id, 'envelat_price_unknown', true ) ? '' : __( 'Free', 'envelat' );
}

/** Primer tipus de l'activitat i el seu color. */
function envelat_type_of( int $post_id ): array {
	$types = get_the_terms( $post_id, 'envelat_type' );
	if ( ! is_array( $types ) ) {
		return array( '', '#555555' );
	}
	return array( $types[0]->name, sanitize_hex_color( get_term_meta( $types[0]->term_id, 'envelat_color', true ) ) ?: '#555555' );
}

function envelat_enqueue_assets(): void {
	wp_enqueue_style( 'envelat' );
	wp_enqueue_script( 'envelat' );
}

/** Els elements d'una llista d'activitats. */
function envelat_items( array $events, array $anchors = array() ): string {
	$out = '';
	foreach ( $events as $event ) {
		$id                   = $event['id'];
		list( $type, $color ) = envelat_type_of( $id );
		$day                  = substr( $event['start'], 0, 10 );
		$anchor               = '';
		if ( isset( $anchors[ $day ] ) ) {
			$anchor = ' id="envelat-' . esc_attr( $day ) . '" tabindex="-1"';
			unset( $anchors[ $day ] );
		}
		// Si dura més d'un dia, el que importa és fins quan.
		$lasts = substr( $event['start'], 0, 10 ) !== substr( $event['end'], 0, 10 );
		$meta  = array_filter(
			array(
				$lasts
					/* translators: %s: últim dia. */
					? sprintf( __( 'Until %s', 'envelat' ), envelat_date( 'j F', $event['end'] ) )
					: envelat_date( 'D', $event['start'] ) . ' ' . envelat_time_label( $id, $event['start'] ),
				envelat_place( $id ),
				envelat_price_label( $id ),
			)
		);
		$out .= '<li class="envelat-item"' . $anchor . ' style="--envelat-c:' . esc_attr( $color ) . '">';
		$out .= '<time class="envelat-day" datetime="' . esc_attr( str_replace( ' ', 'T', $event['start'] ) ) . '"><strong>' . esc_html( envelat_date( 'j', $event['start'] ) ) . '</strong>' . esc_html( envelat_date( 'M', $event['start'] ) ) . '</time>';
		$out .= '<div class="envelat-thumb">' . get_the_post_thumbnail( $id, 'medium_large', array( 'alt' => '' ) ) . '</div><div>';
		if ( $type ) {
			$out .= '<span class="envelat-tag">' . envelat_event_icon( $id ) . esc_html( $type ) . '</span>';
		}
		$out .= '<h3><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_post_field( 'post_title', $id ) ) . '</a>' . envelat_status_label( $id ) . '</h3>';
		$out .= '<p>' . esc_html( implode( ' · ', $meta ) ) . '</p></div></li>';
	}
	return $out;
}

function envelat_empty(): string {
	return '<p class="envelat-empty">' . esc_html__( 'No events scheduled', 'envelat' ) . '</p>';
}

/** El crèdit només surt si s'ha activat. */
function envelat_credit(): string {
	return envelat_setting( 'credit' ) ? '<p class="envelat-credit"><small>Powered by <a href="https://linuxbcn.com">LinuxBCN.com</a></small></p>' : '';
}

function envelat_list_view( $atts ): string {
	$atts = shortcode_atts(
		array(
			'when'  => 'upcoming',
			'type'  => '',
			'space'   => '',
			'limit'   => 12,
			'filters' => '',
			'view'    => '',
			'switch'  => '',
		),
		$atts,
		'envelat_list'
	);
	envelat_enqueue_assets();
	$past  = 'past' === $atts['when'];
	$now   = current_datetime()->format( 'Y-m-d H:i' );
	$today = substr( $now, 0, 10 );
	$limit = min( 200, max( 1, (int) $atts['limit'] ) );
	$filters = 'yes' === $atts['filters'];
	$asked   = $filters ? envelat_visitor_query() : array();
	$args    = $asked + array(
		'type'  => $atts['type'],
		'space' => $atts['space'],
		// Marge per a les d'avui, que després es reparteixen entre properes i passades.
		'limit' => $limit + 50,
		'order' => $past ? 'DESC' : 'ASC',
	) + ( $past ? array( 'to' => $today ) : array( 'from' => $today ) );

	$events = array_filter( envelat_events( $args ), static fn( $event ) => ( $event['end'] < $now ) === $past );
	$events = array_values( array_slice( $events, 0, $limit ) );
	$view   = array_key_exists( $atts['view'], envelat_views() ) ? $atts['view'] : (string) envelat_setting( 'list_view' );
	$switch = 'yes' === $atts['switch'] && $events;
	$body   = envelat_empty();
	if ( $events ) {
		// El carrusel posa abans les dues últimes passades; les passades ja no en necessiten.
		$slides = $events;
		$next   = '';
		if ( ! $past && ( $switch || 'slider' === $view ) ) {
			$before = array_filter( envelat_events( array( 'to' => $today, 'from' => current_datetime()->modify( '-1 year' )->format( 'Y-m-d' ), 'order' => 'DESC', 'limit' => 60 ) + $asked + array( 'type' => $atts['type'], 'space' => $atts['space'] ) ), static fn( $event ) => $event['end'] < $now );
			$slides = array_merge( array_reverse( array_slice( array_values( $before ), 0, 2 ) ), $events );
			$next   = $events[0]['id'] . '|' . $events[0]['start'];
		}
		$body = $switch || 'slider' === $view
			? '<div class="envelat-items envelat-view-' . esc_attr( $view ) . '">' . envelat_slider_html( $slides, $next, $events ) . '</div>'
			: '<div class="envelat-items envelat-view-' . esc_attr( $view ) . '"><ul class="envelat-list">' . envelat_items( $events ) . '</ul></div>';
		if ( $switch ) {
			$body = envelat_switch_html( $view ) . $body;
		}
		// Els títols de la llista són h3: han de penjar d'un h2 encara que no es vegi.
		$body = '<h2 class="envelat-sr">' . esc_html__( 'Events', 'envelat' ) . '</h2>' . $body;
	}
	return '<div class="' . esc_attr( envelat_wrap_class() ) . '">' . ( $filters ? envelat_filters_form() : '' ) . $body . envelat_subscribe_html() . envelat_credit() . '</div>';
}

/** @return array<string,string> les maneres de veure una llista. */
function envelat_views(): array {
	return array(
		'list'    => __( 'List', 'envelat' ),
		'columns' => __( 'Two columns', 'envelat' ),
		'cards'   => __( 'Cards', 'envelat' ),
		'slider'  => __( 'Carousel', 'envelat' ),
	);
}

function envelat_switch_html( string $view ): string {
	$out = '<div class="envelat-switch" role="group" aria-label="' . esc_attr__( 'View', 'envelat' ) . '">';
	foreach ( envelat_views() as $key => $label ) {
		$out .= '<button type="button" data-envelat-view="' . esc_attr( $key ) . '" aria-pressed="' . ( $key === $view ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	return $out . '</div>';
}

/**
 * La llista i, a més, el carrusel: les passades davant i la propera marcada.
 * Sense JavaScript el carrusel es pot desplaçar igualment.
 */
function envelat_slider_html( array $slides, string $next, array $events ): string {
	$track = '';
	foreach ( $slides as $event ) {
		$entry = envelat_items( array( $event ) );
		$key   = $event['id'] . '|' . $event['start'];
		if ( $key === $next ) {
			$entry = preg_replace( '/<li /', '<li data-envelat-next ', $entry, 1 );
		} elseif ( $next && $event['start'] < $events[0]['start'] ) {
			$entry = preg_replace( '/<li class="envelat-item"/', '<li class="envelat-item envelat-past"', $entry, 1 );
		}
		$track .= $entry;
	}
	return '<ul class="envelat-list envelat-only-list">' . envelat_items( $events ) . '</ul>'
		. '<div class="envelat-slider"><button type="button" data-envelat-slide="-1" aria-label="' . esc_attr__( 'Previous', 'envelat' ) . '">‹</button>'
		. '<ul class="envelat-track" tabindex="0" aria-label="' . esc_attr__( 'Events, from past to future', 'envelat' ) . '">' . $track . '</ul>'
		. '<button type="button" data-envelat-slide="1" aria-label="' . esc_attr__( 'Next', 'envelat' ) . '">›</button></div>';
}

function envelat_month_of( string $value ): string {
	return preg_match( '/^(19|20|21)\d\d-(0[1-9]|1[0-2])$/', $value ) ? $value : '';
}

function envelat_calendar_view( $atts ): string {
	global $wp_locale;
	$atts = shortcode_atts(
		array(
			'month' => '',
			'type'  => '',
			'space'   => '',
			'filters' => '',
		),
		$atts,
		'envelat_calendar'
	);
	envelat_enqueue_assets();

	// phpcs:ignore WordPress.Security -- navegació pública, validada amb envelat_month_of.
	$asked = isset( $_GET['envelat_month'] ) && is_string( $_GET['envelat_month'] ) ? envelat_month_of( $_GET['envelat_month'] ) : '';
	$month = $asked ?: ( envelat_month_of( (string) $atts['month'] ) ?: current_datetime()->format( 'Y-m' ) );
	$first = new DateTimeImmutable( "$month-01 00:00", new DateTimeZone( 'UTC' ) );
	$last  = $first->format( 'Y-m-t' );

	$filters = 'yes' === $atts['filters'];
	$asked   = $filters ? envelat_visitor_query() : array();
	$events  = envelat_events(
		$asked + array(
			'from'  => "$month-01",
			'to'    => $last,
			'type'  => $atts['type'],
			'space' => $atts['space'],
			'limit' => 1000,
		)
	);
	$days   = array();
	foreach ( $events as $event ) {
		// Una activitat de diversos dies surt a tots els dies que dura, dins del mes.
		$day = new DateTimeImmutable( max( substr( $event['start'], 0, 10 ), "$month-01" ), new DateTimeZone( 'UTC' ) );
		$end = min( substr( $event['end'], 0, 10 ), $last );
		for ( ; $day->format( 'Y-m-d' ) <= $end; $day = $day->modify( '+1 day' ) ) {
			$days[ $day->format( 'Y-m-d' ) ][] = $event;
		}
	}
	ksort( $days );

	$title = envelat_date( 'F Y', "$month-01 12:00" );
	$link  = static function ( DateTimeImmutable $to, string $class, string $format ) {
		$name = envelat_date( 'F', $to->format( 'Y-m-d' ) . ' 12:00' );
		return '<a class="' . $class . '" href="' . esc_url( add_query_arg( 'envelat_month', $to->format( 'Y-m' ) ) ) . '">' . esc_html( sprintf( $format, $name ) ) . '</a>';
	};

	$marked  = array();
	$sources = envelat_holidays( (int) substr( $month, 0, 4 ) )['sources'];
	$credit  = $sources ? '<p class="envelat-source"><small>' . esc_html( sprintf( /* translators: %s: origen de les dades. */ __( 'Public holidays: %s', 'envelat' ), implode( ', ', $sources ) ) ) . '</small></p>' : '';
	foreach ( envelat_observances( "$month-01", $last ) as $observance ) {
		$marked[ $observance['date'] ][] = envelat_observance_kind( $observance ) + array( 'name' => $observance['name'] );
	}

	$out  = '<div class="' . esc_attr( envelat_wrap_class( 'envelat-calendar' ) ) . '">' . ( $filters ? envelat_filters_form() : '' ) . '<div class="envelat-nav">' . $link( $first->modify( '-1 month' ), 'envelat-prev', '‹ %s' );
	$out .= '<span class="envelat-title" aria-hidden="true">' . esc_html( $title ) . '</span>';
	$out .= $link( $first->modify( '+1 month' ), 'envelat-next', '%s ›' ) . '</div>';

	$terms = get_terms( array( 'taxonomy' => 'envelat_type' ) );
	if ( is_array( $terms ) && $terms ) {
		$out .= '<ul class="envelat-legend">';
		foreach ( $terms as $term ) {
			$color = sanitize_hex_color( get_term_meta( $term->term_id, 'envelat_color', true ) ) ?: '#555555';
			$out  .= '<li style="--envelat-c:' . esc_attr( $color ) . '">' . envelat_type_icon( $term->term_id ) . esc_html( $term->name ) . '</li>';
		}
		$out .= '</ul>';
	}

	$week_start = envelat_week_start();
	$out       .= '<table><caption class="envelat-sr">' . esc_html( $title ) . '</caption><thead><tr>';
	for ( $i = 0; $i < 7; $i++ ) {
		$name = $wp_locale->get_weekday( ( $week_start + $i ) % 7 );
		$out .= '<th scope="col" abbr="' . esc_attr( $name ) . '">' . esc_html( $wp_locale->get_weekday_abbrev( $name ) ) . '</th>';
	}
	$out   .= '</tr></thead><tbody><tr>';
	$blank  = ( (int) $first->format( 'w' ) - $week_start + 7 ) % 7;
	$out   .= str_repeat( '<td></td>', $blank );
	$length = (int) $first->format( 't' );
	for ( $n = 1; $n <= $length; $n++ ) {
		if ( $n > 1 && 0 === ( $blank + $n - 1 ) % 7 ) {
			$out .= '</tr><tr>';
		}
		$date = sprintf( '%s-%02d', $month, $n );
		$observances = '';
		$holiday     = '';
		foreach ( $marked[ $date ] ?? array() as $mark ) {
			$holiday      = 'holiday' === $mark['kind'] ? ' class="envelat-holiday-day"' : $holiday;
			$observances .= '<span class="envelat-observance envelat-' . $mark['kind'] . '"' . ( $mark['color'] ? ' style="--envelat-o:' . esc_attr( $mark['color'] ) . '"' : '' ) . ' title="' . esc_attr( $mark['name'] ) . '"><span>' . esc_html( $mark['name'] ) . '</span></span>';
		}
		if ( empty( $days[ $date ] ) ) {
			$out .= "<td$holiday><span class=\"envelat-num\">$n</span>$observances</td>";
			continue;
		}
		// El dia porta a la primera activitat que comença avui o, si només en continuen, on comença la primera.
		$shown  = array_map( static fn( $event ) => max( substr( $event['start'], 0, 10 ), "$month-01" ), $days[ $date ] );
		$target = in_array( $date, $shown, true ) ? $date : $shown[0];
		$out   .= '<td' . $holiday . '><a class="envelat-num" href="#envelat-' . esc_attr( $target ) . '">' . $n . '</a>' . $observances;
		foreach ( $days[ $date ] as $event ) {
			list( , $color ) = envelat_type_of( $event['id'] );
			// Els dies següents d'una activitat llarga només en recorden el nom.
			$later = substr( $event['start'], 0, 10 ) < $date;
			$out  .= '<a class="envelat-event' . ( $later ? ' envelat-cont' : '' ) . '" style="--envelat-c:' . esc_attr( $color ) . '" href="' . esc_url( get_permalink( $event['id'] ) ) . '"' . ( $later ? ' title="' . esc_attr( get_post_field( 'post_title', $event['id'] ) ) . '"' : '' ) . '>';
			$out  .= $later ? '' : '<b>' . esc_html( envelat_time_label( $event['id'], $event['start'] ) ) . '</b> ';
			$out  .= '<span>' . esc_html( get_post_field( 'post_title', $event['id'] ) ) . '</span></a>';
		}
		$out .= '</td>';
	}
	$out .= str_repeat( '<td></td>', ( 7 - ( $blank + $length ) % 7 ) % 7 ) . '</tr></tbody></table>';
	// Al mòbil les caselles no tenen lloc per als noms: van en llista.
	if ( $marked ) {
		$out .= '<ul class="envelat-observances">';
		foreach ( $marked as $date => $marks ) {
			$out .= '<li>' . esc_html( envelat_date( 'j F', "$date 12:00" ) . ': ' . implode( ', ', array_column( $marks, 'name' ) ) ) . '</li>';
		}
		$out .= '</ul>' . envelat_observance_key( array_merge( ...array_values( $marked ) ) );
	}
	$out .= $credit;

	if ( ! $events ) {
		return $out . envelat_empty() . envelat_subscribe_html() . envelat_credit() . '</div>';
	}
	// La llista de sota és on porten els dies al mòbil.
	$items = '';
	$seen = array();
	foreach ( $events as $event ) {
		// Cada activitat surt un sol cop, al primer dia que toca d'aquest mes.
		$date   = max( substr( $event['start'], 0, 10 ), "$month-01" );
		$entry  = envelat_items( array( $event ) );
		$items .= isset( $seen[ $date ] ) ? $entry : preg_replace( '/<li /', '<li id="envelat-' . esc_attr( $date ) . '" tabindex="-1" ', $entry, 1 );
		$seen[ $date ] = true;
	}
	return $out . '<h2 class="envelat-sr">' . esc_html__( 'Events', 'envelat' ) . '</h2><ul class="envelat-list envelat-month-list">' . $items . '</ul>' . envelat_subscribe_html() . envelat_credit() . '</div>';
}

/** Classes del contenidor: l'aspecte triat als ajustos, o el del tema. */
function envelat_wrap_class( string $extra = '' ): string {
	$look = (string) envelat_setting( 'look' );
	return trim( 'envelat ' . $extra . ( $look ? " envelat-$look" : '' ) );
}

function envelat_artists_html( int $post_id ): string {
	$names = array();
	foreach ( (array) ( get_post_meta( $post_id, 'envelat_artists', true ) ?: array() ) as $artist ) {
		$names[] = $artist['url'] ? '<a href="' . esc_url( $artist['url'] ) . '" rel="noopener">' . esc_html( $artist['name'] ) . '</a>' : esc_html( $artist['name'] );
	}
	return implode( ', ', $names );
}

/** El lloc per a la pàgina: les sales amb explicació l'ensenyen en apuntar-hi, tocar-les o amb el tabulador. */
function envelat_place_html( int $post_id ): string {
	$spaces = get_post_meta( $post_id, 'envelat_venue_text', true ) ? false : get_the_terms( $post_id, 'envelat_space' );
	if ( ! is_array( $spaces ) ) {
		return esc_html( envelat_place( $post_id ) );
	}
	$out = array();
	foreach ( $spaces as $space ) {
		$name = esc_html( html_entity_decode( $space->name, ENT_QUOTES, 'UTF-8' ) );
		$note = trim( (string) get_term_meta( $space->term_id, 'envelat_note', true ) );
		// Si la sala té fitxa, el nom hi porta; l'explicació surt igualment en apuntar-hi.
		$link = envelat_space_has_sheet( $space->term_id ) ? get_term_link( $space ) : '';
		$link = is_string( $link ) ? $link : '';
		if ( '' !== $note ) {
			$id    = 'envelat-tip-' . $post_id . '-' . $space->term_id;
			$inner = $link ? '<a href="' . esc_url( $link ) . '" aria-describedby="' . esc_attr( $id ) . '">' . $name . '</a>' : $name;
			$name  = '<span class="envelat-tip"' . ( $link ? '' : ' tabindex="0" aria-describedby="' . esc_attr( $id ) . '"' ) . '>' . $inner . envelat_icon( 'info' ) . '<span role="tooltip" id="' . esc_attr( $id ) . '">' . esc_html( $note ) . '</span></span>';
		} elseif ( $link ) {
			$name = '<a href="' . esc_url( $link ) . '">' . $name . '</a>';
		}
		$out[] = $name;
	}
	return implode( ', ', $out );
}

/** «L1, L5: Plaça Major» per línia: les línies en etiquetes i la parada al costat. */
function envelat_lines_html( string $text ): string {
	$out = '';
	foreach ( preg_split( '/\R/', $text ) as $row ) {
		$row = trim( $row );
		if ( '' === $row ) {
			continue;
		}
		list( $lines, $stop ) = str_contains( $row, ':' ) ? array_map( 'trim', explode( ':', $row, 2 ) ) : array( '', $row );
		$chips = '';
		foreach ( preg_split( '/[\s,]+/', $lines, -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
			$chips .= '<li>' . esc_html( $line ) . '</li>';
		}
		$out .= '<div class="envelat-line">' . ( $chips ? '<ul>' . $chips . '</ul>' : '' ) . '<span>' . esc_html( $stop ) . '</span></div>';
	}
	return $out;
}

/** Correu, telèfon o adreça web convertits en un enllaç «Demaneu-ho»; '' si no és cap de les tres coses. */
function envelat_request_link( string $value, string $label = '' ): string {
	$value = trim( $value );
	if ( is_email( $value ) ) {
		$href = 'mailto:' . $value;
	} elseif ( preg_match( '/^\+?[0-9][0-9 .\-]{7,}$/', $value ) ) {
		$href = 'tel:' . preg_replace( '/[^0-9+]/', '', $value );
	} elseif ( preg_match( '#^https?://#i', $value ) ) {
		$href = $value;
	} else {
		return '';
	}
	return '<a href="' . esc_url( $href, array( 'http', 'https', 'mailto', 'tel' ) ) . '" rel="noopener">' . esc_html( '' !== $label ? $label : __( 'Request it', 'envelat' ) ) . '</a>';
}

/** Com venir: transport, bicis, cotxe i la recomanació de l'entitat. Només el que s'ha omplert. */
function envelat_transport_html( int $venue ): string {
	$get     = static fn( $key ) => trim( (string) get_post_meta( $venue, "envelat_$key", true ) );
	$labels  = envelat_venue_fields();
	$choices = envelat_venue_choices();
	$rows    = '';
	$row     = static fn( string $icon, string $label, string $content ) => '<dt>' . envelat_icon( $icon ) . esc_html( $label ) . '</dt><dd>' . $content . '</dd>';
	foreach ( array( 'metro' => 'metro', 'bus' => 'bus', 'train' => 'train' ) as $key => $icon ) {
		if ( '' !== $get( $key ) ) {
			$rows .= $row( $icon, $labels[ $key ], envelat_lines_html( $get( $key ) ) );
		}
	}
	if ( '' !== $get( 'bikeshare' ) ) {
		$rows .= $row( 'bike', $labels['bikeshare'], esc_html( $get( 'bikeshare' ) ) );
	}
	$public = '' !== $rows;
	foreach ( array( 'bike_parking' => 'bike', 'car_parking' => 'car' ) as $key => $icon ) {
		$text = array_map( 'esc_html', array_filter( array( $choices[ $key ][ $get( $key ) ] ?? '', $get( $key . '_note' ) ) ) );
		if ( 'car_parking' === $key && envelat_request_link( $get( 'car_parking_contact' ) ) ) {
			$text[] = envelat_request_link( $get( 'car_parking_contact' ) );
		}
		if ( $text ) {
			$rows .= $row( $icon, $labels[ $key ], implode( '<br>', $text ) );
		}
	}
	$note = $get( 'transit_note' );
	if ( '' === $note && $public ) {
		$note = __( 'We recommend coming by public transport, by bike or on foot.', 'envelat' );
	}
	return ( $note ? '<p class="envelat-transit-note">' . esc_html( $note ) . '</p>' : '' ) . ( $rows ? '<dl class="envelat-transport">' . $rows . '</dl>' : '' );
}

/** Caixa "Com arribar-hi" de la seu de l'activitat. El mapa no es carrega fins que es demana. */
function envelat_venue_box( int $post_id ): string {
	$venue = envelat_event_venue( $post_id );
	if ( ! $venue ) {
		return '';
	}
	$get        = static fn( $key ) => (string) get_post_meta( $venue, "envelat_$key", true );
	$lat        = $get( 'lat' );
	$lon        = $get( 'lon' );
	$address    = $get( 'address' );
	$coords     = '' !== $lat && '' !== $lon;
	$directions = $get( 'directions' );
	$transport  = envelat_transport_html( $venue );
	if ( ! $coords && ! $address && ! $directions && ! $transport ) {
		return '';
	}
	$out  = '<div class="envelat-venue"><h2>' . esc_html__( 'How to get there', 'envelat' ) . '</h2>';
	$out .= '<p><strong>' . esc_html( get_the_title( $venue ) ) . '</strong>' . ( $address ? ', ' . esc_html( $address ) : '' ) . '</p>';
	$out .= $transport;
	$out .= $directions ? '<p>' . nl2br( esc_html( $directions ) ) . '</p>' : '';
	if ( $coords ) {
		$box = implode( ',', array( (float) $lon - 0.004, (float) $lat - 0.0025, (float) $lon + 0.004, (float) $lat + 0.0025 ) );
		$map = add_query_arg(
			array(
				'bbox'   => rawurlencode( $box ),
				'layer'  => 'mapnik',
				'marker' => rawurlencode( "$lat,$lon" ),
			),
			'https://www.openstreetmap.org/export/embed.html'
		);
		/* translators: %s: nom de la seu. */
		$title = sprintf( __( 'Map of %s', 'envelat' ), get_the_title( $venue ) );
		$out  .= '<p class="envelat-map-row"><button type="button" class="envelat-map" data-envelat-map="' . esc_url( $map ) . '" data-title="' . esc_attr( $title ) . '">' . esc_html__( 'Show the map', 'envelat' ) . '</button> <small>' . esc_html__( 'The map is from OpenStreetMap and is not loaded until you ask for it.', 'envelat' ) . '</small></p>';
	}
	if ( $coords || $address ) {
		$url  = $coords ? 'https://www.openstreetmap.org/directions?to=' . rawurlencode( "$lat,$lon" ) : 'https://www.openstreetmap.org/search?query=' . rawurlencode( $address );
		$out .= '<p><a href="' . esc_url( $url ) . '" rel="noopener"' . envelat_track( 'directions', $post_id ) . '>' . esc_html__( 'Directions on openstreetmap.org', 'envelat' ) . '</a></p>';
	}
	return $out . '</div>';
}

/** «dv, 4-12-26, 21:00 a 22:30 h»: data curta i hores en una línia. */
function envelat_short_when( int $post_id, string $start, string $end ): string {
	/* translators: data curta d'una activitat, amb els codis de date() de PHP. */
	$format = _x( 'D, j M y', 'short event date', 'envelat' );
	$day    = static fn( $date ) => str_replace( '.,', ',', envelat_date( $format, $date ) );
	$other  = substr( $start, 0, 10 ) !== substr( $end, 0, 10 );
	if ( get_post_meta( $post_id, 'envelat_all_day', true ) ) {
		return $day( $start ) . ( $other ? ' – ' . $day( $end ) : '' );
	}
	$time = get_option( 'time_format' );
	$from = envelat_date( $time, $start );
	$to   = envelat_date( $time, $end );
	if ( $other ) {
		return $day( $start ) . ', ' . $from . ' – ' . $day( $end ) . ', ' . $to;
	}
	if ( $end === $start ) {
		return $day( $start ) . ', ' . $from;
	}
	/* translators: 1: hora d'inici, 2: hora final. */
	return $day( $start ) . ', ' . sprintf( __( '%1$s to %2$s', 'envelat' ), $from, $to );
}

/** Les opcions marcades, en llista; el que no és al catàleg no surt. */
function envelat_access_list( array $chosen, array $labels ): string {
	$out = '';
	foreach ( array_intersect_key( $labels, array_flip( array_filter( $chosen, 'is_string' ) ) ) as $label ) {
		$out .= '<li>' . esc_html( $label ) . '</li>';
	}
	return $out ? '<ul class="envelat-access-list">' . $out . '</ul>' : '';
}

/** L'accessibilitat: el nivell i com és cada sala; si cap sala ho explica, el que diu la seu. */
function envelat_access_html( int $post_id ): string {
	$level  = envelat_access_level( $post_id );
	$texts  = array();
	$spaces = get_post_meta( $post_id, 'envelat_venue_text', true ) ? false : get_the_terms( $post_id, 'envelat_space' );
	foreach ( is_array( $spaces ) ? $spaces : array() as $space ) {
		$text = trim( (string) get_term_meta( $space->term_id, 'envelat_access', true ) );
		$list = envelat_access_list( (array) get_term_meta( $space->term_id, 'envelat_features', true ), envelat_access_features() );
		if ( '' !== $text || $list ) {
			$texts[] = '<p><strong>' . esc_html( html_entity_decode( $space->name, ENT_QUOTES, 'UTF-8' ) ) . ':</strong> ' . nl2br( esc_html( $text ) ) . '</p>' . $list;
		}
	}
	$venue = envelat_event_venue( $post_id );
	$whole = $venue ? trim( (string) get_post_meta( $venue, 'envelat_access', true ) ) : '';
	if ( ! $texts && '' !== $whole ) {
		$texts[] = '<p>' . nl2br( esc_html( $whole ) ) . '</p>';
	}
	$extras = envelat_access_list( (array) get_post_meta( $post_id, 'envelat_access_extras', true ), envelat_access_extras() );
	if ( ! $level && ! $texts && ! $extras ) {
		return '';
	}
	if ( $extras ) {
		$texts[] = '<p><strong>' . esc_html__( 'In this activity', 'envelat' ) . ':</strong></p>' . $extras;
	}
	$ask = $venue ? envelat_request_link( (string) get_post_meta( $venue, 'envelat_access_contact', true ), __( 'Ask us about access', 'envelat' ) ) : '';
	if ( $ask ) {
		$texts[] = '<p>' . $ask . '</p>';
	}
	$line = $level ? '<p class="envelat-access envelat-access-' . esc_attr( $level ) . '">' . envelat_icon( 'access' ) . ' ' . esc_html( envelat_access_levels()[ $level ] ) . '</p>' : '';
	return '<h2>' . esc_html__( 'Accessibility', 'envelat' ) . '</h2>' . $line . implode( '', $texts );
}

/** Text amb una pregunta per bloc (primera línia) i la resposta a sota; una línia en blanc entre blocs. */
function envelat_faq_parse( string $text ): array {
	$out = array();
	foreach ( preg_split( '/\R\s*\R/', trim( $text ) ) as $block ) {
		$parts = preg_split( '/\R/', trim( $block ), 2 );
		if ( 2 === count( $parts ) && '' !== trim( $parts[1] ) ) {
			$out[] = array( trim( $parts[0] ), trim( $parts[1] ) );
		}
	}
	return $out;
}

/** Preguntes freqüents plegades: primer les de l'activitat i després les de l'entitat. */
function envelat_faq_html( string $own = '' ): string {
	$out = '';
	// Altres extensions hi poden sumar preguntes: parelles de pregunta i resposta en text pla.
	$pairs = (array) apply_filters( 'envelat_faq_pairs', array_merge( envelat_faq_parse( $own ), envelat_faq_parse( (string) envelat_setting( 'faq' ) ) ) );
	foreach ( $pairs as list( $question, $answer ) ) {
		$out .= '<details><summary>' . esc_html( $question ) . '</summary><p>' . nl2br( esc_html( $answer ) ) . '</p></details>';
	}
	return $out ? '<div class="envelat-faq"><h2>' . esc_html__( 'Frequently asked questions', 'envelat' ) . '</h2>' . $out . '</div>' : '';
}

function envelat_faq_view(): string {
	envelat_enqueue_assets();
	$faq = envelat_faq_html();
	return $faq ? '<div class="' . esc_attr( envelat_wrap_class() ) . '">' . $faq . '</div>' : '';
}

/** Edat recomanada i, a sota, la nota sobre els menors. */
function envelat_age_html( int $post_id ): string {
	$key    = (string) get_post_meta( $post_id, 'envelat_age', true );
	$age    = envelat_ages()[ $key ] ?? '';
	$always = envelat_setting( 'accompanied_always' ) && '18' !== $key;
	$out    = $age ? '<p><strong>' . esc_html( $age ) . '</strong></p>' : '';
	if ( $always || get_post_meta( $post_id, 'envelat_accompanied', true ) ) {
		$out .= '<p class="envelat-minors">* ' . esc_html__( 'Minors must always be accompanied by their legal guardians', 'envelat' ) . '</p>';
	}
	return $out ? '<div class="envelat-age">' . $out . '</div>' : '';
}

/**
 * La pàgina d'una activitat, en aquest ordre: preu, quan, on i artistes; descripció; vídeo; compartir;
 * i, separats, edat, accessibilitat i com arribar-hi. La imatge i el títol els posa el tema.
 */
function envelat_single_data( int $post_id, string $content = '' ): string {
	$start = (string) get_post_meta( $post_id, 'envelat_start', true );
	if ( ! $start ) {
		return $content;
	}
	$end    = (string) get_post_meta( $post_id, 'envelat_end', true ) ?: $start;
	$repeat = (array) ( get_post_meta( $post_id, 'envelat_repeat', true ) ?: array() );
	$freq   = $repeat['freq'] ?? '';
	$note   = '';
	if ( $freq ) {
		// D'una activitat que es repeteix s'ensenya la propera data.
		$today = current_datetime()->format( 'Y-m-d' );
		$next  = envelat_occurrences( $start, $end, $repeat, $today, '9999-12-31', 1 );
		if ( $next ) {
			$start = $next[0]['start'];
			$end   = $next[0]['end'];
		}
		$notes = array(
			'weekly'    => __( 'Repeats weekly', 'envelat' ),
			'monthly'   => __( 'Repeats monthly', 'envelat' ),
			'quarterly' => __( 'Repeats quarterly', 'envelat' ),
			'yearly'    => __( 'Repeats yearly', 'envelat' ),
		);
		$note  = $notes[ $freq ] ?? '';
	}

	list( $type, $color ) = envelat_type_of( $post_id );
	$style                = '" style="--envelat-c:' . esc_attr( $color ) . '">';
	$fact                 = static fn( string $label, string $value ) => '<p class="envelat-fact"><strong>' . esc_html( $label ) . ':</strong> ' . $value . '</p>';

	$out = '<div class="' . esc_attr( envelat_wrap_class( 'envelat-single' ) ) . '" data-envelat-event="' . (int) $post_id . $style;
	if ( $type ) {
		$out .= '<span class="envelat-tag">' . envelat_event_icon( $post_id ) . esc_html( $type ) . '</span>';
	}
	$out  .= envelat_status_label( $post_id );
	$out  .= envelat_event_alert( $post_id, $start );
	$price = envelat_price_label( $post_id );
	$out  .= $price ? $fact( __( 'Price', 'envelat' ), esc_html( $price ) ) : '';
	$out  .= $fact( __( 'When', 'envelat' ), esc_html( envelat_short_when( $post_id, $start, $end ) . ( $note ? ' · ' . $note : '' ) ) );
	$place = envelat_place( $post_id );
	$out  .= $place ? $fact( __( 'Where', 'envelat' ), envelat_place_html( $post_id ) ) : '';
	$artists = envelat_artists_html( $post_id );
	$out    .= $artists ? $fact( __( 'Artists', 'envelat' ), $artists ) : '';

	$tags = get_the_terms( $post_id, 'envelat_tag' );
	if ( is_array( $tags ) ) {
		$out .= '<ul class="envelat-tags" aria-label="' . esc_attr__( 'Tags', 'envelat' ) . '">';
		foreach ( $tags as $tag ) {
			$link = get_term_link( $tag );
			$out .= is_wp_error( $link ) ? '' : '<li><a href="' . esc_url( $link ) . '">' . esc_html( html_entity_decode( $tag->name, ENT_QUOTES, 'UTF-8' ) ) . '</a></li>';
		}
		$out .= '</ul>';
	}

	$links = (array) ( get_post_meta( $post_id, 'envelat_links', true ) ?: array() );
	if ( $links ) {
		$kinds = envelat_link_kinds();
		$out  .= '<p class="envelat-links">';
		foreach ( $links as $link ) {
			$class = 'tickets' === $link['kind'] ? ' class="envelat-btn wp-element-button"' : '';
			$out  .= '<a' . $class . ' href="' . esc_url( $link['url'] ) . '" rel="noopener"' . envelat_track( (string) $link['kind'], $post_id ) . '>' . esc_html( $kinds[ $link['kind'] ] ?? $kinds['web'] ) . '</a> ';
		}
		$out .= '</p>';
	}
	$out .= '</div>';

	// El text va fora de les caixes perquè els estils de l'agenda no toquin el que ha escrit l'entitat.
	if ( '' !== trim( $content ) ) {
		$out .= '<div class="envelat-description">' . $content . '</div>';
	}

	// Afegir al calendari només té sentit si encara s'ha de fer.
	$upcoming = 'cancelled' !== envelat_status_of( $post_id ) && (string) get_post_meta( $post_id, 'envelat_until', true ) >= current_datetime()->format( 'Y-m-d H:i' );
	$out     .= '<div class="' . esc_attr( envelat_wrap_class( 'envelat-after' ) ) . $style . envelat_video_html( $post_id ) . '<div class="envelat-band">' . envelat_reach_html( $post_id, $upcoming ) . '</div>';
	$practical = envelat_age_html( $post_id ) . envelat_access_html( $post_id ) . envelat_venue_box( $post_id ) . envelat_faq_html( (string) get_post_meta( $post_id, 'envelat_faq', true ) );
	$out      .= $practical . envelat_related_html( $post_id );
	// Al paper, l'adreça de l'activitat.
	return $out . '<p class="envelat-print-url">' . esc_html( (string) get_permalink( $post_id ) ) . '</p></div>';
}

/** L'adreça del reproductor d'un vídeo de YouTube o Vimeo, sense galetes de seguiment; '' si no ho és. */
function envelat_video_player( string $url ): string {
	$parts = wp_parse_url( trim( $url ) );
	if ( ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
		return '';
	}
	$host = preg_replace( '/^(www|m)\./', '', strtolower( $parts['host'] ?? '' ) );
	$path = trim( $parts['path'] ?? '', '/' );
	parse_str( $parts['query'] ?? '', $query );
	$id = '';
	if ( 'youtu.be' === $host ) {
		$id = $path;
	} elseif ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com' ), true ) ) {
		$id = 'watch' === $path ? (string) ( is_string( $query['v'] ?? null ) ? $query['v'] : '' ) : (string) preg_replace( '#^(embed|shorts|live)/#', '', $path );
	} elseif ( in_array( $host, array( 'vimeo.com', 'player.vimeo.com' ), true ) && preg_match( '#^(?:video/)?(\d+)(?:/([0-9a-f]+))?$#', $path, $match ) ) {
		// El segon tros és la clau dels vídeos no llistats.
		$key = $match[2] ?? ( is_string( $query['h'] ?? null ) && ctype_xdigit( $query['h'] ) ? $query['h'] : '' );
		return "https://player.vimeo.com/video/{$match[1]}?dnt=1" . ( $key ? "&h=$key" : '' );
	}
	return preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ? "https://www.youtube-nocookie.com/embed/$id" : '';
}

/** El vídeo d'una activitat, com a botó: no es carrega fins que es clica. */
function envelat_video_html( int $post_id ): string {
	$player = envelat_video_player( (string) get_post_meta( $post_id, 'envelat_video', true ) );
	if ( ! $player ) {
		return '';
	}
	/* translators: %s: títol de l'activitat. */
	$title = sprintf( __( 'Video: %s', 'envelat' ), get_post_field( 'post_title', $post_id ) );
	return envelat_video_facade( '<iframe src="' . esc_url( $player ) . '" title="' . esc_attr( $title ) . '" allow="fullscreen; picture-in-picture" allowfullscreen></iframe>' );
}

/** Com es pinta un dia assenyalat: festiu, celebració o d'un calendari afegit (amb el seu color i nom). */
function envelat_observance_kind( array $observance ): array {
	$calendar = (string) $observance['calendar'];
	if ( str_starts_with( $calendar, 'ics:' ) ) {
		$added = envelat_ics_calendars()[ substr( $calendar, 4 ) ] ?? array();
		return array( 'kind' => 'imported', 'color' => (string) ( $added['color'] ?? '' ), 'calendar' => (string) ( $added['name'] ?? '' ) );
	}
	$holiday = in_array( $calendar, array( 'official', 'holidays_cat' ), true );
	return array(
		'kind'     => $holiday ? 'holiday' : 'celebration',
		'color'    => '',
		'calendar' => $holiday ? __( 'Public holiday', 'envelat' ) : __( 'Celebration', 'envelat' ),
	);
}

/** La llegenda dels dies assenyalats que surten aquest mes. */
function envelat_observance_key( array $marks ): string {
	$items = array();
	foreach ( $marks as $mark ) {
		$items[ $mark['calendar'] ] = '<li class="envelat-' . $mark['kind'] . '"' . ( $mark['color'] ? ' style="--envelat-o:' . esc_attr( $mark['color'] ) . '"' : '' ) . '>' . esc_html( $mark['calendar'] ) . '</li>';
	}
	return '<ul class="envelat-key">' . implode( '', $items ) . '</ul>';
}

/** Canvia els marcs externs per un botó: no es carrega res fins que es clica. */
function envelat_video_facade( string $html ): string {
	return (string) preg_replace_callback(
		'#<iframe\b[^>]*>.*?</iframe>#is',
		static function ( array $match ) {
			if ( ! preg_match( '#\ssrc\s*=\s*(["\'])(.*?)\1#is', $match[0], $src ) ) {
				return $match[0];
			}
			$host = wp_parse_url( html_entity_decode( $src[2] ), PHP_URL_HOST );
			if ( ! $host || wp_parse_url( home_url(), PHP_URL_HOST ) === $host ) {
				return $match[0];
			}
			/* translators: %s: nom del web extern. */
			$label = sprintf( __( 'Load video from %s', 'envelat' ), preg_replace( '/^www\./', '', $host ) );
			// Codificat: cap atribut del botó ha de semblar una adreça que el navegador carregui.
			return '<button type="button" class="envelat-video" data-envelat-embed="' . esc_attr( rawurlencode( $match[0] ) ) . '">' . esc_html( $label ) . '</button>';
		},
		$html
	);
}

function envelat_content( string $content ): string {
	if ( 'envelat_event' !== get_post_type() || ! is_singular( 'envelat_event' ) || ! in_the_loop() || ! is_main_query() || post_password_required() ) {
		return $content;
	}
	envelat_enqueue_assets();
	return envelat_single_data( get_the_ID(), envelat_video_facade( $content ) );
}
add_filter( 'the_content', 'envelat_content', 20 );

/** La data de publicació d'una activitat es confon amb la de l'acte: el bloc del tema no la mostra. */
function envelat_hide_post_date( string $html, array $block, $instance = null ): string {
	$id = (int) ( $instance->context['postId'] ?? get_the_ID() );
	return 'envelat_event' === get_post_type( $id ) ? '' : $html;
}
add_filter( 'render_block_core/post-date', 'envelat_hide_post_date', 10, 3 );

/** Alguns temes posen un punt al costat de la data: sense ella, quedaria sol. */
function envelat_hide_date_group( string $html, array $block ): string {
	$has_date = in_array( 'core/post-date', array_column( $block['innerBlocks'] ?? array(), 'blockName' ), true );
	if ( ! $has_date || ! is_singular( 'envelat_event' ) ) {
		return $html;
	}
	$left = preg_replace( '/[\s\x{00A0}\x{00B7}\x{2022}|\x{2013}\x{2014}-]+/u', '', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	return '' === $left ? '' : $html;
}
add_filter( 'render_block_core/group', 'envelat_hide_date_group', 10, 2 );

/** L'arxiu d'activitats mostra les que encara no han passat, per data. */
function envelat_archive_order( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || $query->is_feed() || ! ( $query->is_post_type_archive( 'envelat_event' ) || $query->is_tax( array( 'envelat_type', 'envelat_space', 'envelat_tag' ) ) ) ) {
		return;
	}
	$query->set( 'meta_key', 'envelat_start' );
	$query->set( 'orderby', 'meta_value' );
	$query->set( 'order', 'ASC' );
	$query->set(
		'meta_query',
		array(
			array(
				'key'     => 'envelat_until',
				'value'   => current_datetime()->format( 'Y-m-d' ) . ' 00:00',
				'compare' => '>=',
			),
		)
	);
}
add_action( 'pre_get_posts', 'envelat_archive_order' );

/** L'accent triat per l'entitat, amb el text que s'hi llegeix millor (negre o blanc); '' si mana el tema. */
function envelat_accent_css(): string {
	$accent = (string) envelat_setting( 'accent' );
	if ( ! preg_match( '/^#[0-9a-f]{6}$/i', $accent ) ) {
		return '';
	}
	$light = static function ( int $value ): float {
		$value /= 255;
		return $value <= 0.03928 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
	};
	$lum  = 0.2126 * $light( hexdec( substr( $accent, 1, 2 ) ) ) + 0.7152 * $light( hexdec( substr( $accent, 3, 2 ) ) ) + 0.0722 * $light( hexdec( substr( $accent, 5, 2 ) ) );
	$ink  = ( $lum + 0.05 ) / 0.0556 >= 1.05 / ( $lum + 0.05 ) ? '#111110' : '#ffffff';
	return "html .envelat{--envelat-band:color-mix(in srgb,$accent 10%,transparent)}"
		. "html .envelat .envelat-btn,html .envelat form.envelat-filters button{background:$accent;border-color:$accent;color:$ink}"
		. "html .envelat .envelat-transit-note{border-left-color:$accent}";
}

function envelat_register_views(): void {
	wp_register_style( 'envelat', plugins_url( 'assets/public.css', ENVELAT_FILE ), array(), ENVELAT_VERSION );
	wp_register_script( 'envelat', plugins_url( 'assets/public.js', ENVELAT_FILE ), array(), ENVELAT_VERSION, true );
	if ( envelat_accent_css() ) {
		wp_add_inline_style( 'envelat', envelat_accent_css() );
	}
	wp_register_script( 'envelat-blocks', plugins_url( 'assets/blocks.js', ENVELAT_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ), ENVELAT_VERSION, true );
	wp_localize_script(
		'envelat-blocks',
		'envelatBlocks',
		array(
			'calendar' => __( 'Events calendar', 'envelat' ),
			'list'     => __( 'Events list', 'envelat' ),
			'weather'  => __( 'Weather forecast', 'envelat' ),
			'month'    => __( 'First month (YYYY-MM, empty for the current one)', 'envelat' ),
			'when'     => __( 'Which events', 'envelat' ),
			'upcoming' => __( 'Upcoming', 'envelat' ),
			'past'     => __( 'Past', 'envelat' ),
			'type'     => __( 'Event type (slug)', 'envelat' ),
			'space'    => __( 'Space (slug)', 'envelat' ),
			'limit'    => __( 'How many', 'envelat' ),
			'filters'  => __( 'Search and filters for visitors', 'envelat' ),
			'view'     => __( 'View', 'envelat' ),
			'default'  => __( 'The one in Settings', 'envelat' ),
			'views'    => envelat_views(),
			'switch'   => __( 'Visitors can change the view', 'envelat' ),
			'bar'      => __( 'One-line strip', 'envelat' ),
		)
	);

	add_shortcode( 'envelat_calendar', 'envelat_calendar_view' );
	add_shortcode( 'envelat_list', 'envelat_list_view' );
	add_shortcode( 'envelat_faq', 'envelat_faq_view' );

	$string = static fn( $default ) => array(
		'type'    => 'string',
		'default' => $default,
	);
	$blocks = array(
		'calendar' => array(
			'envelat_calendar_view',
			array(
				'month' => $string( '' ),
				'type'  => $string( '' ),
				'space'   => $string( '' ),
				'filters' => $string( '' ),
			),
		),
		'list'     => array(
			'envelat_list_view',
			array(
				'when'  => $string( 'upcoming' ),
				'type'  => $string( '' ),
				'space' => $string( '' ),
				'filters' => $string( '' ),
				'view'    => $string( '' ),
				'switch'  => $string( '' ),
				'limit'   => array(
					'type'    => 'number',
					'default' => 12,
				),
			),
		),
	);
	foreach ( $blocks as $name => list( $render, $attributes ) ) {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( "envelat/$name" ) ) {
			register_block_type(
				"envelat/$name",
				array(
					'attributes'            => $attributes,
					'render_callback'       => $render,
					'editor_script_handles' => array( 'envelat-blocks' ),
					'editor_style_handles'  => array( 'envelat' ),
				)
			);
		}
	}
}
add_action( 'init', 'envelat_register_views' );

/** Carrega l'estil a la capçalera quan ja se sap que la pàgina té una vista. */
function envelat_early_assets(): void {
	$post = is_singular() ? get_post() : null;
	if ( $post && ( 'envelat_event' === $post->post_type || has_shortcode( $post->post_content, 'envelat_calendar' ) || has_shortcode( $post->post_content, 'envelat_list' ) || has_block( 'envelat/calendar', $post ) || has_block( 'envelat/list', $post ) ) ) {
		envelat_enqueue_assets();
	}
}
add_action( 'wp_enqueue_scripts', 'envelat_early_assets' );
