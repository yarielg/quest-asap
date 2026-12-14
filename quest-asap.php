<?php
/**
 * Plugin Name:  Quest SAP Integration
 * Plugin URI:   https://questtechnologyintl.com
 * Description:  SAP integration for dealer pricing, stock availability, and dealer account management.
 * Version:      2.2.1
 * Author:       Quest Technology International
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * WC tested up to: 10.7
 * Text Domain:  quest-asap
 */

defined( 'ABSPATH' ) || exit;

define( 'QUEST_ASAP_VERSION', '2.2.1' );
define( 'QUEST_ASAP_DIR', plugin_dir_path( __FILE__ ) );
define( 'QUEST_ASAP_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register( function ( string $class ): void {
	$prefix = 'QuestAsap\\';
	if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
		return;
	}
	$relative = substr( $class, strlen( $prefix ) );
	$file     = QUEST_ASAP_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
	if ( file_exists( $file ) ) {
		require $file;
	}
} );

add_action( 'plugins_loaded', function (): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function (): void {
			echo '<div class="notice notice-error"><p><strong>Quest SAP</strong> requires WooCommerce to be installed and active.</p></div>';
		} );
		return;
	}
	QuestAsap\Plugin::instance()->init();
} );

register_activation_hook( __FILE__, function (): void {
	QuestAsap\Plugin::activate();
} );

register_deactivation_hook( __FILE__, function (): void {
	wp_clear_scheduled_hook( 'quest_asap_review_reminder' );
} );

add_action( 'before_woocommerce_init', function (): void {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
} );
