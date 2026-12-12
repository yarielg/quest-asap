<?php

namespace QuestAsap\Dealer;

defined( 'ABSPATH' ) || exit;

use QuestAsap\SAP\Client;

/**
 * Sales reps approve or reject dealer applications from a link in the e-mail, without a WordPress login.
 *
 * - Off until reviewers are set (Settings → Dealer reviewers): then each reviewer gets their own e-mail per application.
 * - Each link is signed for one application + one reviewer + an expiry date (7 days). Removing a reviewer from the list
 *   stops their links. The page only acts on a real button press (POST), so mail scanners that open links do nothing.
 * - Approving needs a price list, so an approved dealer always sees prices. A decision is final here; it can still be
 *   changed in wp-admin as before.
 * - Every decision records who made it; the notification address gets a copy.
 * - A weekly reminder lists applications still waiting after 3 days (only when reviewers are set).
 */
final class EmailReview {

	const OPTION_REVIEWERS = 'quest_asap_reviewer_emails';
	const OPTION_LAST_REM  = 'quest_asap_review_reminder_last';
	const OPTION_DEFAULT   = 'quest_asap_default_price_list';   // preselected on the review page; empty = the "Distributor" list
	const CRON_HOOK        = 'quest_asap_review_reminder';
	const LINK_DAYS        = 7;
	const REMIND_AFTER     = 3 * DAY_IN_SECONDS;     // an application waiting this long goes into the reminder
	const REMIND_EVERY     = 7 * DAY_IN_SECONDS;     // at most one reminder a week
	const REMIND_LIST_MAX  = 25;                     // applications listed in one reminder (newest first)

	private Client $sap;

	public function __construct( Client $sap ) {
		$this->sap = $sap;
	}

