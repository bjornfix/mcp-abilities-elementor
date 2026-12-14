<?php
/**
 * Elementor document loading and saving helpers.
 *
 * @package MCP_Abilities_Elementor
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build a standard failed ability response.
 *
 * @param string $message Failure message.
 * @param array  $extra Additional response data.
 * @return array
 */
function mcp_abilities_elementor_failure( string $message, array $extra = array() ): array {
	return array_merge(
		array(
			'success' => false,
			'message' => $message,
		),
		$extra
	);
}

/**
 * Load an Elementor document and centralize post, permission, data and settings handling.
 *
 * @param int  $post_id Post ID.
 * @param bool $require_data Whether empty Elementor data is a failure.
 * @param bool $check_permission Whether to require edit_post on the post.
 * @return array
 */
function mcp_abilities_elementor_load_document( int $post_id, bool $require_data = true, bool $check_permission = true ): array {
	if ( $post_id <= 0 ) {
		return mcp_abilities_elementor_failure( 'Post/Page ID is required' );
	}

	$post = get_post( $post_id );
	if ( ! $post ) {
		return mcp_abilities_elementor_failure( 'Post not found' );
	}

	if ( $check_permission && ! current_user_can( 'edit_post', $post->ID ) ) {
		return mcp_abilities_elementor_failure( 'You do not have permission to access this post' );
	}

	$raw_data = mcp_abilities_elementor_get_raw_data_meta( $post_id );
	if ( $require_data && '' === $raw_data ) {
		return mcp_abilities_elementor_failure(
			'No Elementor data found for this post',
			array(
				'id'    => $post_id,
				'title' => $post->post_title,
			)
		);
	}

	$decode_error = null;
	$data         = mcp_abilities_elementor_decode_data_meta( $raw_data, $decode_error );

	return array(
		'success'       => true,
		'id'            => $post_id,
		'post'          => $post,
		'title'         => $post->post_title,
		'raw_data'      => $raw_data,
		'data'          => $data,
		'decode_error'  => $decode_error,
		'edit_mode'     => get_post_meta( $post_id, '_elementor_edit_mode', true ) ?: 'not set',
		'page_settings' => get_post_meta( $post_id, '_elementor_page_settings', true ) ?: array(),
	);
}

/**
 * Load an Elementor document from ability input.
 *
 * @param array $input Ability input.
 * @param bool  $require_data Whether empty Elementor data is a failure.
 * @return array
 */
function mcp_abilities_elementor_load_document_from_input( array $input, bool $require_data = true ): array {
	return mcp_abilities_elementor_load_document( isset( $input['id'] ) ? (int) $input['id'] : 0, $require_data );
}

/**
 * Render the exact tree being saved, using Elementor's plain-text save mode.
 * Do not re-save the document or ask the editor to load an autosave.
 *
 * @param array $data Elementor elements.
 * @return string|null Null if the native renderer failed.
 */
function mcp_abilities_elementor_document_plain_text( array $data ): ?string {
	$elementor = \Elementor\Plugin::$instance;
	$tags      = $elementor->dynamic_tags;
	$mode      = $tags->get_parsing_mode();
	$level     = ob_get_level();
	try {
		$tags->set_parsing_mode( \Elementor\Core\DynamicTags\Manager::MODE_REMOVE );
		return $elementor->db->get_plain_text_from_data( $data );
	} catch ( \Throwable $error ) {
		// A widget can throw before Elementor closes its render buffer.
		while ( ob_get_level() > $level ) {
			if ( ! ob_end_clean() ) {
				break;
			}
		}
		return null;
	} finally {
		$tags->set_parsing_mode( $mode );
	}
}

/**
 * Preview or refresh only the derived WordPress body of one saved document.
 *
 * @param array $input Ability arguments.
 * @return array
 */
