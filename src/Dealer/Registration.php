<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

class Registration {

	public function register(): void {
		// Priority 5: runs before the theme copy of this handler (priority 10), so removing that copy works.
		add_action( 'template_redirect', [ $this, 'handle_registration' ], 5 );
		add_action( 'wp_footer', [ $this, 'form_guard_fields' ] );
	}

	public function handle_registration(): void {
		if ( ! isset( $_POST['quest_register_nonce'] ) ) {
			return;
		}

		// This plugin is the only handler for the dealer form: stop the theme copy of the same handler,
		// otherwise an application refused here would still be created there.
		remove_action( 'template_redirect', 'quest_handle_registration' );

		if ( ! wp_verify_nonce( $_POST['quest_register_nonce'], 'quest_register' ) ) {
			wc_add_notice( __( 'Security check failed. Please try again.', 'quest-asap' ), 'error' );
			return;
		}

		$spam = Spam_Guard::check( sanitize_email( $_POST['reg_email'] ?? '' ) );
		if ( '' !== $spam ) {
			Spam_Guard::count( $spam );
			wc_add_notice( __( 'We could not verify your application. Please reload the page and try again.', 'quest-asap' ), 'error' );
			return;
		}

		$fields = [
			'first_name' => sanitize_text_field( $_POST['reg_first_name'] ?? '' ),
			'last_name'  => sanitize_text_field( $_POST['reg_last_name'] ?? '' ),
			'company'    => sanitize_text_field( $_POST['reg_company'] ?? '' ),
			'email'      => sanitize_email( $_POST['reg_email'] ?? '' ),
			'phone'      => sanitize_text_field( $_POST['reg_phone'] ?? '' ),
			'address'    => sanitize_text_field( $_POST['reg_address'] ?? '' ),
			'city'       => sanitize_text_field( $_POST['reg_city'] ?? '' ),
			'state'      => sanitize_text_field( $_POST['reg_state'] ?? '' ),
			'zip'        => sanitize_text_field( $_POST['reg_zip'] ?? '' ),
			'password'   => $_POST['reg_password'] ?? '',
			'password2'  => $_POST['reg_password2'] ?? '',
		];

		$errors = $this->validate( $fields );

		if ( ! empty( $errors ) ) {
			foreach ( $errors as $err ) {
				wc_add_notice( $err, 'error' );
			}
			return;
		}

		$username = $this->unique_username(
			sanitize_user( strtolower( $fields['first_name'] . '.' . $fields['last_name'] ) )
		);

		$user_id = wp_insert_user( [
			'user_login'   => $username,
			'user_email'   => $fields['email'],
			'user_pass'    => $fields['password'],
			'first_name'   => $fields['first_name'],
			'last_name'    => $fields['last_name'],
			'display_name' => $fields['first_name'] . ' ' . $fields['last_name'],
			'role'         => 'quest_pending',
		] );

		if ( is_wp_error( $user_id ) ) {
			wc_add_notice( $user_id->get_error_message(), 'error' );
			return;
		}

		$meta = [
			'quest_company'        => $fields['company'],
			'quest_phone'          => $fields['phone'],
			'quest_address'        => $fields['address'],
			'quest_city'           => $fields['city'],
			'quest_state'          => $fields['state'],
			'quest_zip'            => $fields['zip'],
			'quest_account_status' => 'pending',
			'quest_registered_date' => current_time( 'mysql' ),
			'billing_first_name'   => $fields['first_name'],
			'billing_last_name'    => $fields['last_name'],
			'billing_company'      => $fields['company'],
			'billing_email'        => $fields['email'],
			'billing_phone'        => $fields['phone'],
			'billing_address_1'    => $fields['address'],
			'billing_city'         => $fields['city'],
			'billing_state'        => $fields['state'],
			'billing_postcode'     => $fields['zip'],
		];

		foreach ( $meta as $key => $val ) {
			update_user_meta( $user_id, $key, $val );
		}

		Spam_Guard::remember_ip();
		// Reviewers set: each gets their own approve/reject link. The notification address keeps the old e-mail
		// unless it is one of the reviewers. No reviewers: unchanged.
		$to_reviewers = EmailReview::notify_reviewers( $user_id );
		if ( ! $to_reviewers || ! in_array( strtolower( self::get_notification_email() ), EmailReview::reviewers(), true ) ) {
			$this->send_admin_notification( $user_id, $fields );
		}
		$this->send_user_pending_email( $fields );

		wc_add_notice( __( 'Your application has been submitted! We will review it and get back to you shortly.', 'quest-asap' ), 'success' );

		$account_url = function_exists( 'quest_account_url' ) ? quest_account_url() : home_url( '/my-account/' );
		wp_safe_redirect( add_query_arg( 'quest-registered', '1', $account_url ) );
		exit;
	}

