<?php
/**
 * Caixa d'edició, desat i repàs abans de publicar.
 */

defined( 'ABSPATH' ) || exit;

/** Accepta 'Y-m-d H:i' o el format del camp datetime-local; '' si no és vàlid. */
function envelat_clean_datetime( $value ): string {
	$value = is_string( $value ) ? str_replace( 'T', ' ', trim( $value ) ) : '';
	return envelat_local_time( $value ) ? $value : '';
}

function envelat_clean_date( $value ): string {
	return is_string( $value ) && envelat_local_time( "$value 00:00" ) ? $value : '';
}

function envelat_clean_repeat( array $input ): array {
	$freq = $input['freq'] ?? '';
	if ( ! in_array( $freq, array( 'weekly', 'monthly', 'quarterly', 'yearly' ), true ) ) {
		return array( 'freq' => '' );
	}
	$except = array();
	foreach ( (array) ( $input['except'] ?? array() ) as $row ) {
		$date = envelat_clean_date( $row['date'] ?? '' );
		if ( ! $date ) {
			continue;
		}
		$start           = envelat_clean_datetime( $row['start'] ?? '' );
		$end             = envelat_clean_datetime( $row['end'] ?? '' );
		$except[ $date ] = $start ? array(
			'start' => $start,
			'end'   => $end > $start ? $end : $start,
		) : null;
	}
	ksort( $except );
	$until = envelat_clean_date( $input['until'] ?? '' );
	return array(
		'freq'     => $freq,
		'interval' => min( 99, max( 1, (int) ( $input['interval'] ?? 1 ) ) ),
		'by'       => in_array( $input['by'] ?? '', array( 'nth', 'last', 'near', 'easter' ), true ) ? $input['by'] : '',
		'until'    => $until,
		'except'   => $except,
	);
}