function mcp_abilities_elementor_refresh_plain_text( array $input ): array {
	$doc = mcp_abilities_elementor_load_document_from_input( $input );
	if ( ! $doc['success'] ) {
		return $doc;
	}
	$post = $doc['post'];
	if ( 'builder' !== $doc['edit_mode'] || empty( $doc['data'] ) || 'revision' === $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
		return mcp_abilities_elementor_failure( 'A saved Elementor document with readable elements is required.' );
	}
	$text = mcp_abilities_elementor_document_plain_text( $doc['data'] );
	if ( null === $text || '' === $text ) {
		return mcp_abilities_elementor_failure( 'Elementor returned no text. The existing WordPress content was preserved.' );
	}
	$result = array(
		'success'   => true,
		'id'        => $doc['id'],
		'dry_run'   => $input['dry_run'] ?? true,
		'unchanged' => $post->post_content === $text,
	);
	if ( $result['unchanged'] ) {
		return $result;
	}
	$hash = hash( 'sha256', wp_json_encode( array( $doc['id'], $doc['raw_data'], $post->post_content, $text ) ) );
	if ( $result['dry_run'] ) {
		return $result + array( 'current' => $post->post_content, 'proposed' => $text, 'preview_hash' => $hash );
	}
	if ( $hash !== ( $input['preview_hash'] ?? '' ) ) {
		return mcp_abilities_elementor_failure( 'Preview this document again before refreshing its WordPress content.' );
	}
	$guard = mcp_abilities_elementor_update_guarded_elementor_data( $doc['id'], null, $text );
	if ( ! $guard['post_content_updated'] || $doc['raw_data'] !== mcp_abilities_elementor_get_raw_data_meta( $doc['id'] ) ) {
		return mcp_abilities_elementor_failure( 'Could not verify the refreshed WordPress content and original Elementor data.' );
	}
	return $result + array( 'elementor_translation_guard' => $guard );
}

/**
 * Include editable Elementor metadata in WordPress revision change detection.
 *
 * Native Elementor copies its metadata when WordPress creates a revision. Its
 * public preview snapshots use the same revision API, including metadata-only
 * edits that leave the ordinary post fields unchanged. Derived render caches
 * are deliberately excluded from change detection.
 *
 * @param bool    $post_has_changed Existing WordPress or plugin result.
 * @param WP_Post $latest_revision Latest non-autosave revision.
 * @param WP_Post $post Current document.
 * @return bool
 */
function mcp_abilities_elementor_revision_has_changed( bool $post_has_changed, WP_Post $latest_revision, WP_Post $post ): bool {
	if ( $post_has_changed || 'revision' !== $latest_revision->post_type || (int) $latest_revision->post_parent !== (int) $post->ID || 'revision' === $post->post_type ) {
		return $post_has_changed;
	}

	if ( '' === get_post_meta( $post->ID, '_elementor_data', true ) && '' === get_post_meta( $latest_revision->ID, '_elementor_data', true ) && ! get_post_meta( $post->ID, '_elementor_edit_mode', true ) && ! get_post_meta( $latest_revision->ID, '_elementor_edit_mode', true ) ) {
		return false;
	}

	$meta_keys = array( '_elementor_data', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_elementor_pro_version', '_wp_page_template', '_thumbnail_id' );
	foreach ( $meta_keys as $meta_key ) {
		if ( get_post_meta( $post->ID, $meta_key, false ) !== get_post_meta( $latest_revision->ID, $meta_key, false ) ) {
			return true;
		}
	}

	// Native preview falls back to the highest revision ID, including autosaves.
	// WordPress compares a non-autosave above; both candidates must be current.
	$latest = wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 1, 'orderby' => 'ID', 'order' => 'DESC' ) );
	$preview_revision = $latest ? reset( $latest ) : null;
	if ( $preview_revision instanceof WP_Post && (int) $preview_revision->ID !== (int) $latest_revision->ID && (int) $preview_revision->post_parent === (int) $post->ID ) {
		foreach ( $meta_keys as $meta_key ) {
			if ( get_post_meta( $post->ID, $meta_key, false ) !== get_post_meta( $preview_revision->ID, $meta_key, false ) ) {
				return true;
			}
		}
	}

	return false;
}
