<?php
/**
 * Metadades perquè en compartir una activitat surtin la foto, el títol i el resum.
 */

defined( 'ABSPATH' ) || exit;

function envelat_share_tags( int $post_id ): string {
	$post = get_post( $post_id );
	if ( ! $post || 'envelat_event' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return '';
	}
	$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	$start = envelat_local_time( (string) get_post_meta( $post_id, 'envelat_start', true ) );
	$text  = $post->post_excerpt ?: wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
	$text  = wp_html_excerpt( trim( (string) preg_replace( '/\s+/', ' ', ( $start ? wp_date( get_option( 'date_format' ), $start->getTimestamp() ) . '. ' : '' ) . $text ) ), 155, '…' );

	$tags = array(
		array( 'name', 'description', $text ),
		array( 'property', 'og:type', 'article' ),
		array( 'property', 'og:site_name', get_bloginfo( 'name' ) ),
		array( 'property', 'og:locale', get_locale() ),
		array( 'property', 'og:title', $title ),
		array( 'property', 'og:description', $text ),
		array( 'property', 'og:url', (string) get_permalink( $post ) ),
	);
	$id    = (int) get_post_thumbnail_id( $post );
	$image = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
	if ( $image ) {
		$tags[] = array( 'property', 'og:image', $image[0] );
		if ( $image[1] && $image[2] ) {
			$tags[] = array( 'property', 'og:image:width', (string) $image[1] );
			$tags[] = array( 'property', 'og:image:height', (string) $image[2] );
		}
		$tags[] = array( 'property', 'og:image:alt', (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ?: $title );
	}
	$tags[] = array( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' );

	$html = '';
	foreach ( $tags as list( $attribute, $key, $value ) ) {
		$html .= sprintf( '<meta %s="%s" content="%s">', $attribute, esc_attr( $key ), esc_attr( $value ) ) . "\n";
	}
	return $html;
}

/** Si hi ha una extensió de SEO, aquestes etiquetes ja les posa ella: no es dupliquen. */
function envelat_print_share_tags(): void {
	$seo = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' );
	if ( is_singular( 'envelat_event' ) && apply_filters( 'envelat_share_tags', ! $seo ) ) {
		echo envelat_share_tags( (int) get_queried_object_id() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
	}
}
add_action( 'wp_head', 'envelat_print_share_tags', 5 );
