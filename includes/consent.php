<?php
/**
 * Textos legals i registres d'acceptació. Els registres s'afegeixen, no es modifiquen.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_consent(): void {
	register_post_type(
		'envelat_record',
		array(
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'can_export'          => false,
			'exclude_from_search' => true,
			'supports'            => array( 'title' ),
		)
	);
}
add_action( 'init', 'envelat_register_consent' );

/** Text model: cal que el revisi qui assessora l'entitat. */
function envelat_default_privacy(): string {
	$name = (string) envelat_setting( 'org_name' ) ?: get_bloginfo( 'name' );
	/* translators: 1: nom de l'entitat, 2: correu de contacte. */
	return sprintf( __( "[Template, needs legal review]\nController: %1\$s.\nWhy: to organise the projects you take part in (contract or legitimate interest). Contacting you about future projects needs your consent.\nWho sees your data: the organising team. We do not sell it.\nHow long: 12 months and 1 day after your last project, unless you agree to be contacted again. Acceptance records are kept 3 years.\nYour rights: access, correct, delete, object, restrict and take your data with you, and withdraw consent at any time: %2\$s. You can also complain to the data protection authority.", 'envelat' ), $name, get_option( 'admin_email' ) );
}

/** @return array{privacy:string,terms:string,contact:string,hash:string} textos vigents (amb les condicions de l'activitat, si n'hi ha). */
function envelat_texts( int $event = 0 ): array {
	$privacy = (string) envelat_setting( 'text_privacy' ) ?: envelat_default_privacy();
	$contact = (string) envelat_setting( 'text_contact' ) ?: __( 'I want to be contacted about future projects.', 'envelat' );
	$terms   = $event ? (string) get_post_meta( $event, 'envelat_terms', true ) : '';
	$terms   = $terms ?: ( $event ? (string) envelat_setting( 'text_terms' ) : '' );
	return array(
		'privacy' => $privacy,
		'terms'   => $terms,
		'contact' => $contact,
		'hash'    => hash( 'sha256', $privacy . "\n" . $contact ),
	);
}

/**
 * @param array $choices terms (ids d'activitats acceptades), contact (bool), withdraw (bool).
 */
function envelat_record_add( int $person, array $choices, bool $verified ): int {
	$data = envelat_person( $person );
	if ( ! $data ) {
		return 0;
	}
	$texts = envelat_texts();
	$terms = array();
	foreach ( array_map( 'intval', (array) ( $choices['terms'] ?? array() ) ) as $event ) {
		$text = envelat_texts( $event )['terms'];
		if ( $text ) {
			$terms[ $event ] = $text;
		}
	}
	$withdraw = ! empty( $choices['withdraw'] );
	$record   = array(
		'person'   => $person,
		'name'     => $data['name'],
		'email'    => $data['email'],
		'utc'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
		'verified' => $verified,
		'privacy'  => $texts['privacy'],
		'contact_text' => $texts['contact'],
		'hash'     => $texts['hash'],
		'terms'    => $terms,
		'contact'  => ! $withdraw && ! empty( $choices['contact'] ),
		'withdraw' => $withdraw,
	);
	$id       = (int) wp_insert_post(
		array(
			'post_type'   => 'envelat_record',
			'post_status' => 'private',
			'post_title'  => "record $person {$record['utc']}",
		)
	);
	if ( $id ) {
		update_post_meta( $id, 'envelat_person_id', $person );
		update_post_meta( $id, 'envelat_record', wp_slash( $record ) );
	}
	return $id;
}

/** Registres d'una persona, del més antic al més nou. */
function envelat_records( int $person ): array {
	$ids = get_posts(
		array(
			'post_type'      => 'envelat_record',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_key'       => 'envelat_person_id',
			'meta_value'     => $person,
		)
	);
	return array_map( static fn( $id ) => (array) get_post_meta( $id, 'envelat_record', true ), $ids );
}

/** 'pending' | 'validated' | 'withdrawn'. */
function envelat_status( int $person ): string {
	$records = envelat_records( $person );
	if ( ! $records ) {
		return 'pending';
	}
	$last = end( $records );
	if ( $last['withdraw'] ) {
		return 'withdrawn';
	}
	if ( envelat_texts()['hash'] !== $last['hash'] ) {
		return 'pending';
	}
	// Totes les condicions de les seves activitats, amb el text d'ara.
	foreach ( envelat_person_events( $person ) as $event ) {
		$terms = envelat_texts( $event )['terms'];
		if ( $terms && ( $last['terms'][ $event ] ?? '' ) !== $terms ) {
			return 'pending';
		}
	}
	return 'validated';
}
