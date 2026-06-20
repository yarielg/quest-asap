<?php

namespace QuestAsap\Admin;

defined( 'ABSPATH' ) || exit;

use QuestAsap\SAP\Client;

class UserProfile {

	private Client $sap;

	public function __construct( Client $sap ) {
		$this->sap = $sap;
	}

	public function register(): void {
		add_action( 'show_user_profile', [ $this, 'render_price_list' ] );
		add_action( 'edit_user_profile', [ $this, 'render_price_list' ] );
		add_action( 'personal_options_update', [ $this, 'save_price_list' ] );
		add_action( 'edit_user_profile_update', [ $this, 'save_price_list' ] );
	}

	public function render_price_list( \WP_User $user ): void {
		$current = get_user_meta( $user->ID, 'price_list', true );
		$lists   = $this->sap->is_configured() ? $this->sap->get_all_price_lists() : [];

		if ( is_wp_error( $lists ) ) {
			$lists = [];
		}
		?>
		<h2><?php esc_html_e( 'SAP Price List', 'quest-asap' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><label for="price_list"><?php esc_html_e( 'Price List', 'quest-asap' ); ?></label></th>
				<td>
					<?php if ( ! empty( $lists ) ) : ?>
						<select name="price_list" id="price_list">
							<option value=""><?php esc_html_e( '— None —', 'quest-asap' ); ?></option>
							<?php foreach ( $lists as $list ) : ?>
								<option value="<?php echo esc_attr( $list ); ?>" <?php selected( $current, $list ); ?>>
									<?php echo esc_html( $list ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input type="text" name="price_list" id="price_list" value="<?php echo esc_attr( $current ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'SAP connection not available — enter price list manually.', 'quest-asap' ); ?></p>
					<?php endif; ?>
					<?php wp_nonce_field( 'quest_asap_price_list', 'quest_asap_price_list_nonce' ); ?>
				</td>
			</tr>
		</table>
		<?php
	}

	public function save_price_list( int $user_id ): void {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}
		if ( ! isset( $_POST['quest_asap_price_list_nonce'] ) || ! wp_verify_nonce( $_POST['quest_asap_price_list_nonce'], 'quest_asap_price_list' ) ) {
			return;
		}

		update_user_meta( $user_id, 'price_list', sanitize_text_field( $_POST['price_list'] ?? '' ) );
	}
}
