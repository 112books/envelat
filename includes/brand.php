<?php
/**
 * Imatge de l'entitat als correus i a la pàgina personal.
 */

defined( 'ABSPATH' ) || exit;

/** Lluminositat relativa d'un color '#rrggbb' o '#rgb' (WCAG). */
function envelat_luminance( string $hex ): float {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$sum = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$sum += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
	}
	return $sum;
}

/** @return array{name:string,color:string,on_color:string,theme:string,logo:string,address:string,email:string,privacy:string} */
function envelat_brand(): array {
	$color = sanitize_hex_color( (string) envelat_setting( 'brand_color' ) ) ?: '#1d1d1f';
	$logo  = (int) envelat_setting( 'brand_logo' );
	$logo  = $logo && wp_attachment_is_image( $logo ) ? (string) wp_get_attachment_image_url( $logo, 'medium' ) : '';
	// Blanc mentre es llegeixi bé com a text gran; si el color és clar, fosc.
	$white = 1.05 / ( envelat_luminance( $color ) + 0.05 ) >= 3;
	return array(
		'name'     => (string) envelat_setting( 'org_name' ) ?: get_bloginfo( 'name' ),
		'color'    => $color,
		'on_color' => $white ? '#ffffff' : '#14120f',
		'theme'    => 'light' === envelat_setting( 'brand_theme' ) ? 'light' : 'dark',
		'logo'     => $logo,
		'address'  => (string) envelat_setting( 'address' ),
		'email'    => (string) envelat_setting( 'contact_email' ) ?: (string) get_option( 'admin_email' ),
		'privacy'  => (string) get_privacy_policy_url(),
	);
}

/** Capçalera amb el nom o el logotip. Estils en línia: els correus no en llegeixen d'altres. */
function envelat_brand_header( string $section ): string {
	$b     = envelat_brand();
	$light = 'light' === $b['theme'];
	$font  = "font-family:'Barlow Condensed','Arial Narrow',Arial,sans-serif;font-weight:bold";
	$mark  = $b['logo']
		? '<img src="' . esc_url( $b['logo'] ) . '" alt="' . esc_attr( $b['name'] ) . '" height="40" style="display:block;height:40px;width:auto;border:0">'
		: '<span style="' . $font . ';font-size:22px;color:' . $b['on_color'] . '">' . esc_html( $b['name'] ) . '</span>';
	$back  = $light ? '#ffffff' : '#14120f';
	$text  = $light ? '#14120f' : '#ffffff';
	// Amb logotip en perfil clar no hi ha bloc de color: molts logotips no s'hi veurien.
	$block = $light && $b['logo'] ? '#ffffff' : $b['color'];
	return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $back . ';border-bottom:' . ( $light ? '3px solid ' . $b['color'] : '0' ) . '"><tr>'
		. '<td style="background:' . $block . ';padding:12px 16px;width:1%;white-space:nowrap">' . $mark . '</td>'
		. '<td style="padding:12px 14px;' . $font . ';font-size:18px;color:' . $text . '">' . esc_html( $section ) . '</td></tr></table>';
}

function envelat_brand_footer(): string {
	$b     = envelat_brand();
	$links = '<a href="mailto:' . esc_attr( $b['email'] ) . '" style="color:#14120f">' . esc_html( $b['email'] ) . '</a>';
	if ( $b['privacy'] ) {
		$links .= ' · <a href="' . esc_url( $b['privacy'] ) . '" style="color:#14120f">' . esc_html__( 'Privacy policy', 'envelat' ) . '</a>';
	}
	return '<div style="padding:14px 20px;border-top:1px solid #ddd;font-size:12px;line-height:1.5;color:#555">' . esc_html( implode( ' · ', array_filter( array( $b['name'], $b['address'] ) ) ) ) . '<br>' . $links . '</div>';
}

/** Els passos numerats. */
function envelat_steps( array $steps ): string {
	$out = '<ol class="steps" style="padding-left:22px;margin:14px 0">';
	foreach ( $steps as $step ) {
		$out .= '<li style="margin:8px 0">' . esc_html( $step ) . '</li>';
	}
	return $out . '</ol>';
}

function envelat_email_button( string $url, string $label ): string {
	$b = envelat_brand();
	return '<a href="' . esc_url( $url ) . '" style="display:block;margin:18px 0;padding:14px;text-align:center;text-decoration:none;font-weight:bold;font-size:19px;background:' . $b['color'] . ';color:' . $b['on_color'] . '">' . esc_html( $label ) . '</a>';
}

/** Envia un correu amb la imatge de l'entitat i una còpia en text pla. $body ja ha d'anar escapat. */
function envelat_mail( string $to, string $subject, string $title, string $body, string $plain ): bool {
	$html  = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#ecebe7;padding:14px;font-family:\'Open Sans\',system-ui,Arial,sans-serif;font-size:16px;line-height:1.55;color:#14120f">'
		. '<div style="max-width:480px;margin:0 auto;background:#fff">' . envelat_brand_header( __( 'Your details', 'envelat' ) )
		. '<div style="padding:22px 20px"><h1 style="margin:0 0 10px;font-family:\'Barlow Condensed\',\'Arial Narrow\',Arial,sans-serif;font-size:28px;line-height:1.15">' . esc_html( $title ) . '</h1>' . $body . '</div>'
		. envelat_brand_footer() . '</div></body></html>';
	$alt   = static function ( $mailer ) use ( $plain ) {
		$mailer->AltBody = $plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	};
	add_action( 'phpmailer_init', $alt );
	$sent = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	remove_action( 'phpmailer_init', $alt );
	return $sent;
}
