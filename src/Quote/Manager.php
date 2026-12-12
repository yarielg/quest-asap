<?php

namespace QuestAsap\Quote;

defined( 'ABSPATH' ) || exit;

class Manager {

	public function register(): void {
		add_action( 'wp_ajax_quest_add_to_quote', [ $this, 'ajax_add' ] );
		add_action( 'wp_ajax_quest_remove_from_quote', [ $this, 'ajax_remove' ] );
		add_action( 'wp_ajax_quest_submit_quote', [ $this, 'ajax_submit' ] );
		add_action( 'wp_ajax_quest_update_quote_qty', [ $this, 'ajax_update_qty' ] );

		add_action( 'init', [ $this, 'add_endpoint' ] );
		add_filter( 'woocommerce_account_menu_items', [ $this, 'add_menu_item' ], 20 );
		add_action( 'woocommerce_account_quote_endpoint', [ $this, 'render_quote_page' ] );

		add_action( 'woocommerce_single_product_summary', [ $this, 'render_quote_button' ], 31 );
		add_action( 'woocommerce_after_shop_loop_item', [ $this, 'render_loop_quote_button' ], 15 );

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	public function add_endpoint(): void {
		add_rewrite_endpoint( 'quote', EP_ROOT | EP_PAGES );
	}

	public function add_menu_item( array $items ): array {
		$user = wp_get_current_user();
		if ( in_array( 'quest_pending', (array) $user->roles, true ) ) {
			return $items;
		}

		$new = [];
		foreach ( $items as $key => $label ) {
			$new[ $key ] = $label;
			if ( $key === 'dashboard' ) {
				$count = count( self::get_items() );
				$badge = $count > 0 ? " ({$count})" : '';
				$new['quote'] = __( 'My Quote', 'quest-asap' ) . $badge;
			}
		}
		return $new;
	}

	public function enqueue(): void {
		if ( ! function_exists( 'is_woocommerce' ) ) {
			return;
		}

		if ( is_woocommerce() || is_account_page() ) {
			wp_enqueue_script(
				'quest-asap-quote',
				QUEST_ASAP_URL . 'assets/js/quote.js',
				[],
				QUEST_ASAP_VERSION,
				[ 'strategy' => 'defer', 'in_footer' => true ]
			);

			$account_url = function_exists( 'quest_account_url' ) ? quest_account_url() : home_url( '/my-account/' );
			wp_localize_script( 'quest-asap-quote', 'questQuote', [
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'quest_asap_nonce' ),
				'loginUrl' => $account_url,
				'quoteUrl' => function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'quote' ) : $account_url . 'quote/',
			] );
		}
	}

	public function render_quote_button(): void {
		global $product;
		$sku = $product->get_sku();
		if ( ! $sku ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			$login_url    = function_exists( 'quest_account_url' ) ? quest_account_url() : home_url( '/my-account/' );
			$register_url = add_query_arg( 'action', 'register', $login_url );
			?>
			<div class="quest-quote-cta">
				<p class="quest-quote-cta__text"><?php esc_html_e( 'Want pricing or a custom quote?', 'quest-asap' ); ?></p>
				<a href="<?php echo esc_url( $login_url ); ?>" class="qt-btn qt-btn--primary qt-btn--lg qt-btn--block">
					<?php esc_html_e( 'Sign In to Request a Quote', 'quest-asap' ); ?>
				</a>
				<p class="quest-quote-cta__register">
					<?php esc_html_e( "Don't have an account?", 'quest-asap' ); ?>
					<a href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Apply to become a dealer', 'quest-asap' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}

		$user = wp_get_current_user();
		if ( in_array( 'quest_pending', (array) $user->roles, true ) ) {
			return;
		}

		$in_quote = self::has_item( $product->get_id() );
		?>
		<div class="quest-quote-actions" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
			<div class="quest-quote-actions__qty">
				<label for="quest-quote-qty"><?php esc_html_e( 'Qty', 'quest-asap' ); ?></label>
				<input type="number" id="quest-quote-qty" min="1" value="1" class="quest-quote-actions__input">
			</div>
			<button type="button" class="qt-btn qt-btn--primary qt-btn--lg quest-add-to-quote" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
				<?php echo $in_quote ? esc_html__( 'Update Quote', 'quest-asap' ) : esc_html__( 'Add to Quote', 'quest-asap' ); ?>
			</button>
		</div>
		<?php if ( $in_quote ) : ?>
			<p class="quest-quote-actions__status"><?php esc_html_e( 'This product is in your quote.', 'quest-asap' ); ?>
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'quote' ) ); ?>"><?php esc_html_e( 'View Quote', 'quest-asap' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
	}

	public function render_loop_quote_button(): void {
		global $product;
		if ( ! self::can_quote() ) {
			return;
		}
		// Variable products are quoted per option from the options table on the product page
		if ( $product->is_type( 'variable' ) ) {
			?>
			<div class="quest-loop-quote">
				<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="quest-loop-quote__btn">
					<?php esc_html_e( 'Select Option', 'quest-asap' ); ?>
				</a>
			</div>
			<?php
			return;
		}
		?>
		<div class="quest-loop-quote">
			<button type="button" class="quest-loop-quote__btn quest-add-to-quote" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
				<?php esc_html_e( '+ Quote', 'quest-asap' ); ?>
			</button>
		</div>
		<?php
	}

	public function render_quote_page(): void {
		$items = self::get_items();
		get_template_part( 'template-parts/account/quote', null, [ 'items' => $items ] );
	}

	// --- AJAX handlers ---

	public function ajax_add(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		$product_id = absint( $_POST['product_id'] ?? 0 );
		$quantity   = max( 1, absint( $_POST['quantity'] ?? 1 ) );

		if ( ! $product_id ) {
			wp_send_json_error( [ 'message' => 'Invalid product.' ] );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( [ 'message' => 'Product not found.' ] );
		}
		// A variable parent has no SKU; the dealer must pick an option
		if ( $product->is_type( 'variable' ) ) {
			wp_send_json_error( [ 'message' => __( 'Please choose an option to add to your quote.', 'quest-asap' ) ] );
		}

		$items = self::get_items();
		$items[ $product_id ] = [
			'product_id' => $product_id,
			'quantity'   => $quantity,
			'added'      => current_time( 'mysql' ),
		];
		self::save_items( $items );

		wp_send_json_success( [
			'message' => sprintf( __( '%s added to your quote.', 'quest-asap' ), self::item_name( $product ) ),
			'count'   => count( $items ),
		] );
	}

	public function ajax_remove(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		$product_id = absint( $_POST['product_id'] ?? 0 );
		$items      = self::get_items();
		unset( $items[ $product_id ] );
		self::save_items( $items );

		wp_send_json_success( [
			'message' => __( 'Product removed from quote.', 'quest-asap' ),
			'count'   => count( $items ),
		] );
	}

	public function ajax_update_qty(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		$product_id = absint( $_POST['product_id'] ?? 0 );
		$quantity   = max( 1, absint( $_POST['quantity'] ?? 1 ) );

		$items = self::get_items();
		if ( isset( $items[ $product_id ] ) ) {
			$items[ $product_id ]['quantity'] = $quantity;
			self::save_items( $items );
		}

		wp_send_json_success( [ 'message' => __( 'Quantity updated.', 'quest-asap' ) ] );
	}

	public function ajax_submit(): void {
		check_ajax_referer( 'quest_asap_nonce', 'nonce' );

		$user    = wp_get_current_user();
		$items   = self::get_items();
		$notes   = sanitize_textarea_field( $_POST['notes'] ?? '' );
		$company = get_user_meta( $user->ID, 'quest_company', true );

		if ( empty( $items ) ) {
			wp_send_json_error( [ 'message' => 'Your quote is empty.' ] );
		}

		$admin_email = \QuestAsap\Dealer\Registration::get_notification_email();
		$site_name   = get_bloginfo( 'name' );

		$subject = sprintf( '[%s] Quote Request from %s', $site_name, $company ?: $user->display_name );

		$message  = "A new quote request has been submitted.\n\n";
		$message .= "Dealer: {$user->display_name}\n";
		$message .= "Company: {$company}\n";
		$message .= "Email: {$user->user_email}\n";
		$message .= "Phone: " . get_user_meta( $user->ID, 'quest_phone', true ) . "\n\n";
		$message .= "Requested Products:\n";
		$message .= str_repeat( '-', 60 ) . "\n";

		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			$message .= sprintf(
				"%-40s SKU: %-15s Qty: %d\n",
				self::item_name( $product ),
				$product->get_sku(),
				$item['quantity']
			);
		}

		$message .= str_repeat( '-', 60 ) . "\n";
		$message .= "Total items: " . count( $items ) . "\n\n";

		if ( $notes ) {
			$message .= "Notes:\n{$notes}\n\n";
		}

		$message .= "Reply to this email to contact the dealer directly.\n";

		$headers = [ 'Reply-To: ' . $user->user_email ];
		wp_mail( $admin_email, $subject, $message, $headers );

		$user_subject = sprintf( '[%s] Your Quote Request', $site_name );
		$user_msg  = "Hi {$user->first_name},\n\n";
		$user_msg .= "We have received your quote request and our team will get back to you shortly.\n\n";
		$user_msg .= "Thank you for choosing {$site_name}.\n";
		wp_mail( $user->user_email, $user_subject, $user_msg );

		self::save_items( [] );

		wp_send_json_success( [
			'message' => __( 'Your quote request has been submitted! We will contact you shortly.', 'quest-asap' ),
		] );
	}

	// --- Data helpers ---

	// "Product — Option" for variations, so the chosen option is clear in the quote page and emails
	public static function item_name( \WC_Product $product ): string {
		if ( ! $product->is_type( 'variation' ) ) {
			return $product->get_name();
		}
		$parent = wc_get_product( $product->get_parent_id() );
		$option = wc_get_formatted_variation( $product, true, false );
		$name   = $parent ? $parent->get_name() : $product->get_name();
		return $option ? $name . ' — ' . $option : $name;
	}

	// Variations usually have no image of their own; fall back to the parent's
	public static function item_image_id( \WC_Product $product ): int {
		$id = (int) $product->get_image_id();
		if ( ! $id && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$id     = $parent ? (int) $parent->get_image_id() : 0;
		}
		return $id;
	}

	// Logged-in users who are not pending approval; also used by the theme's options table
	public static function can_quote(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		return ! in_array( 'quest_pending', (array) wp_get_current_user()->roles, true );
	}

	public static function get_items(): array {
		if ( ! is_user_logged_in() ) {
			return [];
		}
		$items = get_user_meta( get_current_user_id(), 'quest_quote_items', true );
		return is_array( $items ) ? $items : [];
	}

	public static function has_item( int $product_id ): bool {
		$items = self::get_items();
		return isset( $items[ $product_id ] );
	}

	private static function save_items( array $items ): void {
		update_user_meta( get_current_user_id(), 'quest_quote_items', $items );
	}
}
