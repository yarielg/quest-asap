<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

class Roles {

	public function register(): void {
		add_action( 'init', [ $this, 'add_roles' ] );
	}

	public function add_roles(): void {
		if ( get_role( 'quest_pending' ) ) {
			return;
		}

		$customer_caps = get_role( 'customer' ) ? get_role( 'customer' )->capabilities : [ 'read' => true ];

		add_role( 'quest_pending', __( 'Pending Dealer', 'quest-asap' ), [
			'read' => true,
		] );

		add_role( 'quest_dealer', __( 'Quest Dealer', 'quest-asap' ), array_merge( $customer_caps, [
			'read' => true,
		] ) );
	}
}