/** Sanititza i desa tots els camps d'una activitat. */
function envelat_save_fields( int $post_id, array $input ): void {
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$set = static function ( string $key, $value ) use ( $post_id ) {
		if ( '' === $value || array() === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
	};

	$set( 'envelat_venue_text', sanitize_text_field( $input['venue_text'] ?? '' ) );
	$set( 'envelat_price', sanitize_text_field( $input['price'] ?? '' ) );
	$age = (string) ( $input['age'] ?? '' );
	$set( 'envelat_age', array_key_exists( $age, envelat_ages() ) ? $age : '' );
	$set( 'envelat_accompanied', empty( $input['accompanied'] ) ? '' : '1' );
	$set( 'envelat_faq', sanitize_textarea_field( $input['faq'] ?? '' ) );
	$set( 'envelat_access_extras', array_values( array_intersect( array_keys( envelat_access_extras() ), (array) ( $input['access_extras'] ?? array() ) ) ) );
	$level = (string) ( $input['access_level'] ?? '' );
	$set( 'envelat_access_level', array_key_exists( $level, envelat_access_levels() ) ? $level : '' );
	$set( 'envelat_terms', sanitize_textarea_field( $input['terms'] ?? '' ) );

	$links = array();
	foreach ( (array) ( $input['links'] ?? array() ) as $link ) {
		$url = esc_url_raw( trim( $link['url'] ?? '' ), array( 'http', 'https' ) );
		if ( $url ) {
			$kind    = $link['kind'] ?? '';
			$links[] = array(
				'kind' => in_array( $kind, array( 'tickets', 'web', 'social' ), true ) ? $kind : 'web',
				'url'  => $url,
			);
		}
	}
	$set( 'envelat_links', $links );
	if ( isset( $input['video'] ) ) {
		$video = esc_url_raw( trim( (string) $input['video'] ), array( 'http', 'https' ) );
		$set( 'envelat_video', envelat_video_player( $video ) ? $video : '' );
	}
	// Sense la clau (edició ràpida, importador) no es toquen.
	if ( isset( $input['artists'] ) ) {
		$artists = array();
		foreach ( (array) $input['artists'] as $artist ) {
			$name = sanitize_text_field( $artist['name'] ?? '' );
			if ( $name ) {
				$artists[] = array(
					'name' => $name,
					'url'  => esc_url_raw( trim( $artist['url'] ?? '' ), array( 'http', 'https' ) ),
				);
			}
		}
		$set( 'envelat_artists', $artists );
	}
	if ( ! empty( $input['price'] ) ) {
		delete_post_meta( $post_id, 'envelat_price_unknown' );
	}

	$status = (string) ( $input['status'] ?? '' );
	$set( 'envelat_status', array_key_exists( $status, envelat_statuses() ) ? $status : '' );
	$all_day = ! empty( $input['all_day'] );
	$set( 'envelat_all_day', $all_day ? '1' : '' );

	$raw   = trim( (string) ( $input['start'] ?? '' ) );
	$start = envelat_clean_datetime( $raw );
	if ( $start ) {
		$end = envelat_clean_datetime( $input['end'] ?? '' );
		$end = $end > $start ? $end : $start;
		if ( $all_day ) {
			$start = substr( $start, 0, 10 ) . ' 00:00';
			$end   = substr( $end, 0, 10 ) . ' 23:59';
		}
		$set( 'envelat_start', $start );
		$set( 'envelat_end', $end );
	} elseif ( '' === $raw ) {
		$set( 'envelat_start', '' );
		$set( 'envelat_end', '' );
	}

	$start  = (string) get_post_meta( $post_id, 'envelat_start', true );
	$repeat = envelat_clean_repeat( (array) ( $input['repeat'] ?? array() ) );
	// Una sèrie partida no es torna a allargar: l'editor pot reenviar el final d'abans de partir-la.
	$cut = (string) get_post_meta( $post_id, 'envelat_cut', true );
	if ( $cut && ! empty( $repeat['freq'] ) && ( empty( $repeat['until'] ) || $repeat['until'] > $cut ) ) {
		$repeat['until'] = $cut;
	}
	// Un final anterior a l'inici faria desaparèixer l'activitat.
	if ( $start && ! empty( $repeat['until'] ) && $repeat['until'] < substr( $start, 0, 10 ) ) {
		$repeat['until'] = substr( $start, 0, 10 );
	}
	$set( 'envelat_repeat', $repeat );

	$moved = array_column( array_filter( $repeat['except'] ?? array() ), 'start' );
	$set( 'envelat_from', $start ? min( array_merge( array( $start ), $moved ) ) : '' );
	$set( 'envelat_until', $start ? envelat_last_end( $start, (string) get_post_meta( $post_id, 'envelat_end', true ), $repeat ) : '' );
}

/** @return string[] camps que l'entitat ha marcat com a obligatoris. */
function envelat_required(): array {
	return array_values( array_intersect( array_keys( envelat_missing_labels() ), (array) envelat_setting( 'required' ) ) );
}

/**
 * @param string[]|null $keys quins camps es miren; per defecte, els que convé no oblidar.
 * @return string[] claus del que falta.
 */
function envelat_missing( int $post_id, ?array $keys = null ): array {
	$meta   = static fn( $key ) => (string) get_post_meta( $post_id, "envelat_$key", true );
	$checks = array(
		'title'       => static fn() => '' === trim( (string) get_post_field( 'post_title', $post_id ) ),
		'date'        => static fn() => '' === $meta( 'start' ),
		'space'       => static fn() => '' === $meta( 'venue_text' ) && ! has_term( '', 'envelat_space', $post_id ),
		'type'        => static fn() => ! has_term( '', 'envelat_type', $post_id ),
		'image'       => static fn() => ! has_post_thumbnail( $post_id ),
		'description' => static fn() => '' === trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ) ),
		// Zero és un preu: vol dir gratuït i dit expressament.
		'price'       => static fn() => '' === $meta( 'price' ),
		'artists'     => static fn() => ! get_post_meta( $post_id, 'envelat_artists', true ),
		'age'         => static fn() => '' === $meta( 'age' ),
	);
	$keys = $keys ?? array( 'date', 'space', 'type', 'image' );
	return array_values( array_filter( $keys, static fn( $key ) => isset( $checks[ $key ] ) && $checks[ $key ]() ) );
}

