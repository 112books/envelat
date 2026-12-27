<?php
/**
 * Conservació i eines de privacitat de WordPress.
 */

defined( 'ABSPATH' ) || exit;

/** @return array{people:int,records:int} el que s'ha esborrat en aquesta data. */
function envelat_purge( DateTimeImmutable $now ): array {
	$done  = array(
		'people'  => 0,
		'records' => 0,
	);
	$today = $now->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$query = array(
		'post_status'    => 'private',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	);

	foreach ( get_posts( $query + array( 'post_type' => 'envelat_person' ) ) as $person ) {
		$records = envelat_records( $person );
		$last    = $records ? end( $records ) : null;
		if ( $last && $last['contact'] ) {
			continue;
		}
		$until = array();
		foreach ( envelat_person_events( $person ) as $event ) {
			$until[] = substr( (string) get_post_meta( $event, 'envelat_until', true ), 0, 10 );
		}
		$until = array_filter( $until );
		$from  = $until ? max( $until ) : substr( (string) get_post_field( 'post_date', $person ), 0, 10 );
		// Una sèrie sense final no caduca mai.
		if ( '9999-12-31' === $from ) {
			continue;
		}
		if ( $today > ( new DateTimeImmutable( $from ) )->modify( '+12 months +1 day' )->format( 'Y-m-d' ) ) {
			$done['people'] += (int) envelat_delete_person( $person );
		}
	}

	$limit = $now->setTimezone( new DateTimeZone( 'UTC' ) )->modify( '-3 years' )->format( 'Y-m-d\TH:i:s\Z' );
	foreach ( get_posts( $query + array( 'post_type' => 'envelat_record' ) ) as $id ) {
		$record = (array) get_post_meta( $id, 'envelat_record', true );
		if ( ! empty( $record['utc'] ) && $record['utc'] < $limit ) {
			wp_delete_post( $id, true );
			++$done['records'];
		}
	}
	return $done;
}

function envelat_daily(): void {
	envelat_purge( current_datetime() );
}
add_action( 'envelat_daily', 'envelat_daily' );

function envelat_schedule(): void {
	if ( ! wp_next_scheduled( 'envelat_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'envelat_daily' );
	}
}
add_action( 'init', 'envelat_schedule' );
register_deactivation_hook( ENVELAT_FILE, static fn() => wp_clear_scheduled_hook( 'envelat_daily' ) );

function envelat_people_by_email( string $email ): array {
	return $email ? get_posts(
		array(
			'post_type'      => 'envelat_person',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => 'envelat_email',
			'meta_value'     => $email,
		)
	) : array();
}

function envelat_privacy_export( string $email ): array {
	$data = array();
	foreach ( envelat_people_by_email( $email ) as $person ) {
		$items = array();
		foreach ( envelat_export_person( $person ) as $name => $value ) {
			$items[] = array(
				'name'  => $name,
				'value' => wp_json_encode( $value, JSON_UNESCAPED_UNICODE ),
			);
		}
		$data[] = array(
			'group_id'    => 'envelat',
			'group_label' => 'Envelat',
			'item_id'     => "envelat-$person",
			'data'        => $items,
		);
	}
	return array(
		'data' => $data,
		'done' => true,
	);
}

function envelat_privacy_erase( string $email ): array {
	$removed  = 0;
	$retained = false;
	foreach ( envelat_people_by_email( $email ) as $person ) {
		$retained = $retained || (bool) envelat_records( $person );
		$removed += (int) envelat_delete_person( $person );
	}
	return array(
		'items_removed'  => $removed,
		'items_retained' => $retained,
		'messages'       => $retained ? array( __( 'Acceptance records are kept for 3 years to defend legal claims.', 'envelat' ) ) : array(),
		'done'           => true,
	);
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $list ) {
		$list['envelat'] = array(
			'exporter_friendly_name' => 'Envelat',
			'callback'               => 'envelat_privacy_export',
		);
		return $list;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $list ) {
		$list['envelat'] = array(
			'eraser_friendly_name' => 'Envelat',
			'callback'             => 'envelat_privacy_erase',
		);
		return $list;
	}
);

add_action(
	'admin_init',
	static function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'Envelat',
				'<p>' . esc_html__( 'Envelat stores the contact details of the people who work on your events, their acceptance records and, if you import from The Events Calendar, organiser names inside the event text. External videos load only when clicked. If the weather block is on, the venue coordinates are sent to Open-Meteo.', 'envelat' ) . '</p>'
			);
		}
	}
);
