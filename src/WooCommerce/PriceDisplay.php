<?php

namespace QuestAsap\WooCommerce;

defined( 'ABSPATH' ) || exit;

use QuestAsap\SAP\Client;

class PriceDisplay {

	private Client $sap;
	private bool $has_price_placeholders = false;

	public function __construct( Client $sap ) {
		$this->sap = $sap;
	}

	public function register(): void {
		add_filter( 'woocommerce_get_price_html', [ $this, 'filter_price_html' ], 98, 2 );
		add_action( 'wp_footer', [ $this, 'maybe_enqueue_price_js' ] );
	}

	public function filter_price_html( string $price_html, \WC_Product $product ): string {
		$sku          = $product->get_sku();
		$logged_in    = is_user_logged_in();
		$catalog_mode = function_exists( 'quest_is_catalog_mode' ) && quest_is_catalog_mode();

		if ( ! $logged_in ) {
			if ( $catalog_mode ) {
				return '';
			}
			$url = function_exists( 'quest_account_url' ) ? quest_account_url() : home_url( '/my-account/' );
			return '<a href="' . esc_url( $url ) . '" class="quest-login-price">' . esc_html__( 'Login for Pricing', 'quest-asap' ) . '</a>';
		}

		$user = wp_get_current_user();

		if ( in_array( 'quest_pending', (array) $user->roles, true ) ) {
			return '<span class="quest-pending-price">' . esc_html__( 'Account Under Review', 'quest-asap' ) . '</span>';
		}

		$is_dealer = in_array( 'quest_dealer', (array) $user->roles, true )
			|| in_array( 'administrator', (array) $user->roles, true );

		if ( ! $is_dealer ) {
			return $catalog_mode ? '' : $price_html;
		}

		// Dealer with price list — only show SAP price on single product page
		if ( ! is_product() ) {
			return '';
		}

		$price_list = get_user_meta( $user->ID, 'price_list', true );

		if ( ! $price_list ) {
			$contact = home_url( '/contact-us/' );
			return '<a href="' . esc_url( $contact ) . '" class="quest-contact-price">' . esc_html__( 'Contact Us for Pricing', 'quest-asap' ) . '</a>';
		}

		// Options carry the SKUs; their prices show in the theme's options table
		if ( ! $sku && $product->is_type( 'variable' ) ) {
			return '';
		}

		if ( ! $sku ) {
			return '<span class="quest-no-sku">' . esc_html__( 'Price unavailable', 'quest-asap' ) . '</span>';
		}

		$this->has_price_placeholders = true;

		$contact = home_url( '/contact-us/' );

		return '<span class="quest-price" data-sku="' . esc_attr( $sku ) . '" data-contact="' . esc_attr( $contact ) . '">'
			. '<span class="quest-price__loading">' . esc_html__( 'Fetching Price', 'quest-asap' ) . '<span class="quest-price__dots"></span></span>'
			. '</span>';
	}

	public function maybe_enqueue_price_js(): void {
		if ( $this->has_price_placeholders ) {
			wp_enqueue_script( 'quest-asap-price' );
		}
	}
}
