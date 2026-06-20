<?php

namespace QuestAsap\WooCommerce;

defined( 'ABSPATH' ) || exit;

class StockAvailability {

	public function register(): void {
		add_action( 'woocommerce_single_product_summary', [ $this, 'render' ], 25 );
	}

	public function render(): void {
		global $product;

		$sku = $product->get_sku();
		if ( ! $sku ) {
			return;
		}

		wp_enqueue_script( 'quest-asap-stock' );
		?>
		<div class="quest-stock-check" data-sku="<?php echo esc_attr( $sku ); ?>">
			<div class="quest-stock-check__form">
				<label for="quest-stock-qty"><?php esc_html_e( 'Check Availability:', 'quest-asap' ); ?></label>
				<div class="quest-stock-check__input-group">
					<input type="number" id="quest-stock-qty" min="1" value="1" class="quest-stock-check__input">
					<button type="button" class="quest-stock-check__btn"><?php esc_html_e( 'Check Stock', 'quest-asap' ); ?></button>
				</div>
			</div>
			<div class="quest-stock-check__result" hidden></div>
		</div>
		<?php
	}
}
