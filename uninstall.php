<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'qsap_ip' );
delete_option( 'qsap_port' );
delete_option( 'qsap_key' );
delete_option( 'quest_asap_notification_email' );

remove_role( 'quest_pending' );
remove_role( 'quest_dealer' );

global $wpdb;
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_quest_sap_%' OR option_name LIKE '_transient_timeout_quest_sap_%'"
);
