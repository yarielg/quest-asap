<?php

namespace QuestAsap\Ajax;

defined( 'ABSPATH' ) || exit;

use QuestAsap\SAP\Client;
use QuestAsap\WooCommerce\StockAvailability;

class StockHandler {

	private Client $sap;

	public function __construct( Client $sap ) {
		$this->sap = $sap;
	}

	public function register(): void {
		add_action( 'wp_ajax_quest_check_stock', [ $this, 'handle' ] );
	}

	public function handle(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		if ( ! StockAvailability::can_check() ) {
			wp_send_json_error( [ 'message' => 'Not allowed.' ], 403 );
		}

		$sku      = sanitize_text_field( $_POST['sku'] ?? '' );
		$quantity = absint( $_POST['quantity'] ?? 0 );

		if ( ! $sku || ! $quantity ) {
			wp_send_json_error( [ 'message' => 'SKU and quantity are required.' ] );
		}

		$result = $this->sap->get_stock( $sku );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => 'Unable to check stock. Please contact us.' ] );
		}

		$available = $result['stock'] >= $quantity;

		wp_send_json_success( [
			'available' => $available,
			'message'   => $available
				? __( 'Available', 'quest-asap' )
				: __( 'Call for Availability', 'quest-asap' ),
		] );
	}
}
