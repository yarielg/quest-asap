<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

class Endpoints {

	public function register(): void {
		add_action( 'init', [ $this, 'add_endpoints' ] );
		add_filter( 'woocommerce_account_menu_items', [ $this, 'menu_items' ] );
		add_action( 'woocommerce_account_company-details_endpoint', [ $this, 'company_details_content' ] );
		add_action( 'woocommerce_account_resources_endpoint', [ $this, 'resources_content' ] );
	}

	public function add_endpoints(): void {
		add_rewrite_endpoint( 'company-details', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'resources', EP_ROOT | EP_PAGES );
	}

	public function menu_items( array $items ): array {
		$user       = wp_get_current_user();
		$is_pending = in_array( 'quest_pending', (array) $user->roles, true );

		$new_items = [];
		$new_items['dashboard'] = __( 'Dashboard', 'quest-asap' );

		if ( ! $is_pending ) {
			$new_items['company-details'] = __( 'Company Details', 'quest-asap' );

			$catalog_mode = function_exists( 'quest_is_catalog_mode' ) ? quest_is_catalog_mode() : true;
			if ( isset( $items['orders'] ) && ! $catalog_mode ) {
				$new_items['orders'] = $items['orders'];
			}

			$new_items['resources'] = __( 'Resources', 'quest-asap' );
		}

		$new_items['edit-account']    = __( 'Account Settings', 'quest-asap' );
		$new_items['customer-logout'] = $items['customer-logout'] ?? __( 'Logout', 'quest-asap' );

		return $new_items;
	}

	public function company_details_content(): void {
		get_template_part( 'template-parts/account/company-details' );
	}

	public function resources_content(): void {
		get_template_part( 'template-parts/account/resources' );
	}
}
