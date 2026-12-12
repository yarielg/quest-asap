<?php

namespace QuestAsap;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		$sap = new SAP\Client();

		( new Dealer\Roles() )->register();
		( new Dealer\Registration() )->register();
		( new Dealer\Approval() )->register();
		( new Dealer\EmailReview( $sap ) )->register();
		( new Dealer\Endpoints() )->register();
		( new Dealer\Restrictions() )->register();

		( new WooCommerce\PriceDisplay( $sap ) )->register();
		( new WooCommerce\StockAvailability() )->register();
		( new Quote\Manager() )->register();

		( new Ajax\PriceHandler( $sap ) )->register();
		( new Ajax\StockHandler( $sap ) )->register();

		if ( is_admin() ) {
			( new Admin\Settings() )->register();
			( new Admin\DealerManager() )->register();
			( new Admin\UserProfile( $sap ) )->register();
			( new Ajax\ConnectionTest( $sap ) )->register();
			( new Ajax\DealerActions() )->register();
		}

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend' ] );
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin' ] );
		}
	}

	public function enqueue_frontend(): void {
		wp_register_script(
			'quest-asap-price',
			QUEST_ASAP_URL . 'assets/js/product-price.js',
			[],
			QUEST_ASAP_VERSION,
			[ 'strategy' => 'defer', 'in_footer' => true ]
		);

		wp_register_script(
			'quest-asap-stock',
			QUEST_ASAP_URL . 'assets/js/stock-check.js',
			[],
			QUEST_ASAP_VERSION,
			[ 'strategy' => 'defer', 'in_footer' => true ]
		);

		wp_localize_script( 'quest-asap-price', 'questAsap', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'quest_asap_nonce' ),
		] );

		wp_localize_script( 'quest-asap-stock', 'questAsapStock', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'quest_asap_nonce' ),
		] );
	}

	public function enqueue_admin( string $hook ): void {
		if ( strpos( $hook, 'quest-sap' ) === false && strpos( $hook, 'quest-sap-dealers' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'quest-asap-admin',
			QUEST_ASAP_URL . 'assets/css/admin.css',
			[],
			QUEST_ASAP_VERSION
		);

		wp_enqueue_script(
			'quest-asap-admin',
			QUEST_ASAP_URL . 'assets/js/admin-settings.js',
			[],
			QUEST_ASAP_VERSION,
			true
		);

		wp_localize_script( 'quest-asap-admin', 'questAsapAdmin', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'quest_asap_nonce' ),
		] );
	}

	public static function activate(): void {
		add_option( 'qsap_ip', '' );
		add_option( 'qsap_port', '' );
		add_option( 'qsap_key', '' );
		add_option( 'quest_asap_notification_email', '' );

		( new Dealer\Roles() )->register();

		flush_rewrite_rules();
	}

	private function __construct() {}
	private function __clone() {}
}
