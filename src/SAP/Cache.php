<?php

namespace QuestAsap\SAP;

defined( 'ABSPATH' ) || exit;

class Cache {

	private const PRICE_TTL      = 300;    // 5 minutes
	private const PRICE_LIST_TTL = 3600;   // 1 hour

	public static function get_price( string $sku, string $price_list ): array|false {
		$key = self::price_key( $sku, $price_list );
		$val = get_transient( $key );
		return is_array( $val ) ? $val : false;
	}

	public static function set_price( string $sku, string $price_list, array $data ): void {
		set_transient( self::price_key( $sku, $price_list ), $data, self::PRICE_TTL );
	}

	public static function get_price_lists(): array|false {
		$val = get_transient( 'quest_sap_pricelists' );
		return is_array( $val ) ? $val : false;
	}

	public static function set_price_lists( array $lists ): void {
		set_transient( 'quest_sap_pricelists', $lists, self::PRICE_LIST_TTL );
	}

	public static function get_saved_price( string $sku, string $price_list ): array|false {
		$key = self::saved_price_key( $sku, $price_list );
		$val = get_option( $key );
		return is_array( $val ) ? $val : false;
	}

	public static function save_price( string $sku, string $price_list, array $data ): void {
		$data['cached_at'] = time();
		update_option( self::saved_price_key( $sku, $price_list ), $data, false );
	}

	public static function flush(): void {
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_quest_sap_%' OR option_name LIKE '_transient_timeout_quest_sap_%'"
		);
	}

	private static function price_key( string $sku, string $price_list ): string {
		return 'quest_sap_price_' . md5( $sku . '_' . $price_list );
	}

	private static function saved_price_key( string $sku, string $price_list ): string {
		return 'quest_sap_saved_' . md5( $sku . '_' . $price_list );
	}
}
