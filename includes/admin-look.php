<?php
/**
 * One look for every Envelat screen in the admin: a shared style sheet and a
 * header with the way to each part. WordPress markup is left as it is.
 */
defined( 'ABSPATH' ) || exit;

/** Whether the current admin screen belongs to Envelat or one of its add-ons. */
function envelat_admin_is_ours(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return false;
	}
	return str_starts_with( (string) $screen->post_type, 'envelat_' ) || (bool) preg_match( '/envelat|envmem/', $screen->id );
}

/** The site of the organisation's language: Catalan or, for everyone else, English. */
function envelat_admin_lang(): string {
	return str_starts_with( get_user_locale(), 'ca' ) ? 'ca' : 'en';
}

/** The parts the current person can open: label, address, whether we are in it, tag and whether it leaves the site. */
function envelat_admin_nav(): array {
	$screen  = get_current_screen();
	$id      = $screen->id . ' ' . $screen->post_type;
	$event   = 'edit.php?post_type=envelat_event';
	$reports = (bool) preg_match( '/envmem/', $id );
	$setup   = str_contains( $id, 'envelat-settings' );
	$manage  = ! $reports && ! $setup && (bool) preg_match( '/envelat_(dossier|document|service|person|consent|org|item)|envelat-(calendar\b|occupancy|promotion|team|tasks|loans|home)/', $screen->id . ' ' );
	$nav     = array();
	// Un web amb calendari propi pot amagar el menú de l'agenda: llavors tampoc surt aquí.
	$own = in_array( $event, array_column( (array) ( $GLOBALS['menu'] ?? array() ), 2 ), true ) ? admin_url( $event ) : '';
	// Aquest mateix web hi pot posar l'adreça del seu calendari.
	$agenda = (string) apply_filters( 'envelat_admin_agenda_url', $own );
	if ( $agenda && current_user_can( 'edit_posts' ) ) {
		$nav[] = array( __( 'Agenda', 'envelat' ), $agenda, ! $reports && ! $setup && ! $manage );
	}
	if ( defined( 'ENVELAT_DOSSIER_CAP' ) && current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		$nav[] = array( __( 'Programming', 'envelat' ), admin_url( 'admin.php?page=envelat-calendar' ), $manage );
	}
	// Reports is the paid add-on: always offered. Without it installed, the button leads to the order page.
	$installed = defined( 'ENVMEM_CAP' );
	if ( current_user_can( $installed ? ENVMEM_CAP : 'edit_others_posts' ) ) {
		$nav[] = $installed
			? array( __( 'Reports', 'envelat' ), admin_url( 'admin.php?page=envmem-dashboard' ), $reports, 'vPRO' )
			: array( __( 'Reports', 'envelat' ), 'https://linuxbcn.com/' . envelat_admin_lang() . '/comanda-envelat/', false, 'vPRO', true );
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

/** The bar at the top of every Envelat screen. */
function envelat_admin_header(): void {
	if ( ! envelat_admin_is_ours() || get_current_screen()->is_block_editor() ) {
		return;
	}
	echo '<div class="envelat-head"><span class="envelat-brand"><img src="' . esc_url( plugins_url( 'assets/menu-icon.svg', ENVELAT_DIR . 'envelat.php' ) ) . '" alt="" width="22" height="22">Envelat</span><nav aria-label="' . esc_attr__( 'Envelat sections', 'envelat' ) . '">';
	foreach ( envelat_admin_nav() as $item ) {
		list( $label, $url, $here ) = $item;
		$tag  = $item[3] ?? '';
		$away = ! empty( $item[4] );
		echo '<a href="' . esc_url( $url ) . '"' . ( $away ? ' target="_blank" rel="noopener"' : '' ) . ( $here ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . ( $tag ? ' <span class="envelat-tag">' . esc_html( $tag ) . '</span>' : '' ) . '</a>';
	}
	$site = 'https://envelat.linuxbcn.com/' . ( 'ca' === envelat_admin_lang() ? '' : 'en/' );
	echo '</nav><a class="envelat-lbcn" href="' . esc_url( $site ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr__( 'Envelat website, by LinuxBCN', 'envelat' ) . '">Linux<span>BCN</span></a></div>';
}
add_action( 'in_admin_header', 'envelat_admin_header' );

/* Menus grouped by areas: the titles are not links, sub-lists hang from their item. */
add_action(
	'admin_head',
	static function (): void {
		echo '<style>#adminmenu .wp-submenu a[href*="#envelat-area-"]{pointer-events:none;cursor:default;margin-top:10px;padding-top:8px;border-top:1px solid rgba(255,255,255,.14)}#adminmenu .envelat-menu-area{font-size:10px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#ffb066}#adminmenu .envelat-menu-child{display:block;padding-left:12px;opacity:.8}#adminmenu li:has(>a>.envelat-menu-hidden){display:none}</style>';
	}
);

/** Agenda, Programming and Reports sit together, in the order of the header. */
function envelat_admin_menu_order( array $order ): array {
	$ours    = array( 'edit.php?post_type=envelat_event', 'envelat-programme', 'envmem-activities' );
	$present = array_values( array_intersect( $ours, $order ) );
	if ( count( $present ) < 2 ) {
		return $order;
	}
	$anchor = in_array( 'envelat-programme', $order, true ) ? 'envelat-programme' : $present[0];
	$rest   = array_values( array_diff( $order, array_diff( $present, array( $anchor ) ) ) );
	array_splice( $rest, (int) array_search( $anchor, $rest, true ), 1, $present );
	return $rest;
}
add_filter( 'custom_menu_order', '__return_true' );
add_filter( 'menu_order', 'envelat_admin_menu_order', 1000 );
