<?php

namespace QuestAsap\Admin;

defined( 'ABSPATH' ) || exit;

class Settings {

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	public function add_menu(): void {
		add_menu_page(
			__( 'Quest SAP', 'quest-asap' ),
			__( 'Quest SAP', 'quest-asap' ),
			'manage_options',
			'quest-sap',
			[ $this, 'render_page' ],
			'dashicons-networking',
			58
		);

		add_submenu_page(
			'quest-sap',
			__( 'Settings', 'quest-asap' ),
			__( 'Settings', 'quest-asap' ),
			'manage_options',
			'quest-sap',
			[ $this, 'render_page' ]
		);
	}

	public function register_settings(): void {
		register_setting( 'quest_sap_settings', 'qsap_ip', [
			'sanitize_callback' => 'sanitize_text_field',
		] );
		register_setting( 'quest_sap_settings', 'qsap_port', [
			'sanitize_callback' => 'absint',
		] );
		register_setting( 'quest_sap_settings', 'qsap_key', [
			'sanitize_callback' => 'sanitize_text_field',
		] );
		register_setting( 'quest_sap_settings', 'quest_asap_notification_email', [
			'sanitize_callback' => 'sanitize_email',
		] );
		register_setting( 'quest_sap_settings', \QuestAsap\Dealer\EmailReview::OPTION_REVIEWERS, [
			'sanitize_callback' => [ \QuestAsap\Dealer\EmailReview::class, 'sanitize_reviewers' ],
		] );
		register_setting( 'quest_sap_settings', \QuestAsap\Dealer\EmailReview::OPTION_DEFAULT, [
			'sanitize_callback' => 'sanitize_text_field',
		] );
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require QUEST_ASAP_DIR . 'templates/admin/settings.php';
	}
}
