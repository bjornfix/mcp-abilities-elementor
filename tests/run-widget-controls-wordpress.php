<?php
/** Read-only checks against the installed Elementor editor and WordPress Abilities API. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'edit_posts' ) ) {
	throw new RuntimeException( 'Run with WP-CLI as an editor.' );
}

$ability = wp_get_ability( 'elementor/get-widget-controls' );
$read    = static function ( string $widget, string $search = '' ) use ( $ability ): array {
	$response = $ability->execute( array( 'widget_type' => $widget, 'search' => $search ) );
	if ( is_wp_error( $response ) || empty( $response['success'] ) || count( $response['controls'] ) !== $response['count'] ) {
		throw new RuntimeException( "Failed to inspect $widget." );
	}
	return array_column( $response['controls'], null, 'name' );
};

$manager = \Elementor\Plugin::instance()->widgets_manager;
foreach ( array( 'e-image' => 'image', 'e-heading' => 'title', 'e-button' => 'text' ) as $widget => $field ) {
	$instance = $manager->get_widget_types( $widget );
	$expected = array();
	foreach ( $instance->get_atomic_controls() as $section ) {
		foreach ( $section->get_items() as $item ) {
			if ( $item instanceof \Elementor\Modules\AtomicWidgets\Controls\Base\Atomic_Control_Base ) {
				$expected[ $item->get_bind() ] = $item->get_type();
			}
		}
	}
	$controls = $read( $widget );
	if ( ! isset( $controls[ $field ] ) || array_column( $controls, 'type', 'name' ) !== $expected ) {
		throw new RuntimeException( "Editor controls differ for $widget." );
	}
	if ( ! isset( $read( $widget, strtoupper( $field ) )[ $field ] ) || $read( $widget, 'no-such-control-key' ) ) {
		throw new RuntimeException( "Search failed for $widget." );
	}
}

$heading = $read( 'e-heading', 'settings' );
if ( empty( $heading['tag']['options'] ) || isset( $heading['title'] ) ) {
	throw new RuntimeException( 'Missing tag choices or incorrect section filter.' );
}
$classic = $read( 'image', 'media' );
if ( 'media' !== ( $classic['image']['type'] ?? null ) ) {
	throw new RuntimeException( 'Classic image field is missing.' );
}
WP_CLI::success( 'Widget keys, types, choices and filtered results match Elementor.' );