	private function validate( array $f ): array {
		$errors = [];
		if ( empty( $f['first_name'] ) )  $errors[] = __( 'First name is required.', 'quest-asap' );
		if ( empty( $f['last_name'] ) )   $errors[] = __( 'Last name is required.', 'quest-asap' );
		if ( empty( $f['company'] ) )     $errors[] = __( 'Company name is required.', 'quest-asap' );
		if ( empty( $f['email'] ) || ! is_email( $f['email'] ) ) {
			$errors[] = __( 'A valid email address is required.', 'quest-asap' );
		}
		if ( empty( $f['phone'] ) )       $errors[] = __( 'Phone number is required.', 'quest-asap' );
		if ( empty( $f['address'] ) )     $errors[] = __( 'Address is required.', 'quest-asap' );
		if ( strlen( $f['password'] ) < 8 ) {
			$errors[] = __( 'Password must be at least 8 characters.', 'quest-asap' );
		}
		if ( $f['password'] !== $f['password2'] ) {
			$errors[] = __( 'Passwords do not match.', 'quest-asap' );
		}
		if ( email_exists( $f['email'] ) ) {
			$errors[] = __( 'An account with this email already exists.', 'quest-asap' );
		}
		return $errors;
	}

	private function unique_username( string $base ): string {
		$username = $base;
		$i = 1;
		while ( username_exists( $username ) ) {
			$username = $base . $i;
			$i++;
		}
		return $username;
	}

	private function send_admin_notification( int $user_id, array $f ): void {
		$admin_email = self::get_notification_email();
		$site_name   = get_bloginfo( 'name' );

		$subject = sprintf( '[%s] New Dealer Application: %s', $site_name, $f['company'] );

		$message  = "A new dealer application has been submitted.\n\n";
		$message .= "Company: {$f['company']}\n";
		$message .= "Contact: {$f['first_name']} {$f['last_name']}\n";
		$message .= "Email: {$f['email']}\n";
		$message .= "Phone: {$f['phone']}\n";
		$message .= "Address: {$f['address']}, {$f['city']}, {$f['state']} {$f['zip']}\n\n";
		$message .= "Review this application:\n";
		$message .= admin_url( 'user-edit.php?user_id=' . $user_id ) . "\n\n";
		$message .= "Or manage all dealers:\n";
		$message .= admin_url( 'admin.php?page=quest-sap-dealers' ) . "\n";

		wp_mail( $admin_email, $subject, $message );
	}

	private function send_user_pending_email( array $f ): void {
		$site_name = get_bloginfo( 'name' );

		$subject = sprintf( '[%s] Application Received', $site_name );

		$message  = "Hi {$f['first_name']},\n\n";
		$message .= "Thank you for applying for a dealer account with {$site_name}.\n\n";
		$message .= "We have received your application and our team will review it shortly. ";
		$message .= "You will receive an email once your account has been approved.\n\n";
		$message .= "If you have any questions, please don't hesitate to contact us.\n\n";
		$message .= "Best regards,\n";
		$message .= "The {$site_name} Team\n";

		wp_mail( $f['email'], $subject, $message );
	}

	/** Adds the hidden time token and trap field to the dealer form (no theme edit needed). */
	public function form_guard_fields(): void {
		if ( is_user_logged_in() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		Spam_Guard::print_fields_script();
	}

	public static function get_notification_email(): string {
		$email = get_option( 'quest_asap_notification_email', '' );
		if ( $email && is_email( $email ) ) {
			return $email;
		}
		return get_option( 'admin_email' );
	}
}
