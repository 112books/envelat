<?php
/**
 * One look for every Envelat screen in the admin: a shared style sheet and a
 * header with the way to each part. WordPress markup is left as it is.
 */
defined( 'ABSPATH' ) || exit;

/** Whether the current admin screen belongs to Envelat or one of its add-ons. */
function envelat_admin_is_ours(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || str_contains( $screen->id, 'envmem-dashboard' ) ) {
		return false; // The dashboard has its own full window.
	}
	return str_starts_with( (string) $screen->post_type, 'envelat_' ) || (bool) preg_match( '/envelat|envmem/', $screen->id );
}

/** The parts the current person can open: label, address and whether we are in it. */
function envelat_admin_nav(): array {
	$screen  = get_current_screen();
	$id      = $screen->id . ' ' . $screen->post_type;
	$event   = 'edit.php?post_type=envelat_event';
	$reports = (bool) preg_match( '/envmem/', $id );
	$setup   = str_contains( $id, 'envelat-settings' );
	$manage  = ! $reports && ! $setup && (bool) preg_match( '/envelat_(dossier|document|service|person|consent)|envelat-(calendar\b|occupancy|promotion|team|tasks)/', $screen->id . ' ' );
	$nav     = array();
	// Un web amb calendari propi pot amagar el menú de l'agenda: llavors tampoc surt aquí.
	$agenda = in_array( $event, array_column( (array) ( $GLOBALS['menu'] ?? array() ), 2 ), true );
	if ( $agenda && current_user_can( 'edit_posts' ) ) {
		$nav[] = array( __( 'Agenda', 'envelat' ), admin_url( $event ), ! $reports && ! $setup && ! $manage );
	}
	if ( defined( 'ENVELAT_DOSSIER_CAP' ) && current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		$nav[] = array( __( 'Programming', 'envelat' ), admin_url( 'admin.php?page=envelat-calendar' ), $manage );
	}
	if ( defined( 'ENVMEM_CAP' ) && current_user_can( ENVMEM_CAP ) ) {
		$nav[] = array( __( 'Reports', 'envelat' ), admin_url( 'admin.php?page=envmem-dashboard' ), $reports );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$nav[] = array( __( 'Settings', 'envelat' ), admin_url( $event . '&page=envelat-settings' ), $setup );
	}
	return $nav;
}

add_filter(
	'admin_body_class',
	static fn( string $classes ): string => envelat_admin_is_ours() ? $classes . ' envelat-admin' : $classes
);

add_action(
	'admin_enqueue_scripts',
	static function (): void {
		if ( envelat_admin_is_ours() ) {
			wp_enqueue_style( 'envelat-admin', plugins_url( 'assets/admin.css', ENVELAT_DIR . 'envelat.php' ), array(), (string) filemtime( ENVELAT_DIR . 'assets/admin.css' ) );
		}
	}
);

add_action(
	'in_admin_header',
	static function (): void {
		if ( ! envelat_admin_is_ours() || get_current_screen()->is_block_editor() ) {
			return;
		}
		echo '<div class="envelat-head"><span class="envelat-brand"><img src="' . esc_url( plugins_url( 'assets/menu-icon.svg', ENVELAT_DIR . 'envelat.php' ) ) . '" alt="" width="22" height="22">Envelat</span><nav aria-label="' . esc_attr__( 'Envelat sections', 'envelat' ) . '">';
		foreach ( envelat_admin_nav() as list( $label, $url, $here ) ) {
			echo '<a href="' . esc_url( $url ) . '"' . ( $here ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav></div>';
	}
);
