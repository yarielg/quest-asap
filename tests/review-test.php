<?php
/**
 * Tests for dealer review from e-mail (2.2.0). STAGING ONLY: run with `wp eval-file <this file>`.
 * Creates throwaway applicants (*.invalid addresses), records e-mails before the staging mail guard drops them,
 * restores every option it touches and deletes its users at the end. Prints "OK"/"FAIL" lines and a total.
 */

use QuestAsap\Dealer\EmailReview;
use QuestAsap\Dealer\Registration;

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}
if ( 'staging' !== wp_get_environment_type() ) {
	echo "REFUSED: not a staging site\n";
	return;
}

$fails = 0;
$oks   = 0;
$ok    = function ( bool $cond, string $what ) use ( &$fails, &$oks ) {
	echo ( $cond ? 'OK   ' : 'FAIL ' ) . $what . "\n";
	$cond ? $oks++ : $fails++;
};

$mails = [];
add_filter( 'pre_wp_mail', function ( $ret, $atts ) use ( &$mails ) {
	$mails[] = $atts;
	return $ret;
}, 1, 2 );

$saved_opts = [];
foreach ( [ EmailReview::OPTION_REVIEWERS, EmailReview::OPTION_LAST_REM, EmailReview::OPTION_DEFAULT, 'quest_asap_notification_email' ] as $o ) {
	$saved_opts[ $o ] = get_option( $o, null );
}
$saved_lists = get_transient( 'quest_sap_pricelists' );
$made        = [];

$applicant = function ( string $tag, int $days_ago = 0 ) use ( &$made ) {
	global $wpdb;
	$id = wp_insert_user( [
		'user_login' => 'wrntest_' . $tag . '_' . wp_generate_password( 6, false ),
		'user_email' => 'wrntest-' . $tag . '-' . wp_generate_password( 6, false ) . '@example.invalid',
		'user_pass'  => wp_generate_password( 20 ),
		'first_name' => 'Test', 'last_name' => ucfirst( $tag ),
		'role'       => 'quest_pending',
	] );
	foreach ( [ 'quest_company' => 'WRN Test ' . $tag, 'quest_phone' => '000', 'quest_address' => '1 Test St', 'quest_city' => 'Miami',
		'quest_state' => 'FL', 'quest_zip' => '00000', 'quest_account_status' => 'pending' ] as $k => $v ) {
		update_user_meta( $id, $k, $v );
	}
	if ( $days_ago ) {
		$wpdb->update( $wpdb->users, [ 'user_registered' => gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS ) ], [ 'ID' => $id ] );
		clean_user_cache( $id );
	}
	$made[] = $id;
	return $id;
};
$params = fn( string $url ) => wp_parse_args( (string) wp_parse_url( $url, PHP_URL_QUERY ) );
// the site turns plain-text mail into HTML (a wp_mail filter): read the link as a mail client would
$link_in = function ( string $message ): string {
	preg_match( '#https?://[^\s"<>' . "'" . ']+quest_review=[^\s"<>' . "'" . ']+#', html_entity_decode( $message, ENT_QUOTES ), $m );
	return $m[0] ?? '';
};
$sap    = new QuestAsap\SAP\Client();
$review = new EmailReview( $sap );
$post   = function ( array $link_params, array $extra ) use ( $review ) {
	$uid = (int) $link_params['quest_review'];
	return $review->handle( $link_params + [ 'quest_review_nonce' => wp_create_nonce( 'quest_review_' . $uid ) ] + $extra, true );
};