function envelat_missing_labels(): array {
	return array(
		'title'       => __( 'Title', 'envelat' ),
		'date'        => __( 'Date and time', 'envelat' ),
		'space'       => __( 'Space or external venue', 'envelat' ),
		'type'        => __( 'Event type', 'envelat' ),
		'image'       => __( 'Featured image', 'envelat' ),
		'description' => __( 'Description', 'envelat' ),
		'price'       => __( 'Price (0 if free)', 'envelat' ),
		'artists'     => __( 'Artists or companies', 'envelat' ),
		'age'         => __( 'Recommended age', 'envelat' ),
	);
}

/** Sense els obligatoris, l'activitat es desa com a esborrany i es diu per què. */
function envelat_enforce_required( int $post_id ): void {
	$missing = envelat_missing( $post_id, envelat_required() );
	if ( ! $missing || ! in_array( get_post_status( $post_id ), array( 'publish', 'future' ), true ) ) {
		return;
	}
	remove_action( 'save_post_envelat_event', 'envelat_save_post' );
	wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
	add_action( 'save_post_envelat_event', 'envelat_save_post' );
	set_transient( 'envelat_required_' . get_current_user_id(), $missing, MINUTE_IN_SECONDS * 5 );
}

function envelat_required_notice(): void {
	$key     = 'envelat_required_' . get_current_user_id();
	$missing = get_transient( $key );
	if ( ! $missing ) {
		return;
	}
	delete_transient( $key );
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Saved as a draft. To publish, fill in:', 'envelat' ) . ' ' . esc_html( implode( ', ', array_intersect_key( envelat_missing_labels(), array_flip( (array) $missing ) ) ) ) . '.</p></div>';
}
add_action( 'admin_notices', 'envelat_required_notice' );

