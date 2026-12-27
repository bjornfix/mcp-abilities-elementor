<?php
/**
 * Run with wp eval-file on a test translation, passing its page ID and the
 * source attachment ID. Use the same image at custom size, then at full size.
 */
declare( strict_types=1 );

$page_id  = (int) ( $args[0] ?? 0 );
$image_id = (int) ( $args[1] ?? 0 );
if ( ! defined( 'ABSPATH' ) || ! $page_id || ! $image_id || ! current_user_can( 'edit_post', $page_id ) ) {
	throw new RuntimeException( 'Provide a test page and a source image as an editor.' );
}

$language = apply_filters( 'wpml_element_language_code', null, array( 'element_id' => $page_id, 'element_type' => get_post_type( $page_id ) ) );
$partner  = (int) apply_filters( 'wpml_object_id', $image_id, 'attachment', false, $language );
if ( ! $language || ! $partner || $partner === $image_id || apply_filters( 'wpml_current_language', null ) === $language ) {
	throw new RuntimeException( 'Use paired media and a request language different from the page language.' );
}
$title = WP_HTML_Decoder::decode_attribute( get_the_title( $partner ) );
$alt   = get_post_meta( $partner, '_wp_attachment_image_alt', true );
if ( ! $title || ! $alt || $title === $alt || $title === WP_HTML_Decoder::decode_attribute( get_the_title( $image_id ) ) ) {
	throw new RuntimeException( 'Use distinct image titles and alternative text.' );
}

$before  = get_post( $page_id )->post_content;
$layout  = get_post_meta( $page_id, '_elementor_data', true );
$preview = wp_get_ability( 'elementor/refresh-plain-text' )->execute( array( 'id' => $page_id, 'dry_run' => true ) );
if ( is_wp_error( $preview ) || empty( $preview['success'] ) || empty( $preview['dry_run'] ) ) {
	throw new RuntimeException( 'Preview failed.' );
}
$tags = new WP_HTML_Tag_Processor( ! empty( $preview['unchanged'] ) ? $before : $preview['proposed'] );
foreach ( array( $title, null ) as $expected ) {
	if ( ! $tags->next_tag( 'IMG' ) || $expected !== $tags->get_attribute( 'title' ) || $alt !== $tags->get_attribute( 'alt' ) ) {
		throw new RuntimeException( 'Expected translated image text and a title only on the custom-size image.' );
	}
}
if ( $before !== get_post( $page_id )->post_content || $layout !== get_post_meta( $page_id, '_elementor_data', true ) ) {
	throw new RuntimeException( 'Preview changed the document.' );
}
echo "Translated image preview passed.\n";
