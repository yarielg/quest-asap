<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'qsap_ip' );
delete_option( 'qsap_port' );
delete_option( 'qsap_key' );
delete_option( 'quest_asap_notification_email' );

remove_role( 'quest_pending' );
remove_role( 'quest_dealer' );

<<<<<<< HEAD
global $wpdb;
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_quest_sap_%' OR option_name LIKE '_transient_timeout_quest_sap_%'"
);
=======

//option 2 old school
/*global $wpdb;
$wpdb->query( "DELETE FROM wp_posts WHERE post_type='book'" );
$wpdb->query( "DELETE FROM wp_postmeta WHERE post_id NOT IN (SELECT id FROM wp_posts)" );
$wpdb->query( "DELETE FROM wp_term_relationships WHERE object_id NOT IN (SELECT id FROM wp_posts)" );*/
>>>>>>> 2d7aa6947809396884a3b397465e7fcea976cc2f