function envelat_save_post( int $post_id ): void {
	if ( ! isset( $_POST['envelat_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_nonce'] ), 'envelat_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	// Cada camp es neteja a envelat_save_fields.
	$input = (array) wp_unslash( $_POST['envelat'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	envelat_save_fields( $post_id, $input );
	$split = envelat_clean_date( $input['split_from'] ?? '' );
	if ( $split ) {
		// Sense el nonce, desar la còpia no torna a aplicar aquest formulari.
		unset( $_POST['envelat_nonce'] );
		envelat_split_series( $post_id, $split );
	}
	envelat_enforce_required( $post_id );
}
add_action( 'save_post_envelat_event', 'envelat_save_post' );

/*
 * L'editor de blocs amaga els camps propis en un calaix a baix de tot. Els esdeveniments fan servir
 * la pantalla clàssica: títol, fitxa i, a sota, la descripció.
 */
function envelat_block_editor( $use, $post_type ) {
	return 'envelat_event' === $post_type ? false : $use;
}
add_filter( 'use_block_editor_for_post_type', 'envelat_block_editor', 10, 2 );

function envelat_add_meta_box(): void {
	add_meta_box( 'envelat-data', __( 'Event sheet', 'envelat' ), 'envelat_meta_box', 'envelat_event', 'envelat_after_title', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_add_meta_box' );

function envelat_after_title( WP_Post $post ): void {
	if ( 'envelat_event' === $post->post_type ) {
		do_meta_boxes( get_current_screen(), 'envelat_after_title', $post );
	}
}
add_action( 'edit_form_after_title', 'envelat_after_title' );

/** Un camp amb la seva etiqueta. */
function envelat_field( string $label, string $name, string $value, string $type = 'text', string $attr = '' ): void {
	printf(
		'<label style="display:inline-block;margin:0 1em .5em 0">%s<br><input type="%s" name="%s" value="%s" %s></label>',
		esc_html( $label ),
		esc_attr( $type ),
		esc_attr( $name ),
		esc_attr( $value ),
		$attr // phpcs:ignore WordPress.Security.EscapeOutput -- atributs fixos del codi.
	);
}

function envelat_select( string $label, string $name, array $options, string $value ): void {
	printf( '<label style="display:inline-block;margin:0 1em .5em 0">%s<br><select name="%s">', esc_html( $label ), esc_attr( $name ) );
	foreach ( $options as $key => $text ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $value, $key, false ), esc_html( $text ) );
	}
	echo '</select></label>';
}

function envelat_meta_box( WP_Post $post ): void {
	$get    = static fn( $key ) => (string) get_post_meta( $post->ID, $key, true );
	$local  = static fn( $value ) => str_replace( ' ', 'T', (string) $value );
	$repeat = (array) ( get_post_meta( $post->ID, 'envelat_repeat', true ) ?: array() );

	wp_nonce_field( 'envelat_save', 'envelat_nonce' );

	echo '<p>';
	envelat_field( __( 'Starts', 'envelat' ), 'envelat[start]', $local( $get( 'envelat_start' ) ), 'datetime-local', 'id="envelat-start"' );
	envelat_field( __( 'Ends', 'envelat' ), 'envelat[end]', $local( $get( 'envelat_end' ) ), 'datetime-local' );
	echo '<label style="display:inline-block;margin:0 1em .5em 0"><input type="checkbox" name="envelat[all_day]" value="1"' . checked( (bool) $get( 'envelat_all_day' ), true, false ) . '> ' . esc_html__( 'All day (the times are ignored)', 'envelat' ) . '</label>';
	envelat_select( __( 'Status', 'envelat' ), 'envelat[status]', envelat_statuses(), envelat_status_of( $post->ID ) );
	echo '</p><p>';
	envelat_field( __( 'External venue (if it is not one of your spaces)', 'envelat' ), 'envelat[venue_text]', $get( 'envelat_venue_text' ), 'text', 'id="envelat-venue" class="regular-text"' );
	envelat_field( __( 'Price (empty means free)', 'envelat' ), 'envelat[price]', $get( 'envelat_price' ) );
	envelat_select( __( 'Wheelchair access', 'envelat' ), 'envelat[access_level]', array( '' => __( 'The one of the venue', 'envelat' ) ) + envelat_access_levels(), $get( 'envelat_access_level' ) );
	$extras = (array) ( get_post_meta( $post->ID, 'envelat_access_extras', true ) ?: array() );
	foreach ( envelat_access_extras() as $key => $label ) {
		echo '<label style="display:inline-block;margin:0 1em .5em 0"><input type="checkbox" name="envelat[access_extras][]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $extras, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	envelat_select( __( 'Recommended age', 'envelat' ), 'envelat[age]', array( '' => __( 'Not stated', 'envelat' ) ) + envelat_ages(), $get( 'envelat_age' ) );
	echo '<label style="display:inline-block;margin:0 1em .5em 0"><input type="checkbox" name="envelat[accompanied]" value="1"' . checked( (bool) $get( 'envelat_accompanied' ), true, false ) . '> ' . esc_html__( 'Minors must always be accompanied by their legal guardians', 'envelat' ) . '</label>';
	echo '</p>';

	echo '<p><label>' . esc_html__( 'Conditions for the people in this event (empty uses the general ones)', 'envelat' ) . '<br><textarea name="envelat[terms]" rows="3" class="large-text">' . esc_textarea( $get( 'envelat_terms' ) ) . '</textarea></label></p>';

	echo '<details class="envelat-repeat"' . ( empty( $repeat['freq'] ) ? '' : ' open' ) . '><summary style="cursor:pointer;margin:0 0 .5em"><strong>' . esc_html__( 'Repeats', 'envelat' ) . '</strong></summary><fieldset><legend class="screen-reader-text">' . esc_html__( 'Repeats', 'envelat' ) . '</legend>';
	envelat_select(
		__( 'Frequency', 'envelat' ),
		'envelat[repeat][freq]',
		array(
			''        => __( 'Does not repeat', 'envelat' ),
			'weekly'  => __( 'Weekly', 'envelat' ),
			'monthly' => __( 'Monthly', 'envelat' ),
			'quarterly' => __( 'Quarterly', 'envelat' ),
			'yearly'  => __( 'Yearly', 'envelat' ),
		),
		(string) ( $repeat['freq'] ?? '' )
	);
	envelat_field( __( 'Every (weeks, months, quarters or years)', 'envelat' ), 'envelat[repeat][interval]', (string) ( $repeat['interval'] ?? 1 ), 'number', 'min="1" max="99" class="small-text"' );
	envelat_select(
		__( 'Which day (taken from the start date)', 'envelat' ),
		'envelat[repeat][by]',
		array(
			''       => __( 'Same day of the month', 'envelat' ),
			'nth'    => __( 'Same weekday of the month (e.g. second Saturday)', 'envelat' ),
			'last'   => __( 'Last such weekday of the month (e.g. last Sunday)', 'envelat' ),
			'near'   => __( 'Yearly: same weekday closest to the date', 'envelat' ),
			'easter' => __( 'Yearly: moves with Easter (Carnival, Corpus...)', 'envelat' ),
		),
		(string) ( $repeat['by'] ?? '' )
	);
	envelat_field( __( 'Until (included)', 'envelat' ), 'envelat[repeat][until]', (string) ( $repeat['until'] ?? '' ), 'date' );
	echo '<p>' . esc_html__( 'Exceptions: give the original date. Leave the new time empty to cancel that date.', 'envelat' ) . '</p>';

	$rows = array();
	foreach ( (array) ( $repeat['except'] ?? array() ) as $date => $change ) {
		$rows[] = array( $date, $local( $change['start'] ?? '' ), $local( $change['end'] ?? '' ) );
	}
	$rows[] = array( '', '', '' );
	echo '<div data-envelat-rows>';
	foreach ( $rows as $i => list( $date, $start, $end ) ) {
		echo '<div data-envelat-row>';
		envelat_field( __( 'Original date', 'envelat' ), "envelat[repeat][except][$i][date]", (string) $date, 'date' );
		envelat_field( __( 'New start', 'envelat' ), "envelat[repeat][except][$i][start]", $start, 'datetime-local' );
		envelat_field( __( 'New end', 'envelat' ), "envelat[repeat][except][$i][end]", $end, 'datetime-local' );
		echo '</div>';
	}
	echo '</div><p><button type="button" class="button" data-envelat-add>' . esc_html__( 'Add exception', 'envelat' ) . '</button></p>';
	if ( ! empty( $repeat['freq'] ) ) {
		echo '<p>' . esc_html__( 'To change the day or time without rewriting past sessions, give the first date that changes and save: a second event starts there, ready to edit.', 'envelat' ) . '</p>';
		envelat_field( __( 'Start a new series from', 'envelat' ), 'envelat[split_from]', '', 'date' );
	}
	echo '</fieldset></details>';

	echo '<p>';
	envelat_field( __( 'Video: a taste of the show (YouTube or Vimeo address)', 'envelat' ), 'envelat[video]', $get( 'envelat_video' ), 'url', 'class="large-text"' );
	echo '</p>';

	echo '<fieldset><legend><strong>' . esc_html__( 'Artists or companies', 'envelat' ) . '</strong></legend>';
	$artists   = (array) ( get_post_meta( $post->ID, 'envelat_artists', true ) ?: array() );
	$artists[] = array(
		'name' => '',
		'url'  => '',
	);
	echo '<div data-envelat-rows>';
	foreach ( array_values( $artists ) as $i => $artist ) {
		echo '<div data-envelat-row>';
		envelat_field( __( 'Name', 'envelat' ), "envelat[artists][$i][name]", (string) $artist['name'] );
		envelat_field( __( 'Website', 'envelat' ), "envelat[artists][$i][url]", (string) $artist['url'], 'url', 'class="regular-text"' );
		echo '</div>';
	}
	echo '</div><p><button type="button" class="button" data-envelat-add>' . esc_html__( 'Add artist', 'envelat' ) . '</button></p></fieldset>';

	echo '<fieldset><legend><strong>' . esc_html__( 'Links', 'envelat' ) . '</strong></legend>';
	$links   = (array) ( get_post_meta( $post->ID, 'envelat_links', true ) ?: array() );
	$links[] = array(
		'kind' => 'tickets',
		'url'  => '',
	);
	echo '<div data-envelat-rows>';
	foreach ( array_values( $links ) as $i => $link ) {
		echo '<div data-envelat-row>';
		envelat_select( __( 'Kind', 'envelat' ), "envelat[links][$i][kind]", envelat_link_kinds(), (string) $link['kind'] );
		envelat_field( __( 'Address', 'envelat' ), "envelat[links][$i][url]", (string) $link['url'], 'url', 'class="regular-text"' );
		echo '</div>';
	}
	echo '</div><p><button type="button" class="button" data-envelat-add>' . esc_html__( 'Add link', 'envelat' ) . '</button></p></fieldset>';

	echo '<p><label>' . esc_html__( 'Questions about this event (question on one line, answer below, a blank line between them)', 'envelat' ) . '<br><textarea name="envelat[faq]" rows="4" class="large-text">' . esc_textarea( $get( 'envelat_faq' ) ) . '</textarea></label></p>';

	echo '<p class="description">' . esc_html__( 'Featured image: recommended size 1600 x 1000 px, landscape.', 'envelat' ) . '</p>';

	$missing = 'publish' === $post->post_status ? envelat_missing( $post->ID, array_values( array_unique( array_merge( array( 'date', 'space', 'type', 'image' ), envelat_required() ) ) ) ) : array();
	if ( $missing ) {
		echo '<p><strong>' . esc_html__( 'Still missing:', 'envelat' ) . '</strong> ' . esc_html( implode( ', ', array_intersect_key( envelat_missing_labels(), array_flip( $missing ) ) ) ) . '</p>';
	}
}

function envelat_link_kinds(): array {
	return array(
		'tickets' => __( 'Tickets', 'envelat' ),
		'web'     => __( 'Website', 'envelat' ),
		'social'  => __( 'Social media', 'envelat' ),
	);
}

function envelat_editor_assets( string $hook ): void {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'envelat_event' !== get_current_screen()->post_type ) {
		return;
	}
	wp_enqueue_script( 'envelat-editor', plugins_url( 'assets/editor.js', ENVELAT_FILE ), array(), (string) filemtime( ENVELAT_DIR . 'assets/editor.js' ), true );
	wp_localize_script(
		'envelat-editor',
		'envelatEditor',
		array(
			'labels'   => envelat_missing_labels(),
			'required' => envelat_required(),
			'must'     => __( 'These fields are required. Fill them in to publish:', 'envelat' ),
			'title'   => __( 'Before publishing, this is missing:', 'envelat' ),
			'back'    => __( 'I will complete it', 'envelat' ),
			'publish' => __( 'Publish anyway', 'envelat' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'envelat_editor_assets' );

/** Al mòbil els camps s'encongeixen en lloc d'eixamplar la pantalla. */
function envelat_admin_narrow(): void {
	echo '<style>@media (max-width:600px){body[class*="envelat"] #wpbody-content fieldset{min-width:0;max-width:100%}body[class*="envelat"] #wpbody-content label{max-width:100%}body[class*="envelat"] #wpbody-content input:not([type=checkbox]):not([type=radio]),body[class*="envelat"] #wpbody-content select,body[class*="envelat"] #wpbody-content textarea{max-width:100%;box-sizing:border-box}}</style>';
}
add_action( 'admin_head', 'envelat_admin_narrow' );