	public function register(): void {
		add_action( 'template_redirect', [ $this, 'maybe_render' ], 1 );
		add_action( self::CRON_HOOK, [ $this, 'send_reminder' ] );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	// ───────────────────────── reviewers + signed links ─────────────────────────

	/** The reviewer addresses (lower case, valid only). Empty = the feature is off. */
	public static function reviewers(): array {
		$raw  = (string) get_option( self::OPTION_REVIEWERS, '' );
		$list = [];
		foreach ( preg_split( '/[\s,;]+/', strtolower( $raw ) ) as $e ) {
			if ( $e !== '' && is_email( $e ) && ! in_array( $e, $list, true ) ) {
				$list[] = $e;
			}
		}
		return $list;
	}

	/** Settings sanitizer: one valid address per line. */
	public static function sanitize_reviewers( $value ): string {
		$keep = [];
		foreach ( preg_split( '/[\s,;]+/', strtolower( (string) $value ) ) as $e ) {
			$e = sanitize_email( $e );
			if ( $e !== '' && is_email( $e ) && ! in_array( $e, $keep, true ) ) {
				$keep[] = $e;
			}
		}
		return implode( "\n", $keep );
	}

	private static function key(): string {
		return wp_salt( 'auth' ) . '|quest-asap-review';
	}

	private static function rid( string $email ): string {
		return substr( hash_hmac( 'sha256', strtolower( $email ), self::key() ), 0, 16 );
	}

	private static function secret( int $user_id ): string {
		$s = (string) get_user_meta( $user_id, 'quest_review_secret', true );
		if ( $s === '' ) {
			$s = wp_generate_password( 32, false, false );
			update_user_meta( $user_id, 'quest_review_secret', $s );
		}
		return $s;
	}

	private static function sign( int $user_id, string $rid, int $exp ): string {
		return substr( hash_hmac( 'sha256', $user_id . '|' . $rid . '|' . $exp . '|' . self::secret( $user_id ), self::key() ), 0, 32 );
	}

	public static function link( int $user_id, string $reviewer ): string {
		$rid = self::rid( $reviewer );
		$exp = time() + self::LINK_DAYS * DAY_IN_SECONDS;
		return add_query_arg(
			[ 'quest_review' => $user_id, 'r' => $rid, 'x' => $exp, 's' => self::sign( $user_id, $rid, $exp ) ],
			home_url( '/' )
		);
	}

	/** The reviewer's address when the request carries a valid, unexpired link for this application; '' otherwise. */
	private static function verify( int $user_id, string $rid, int $exp, string $sig ): string {
		if ( $user_id <= 0 || $exp < time() || ! get_userdata( $user_id ) || get_user_meta( $user_id, 'quest_review_secret', true ) === '' ) {
			return '';
		}
		if ( ! hash_equals( self::sign( $user_id, $rid, $exp ), $sig ) ) {
			return '';
		}
		foreach ( self::reviewers() as $e ) {
			if ( hash_equals( self::rid( $e ), $rid ) ) {
				return $e;
			}
		}
		return '';
	}

	/** Waiting for a decision: pending role and no approve/reject recorded yet. */
	public static function is_waiting( \WP_User $user ): bool {
		$status = (string) get_user_meta( $user->ID, 'quest_account_status', true );
		return in_array( 'quest_pending', (array) $user->roles, true ) && ! in_array( $status, [ 'approved', 'rejected' ], true );
	}

	// ───────────────────────── e-mails ─────────────────────────

	/** One e-mail per reviewer for a new application. Returns false when no reviewers are set (caller keeps the old e-mail). */
	public static function notify_reviewers( int $user_id ): bool {
		$reviewers = self::reviewers();
		$user      = get_userdata( $user_id );
		if ( ! $reviewers || ! $user ) {
			return false;
		}
		$site    = get_bloginfo( 'name' );
		$company = (string) get_user_meta( $user_id, 'quest_company', true );
		foreach ( $reviewers as $r ) {
			$text = "A new dealer application is waiting for your review.\n\n" . self::summary( $user ) . "\n" . self::cta_token( 0 ) . "\n\n"
				. 'Approve it with a price list, or reject it. This button is for you only and works for ' . self::LINK_DAYS . ' days.';
			self::send( $r, sprintf( '[%s] New dealer application: %s', $site, $company ), $text,
				[ [ 'Review application', self::link( $user_id, $r ), true ] ] );
		}
		return true;
	}

	// ───────────────────────── e-mail with buttons ─────────────────────────

	/** Marker for button $i inside the plain text (letters/digits only, so escaping and link-making leave it alone). */
	private static function cta_token( int $i ): string {
		return 'QUESTCTA' . $i . 'X';
	}

	/**
	 * Sends an HTML e-mail: the text in the site's e-mail design (theme quest_email_wrap, when present) with each
	 * marker replaced by a button. A small "copy this link" line stays under the main button for mail apps that block buttons.
	 * $ctas = [ [ label, url, primary ], ... ] in marker order.
	 */
	public static function send( string $to, string $subject, string $text, array $ctas ): bool {
		$title = (string) preg_replace( '/^\[.*?\]\s*/', '', $subject );
		if ( function_exists( 'quest_email_wrap' ) ) {
			$html = quest_email_wrap( $text, $title );
		} else {
			$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif">'
				. '<div style="max-width:600px;margin:0 auto;background:#fff;padding:32px;border-radius:8px;font-size:15px;line-height:1.7;color:#333">'
				. '<h1 style="margin:0 0 24px;font-size:22px;color:#111">' . esc_html( $title ) . '</h1>' . nl2br( esc_html( $text ) ) . '</div></body></html>';
		}
		foreach ( array_values( $ctas ) as $i => [ $label, $url, $primary ] ) {
			$html = str_replace( self::cta_token( $i ), self::button( (string) $label, (string) $url, (bool) $primary ), $html );
		}
		return wp_mail( $to, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
	}

	/** A button that also works in Outlook (table cell with the colour, link inside). */
	private static function button( string $label, string $url, bool $primary ): string {
		$pad  = $primary ? '14px 32px' : '10px 20px';
		$size = $primary ? '17px' : '15px';
		$out  = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 4px"><tr>'
			. '<td align="center" bgcolor="#CC0000" style="border-radius:6px;background-color:#CC0000">'
			. '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:' . $pad . ';font-family:Arial,Helvetica,sans-serif;font-size:' . $size
			. ';font-weight:bold;color:#ffffff;text-decoration:none;border-radius:6px">' . esc_html( $label ) . '</a></td></tr></table>';
		if ( $primary ) {
			$out .= '<div style="font-size:12px;line-height:1.5;color:#888888;margin:6px 0 0">Button not working? Copy this link into your browser:<br>'
				. '<span style="word-break:break-all;color:#888888">' . esc_html( $url ) . '</span></div>';
		}
		return $out;
	}

	private static function summary( \WP_User $user ): string {
		$m = fn( $k ) => (string) get_user_meta( $user->ID, $k, true );
		$addr = trim( implode( ', ', array_filter( [ $m( 'quest_address' ), $m( 'quest_city' ), trim( $m( 'quest_state' ) . ' ' . $m( 'quest_zip' ) ) ] ) ) );
		return "Company: {$m( 'quest_company' )}\n"
			. "Contact: {$user->first_name} {$user->last_name}\n"
			. "Email: {$user->user_email}\n"
			. "Phone: {$m( 'quest_phone' )}\n"
			. ( $addr !== '' ? "Address: {$addr}\n" : '' )
			. 'Applied: ' . wp_date( 'M j, Y', strtotime( $user->user_registered . ' UTC' ) ) . "\n";
	}

	/** Weekly list of applications waiting more than 3 days (daily cron; sends at most once a week). */
	public function send_reminder(): void {
		$reviewers = self::reviewers();
		if ( ! $reviewers || time() - (int) get_option( self::OPTION_LAST_REM, 0 ) < self::REMIND_EVERY - HOUR_IN_SECONDS ) {
			return;
		}
		// waiting = pending role, no decision recorded, applied 3+ days ago; newest first, at most 25 in the e-mail
		$q       = new \WP_User_Query( [
			'role'        => 'quest_pending',
			'number'      => self::REMIND_LIST_MAX,
			'orderby'     => 'registered',
			'order'       => 'DESC',
			'count_total' => true,
			'date_query'  => [ [ 'column' => 'user_registered', 'before' => gmdate( 'Y-m-d H:i:s', time() - self::REMIND_AFTER ) ] ],
			'meta_query'  => [ 'relation' => 'OR',
				[ 'key' => 'quest_account_status', 'compare' => 'NOT EXISTS' ],
				[ 'key' => 'quest_account_status', 'value' => [ 'approved', 'rejected' ], 'compare' => 'NOT IN' ] ],
		] );
		$waiting = $q->get_results();
		$total   = (int) $q->get_total();
		if ( ! $waiting ) {
			return;
		}
		$site = get_bloginfo( 'name' );
		$more = $total - count( $waiting );
		foreach ( $reviewers as $r ) {
			$text = sprintf( "%d dealer application%s still waiting for a decision:\n\n", $total, $total === 1 ? ' is' : 's are' );
			$ctas = [];
			foreach ( $waiting as $i => $u ) {
				$text  .= self::summary( $u ) . self::cta_token( $i ) . "\n\n";
				$ctas[] = [ 'Review ' . ( (string) get_user_meta( $u->ID, 'quest_company', true ) ?: 'application' ), self::link( $u->ID, $r ), false ];
			}
			if ( $more > 0 ) {
				$text .= sprintf( "…and %d more (older). All of them: %s\n\n", $more, admin_url( 'admin.php?page=quest-sap-dealers&status=pending' ) );
			}
			$text .= 'Each button is for you only and works for ' . self::LINK_DAYS . ' days.';
			self::send( $r, sprintf( '[%s] %d dealer application%s waiting', $site, $total, $total === 1 ? '' : 's' ), $text, $ctas );
		}
		update_option( self::OPTION_LAST_REM, time(), false );
	}

	// ───────────────────────── the review page ─────────────────────────

	public function maybe_render(): void {
		if ( ! isset( $_REQUEST['quest_review'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$is_post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
		[ $status, $html ] = $this->handle( wp_unslash( $is_post ? $_POST : $_GET ), $is_post ); // phpcs:ignore WordPress.Security.NonceVerification
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts in page()
		exit;
	}

	/** One request to the review page: [ HTTP status, HTML ]. No output, no exit (tests call this directly). */
	public function handle( array $req, bool $is_post ): array {
		try {
			$this->route( $req, $is_post );
		} catch ( ReviewPage $p ) {
			return [ $p->status, $p->html ];
		}
		return [ 500, '' ];
	}

	private function route( array $req, bool $is_post ): void {
		$uid = absint( $req['quest_review'] ?? 0 );
		$rid = sanitize_text_field( (string) ( $req['r'] ?? '' ) );
		$exp = absint( $req['x'] ?? 0 );
		$sig = sanitize_text_field( (string) ( $req['s'] ?? '' ) );

		$reviewer = self::verify( $uid, $rid, $exp, $sig );
		if ( $reviewer === '' ) {
			$this->page( 'Link not valid', '<p>This review link has expired or is no longer valid. Ask for a new one, or review the application in the website admin.</p>', 403 );
		}
		$user = get_userdata( $uid );

		if ( $is_post ) {
			$this->decide( $user, $reviewer, compact( 'rid', 'exp', 'sig' ), $req );
		}

		if ( ! self::is_waiting( $user ) ) {
			$this->page( 'Already decided', '<p>' . esc_html( self::decided_text( $user ) ) . '</p>' );
		}
		$this->page( 'Dealer application', $this->form( $user, compact( 'rid', 'exp', 'sig' ) ) );
	}

	private static function decided_text( \WP_User $user ): string {
		$status = (string) get_user_meta( $user->ID, 'quest_account_status', true );
		$by     = (string) get_user_meta( $user->ID, 'quest_reviewed_by', true );
		$at     = (int) get_user_meta( $user->ID, 'quest_reviewed_at', true );
		$what   = $status === 'rejected' ? 'rejected' : 'approved';
		$company = (string) get_user_meta( $user->ID, 'quest_company', true );
		return trim( sprintf( 'The application from %s was already %s%s%s.', $company ?: $user->display_name, $what,
			$by ? ' by ' . $by : '', $at ? ' on ' . wp_date( 'M j, Y g:i a', $at ) : '' ) );
	}

	/**
	 * The price list preselected for a new dealer: the "Default price list" setting when it is one of the SAP lists
	 * (or SAP can't be reached), otherwise the first list whose name contains "distributor"; '' = none.
	 */
	public static function default_price_list( array $lists ): string {
		$set = trim( (string) get_option( self::OPTION_DEFAULT, '' ) );
		if ( $set !== '' && ( ! $lists || in_array( $set, $lists, true ) ) ) {
			return $set;
		}
		foreach ( $lists as $l ) {
			if ( stripos( (string) $l, 'distrib' ) !== false ) {
				return (string) $l;
			}
		}
		return '';
	}

	/** Price lists from SAP; [] when SAP can't be reached (the form then takes the name typed in). */
	private function price_lists(): array {
		if ( ! $this->sap->is_configured() ) {
			return [];
		}
		$lists = $this->sap->get_all_price_lists();
		return is_wp_error( $lists ) ? [] : array_values( array_filter( (array) $lists, 'is_string' ) );
	}

	private function form( \WP_User $user, array $link, string $error = '' ): string {
		$lists = $this->price_lists();
		$rows  = '';
		foreach ( explode( "\n", trim( self::summary( $user ) ) ) as $line ) {
			[ $k, $v ] = array_pad( explode( ': ', $line, 2 ), 2, '' );
			$rows     .= '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		$pick  = self::default_price_list( $lists );
		$field = $lists
			? '<select name="price_list" id="pl" required><option value="">Choose a price list…</option>' . implode( '', array_map(
				fn( $l ) => '<option value="' . esc_attr( $l ) . '"' . selected( $l, $pick, false ) . '>' . esc_html( $l ) . '</option>', $lists ) ) . '</select>'
			: '<input type="text" name="price_list" id="pl" required placeholder="Price list name, as in SAP" value="' . esc_attr( $pick ) . '">'
			  . '<p class="note">The price lists could not be loaded from SAP right now: type the name exactly as in SAP.</p>';
		$hidden = '';
		foreach ( [ 'quest_review' => $user->ID, 'r' => $link['rid'], 'x' => $link['exp'], 's' => $link['sig'] ] as $k => $v ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		$nonce = wp_nonce_field( 'quest_review_' . $user->ID, 'quest_review_nonce', false, false );
		$err   = $error !== '' ? '<p class="err">' . esc_html( $error ) . '</p>' : '';
		return $err . '<table>' . $rows . '</table>'
			. '<form method="post" class="approve">' . $hidden . $nonce
			. '<label for="pl">Price list for this dealer</label>' . $field
			. '<button type="submit" name="decision" value="approve" class="go">Approve dealer</button></form>'
			. '<form method="post" class="reject" onsubmit="return confirm(\'Reject this application? The applicant gets an e-mail.\');">' . $hidden . $nonce
			. '<button type="submit" name="decision" value="reject" class="no">Reject</button></form>';
	}

	private function decide( \WP_User $user, string $reviewer, array $link, array $req ): void {
		if ( ! wp_verify_nonce( sanitize_text_field( (string) ( $req['quest_review_nonce'] ?? '' ) ), 'quest_review_' . $user->ID ) ) {
			$this->page( 'Dealer application', $this->form( $user, $link, 'The page was open too long. Please try again.' ) );
		}
		if ( ! self::is_waiting( $user ) ) {
			$this->page( 'Already decided', '<p>' . esc_html( self::decided_text( $user ) ) . '</p>' );
		}
		$decision = sanitize_key( (string) ( $req['decision'] ?? '' ) );
		$company  = (string) get_user_meta( $user->ID, 'quest_company', true );

		if ( $decision === 'approve' ) {
			$list  = sanitize_text_field( (string) ( $req['price_list'] ?? '' ) );
			$lists = $this->price_lists();
			if ( $list === '' || ( $lists && ! in_array( $list, $lists, true ) ) ) {
				$this->page( 'Dealer application', $this->form( $user, $link, 'Choose a price list to approve this dealer.' ) );
			}
			update_user_meta( $user->ID, 'price_list', $list );
			$this->record( $user->ID, $reviewer );
			Approval::approve_user( $user->ID );
			$this->copy_to_admin( sprintf( '%s approved %s (price list %s).', $reviewer, $company, $list ) );
			$this->page( 'Dealer approved', '<p>' . esc_html( $company ) . ' is now an approved dealer with price list <strong>' . esc_html( $list ) . '</strong>. They have been sent a welcome e-mail.</p>' );
		}
		if ( $decision === 'reject' ) {
			$this->record( $user->ID, $reviewer );
			Approval::reject_user( $user->ID );
			$this->copy_to_admin( sprintf( '%s rejected the application from %s.', $reviewer, $company ) );
			$this->page( 'Application rejected', '<p>The application from ' . esc_html( $company ) . ' was rejected. The applicant has been told by e-mail.</p>' );
		}
		$this->page( 'Dealer application', $this->form( $user, $link ) );
	}

	private function record( int $user_id, string $reviewer ): void {
		update_user_meta( $user_id, 'quest_reviewed_by', $reviewer );
		update_user_meta( $user_id, 'quest_reviewed_at', time() );
		update_user_meta( $user_id, 'quest_reviewed_via', 'email_link' );
	}

	private function copy_to_admin( string $what ): void {
		wp_mail( Registration::get_notification_email(), sprintf( '[%s] Dealer decision', get_bloginfo( 'name' ) ), $what . "\n\nAll dealers: " . admin_url( 'admin.php?page=quest-sap-dealers' ) . "\n" );
	}

	/** Ends the request with a small standalone page (no theme, no tracking). */
	private function page( string $title, string $body, int $status = 200 ): void {
		$site = esc_html( get_bloginfo( 'name' ) );
		throw new ReviewPage( $status, '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="robots" content="noindex,nofollow"><title>' . esc_html( $title ) . ' · ' . $site . '</title><style>'
			. 'body{font:16px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;background:#f3f4f6;color:#111827;margin:0;padding:24px 16px}'
			. 'main{max-width:520px;margin:0 auto;background:#fff;border-radius:12px;padding:24px;box-shadow:0 1px 3px rgba(0,0,0,.12)}'
			. 'h1{font-size:22px;margin:0 0 4px}.site{color:#6b7280;font-size:14px;margin:0 0 20px}'
			. 'table{width:100%;border-collapse:collapse;margin:0 0 20px}th{text-align:left;color:#6b7280;font-weight:500;padding:6px 12px 6px 0;width:90px;vertical-align:top}td{padding:6px 0;word-break:break-word}'
			. 'label{display:block;font-weight:600;margin:0 0 6px}select,input[type=text]{width:100%;font-size:16px;padding:10px;border:1px solid #d1d5db;border-radius:8px;box-sizing:border-box}'
			. 'button{width:100%;font-size:17px;font-weight:600;padding:13px;border-radius:8px;border:0;cursor:pointer;margin-top:14px}'
			. '.go{background:#15803d;color:#fff}.no{background:#fff;color:#b91c1c;border:1px solid #fca5a5}'
			. '.err{background:#fef2f2;color:#991b1b;padding:10px 12px;border-radius:8px}.note{color:#6b7280;font-size:14px;margin:6px 0 0}'
			. '</style></head><body><main><h1>' . esc_html( $title ) . '</h1><p class="site">' . $site . '</p>' . $body . '</main></body></html>' );
	}
}

/** Internal: carries the finished review page out of route(). */
final class ReviewPage extends \Exception {
	public function __construct( public int $status, public string $html ) {
		parent::__construct( 'review page' );
	}
}
