<?php

namespace QuestAsap\Ajax;

defined( 'ABSPATH' ) || exit;

use QuestAsap\Dealer\Approval;

class DealerActions {

	public function register(): void {
		add_action( 'wp_ajax_quest_dealer_action', [ $this, 'handle' ] );
	}

	public function handle(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_users' ) ) {
			wp_send_json_error( [ 'message' => 'Unauthorized.' ] );
		}

		$action  = sanitize_text_field( $_POST['dealer_action'] ?? '' );
		$user_id = absint( $_POST['user_id'] ?? 0 );

		if ( ! $user_id || ! in_array( $action, [ 'approve', 'reject' ], true ) ) {
			wp_send_json_error( [ 'message' => 'Invalid request.' ] );
		}

		$success = $action === 'approve'
			? Approval::approve_user( $user_id )
			: Approval::reject_user( $user_id );

		if ( $success ) {
			wp_send_json_success( [
				'message' => $action === 'approve'
					? __( 'Dealer approved and notified.', 'quest-asap' )
					: __( 'Dealer rejected and notified.', 'quest-asap' ),
			] );
		}

		wp_send_json_error( [ 'message' => 'User not found.' ] );
	}
}
