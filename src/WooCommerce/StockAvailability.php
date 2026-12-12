<?php

namespace QuestAsap\WooCommerce;

defined( 'ABSPATH' ) || exit;

class StockAvailability {

	public function register(): void {
		add_action( 'woocommerce_single_product_summary', [ $this, 'render' ], 25 );
		add_action( 'wp_footer', [ $this, 'render_modal' ] );
	}

	public function render(): void {
		if ( ! self::can_check() ) {
			return;
		}

		global $product;
		$sku = $product->get_sku();
		// Variable products have no parent SKU: the button stays hidden until an option is picked in the dropdown
		$variable = ! $sku && $product->is_type( 'variable' );
		if ( ! $sku && ! $variable ) {
			return;
		}

		wp_enqueue_script( 'quest-asap-stock' );
		?>
		<div class="quest-stock-trigger<?php echo $variable ? ' js-stock-variation' : ''; ?>"<?php echo $variable ? ' hidden' : ''; ?>>
			<button type="button" class="quest-stock-trigger__btn js-stock-modal-open" data-sku="<?php echo esc_attr( $sku ); ?>" data-product="<?php echo esc_attr( $product->get_name() ); ?>">
				<span class="quest-stock-trigger__icon">
					<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
				</span>
				<?php esc_html_e( 'Check Availability', 'quest-asap' ); ?>
			</button>
		</div>
		<?php
	}

	public function render_modal(): void {
		if ( ! self::can_check() ) {
			return;
		}
		if ( ! is_product() ) {
			return;
		}
		?>
		<div class="quest-stock-modal" id="quest-stock-modal" hidden>
			<div class="quest-stock-modal__backdrop js-stock-modal-close"></div>
			<div class="quest-stock-modal__dialog" role="dialog" aria-label="<?php esc_attr_e( 'Check Availability', 'quest-asap' ); ?>">
				<div class="quest-stock-modal__header">
					<h3 class="quest-stock-modal__title"><?php esc_html_e( 'Check Availability', 'quest-asap' ); ?></h3>
					<button type="button" class="quest-stock-modal__close js-stock-modal-close" aria-label="<?php esc_attr_e( 'Close', 'quest-asap' ); ?>">&times;</button>
				</div>
				<div class="quest-stock-modal__body">
					<div class="quest-stock-modal__product">
						<span class="quest-stock-modal__product-name" id="quest-stock-product-name"></span>
						<span class="quest-stock-modal__product-sku" id="quest-stock-product-sku"></span>
					</div>
					<div class="quest-stock-modal__form">
						<label for="quest-stock-modal-qty"><?php esc_html_e( 'Quantity Needed', 'quest-asap' ); ?></label>
						<input type="number" id="quest-stock-modal-qty" min="1" value="1" class="quest-stock-modal__input">
						<button type="button" id="quest-stock-modal-check" class="qt-btn qt-btn--primary qt-btn--block">
							<?php esc_html_e( 'Check Stock', 'quest-asap' ); ?>
						</button>
					</div>
					<div class="quest-stock-modal__result" id="quest-stock-modal-result" hidden>
						<div class="quest-stock-modal__result-icon" id="quest-stock-result-icon"></div>
						<div class="quest-stock-modal__result-text" id="quest-stock-result-text"></div>
						<div class="quest-stock-modal__result-msg" id="quest-stock-result-msg"></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	// Dealers and admins only; also used by the theme's options table and the stock AJAX handler
	public static function can_check(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user = wp_get_current_user();
		return in_array( 'quest_dealer', (array) $user->roles, true )
			|| in_array( 'administrator', (array) $user->roles, true );
	}
}
