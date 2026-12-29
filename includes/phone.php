<?php
/**
 * Telèfons amb el prefix internacional: l'entitat i la seva gent poden ser a qualsevol lloc.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> país (ISO) => prefix telefònic. */
function envelat_dial_codes(): array {
	return array(
		'AD' => '376', 'AR' => '54', 'AT' => '43', 'AU' => '61', 'BA' => '387', 'BE' => '32', 'BG' => '359', 'BO' => '591', 'BR' => '55', 'CA' => '1', 'CH' => '41', 'CL' => '56', 'CN' => '86', 'CO' => '57', 'CR' => '506', 'CU' => '53', 'CY' => '357', 'CZ' => '420', 'DE' => '49', 'DK' => '45', 'DO' => '1', 'DZ' => '213', 'EC' => '593', 'EE' => '372', 'EG' => '20', 'ES' => '34', 'FI' => '358', 'FR' => '33', 'GB' => '44', 'GE' => '995', 'GR' => '30', 'GT' => '502', 'HN' => '504', 'HR' => '385', 'HU' => '36', 'ID' => '62', 'IE' => '353', 'IN' => '91', 'IS' => '354', 'IT' => '39', 'JP' => '81', 'KE' => '254', 'KR' => '82', 'LI' => '423', 'LT' => '370', 'LU' => '352', 'LV' => '371', 'MA' => '212', 'MC' => '377', 'MD' => '373', 'ME' => '382', 'MK' => '389', 'MT' => '356', 'MX' => '52', 'NG' => '234', 'NI' => '505', 'NL' => '31', 'NO' => '47', 'NZ' => '64', 'PA' => '507', 'PE' => '51', 'PH' => '63', 'PL' => '48', 'PR' => '1', 'PT' => '351', 'PY' => '595', 'RO' => '40', 'RS' => '381', 'SE' => '46', 'SG' => '65', 'SI' => '386', 'SK' => '421', 'SM' => '378', 'SN' => '221', 'SV' => '503', 'TN' => '216', 'TR' => '90', 'UA' => '380', 'US' => '1', 'UY' => '598', 'VE' => '58', 'ZA' => '27',
	);
}

/** El país de l'entitat: el dels festius, o el de la primera seu, o el de l'idioma del web. */
function envelat_home_country(): string {
	$country = strtoupper( (string) envelat_setting( 'holiday_country' ) );
	if ( ! $country ) {
		$venue   = get_posts( array( 'post_type' => 'envelat_venue', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
		$country = $venue ? strtoupper( (string) get_post_meta( $venue[0], 'envelat_country', true ) ) : '';
	}
	if ( ! $country ) {
		$locale  = get_locale();
		$country = 'ca' === $locale ? 'ES' : strtoupper( substr( (string) strrchr( $locale, '_' ), 1, 2 ) );
	}
	return $country;
}

/** El prefix que s'afegeix als números que no en porten; '' si no se sap. */
function envelat_phone_prefix(): string {
	$chosen = (string) envelat_setting( 'phone_prefix' );
	if ( $chosen ) {
		return $chosen;
	}
	$code = envelat_dial_codes()[ envelat_home_country() ] ?? '';
	return $code ? "+$code" : '';
}

/** El número en format internacional. Els curts (112, 061) i el que no sembla un número no es toquen. */
function envelat_phone_format( string $number ): string {
	$number = trim( $number );
	if ( str_starts_with( $number, '00' ) ) {
		return '+' . ltrim( substr( $number, 2 ) );
	}
	$prefix = envelat_phone_prefix();
	if ( '' === $number || str_starts_with( $number, '+' ) || ! $prefix || strlen( preg_replace( '/\D/', '', $number ) ) < 7 ) {
		return $number;
	}
	// El zero de davant només es marca dins del país, excepte a Itàlia.
	return $prefix . ' ' . ( '+39' === $prefix ? $number : preg_replace( '/^0\s*/', '', $number ) );
}

/** El desplegable de prefixos, amb el país. */
function envelat_prefix_select(): void {
	$auto = envelat_dial_codes()[ envelat_home_country() ] ?? '';
	$names = envelat_countries();
	echo '<label for="envelat-phone_prefix" class="screen-reader-text">' . esc_html__( 'International prefix', 'envelat' ) . '</label><select id="envelat-phone_prefix" name="envelat[phone_prefix]">';
	/* translators: %s: prefix, p. ex. +34. */
	echo '<option value="">' . esc_html( sprintf( __( 'That of your country (%s)', 'envelat' ), $auto ? "+$auto" : '—' ) ) . '</option>';
	foreach ( envelat_dial_codes() as $country => $code ) {
		echo '<option value="+' . esc_attr( $code ) . '"' . selected( (string) envelat_setting( 'phone_prefix' ), "+$code", false ) . '>' . esc_html( ( $names[ $country ] ?? $country ) . " +$code" ) . '</option>';
	}
	echo '</select> ';
}