try {
	// ── 1. off by default: no reviewers, nothing changes
	delete_option( EmailReview::OPTION_REVIEWERS );
	$a = $applicant( 'off' );
	$ok( EmailReview::reviewers() === [], 'no reviewers set: feature off' );
	$ok( EmailReview::notify_reviewers( $a ) === false && $mails === [], 'no reviewers: no reviewer e-mail, caller keeps the old one' );

	// ── 2. reviewers + one e-mail each with its own link
	update_option( EmailReview::OPTION_REVIEWERS, EmailReview::sanitize_reviewers( "Rep.One@example.invalid, rep2@example.invalid\nnot-an-email\nrep.one@example.invalid" ) );
	$ok( EmailReview::reviewers() === [ 'rep.one@example.invalid', 'rep2@example.invalid' ], 'sanitizer keeps valid, unique, lower-case addresses' );
	$mails = [];
	$ok( EmailReview::notify_reviewers( $a ) === true, 'reviewers set: reviewer e-mails sent' );
	$ok( count( $mails ) === 2 && $mails[0]['to'] === 'rep.one@example.invalid' && $mails[1]['to'] === 'rep2@example.invalid', 'one e-mail per reviewer' );
	$m1 = [ $link_in( $mails[0]['message'] ) ];
	$m2 = [ $link_in( $mails[1]['message'] ) ];
	$ok( $m1[0] !== '' && $m2[0] !== '' && $m1[0] !== $m2[0], 'each reviewer gets a different link' );
	$ok( str_contains( $mails[0]['message'], 'WRN Test off' ) && str_contains( $mails[0]['message'], 'Phone: 000' ), 'e-mail shows the application details' );
	$ok( ! str_contains( $m1[0], 'rep.one' ), 'reviewer address is not in the link' );
	$ok( str_contains( $mails[0]['message'], '>Review application</a>' ) && str_contains( $mails[0]['message'], 'bgcolor="#CC0000"' ), 'e-mail has a "Review application" button' );
	$ok( in_array( 'Content-Type: text/html; charset=UTF-8', (array) $mails[0]['headers'], true ) && str_contains( $mails[0]['message'], '<html' ), 'e-mail is sent as HTML' );
	$ok( ! str_contains( $mails[0]['message'], 'QUESTCTA' ), 'no button marker left in the e-mail' );
	$ok( str_contains( $mails[0]['message'], 'Button not working?' ), 'fallback "copy this link" line under the button' );
	$l1 = $params( $m1[0] );

	// ── 3. opening the link (GET) shows the form; bad links are refused
	[ $st, $html ] = $review->handle( $l1, false );
	$ok( $st === 200 && str_contains( $html, 'Approve dealer' ) && str_contains( $html, 'WRN Test off' ), 'valid link opens the review form' );
	$ok( str_contains( $html, 'noindex' ), 'page is noindex' );
	[ $st ] = $review->handle( array_merge( $l1, [ 's' => str_repeat( '0', 32 ) ] ), false );
	$ok( $st === 403, 'tampered signature refused' );
	[ $st ] = $review->handle( array_merge( $l1, [ 'x' => (int) $l1['x'] + 1 ] ), false );
	$ok( $st === 403, 'changed expiry refused' );
	[ $st ] = $review->handle( array_merge( $l1, [ 'quest_review' => (int) $l1['quest_review'] + 1 ] ), false );
	$ok( $st === 403, 'link for another applicant refused' );

	// ── 4. a GET never decides (mail scanners open links)
	$review->handle( $l1 + [ 'decision' => 'approve', 'price_list' => 'X' ], false );
	$ok( EmailReview::is_waiting( get_userdata( $a ) ), 'GET with decision=approve does nothing' );

	// ── 5. POST needs the page nonce
	[ $st, $html ] = $review->handle( $l1 + [ 'decision' => 'approve', 'price_list' => 'X', 'quest_review_nonce' => 'bad' ], true );
	$ok( str_contains( $html, 'try again' ) && EmailReview::is_waiting( get_userdata( $a ) ), 'POST without a valid page nonce does nothing' );

	// ── 6. approve needs a price list; with SAP lists, only one of them
	set_transient( 'quest_sap_pricelists', [ 'LIST-A', 'LIST-B' ], HOUR_IN_SECONDS );
	[ , $html ] = $review->handle( $l1, false );
	$ok( str_contains( $html, '<select name="price_list"' ) && str_contains( $html, 'LIST-B' ), 'SAP price lists shown as a drop-down' );
	// default price list: the "Distributor" one, unless the setting names another SAP list
	set_transient( 'quest_sap_pricelists', [ 'LIST-A', 'DISTRIBUTOR NET', 'LIST-B' ], HOUR_IN_SECONDS );
	delete_option( EmailReview::OPTION_DEFAULT );
	[ , $html ] = $review->handle( $l1, false );
	$ok( str_contains( $html, 'value="DISTRIBUTOR NET" selected' ), 'Distributor list preselected by default' );
	update_option( EmailReview::OPTION_DEFAULT, 'LIST-B' );
	[ , $html ] = $review->handle( $l1, false );
	$ok( str_contains( $html, 'value="LIST-B" selected' ) && ! str_contains( $html, 'value="DISTRIBUTOR NET" selected' ), '"Default price list" setting wins' );
	update_option( EmailReview::OPTION_DEFAULT, 'NOT-IN-SAP' );
	[ , $html ] = $review->handle( $l1, false );
	$ok( str_contains( $html, 'value="DISTRIBUTOR NET" selected' ), 'a setting that is not a SAP list falls back to Distributor' );
	$ok( EmailReview::default_price_list( [ 'A', 'B' ] ) === '', 'no Distributor list and no setting: nothing preselected' );
	delete_option( EmailReview::OPTION_DEFAULT );
	set_transient( 'quest_sap_pricelists', [ 'LIST-A', 'LIST-B' ], HOUR_IN_SECONDS );
	[ , $html ] = $post( $l1, [ 'decision' => 'approve', 'price_list' => '' ] );
	$ok( str_contains( $html, 'Choose a price list' ) && EmailReview::is_waiting( get_userdata( $a ) ), 'approve without a price list refused' );
	[ , $html ] = $post( $l1, [ 'decision' => 'approve', 'price_list' => 'NOT-IN-SAP' ] );
	$ok( EmailReview::is_waiting( get_userdata( $a ) ), 'approve with a list that is not in SAP refused' );

	// ── 7. approve
	update_option( 'quest_asap_notification_email', 'office@example.invalid' );
	$mails = [];
	[ $st, $html ] = $post( $l1, [ 'decision' => 'approve', 'price_list' => 'LIST-B' ] );
	$u = get_userdata( $a );
	$ok( $st === 200 && str_contains( $html, 'approved dealer' ), 'approve shows the confirmation' );
	$ok( in_array( 'quest_dealer', $u->roles, true ) && get_user_meta( $a, 'quest_account_status', true ) === 'approved', 'applicant is now an approved dealer' );
	$ok( get_user_meta( $a, 'price_list', true ) === 'LIST-B', 'price list saved' );
	$ok( get_user_meta( $a, 'quest_reviewed_by', true ) === 'rep.one@example.invalid' && get_user_meta( $a, 'quest_reviewed_via', true ) === 'email_link', 'who approved is recorded' );
	$tos = array_column( $mails, 'to' );
	$ok( in_array( $u->user_email, $tos, true ) && in_array( 'office@example.invalid', $tos, true ), 'welcome e-mail to the dealer + copy to the office' );

	// ── 8. the second reviewer's link now says it is decided, and cannot decide again
	$l2 = $params( $m2[0] );
	[ , $html ] = $review->handle( $l2, false );
	$ok( str_contains( $html, 'already approved by rep.one@example.invalid' ), 'other reviewer sees who decided' );
	[ , $html ] = $post( $l2, [ 'decision' => 'reject' ] );
	$ok( get_user_meta( $a, 'quest_account_status', true ) === 'approved', 'a second decision is refused' );

	// ── 9. reject
	$b     = $applicant( 'reject' );
	$lb    = $params( EmailReview::link( $b, 'rep2@example.invalid' ) );
	$mails = [];
	[ , $html ] = $post( $lb, [ 'decision' => 'reject' ] );
	$ok( get_user_meta( $b, 'quest_account_status', true ) === 'rejected' && ! EmailReview::is_waiting( get_userdata( $b ) ), 'reject records the decision' );
	$ok( count( array_filter( $mails, fn( $x ) => $x['to'] === get_userdata( $b )->user_email ) ) === 1, 'applicant told by e-mail' );
	$rej = array_values( array_filter( $mails, fn( $x ) => $x['to'] === get_userdata( $b )->user_email ) );
	$ok( isset( $rej[0] ) && str_contains( $rej[0]['message'], 'Please contact us at sales@qtinet.com for product availability' ) && ! str_contains( $rej[0]['message'], 'If you have questions' ), 'rejection e-mail uses the 2.2.1 wording' );

	// ── 10. removing a reviewer stops their links; SAP down = typed price list
	$c  = $applicant( 'removed' );
	$lc = $params( EmailReview::link( $c, 'rep2@example.invalid' ) );
	update_option( EmailReview::OPTION_REVIEWERS, 'rep.one@example.invalid' );
	[ $st ] = $review->handle( $lc, false );
	$ok( $st === 403, 'link of a removed reviewer refused' );
	update_option( EmailReview::OPTION_REVIEWERS, "rep.one@example.invalid\nrep2@example.invalid" );
	delete_transient( 'quest_sap_pricelists' );
	add_filter( 'pre_http_request', fn() => new WP_Error( 'test', 'SAP down (test)' ), 1 );
	[ , $html ] = $review->handle( $lc, false );
	$ok( str_contains( $html, 'type the name exactly as in SAP' ) && str_contains( $html, 'type="text" name="price_list"' ), 'SAP unreachable: price list can be typed' );
	update_option( EmailReview::OPTION_DEFAULT, 'DISTRIBUTOR NET' );
	[ , $html ] = $review->handle( $lc, false );
	$ok( str_contains( $html, 'value="DISTRIBUTOR NET"' ), 'SAP unreachable: the default is prefilled in the typed field' );
	delete_option( EmailReview::OPTION_DEFAULT );
	$post( $lc, [ 'decision' => 'approve', 'price_list' => 'TYPED-LIST' ] );
	$ok( get_user_meta( $c, 'price_list', true ) === 'TYPED-LIST' && get_user_meta( $c, 'quest_account_status', true ) === 'approved', 'approve with a typed list when SAP is down' );

	// ── 11. expired link
	$d  = $applicant( 'expired' );
	$ld = $params( EmailReview::link( $d, 'rep.one@example.invalid' ) );
	$ld['x'] = time() - 10; // re-sign is impossible from outside: an old link simply fails
	[ $st ] = $review->handle( $ld, false );
	$ok( $st === 403, 'expired link refused' );

	// ── 12. weekly reminder
	$old   = $applicant( 'waiting', 4 );
	$new   = $applicant( 'fresh', 1 );
	delete_option( EmailReview::OPTION_LAST_REM );
	$mails = [];
	$review->send_reminder();
	$body = $mails[0]['message'] ?? '';
	$ok( count( $mails ) === 2, 'reminder: one e-mail per reviewer' );
	$ok( str_contains( $body, '>Review WRN Test waiting</a>' ), 'reminder: one button per application, named after the company' );
	$ok( str_contains( $body, 'WRN Test waiting' ) && ! str_contains( $body, 'WRN Test fresh' ), 'reminder lists only applications waiting 3+ days' . ( str_contains( $body, 'WRN Test waiting' ) ? '' : ' [waiting missing]' ) . ( str_contains( $body, 'WRN Test fresh' ) ? ' [fresh listed]' : '' ) );
	$ok( ! str_contains( $body, 'WRN Test off' ) && ! str_contains( $body, 'WRN Test reject' ), 'reminder skips decided applications' );
	preg_match_all( '#quest_review=(\d+)#', html_entity_decode( $body ), $ids );   // HTML mail repeats each link (href + text)
	$listed = count( array_unique( $ids[1] ) );
	$ok( $listed >= 1 && $listed <= EmailReview::REMIND_LIST_MAX, "reminder lists at most " . EmailReview::REMIND_LIST_MAX . " (listed $listed)" );
	$ok( $listed < EmailReview::REMIND_LIST_MAX || str_contains( $body, 'more (older)' ), 'a longer queue says how many more and links the full list' );
	$mails = [];
	$review->send_reminder();
	$ok( $mails === [], 'no second reminder within the week' );
	delete_option( EmailReview::OPTION_LAST_REM );
	delete_option( EmailReview::OPTION_REVIEWERS );
	$review->send_reminder();
	$ok( $mails === [], 'no reminder when no reviewers are set' );
	$ok( (bool) wp_next_scheduled( EmailReview::CRON_HOOK ), 'reminder is scheduled daily' );

	// ── 13. registration path: notification address not a reviewer → keeps the old e-mail too
	update_option( EmailReview::OPTION_REVIEWERS, 'rep.one@example.invalid' );
	$ok( ! in_array( strtolower( Registration::get_notification_email() ), EmailReview::reviewers(), true ), 'office address not a reviewer: old e-mail still sent (Registration keeps it)' );
} catch ( Throwable $e ) {
	$ok( false, 'unexpected ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $made as $id ) {
		wp_delete_user( $id );
	}
	foreach ( $saved_opts as $o => $v ) {
		null === $v ? delete_option( $o ) : update_option( $o, $v );
	}
	false === $saved_lists ? delete_transient( 'quest_sap_pricelists' ) : set_transient( 'quest_sap_pricelists', $saved_lists, HOUR_IN_SECONDS );
	$left = count( get_users( [ 'search' => 'wrntest_*', 'search_columns' => [ 'user_login' ], 'fields' => 'ID' ] ) );
	echo ( $left === 0 ? 'OK   ' : 'FAIL ' ) . "cleanup: test users left = $left\n";
	$left === 0 ? $oks++ : $fails++;
}
echo "\n$oks passed, $fails failed\n";
