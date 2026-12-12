<?php

namespace QuestAsap\SAP;

defined( 'ABSPATH' ) || exit;

class Client {

	private const DOWN_FLAG     = 'quest_asap_sap_down';
	private const DOWN_COOLDOWN = 5 * MINUTE_IN_SECONDS;

	private string $ip;
	private string $port;
	private string $key;

	public function __construct() {
		$this->ip   = get_option( 'qsap_ip', '' );
		$this->port = get_option( 'qsap_port', '' );
		$this->key  = get_option( 'qsap_key', '' );
	}

	public function is_configured(): bool {
		return $this->ip !== '' && $this->port !== '' && $this->key !== '';
	}

	public function get_price( string $sku, string $price_list ): array|\WP_Error {
		$sku        = $this->sanitize_sku( $sku );
		$price_list = sanitize_text_field( $price_list );

		if ( ! $sku || ! $price_list ) {
			return new \WP_Error( 'invalid_input', 'SKU and price list are required.' );
		}

		$cached = Cache::get_price( $sku, $price_list );
		if ( $cached !== false ) {
			return $cached;
		}

		$data = $this->request( $sku, 'ALL', $price_list );

		if ( is_wp_error( $data ) ) {
			$saved = Cache::get_saved_price( $sku, $price_list );
			if ( $saved !== false && ! empty( $saved['found'] ) ) {
				$saved['cached'] = true;
				return $saved;
			}
			return $data;
		}

		$result = [
			'price'     => 0,
			'formatted' => '',
			'found'     => false,
		];

		if ( ! empty( $data ) && isset( $data[0] ) ) {
			$item               = (array) $data[0];
			$price              = floatval( $item['CustomerPrice'] ?? 0 );
			$result['price']    = $price;
			$result['formatted'] = $price > 0 ? '$' . number_format( $price, 2 ) : '';
			$result['found']    = $price > 0;
		}

		Cache::set_price( $sku, $price_list, $result );

		if ( $result['found'] ) {
			Cache::save_price( $sku, $price_list, $result );
		}

		return $result;
	}

	public function get_stock( string $sku ): array|\WP_Error {
		$sku = $this->sanitize_sku( $sku );

		if ( ! $sku ) {
			return new \WP_Error( 'invalid_input', 'SKU is required.' );
		}

		$data = $this->request( $sku, 'ALL', 'ALL' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$stock = 0;
		if ( ! empty( $data ) && isset( $data[0] ) ) {
			$item  = (array) $data[0];
			$stock = intval( $item['Stock_50'] ?? 0 );
		}

		return [ 'stock' => $stock ];
	}

	public function get_all_price_lists(): array|\WP_Error {
		$cached = Cache::get_price_lists();
		if ( $cached !== false ) {
			return $cached;
		}

		$data = $this->request( 'ALL', 'ALL', 'ALL' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$lists = [];
		foreach ( $data as $item ) {
			$item = (array) $item;
			$company = $item['Company'] ?? '';
			$list    = $item['CustomerPriceList'] ?? '';
			if ( $list && $company === 'QUEST MANUFACTURING' && ! in_array( $list, $lists, true ) ) {
				$lists[] = $list;
			}
		}

		sort( $lists );
		Cache::set_price_lists( $lists );

		return $lists;
	}

	public function test_connection(): bool|\WP_Error {
		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'not_configured', 'SAP connection is not configured.' );
		}

		$url = $this->build_url( 'ALL', 'ALL', 'ALL' );

		$response = wp_remote_get( $url, [
			'timeout'   => 15,
			'sslverify' => false,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code !== 200 ) {
			return new \WP_Error( 'http_error', 'SAP returned HTTP ' . $code );
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body );
		if ( $data === null ) {
			return new \WP_Error( 'parse_error', 'Invalid response from SAP.' );
		}

		delete_transient( self::DOWN_FLAG );

		return true;
	}

	private function request( string $itemcode, string $cardcode, string $pricelist ): array|\WP_Error {
		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'not_configured', 'SAP connection is not configured.' );
		}

		// Fail fast: after a connection failure, skip SAP calls for a few minutes instead of waiting on each timeout
		if ( get_transient( self::DOWN_FLAG ) ) {
			return new \WP_Error( 'sap_unreachable', 'SAP is unreachable, retrying after cooldown.' );
		}

		$url = $this->build_url( $itemcode, $cardcode, $pricelist );

		$response = wp_remote_get( $url, [
			'timeout'   => 10,
			'sslverify' => false,
		] );

		if ( is_wp_error( $response ) ) {
			set_transient( self::DOWN_FLAG, 1, self::DOWN_COOLDOWN );
			error_log( 'Quest ASAP: SAP request failed, pausing SAP calls for ' . self::DOWN_COOLDOWN . 's. ' . $response->get_error_message() );
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code !== 200 ) {
			return new \WP_Error( 'http_error', 'SAP returned HTTP ' . $code );
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body );

		if ( $data === null ) {
			return new \WP_Error( 'parse_error', 'Invalid JSON from SAP.' );
		}

		return is_array( $data ) ? $data : [ $data ];
	}

	private function build_url( string $itemcode, string $cardcode, string $pricelist ): string {
		return sprintf(
			'https://%s:%s/ItemService.svc/getItems?key=%s&itemcode=%s&cardcode=%s&customerpricelist=%s',
			$this->ip,
			$this->port,
			urlencode( $this->key ),
			urlencode( $itemcode ),
			urlencode( $cardcode ),
			urlencode( $pricelist )
		);
	}

	private function sanitize_sku( string $sku ): string {
		return preg_replace( '/[^A-Za-z0-9\-_.]/', '', $sku );
	}
}
