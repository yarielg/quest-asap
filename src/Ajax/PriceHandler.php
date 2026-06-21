<?php

namespace QuestAsap\Ajax;

defined( 'ABSPATH' ) || exit;

use QuestAsap\SAP\Client;

class PriceHandler {

	private Client $sap;

	public function __construct( Client $sap ) {
		$this->sap = $sap;
	}

	public function register(): void {
		add_action( 'wp_ajax_quest_get_price', [ $this, 'handle' ] );
	}

	public function handle(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		$user = wp_get_current_user();

		$allowed = in_array( 'quest_dealer', (array) $user->roles, true )
			|| in_array( 'administrator', (array) $user->roles, true );

		if ( ! $allowed ) {
			wp_send_json_error( [ 'message' => 'Not authorized.' ] );
		}

		$price_list = get_user_meta( $user->ID, 'price_list', true );
		if ( ! $price_list ) {
			wp_send_json_error( [ 'message' => 'No price list assigned.' ] );
		}

		$skus = [];
		if ( ! empty( $_POST['skus'] ) && is_array( $_POST['skus'] ) ) {
			$skus = array_map( 'sanitize_text_field', $_POST['skus'] );
		} elseif ( ! empty( $_POST['sku'] ) ) {
			$skus = [ sanitize_text_field( $_POST['sku'] ) ];
		}

		if ( empty( $skus ) ) {
			wp_send_json_error( [ 'message' => 'No SKU provided.' ] );
		}

		$prices = [];
		foreach ( $skus as $sku ) {
			$result = $this->sap->get_price( $sku, $price_list );
			if ( is_wp_error( $result ) ) {
				$prices[ $sku ] = [ 'price' => 0, 'formatted' => '', 'found' => false, 'unavailable' => true ];
			} else {
				$prices[ $sku ] = $result;
			}
		}

		wp_send_json_success( [ 'prices' => $prices ] );
	}
}
