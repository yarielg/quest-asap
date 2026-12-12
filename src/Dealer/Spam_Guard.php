<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

/**
 * Spam checks for the dealer application form.
 *
 * 1. Cloudflare Turnstile (the challenge already shown on the form) is verified on the server.
 * 2. A hidden time token, added to the form by script: missing = the form was posted without loading the page;
 *    too fast = a script filled it in.
 * 3. A hidden trap field that people never see and bots fill in.
 * 4. At most 3 applications per network address per day.
 * 5. Gmail addresses padded with dots (l.i.n.k.s@gmail.com), a common spam pattern.
 *
 * Returns a short reason when the application must be refused, '' when it may continue.
 */
final class Spam_Guard {

	const MIN_SECONDS = 4;
	const MAX_SECONDS = 4 * HOUR_IN_SECONDS;
	const PER_IP_DAY  = 3;
	const STATS       = 'quest_asap_spam_blocked';

	public static function check( string $email ): string {
		if ( ! empty( $_POST['qa_company_site'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return 'trap';
		}

		$token = isset( $_POST['qa_t'] ) ? sanitize_text_field( wp_unslash( $_POST['qa_t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! preg_match( '/^(\d{10})\.([a-f0-9]{16})$/', $token, $m ) || ! hash_equals( self::sign( $m[1] ), $m[2] ) ) {
			return 'no_page';
		}
		$age = time() - (int) $m[1];
		if ( $age < self::MIN_SECONDS ) {
			return 'too_fast';
		}
		if ( $age > self::MAX_SECONDS ) {
			return 'expired';
		}

		if ( self::ip_count() >= self::PER_IP_DAY ) {
			return 'ip_limit';
		}

		if ( preg_match( '/^([^@]+)@(gmail|googlemail)\.com$/i', $email, $e ) && substr_count( $e[1], '.' ) >= 3 ) {
			return 'dotted_gmail';
		}

		$turnstile = self::turnstile();
		if ( '' !== $turnstile ) {
			return $turnstile;
		}

		return '';
	}

	/** Server check of the Cloudflare Turnstile answer. Refuses when the answer is missing, wrong or cannot be checked. */
	private static function turnstile(): string {
		$secret = function_exists( 'get_field' ) ? (string) get_field( 'turnstile_secret_key', 'option' ) : '';
		if ( '' === $secret ) {
			$secret = (string) get_option( 'options_turnstile_secret_key', '' );
		}
		if ( '' === $secret ) {
			return ''; // Turnstile not set up on this site: the other checks still apply.
		}
		$answer = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $answer ) {
			return 'turnstile_missing';
		}
		$response = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $secret,
					'response' => $answer,
					'remoteip' => self::ip(),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return 'turnstile_unreachable';
		}
		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		return empty( $result['success'] ) ? 'turnstile_failed' : '';
	}

	/** Called after a successful application. */
	public static function remember_ip(): void {
		$key = self::ip_key();
		set_transient( $key, self::ip_count() + 1, DAY_IN_SECONDS );
	}

	/** Keeps a small count of refused applications per reason (Quest SAP > settings can show it later). */
	public static function count( string $reason ): void {
		$stats = get_option( self::STATS, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$stats[ $reason ] = ( isset( $stats[ $reason ] ) ? (int) $stats[ $reason ] : 0 ) + 1;
		$stats['last']    = current_time( 'mysql' );
		update_option( self::STATS, $stats, false );
	}

	/** Adds the time token and the trap field to the dealer form when the page is shown. */
	public static function print_fields_script(): void {
		$t     = (string) time();
		$token = $t . '.' . self::sign( $t );
		?>
<script>
(function () {
	var f = document.getElementById('qt-register-form');
	if (!f || f.querySelector('input[name="qa_t"]')) { return; }
	var t = document.createElement('input');
	t.type = 'hidden'; t.name = 'qa_t'; t.value = <?php echo wp_json_encode( $token ); ?>;
	f.appendChild(t);
	var w = document.createElement('div');
	w.setAttribute('aria-hidden', 'true');
	w.style.cssText = 'position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;';
	w.innerHTML = '<label>Company website<input type="text" name="qa_company_site" tabindex="-1" autocomplete="off" value=""></label>';
	f.appendChild(w);
})();
</script>
		<?php
	}

	private static function sign( string $time ): string {
		return substr( wp_hash( 'quest_dealer_form|' . $time ), 0, 16 );
	}

	private static function ip(): string {
		$ip = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? $_SERVER['HTTP_CF_CONNECTING_IP'] : ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
		return (string) filter_var( wp_unslash( $ip ), FILTER_VALIDATE_IP );
	}

	private static function ip_key(): string {
		return 'quest_reg_ip_' . md5( self::ip() );
	}

	private static function ip_count(): int {
		return (int) get_transient( self::ip_key() );
	}
}
