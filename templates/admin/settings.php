<?php defined( 'ABSPATH' ) || exit; ?>

<div class="wrap quest-sap-settings">
	<h1><?php esc_html_e( 'Quest SAP Settings', 'quest-asap' ); ?></h1>

	<form method="post" action="options.php">
		<?php settings_fields( 'quest_sap_settings' ); ?>

		<h2><?php esc_html_e( 'SAP Connection', 'quest-asap' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><label for="qsap_ip"><?php esc_html_e( 'Server IP', 'quest-asap' ); ?></label></th>
				<td><input type="text" id="qsap_ip" name="qsap_ip" value="<?php echo esc_attr( get_option( 'qsap_ip' ) ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qsap_port"><?php esc_html_e( 'Port', 'quest-asap' ); ?></label></th>
				<td><input type="number" id="qsap_port" name="qsap_port" value="<?php echo esc_attr( get_option( 'qsap_port' ) ); ?>" class="small-text"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qsap_key"><?php esc_html_e( 'API Key', 'quest-asap' ); ?></label></th>
				<td><input type="password" id="qsap_key" name="qsap_key" value="<?php echo esc_attr( get_option( 'qsap_key' ) ); ?>" class="regular-text" autocomplete="off"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Connection Test', 'quest-asap' ); ?></th>
				<td>
					<button type="button" id="quest-sap-test" class="button button-secondary"><?php esc_html_e( 'Test Connection', 'quest-asap' ); ?></button>
					<span id="quest-sap-test-result" style="margin-left:10px;"></span>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Notifications', 'quest-asap' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><label for="quest_asap_notification_email"><?php esc_html_e( 'Notification Email', 'quest-asap' ); ?></label></th>
				<td>
					<input type="email" id="quest_asap_notification_email" name="quest_asap_notification_email" value="<?php echo esc_attr( get_option( 'quest_asap_notification_email' ) ); ?>" class="regular-text">
					<p class="description"><?php printf( esc_html__( 'Receives dealer application notifications. Defaults to %s if empty.', 'quest-asap' ), esc_html( get_option( 'admin_email' ) ) ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="quest_asap_reviewer_emails"><?php esc_html_e( 'Dealer reviewers', 'quest-asap' ); ?></label></th>
				<td>
					<textarea id="quest_asap_reviewer_emails" name="quest_asap_reviewer_emails" rows="4" class="large-text code"><?php echo esc_textarea( (string) get_option( 'quest_asap_reviewer_emails', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One e-mail address per line (for example the sales reps). Each gets new dealer applications with a button to approve (with a price list) or reject, without logging in, plus a weekly reminder of applications waiting more than 3 days. Leave empty to keep the e-mail above only.', 'quest-asap' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="quest_asap_default_price_list"><?php esc_html_e( 'Default price list', 'quest-asap' ); ?></label></th>
				<td>
					<input type="text" id="quest_asap_default_price_list" name="quest_asap_default_price_list" value="<?php echo esc_attr( (string) get_option( 'quest_asap_default_price_list', '' ) ); ?>" class="regular-text">
					<p class="description"><?php esc_html_e( 'Preselected when a reviewer approves a new dealer (they can still pick another). Leave empty to preselect the price list whose name contains "Distributor". Type the name exactly as in SAP.', 'quest-asap' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Cache', 'quest-asap' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'SAP Price Cache', 'quest-asap' ); ?></th>
				<td>
					<button type="button" id="quest-sap-clear-cache" class="button button-secondary"><?php esc_html_e( 'Clear Cache', 'quest-asap' ); ?></button>
					<span id="quest-sap-cache-result" style="margin-left:10px;"></span>
					<p class="description"><?php esc_html_e( 'Prices are cached for 5 minutes, price lists for 1 hour.', 'quest-asap' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Settings', 'quest-asap' ) ); ?>
	</form>
</div>
