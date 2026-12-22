<?php
/**
 * Your notes on a page: read by the page analysis so the AI respects them.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page notes are comments of type «page» keyed by the page address.
 */
add_filter( 'sap_comment_types', function ( $types ) {
	$types[] = 'page';
	return $types;
} );

/**
 * Comment object id of a page (stable number from its normalised address).
 */
function sap_page_comment_id( $url ) {
	return (int) sprintf( '%u', crc32( sap_norm_url( $url ) ) ) & 0x7fffffff;
}

/**
 * Your notes on a page (newest last), as plain lines.
 */
function sap_page_notes( $url ) {
	return array_values( array_filter( array_map( function ( $c ) {
		return trim( (string) $c['body'] );
	}, sap_comments( 'page', sap_page_comment_id( $url ) ) ) ) );
}
