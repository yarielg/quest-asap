<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

class Approval {

	public function register(): void {
		add_action( 'show_user_profile', [ $this, 'render_fields' ] );
		add_action( 'edit_user_profile', [ $this, 'render_fields' ] );
		add_action( 'personal_options_update', [ $this, 'save_fields' ] );
		add_action( 'edit_user_profile_update', [ $this, 'save_fields' ] );
		add_filter( 'manage_users_columns', [ $this, 'add_columns' ] );
		add_filter( 'manage_users_custom_column', [ $this, 'render_column' ], 10, 3 );
		add_action( 'admin_notices', [ $this, 'pending_notice' ] );
	}

	public function render_fields( \WP_User $user ): void {
		$status  = get_user_meta( $user->ID, 'quest_account_status', true );
		$company = get_user_meta( $user->ID, 'quest_company', true );

		if ( ! $company && $status !== 'pending' ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Dealer Account Information', 'quest-asap' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><label><?php esc_html_e( 'Account Status', 'quest-asap' ); ?></label></th>
				<td>
					<select name="quest_account_status">
						<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Pending Review', 'quest-asap' ); ?></option>
						<option value="approved" <?php selected( $status, 'approved' ); ?>><?php esc_html_e( 'Approved', 'quest-asap' ); ?></option>
						<option value="rejected" <?php selected( $status, 'rejected' ); ?>><?php esc_html_e( 'Rejected', 'quest-asap' ); ?></option>
					</select>
					<?php wp_nonce_field( 'quest_asap_approval', 'quest_asap_approval_nonce' ); ?>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Company', 'quest-asap' ); ?></label></th>
				<td><input type="text" name="quest_company" value="<?php echo esc_attr( $company ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Phone', 'quest-asap' ); ?></label></th>
				<td><input type="text" name="quest_phone" value="<?php echo esc_attr( get_user_meta( $user->ID, 'quest_phone', true ) ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Address', 'quest-asap' ); ?></label></th>
				<td>
					<?php
					$parts = array_filter( [
						get_user_meta( $user->ID, 'quest_address', true ),
						get_user_meta( $user->ID, 'quest_city', true ),
						trim( get_user_meta( $user->ID, 'quest_state', true ) . ' ' . get_user_meta( $user->ID, 'quest_zip', true ) ),
					] );
					echo esc_html( $parts ? implode( ', ', $parts ) : '—' );
					?>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Registered', 'quest-asap' ); ?></label></th>
				<td><?php echo esc_html( get_user_meta( $user->ID, 'quest_registered_date', true ) ?: '—' ); ?></td>
			</tr>
		</table>
		<?php
	}

	public function save_fields( int $user_id ): void {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}
		if ( ! isset( $_POST['quest_asap_approval_nonce'] ) || ! wp_verify_nonce( $_POST['quest_asap_approval_nonce'], 'quest_asap_approval' ) ) {
			return;
		}

		$new_status = sanitize_text_field( $_POST['quest_account_status'] ?? '' );
		$old_status = get_user_meta( $user_id, 'quest_account_status', true );

		if ( $new_status ) {
			update_user_meta( $user_id, 'quest_account_status', $new_status );
		}

		if ( isset( $_POST['quest_company'] ) ) {
			update_user_meta( $user_id, 'quest_company', sanitize_text_field( $_POST['quest_company'] ) );
		}
		if ( isset( $_POST['quest_phone'] ) ) {
			update_user_meta( $user_id, 'quest_phone', sanitize_text_field( $_POST['quest_phone'] ) );
		}

		if ( $old_status !== $new_status && $new_status ) {
			$user = get_userdata( $user_id );
			if ( $new_status === 'approved' ) {
				$user->set_role( 'quest_dealer' );
				self::send_approval_email( $user );
			} elseif ( $new_status === 'rejected' ) {
				self::send_rejection_email( $user );
			} elseif ( $new_status === 'pending' ) {
				$user->set_role( 'quest_pending' );
			}
		}
	}

	public function add_columns( array $columns ): array {
		$new = [];
		foreach ( $columns as $key => $val ) {
			$new[ $key ] = $val;
			if ( $key === 'username' ) {
				$new['quest_company'] = __( 'Company', 'quest-asap' );
			}
		}
		return $new;
	}

	public function render_column( string $val, string $column, int $user_id ): string {
		if ( $column === 'quest_company' ) {
			return esc_html( get_user_meta( $user_id, 'quest_company', true ) ?: '—' );
		}
		return $val;
	}

	public function pending_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== 'users' ) {
			return;
		}

		$pending = get_users( [ 'role' => 'quest_pending', 'number' => 0 ] );
		$count   = count( $pending );
		if ( $count === 0 ) {
			return;
		}

		$url = admin_url( 'admin.php?page=quest-sap-dealers&status=pending' );
		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> <a href="%s">%s</a></p></div>',
			sprintf( _n( '%d dealer application pending review.', '%d dealer applications pending review.', $count, 'quest-asap' ), $count ),
			esc_url( $url ),
			esc_html__( 'Review now', 'quest-asap' )
		);
	}

	public static function send_approval_email( \WP_User $user ): void {
		$site_name = get_bloginfo( 'name' );
		$login_url = function_exists( 'quest_account_url' ) ? quest_account_url() : home_url( '/my-account/' );

		$subject = sprintf( '[%s] Your Dealer Account Has Been Approved!', $site_name );
		$message  = "Hi {$user->first_name},\n\n";
		$message .= "Great news! Your dealer account with {$site_name} has been approved.\n\n";
		$message .= "You can now log in to access your dealer pricing, product catalog, and exclusive resources.\n\n";
		$message .= "Log in here: {$login_url}\n\n";
		$message .= "Welcome aboard!\nThe {$site_name} Team\n";

		wp_mail( $user->user_email, $subject, $message );
	}

	public static function send_rejection_email( \WP_User $user ): void {
		$site_name = get_bloginfo( 'name' );

		$subject = sprintf( '[%s] Account Application Update', $site_name );
		$message  = "Hi {$user->first_name},\n\n";
		$message .= "After reviewing your application, we are unable to approve your dealer account at this time. ";
		$message .= "Please contact us at sales@qtinet.com for product availability and a list of authorized distributors in your area, or for any technical support. ";
		$message .= "Thank you for your interest in Quest products.\n\n";
		$message .= "Best regards,\nThe {$site_name} Team\n";

		wp_mail( $user->user_email, $subject, $message );
	}

	public static function approve_user( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		update_user_meta( $user_id, 'quest_account_status', 'approved' );
		$user->set_role( 'quest_dealer' );
		self::send_approval_email( $user );
		return true;
	}

	public static function reject_user( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		update_user_meta( $user_id, 'quest_account_status', 'rejected' );
		self::send_rejection_email( $user );
		return true;
	}
}
