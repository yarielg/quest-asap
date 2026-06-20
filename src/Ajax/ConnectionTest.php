<?php

namespace QuestAsap\Ajax;

defined( 'ABSPATH' ) || exit;

use QuestAsap\SAP\Client;
use QuestAsap\SAP\Cache;

class ConnectionTest {

	private Client $sap;

	public function __construct( Client $sap ) {
		$this->sap = $sap;
	}

	public function register(): void {
		add_action( 'wp_ajax_quest_test_connection', [ $this, 'handle' ] );
		add_action( 'wp_ajax_quest_clear_cache', [ $this, 'handle_clear_cache' ] );
	}

	public function handle(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized.' ] );
		}

		$result = $this->sap->test_connection();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( [ 'message' => 'Connection successful.' ] );
	}

	public function handle_clear_cache(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized.' ] );
		}

		Cache::flush();

		wp_send_json_success( [ 'message' => 'Cache cleared.' ] );
	}
}
