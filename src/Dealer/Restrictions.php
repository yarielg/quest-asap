<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

class Restrictions {

	public function register(): void {
		add_action( 'template_redirect', [ $this, 'restrict_pending' ], 5 );
	}

	public function restrict_pending(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( ! in_array( 'quest_pending', (array) $user->roles, true ) ) {
			return;
		}

		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
			$shop_url = function_exists( 'quest_shop_url' ) ? quest_shop_url() : home_url( '/shop/' );
			wp_safe_redirect( $shop_url );
			exit;
		}
	}
}
