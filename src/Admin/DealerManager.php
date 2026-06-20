<?php

namespace QuestAsap\Admin;

defined( 'ABSPATH' ) || exit;

class DealerManager {

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
	}

	public function add_menu(): void {
		add_submenu_page(
			'quest-sap',
			__( 'Dealer Management', 'quest-asap' ),
			__( 'Dealers', 'quest-asap' ),
			'edit_users',
			'quest-sap-dealers',
			[ $this, 'render_page' ]
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}
		require QUEST_ASAP_DIR . 'templates/admin/dealer-manager.php';
	}
}
