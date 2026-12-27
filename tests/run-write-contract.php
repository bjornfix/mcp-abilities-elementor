<?php
/**
 * Exercise registered write abilities against an in-memory WordPress metadata seam.
 *
 * @package MCP_Abilities_Elementor
 */
declare( strict_types=1 );
namespace Elementor\Modules\AtomicWidgets\Styles\CacheValidity {
	class Cache_Validity {
		public function invalidate( array $path ): void {
			$GLOBALS['atomic_invalidations'][] = $path;
			if ( 2 === count( $path ) && 'local' === $path[0] ) { unset( $GLOBALS['atomic_css'][ $path[1] ] ); }
		}
	}
}
namespace {
	require_once __DIR__ . '/plain-text-fixture.php';
	define( 'ABSPATH', __DIR__ );
	function add_action( ...$args ): void {}
	function delete_post_meta( int $id, string $key ): bool { unset( $GLOBALS['meta'][ $id ][ $key ] ); return true; }
	function clean_post_cache( int $id ): void {}
	function current_time( ...$args ): string { return '2026-10-17 00:00:00'; }
	function wp_update_post( array $data, bool $error = false ) {
		++$GLOBALS['post_writes'];
		if ( ! empty( $GLOBALS['fail_post'] ) ) { return 0; }
		if ( isset( $data['post_content'] ) ) { $GLOBALS['posts'][ $data['ID'] ]->post_content = wp_unslash( $data['post_content'] ); }
		return (int) $data['ID'];
	}
	function __( string $text, ...$args ): string { return $text; }
	function wp_json_encode( $value, int $flags = 0 ) { return json_encode( $value, $flags ); }
	function wp_slash( $value ) { return addslashes( (string) $value ); }
	function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
	function get_option( string $key, $default = false ) { return 'elementor_active_kit' === $key ? 259 : $default; }
	function get_post_meta( int $id, string $key, bool $single = true ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	function update_post_meta( int $id, string $key, $value ) {
		++$GLOBALS['writes'];
		if ( $GLOBALS['fail_write'] ) { return false; }
		$GLOBALS['meta'][ $id ][ $key ] = is_string( $value ) ? stripslashes( $value ) : $value;
		return true;
	}
	function get_post( int $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
	function current_user_can( ...$args ): bool { return true; }
	function current_filter(): string { return ''; }
	function get_permalink( int $id ): string { return 'https://example.com/?p=' . $id; }
	function apply_filters( string $name, $value, ...$args ) { return $value; }
	function is_wp_error( $value ): bool { return false; }
	function sanitize_key( string $key ): string { return strtolower( $key ); }
	function absint( $value ): int { return abs( (int) $value ); }
	function shortcode_exists( string $name ): bool { return false; }
	function wp_register_ability( string $name, array $args ): void { $GLOBALS['abilities'][ $name ] = $args; }
	function expect( bool $ok, string $message ): void {
		if ( ! $ok ) { throw new \RuntimeException( $message ); }
	}
	function call_write( string $name, array $input ): array {
		return $GLOBALS['abilities'][ 'elementor/' . $name ]['execute_callback']( $input );
	}
	function element( string $id, array $settings = array() ): array {
		return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => $settings, 'elements' => array() );
	}
	function seed( array $data ): void {
		$GLOBALS['posts'][1]->post_title = 'Test page';
		$GLOBALS['posts'][1]->post_content = '';
		$GLOBALS['post_writes'] = 0;
		$GLOBALS['meta'][1] = array( '_elementor_data' => wp_json_encode( $data ), '_elementor_edit_mode' => 'builder' );
		$GLOBALS['writes'] = 0;
	}
	$posts = array( 1 => (object) array( 'ID' => 1, 'post_type' => 'page', 'post_status' => 'draft' ), 77 => (object) array( 'ID' => 77, 'post_type' => 'elementor_library', 'post_status' => 'publish' ) );
	$meta = array( 259 => array( '_elementor_page_settings' => array(
		'system_colors' => array( array( '_id' => 'primary', 'color' => '#112233' ) ),
		'custom_colors' => array( array( '_id' => 'accent', 'color' => '#445566' ) ),
		'system_typography' => array( array( '_id' => 'primary' ) ),
		'custom_typography' => array( array( '_id' => 'editorial' ) ),
	) ) );
	$fail_write = false;
	\Elementor\Plugin::$instance->widgets_manager = new class {
		public function get_widget_types( string $name ) {
			return 'template' === $name ? new class {
				public function get_controls(): array { return ! empty( $GLOBALS['template_placeholder'] ) ? array() : array( 'template_id' => array( 'type' => 'select' ) ); }
			} : null;
		}
	};
	\Elementor\Plugin::$instance->documents = new class {
		public function get( int $id ) {
			return new class( $id ) {
				private int $id;
				public function __construct( int $id ) { $this->id = $id; }
				public function get_name(): string { return 'kit'; }
				public function get_settings(): array { return (array) get_post_meta( $this->id, '_elementor_page_settings', true ); }
			};
		}
	};
	require_once __DIR__ . '/../mcp-abilities-elementor.php';
	require_once __DIR__ . '/../includes/register-document.php';
	require_once __DIR__ . '/../includes/register-elements.php';
	require_once __DIR__ . '/../includes/register-templates.php';
	mcp_abilities_elementor_register_document_abilities();
	mcp_abilities_elementor_register_element_lookup_abilities();
	mcp_abilities_elementor_register_template_abilities();

	$db   = \Elementor\Plugin::$instance->db;
	$tags = \Elementor\Plugin::$instance->dynamic_tags;
	seed( array( element( 'a', array( 'title' => 'Before' ) ) ) );
	$label = "A café's C:\\files";
	$edit = array( 'id' => 1, 'element_id' => 'a', 'settings' => array( 'title' => $label ) );
	$preview = call_write( 'merge-element-settings', $edit + array( 'dry_run' => true ) );
	expect( $preview['success'] && ! $writes && ! $post_writes && ! $db->renders, 'dry run does not render or write' );
	$level = ob_get_level();
	$db->fail = true;
	$failed = call_write( 'merge-element-settings', $edit );
	expect( ! $failed['success'] && ! $writes && ! $post_writes && 'render' === $tags->get_parsing_mode() && $level === ob_get_level(), 'failed render restores native state before writing' );
	$db->fail = false;
	$real = call_write( 'merge-element-settings', $edit );
	expect( $real['success'] && $label === $posts[1]->post_content && 1 === $post_writes && 'render' === $tags->get_parsing_mode(), 'single slashed content update with restored dynamic tag mode' );
	$posts[1]->post_content = 'Earlier';
	$old = $meta[1];
	$before = array( $writes, $post_writes, $db->renders );
	$repeat = call_write( 'update-element', array( 'id' => 1, 'element_id' => 'a', 'element_data' => json_decode( $old['_elementor_data'], true )[0] ) );
	expect( $repeat['success'] && $repeat['unchanged'] && $before === array( $writes, $post_writes, $db->renders ), 'an identical element cannot trigger an implicit repair' );
	$repeat = call_write( 'merge-element-settings', $edit );
	expect( $repeat['unchanged'] && 1 === $post_writes && 'Earlier' === $posts[1]->post_content, 'ordinary no-op leaves stale text untouched' );
	$refresh = array( 'id' => 1 );
	$preview = call_write( 'refresh-plain-text', $refresh );
	expect( $preview['dry_run'] && ! $preview['unchanged'] && $label === $preview['proposed'] && 1 === $post_writes, 'explicit refresh previews only' );
	$apply = $refresh + array( 'dry_run' => false, 'preview_hash' => $preview['preview_hash'] );
	$posts[1]->post_content = 'Newer';
	expect( ! call_write( 'refresh-plain-text', $apply )['success'] && 1 === $post_writes, 'stale post preview refused' );
	$posts[1]->post_content = 'Earlier';
	$meta[1]['_elementor_data'] .= ' ';
	expect( ! call_write( 'refresh-plain-text', $apply )['success'] && 1 === $post_writes, 'stale document preview refused' );
	$meta[1] = $old;
	$fail_post = true;
	expect( ! call_write( 'refresh-plain-text', $apply )['success'], 'failed post update is reported' );
	$fail_post = false;
	expect( call_write( 'refresh-plain-text', $apply )['success'] && $posts[1]->post_content === $label && $old === $meta[1], 'refresh only the derived body' );
	expect( call_write( 'refresh-plain-text', $apply )['unchanged'] && 3 === $post_writes, 'refresh is idempotent' );
	seed( array( element( 'a' ) ) );
	$posts[1]->post_content = 'Retain this text';
	expect( ! call_write( 'refresh-plain-text', $refresh )['success'] && ! $post_writes, 'empty render cannot clear existing content on refresh' );
	$fail_post = true;
	$failed = call_write( 'merge-element-settings', $edit );
	expect( ! $failed['success'] && 'Retain this text' === $posts[1]->post_content && 1 === $post_writes, 'document save reports partial failure when WordPress rejects text' );
	$fail_post = false;
	$meta[1]['_elementor_edit_mode'] = 'classic';
	expect( ! call_write( 'refresh-plain-text', $refresh )['success'], 'non-builder documents cannot be refreshed' );
	$meta[1]['_elementor_edit_mode'] = 'builder';
	$posts[1]->post_type = 'revision';
	expect( ! call_write( 'refresh-plain-text', $refresh )['success'], 'revisions cannot be refreshed' );
	$posts[1]->post_type = 'page';

	seed( array( element( 'a' ) ) );
	$input = array( 'id' => 1, 'element_id' => 'a', 'cache_scope' => 'none', 'settings' => array( 'title_color' => '#112233' ) );
	$dry = call_write( 'merge-element-settings', $input + array( 'dry_run' => true ) );
	expect( $dry['success'] && 0 === $writes, 'valid dry run must not write' );
	expect( 'globals/colors?id=primary' === $dry['settings']['__globals__']['title_color'], 'dry run returns normalized global binding' );
	$real = call_write( 'merge-element-settings', $input );
	expect( $real['success'] && $writes > 0 && $real['settings'] === $dry['settings'], 'save must match dry-run normalization' );
	expect( json_decode( $meta[1]['_elementor_data'], true )[0]['settings'] === $dry['settings'], 'normalized settings actually persisted' );

	foreach ( array( 'globals/colors?id=missing', 'globals/typography?id=editorial', 'globals/colors?id=primary&extra=1' ) as $bad ) {
		foreach ( array( true, false ) as $dry_run ) {
			seed( array( element( 'a' ) ) );
			$result = call_write( 'merge-element-settings', array( 'id' => 1, 'element_id' => 'a', 'settings' => array( '__globals__' => array( 'title_color' => $bad ) ), 'dry_run' => $dry_run, 'cache_scope' => 'none' ) );
			expect( ! $result['success'] && 0 === $writes, 'invalid or wrong-type reference-only binding must reject without writing' );
		}
	}
	foreach ( array( array( 'title_color' => 'globals/colors?id=accent' ), array( 'typography_typography' => 'globals/typography?id=editorial' ) ) as $binding ) {
		$result = mcp_abilities_elementor_prepare_document_data( 1, array( element( 'a', array( '__globals__' => $binding ) ) ) );
		expect( $result['success'], 'system and custom references must be accepted by type' );
	}
	$old_kit = $meta[259];
	$meta[259] = array();
	expect( ! mcp_abilities_elementor_prepare_document_data( 1, array( element( 'a', array( '__globals__' => array( 'title_color' => 'globals/colors?id=primary' ) ) ) ) )['success'], 'absent Kit must reject missing tokens' );
	$meta[259] = $old_kit;

	$legacy = array();
	for ( $i = 0; $i < 26; ++$i ) { $legacy[] = element( 'e' . $i, array( 'title_color' => '#abcdef' ) ); }
	seed( $legacy );
	$result = call_write( 'merge-element-settings', array( 'id' => 1, 'element_id' => 'e25', 'settings' => array( 'title_color' => '#fedcba' ), 'dry_run' => true, 'allow_legacy_style_preservation' => true ) );
	expect( ! $result['success'] && 0 === $writes, 'changed violation 26 must not pass legacy preservation' );
	$result = call_write( 'merge-element-settings', array( 'id' => 1, 'element_id' => 'e25', 'settings' => array( 'title' => 'Changed text' ), 'dry_run' => true, 'allow_legacy_style_preservation' => true ) );
	expect( $result['success'] && 0 === $writes, 'unchanged legacy styles remain allowed during text edits' );
	$result = call_write( 'delete-element', array( 'id' => 1, 'element_id' => 'e0', 'force_delete' => true, 'allow_legacy_style_preservation' => true, 'cache_scope' => 'none' ) );
	expect( $result['success'] && 25 === count( json_decode( $meta[1]['_elementor_data'], true ) ), 'deletion preserves unrelated legacy styles through shared save' );

	foreach ( array( 'add-widget', 'add-container' ) as $ability ) {
		$addition = array( 'id' => 1, 'element_id' => 'newitem', 'cache_scope' => 'none' );
		if ( 'add-widget' === $ability ) { $addition['widget_type'] = 'heading'; }
		if ( 'add-container' === $ability ) { $addition['template_lookup_status'] = 'not_a_reusable_pattern'; }
		seed( $legacy );
		$result = call_write( $ability, $addition );
		expect( ! $result['success'] && 0 === $writes, 'native additions remain strict by default' );
		$result = call_write( $ability, $addition + array( 'allow_legacy_style_preservation' => true ) );
		expect( $result['success'] && 27 === count( json_decode( $meta[1]['_elementor_data'], true ) ), 'native additions can preserve unchanged existing styles explicitly: ' . $ability . ' / ' . ( $result['message'] ?? '' ) . ' / ' . json_encode( array_slice( $result['violations'] ?? array(), 0, 1 ) ) );
		expect( $legacy === array_slice( json_decode( $meta[1]['_elementor_data'], true ), 0, 26 ), 'adding inherited content leaves legacy element bytes unchanged' );
		expect( ! isset( json_decode( $meta[1]['_elementor_data'], true )[26]['settings']['allow_legacy_style_preservation'] ), 'preservation choice is not saved as widget content' );
		foreach ( array( array( 'background_color' => '#fedcba' ), array( '__globals__' => array( 'background_color' => 'globals/colors?id=missing' ) ) ) as $bad_settings ) {
			seed( $legacy );
			$result = call_write( $ability, $addition + array( 'allow_legacy_style_preservation' => true, 'settings' => $bad_settings ) );
			expect( ! $result['success'] && 0 === $writes, 'legacy preservation never permits new local colors or invalid token references' );
		}
	}

	seed( array( element( 'a' ) ) );
	$bad_data = array( element( 'a', array( 'width' => 'calc(100% - 2px)' ) ) );
	$result = call_write( 'update-data', array( 'id' => 1, 'data' => $bad_data, 'confirm_dangerous_action' => 'elementor/update-data' ) );
	expect( ! $result['success'] && 0 === $writes, 'raw write enforces common write guard' );
	$result = mcp_abilities_elementor_save_document_data( 1, $bad_data, 'none', false, true, true );
	expect( ! $result['success'] && 0 === $writes, 'shared dry run enforces same write guard' );
	$fail_write = true;
	$result = mcp_abilities_elementor_save_document_data( 1, array( element( 'b' ) ), 'none' );
	expect( ! $result['success'], 'failed metadata persistence must not report success' );
	$fail_write = false;

	$container = array( 'id' => 'c', 'elType' => 'container', 'settings' => array( 'padding' => array( 'unit' => 'px', 'top' => '10', 'right' => '10', 'bottom' => '10', 'left' => '10', 'isLinked' => true ) ), 'elements' => array( element( 'bad', array( 'title_color' => '#abcdef' ) ) ) );
	foreach ( array( true, false ) as $dry_run ) {
		seed( array( $container ) );
		$result = call_write( 'zero-container-padding-subtree', array( 'id' => 1, 'element_id' => 'c', 'dry_run' => $dry_run, 'cache_scope' => 'none' ) );
		expect( ! $result['success'] && 0 === $writes, 'specialized subtree dry run and save both enforce style policy' );
	}
	$container['elements'] = array();
	seed( array( $container ) );
	$result = call_write( 'zero-container-padding-subtree', array( 'id' => 1, 'element_id' => 'c', 'dry_run' => true, 'cache_scope' => 'none' ) );
	expect( $result['success'] && 0 === $writes, 'specialized dry run leaves metadata untouched' );
	$result = call_write( 'zero-container-padding-subtree', array( 'id' => 1, 'element_id' => 'c', 'cache_scope' => 'none' ) );
	expect( $result['success'] && '0' === json_decode( $meta[1]['_elementor_data'], true )[0]['settings']['padding']['top'], 'specialized save persists prepared subtree' );

	$meta[77]['_elementor_data'] = wp_json_encode( $bad_data );
	$writes = 0;
	foreach ( array( 'duplicate-template', 'update-template' ) as $ability ) {
		$result = call_write( $ability, array( 'id' => 77, 'data' => $bad_data, 'title' => 'Must not be written' ) );
		expect( ! $result['success'] && 0 === $writes, 'template copy and update reject invalid data before other mutations' );
	}
	$result = call_write( 'import-template', array( 'data' => array( 'content' => $bad_data ) ) );
	expect( ! $result['success'] && 0 === $writes, 'import validates before creating a template' );

	$claim = array( 'template_lookup_status' => 'matched_template_used', 'template_id' => 77 );
	$link = array( 'id' => 'linked', 'elType' => 'widget', 'widgetType' => 'template', 'settings' => array( 'template_id' => 77 ), 'elements' => array() );
	expect( null === mcp_abilities_elementor_template_lookup_guard_response( $claim, 'test', array( $link ) ), 'existing native linked template accepted' );
	foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
		$posts[77]->post_status = $status;
		expect( null !== mcp_abilities_elementor_template_lookup_guard_response( $claim, 'test', array( $link ) ), 'unpublished template cannot render through native Pro template widget' );
	}
	$posts[77]->post_status = 'publish';
	$template_placeholder = true;
	expect( null !== mcp_abilities_elementor_template_lookup_guard_response( $claim, 'test', array( $link ) ), 'Elementor Free promotion placeholder must not count as a linked template' );
	$template_placeholder = false;
	foreach ( array( array(), array( element( 'copy' ) ), array( element( 'arbitrary', array( 'template_id' => 77 ) ) ) ) as $data ) {
		expect( null !== mcp_abilities_elementor_template_lookup_guard_response( $claim, 'test', $data ), 'claim without actual linked template rejected' );
	}
	expect( null !== mcp_abilities_elementor_template_lookup_guard_response( array_replace( $claim, array( 'template_id' => 999999 ) ), 'test', array( $link ) ), 'nonexistent library ID rejected' );
	expect( null !== mcp_abilities_elementor_template_lookup_guard_response( array_replace( $claim, array( 'template_id' => 1 ) ), 'test', array( $link ) ), 'ordinary page ID rejected' );
	seed( array() );
	$result = call_write( 'add-container', $claim + array( 'id' => 1, 'element_id' => 'container', 'elements' => array( $link ), 'cache_scope' => 'none' ) );
	expect( $result['success'] && 77 === json_decode( $meta[1]['_elementor_data'], true )[0]['elements'][0]['settings']['template_id'], 'add-container persists actual template child' );
	// A saved atomic style must stop serving its previous CSS without another editor save.
	foreach ( array( 'post', 'none' ) as $scope ) {
		seed( array( element( 'a' ) ) );
		$GLOBALS['atomic_css'] = array( 1 => 'old target CSS', 77 => 'unrelated template CSS' );
		$GLOBALS['atomic_invalidations'] = array();
		$result = call_write( 'update-data', array( 'id' => 1, 'data' => array( element( 'b' ) ), 'cache_scope' => $scope, 'confirm_dangerous_action' => 'elementor/update-data' ) );
		expect( $result['success'], 'registered write must succeed with each supported post cache choice' );
		expect( 'unrelated template CSS' === $GLOBALS['atomic_css'][77], 'post invalidation preserves unrelated native style caches' );
		expect( ( 'none' === $scope ) === isset( $GLOBALS['atomic_css'][1] ), 'native atomic styles expire only when requested by the save' );
		expect( ( 'post' === $scope ? array( array( 'local', 1 ) ) : array() ) === $GLOBALS['atomic_invalidations'], 'post save clears both native frontend and preview styles within the exact document' );
	}
	echo "Write contract tests passed.\n";
}
