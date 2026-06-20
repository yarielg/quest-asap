<?php

namespace QuestAsap\Admin;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class DealerListTable extends \WP_List_Table {

	public function __construct() {
		parent::__construct( [
			'singular' => 'dealer',
			'plural'   => 'dealers',
			'ajax'     => false,
		] );
	}

	public function get_columns(): array {
		return [
			'name'       => __( 'Name', 'quest-asap' ),
			'company'    => __( 'Company', 'quest-asap' ),
			'email'      => __( 'Email', 'quest-asap' ),
			'phone'      => __( 'Phone', 'quest-asap' ),
			'status'     => __( 'Status', 'quest-asap' ),
			'price_list' => __( 'Price List', 'quest-asap' ),
			'registered' => __( 'Registered', 'quest-asap' ),
			'actions'    => __( 'Actions', 'quest-asap' ),
		];
	}

	public function prepare_items(): void {
		$this->_column_headers = [ $this->get_columns(), [], [] ];

		$status_filter = sanitize_text_field( $_GET['status'] ?? 'all' );

		$args = [
			'role__in' => [ 'quest_pending', 'quest_dealer' ],
			'orderby'  => 'registered',
			'order'    => 'DESC',
			'number'   => 20,
			'paged'    => $this->get_pagenum(),
		];

		if ( $status_filter !== 'all' ) {
			$args['meta_key']   = 'quest_account_status';
			$args['meta_value'] = $status_filter;
		}

		$query = new \WP_User_Query( $args );

		$this->items = $query->get_results();
		$total       = $query->get_total();

		$this->set_pagination_args( [
			'total_items' => $total,
			'per_page'    => 20,
		] );
	}

	public function column_default( $item, $column_name ): string {
		return '';
	}

	public function column_name( \WP_User $user ): string {
		return sprintf(
			'<a href="%s"><strong>%s</strong></a>',
			esc_url( get_edit_user_link( $user->ID ) ),
			esc_html( $user->display_name )
		);
	}

	public function column_company( \WP_User $user ): string {
		return esc_html( get_user_meta( $user->ID, 'quest_company', true ) ?: '—' );
	}

	public function column_email( \WP_User $user ): string {
		return '<a href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a>';
	}

	public function column_phone( \WP_User $user ): string {
		return esc_html( get_user_meta( $user->ID, 'quest_phone', true ) ?: '—' );
	}

	public function column_status( \WP_User $user ): string {
		$status = get_user_meta( $user->ID, 'quest_account_status', true );
		$labels = [
			'pending'  => '<span class="quest-status quest-status--pending">Pending</span>',
			'approved' => '<span class="quest-status quest-status--approved">Approved</span>',
			'rejected' => '<span class="quest-status quest-status--rejected">Rejected</span>',
		];
		return $labels[ $status ] ?? esc_html( $status );
	}

	public function column_price_list( \WP_User $user ): string {
		return esc_html( get_user_meta( $user->ID, 'price_list', true ) ?: '—' );
	}

	public function column_registered( \WP_User $user ): string {
		$date = get_user_meta( $user->ID, 'quest_registered_date', true );
		return $date ? esc_html( date_i18n( 'M j, Y', strtotime( $date ) ) ) : '—';
	}

	public function column_actions( \WP_User $user ): string {
		$status = get_user_meta( $user->ID, 'quest_account_status', true );
		$nonce  = wp_create_nonce( 'quest_asap_nonce' );
		$html   = '';

		if ( $status === 'pending' ) {
			$html .= sprintf(
				'<button type="button" class="button button-primary button-small quest-dealer-action" data-action="approve" data-user="%d" data-nonce="%s">%s</button> ',
				$user->ID,
				esc_attr( $nonce ),
				esc_html__( 'Approve', 'quest-asap' )
			);
			$html .= sprintf(
				'<button type="button" class="button button-small quest-dealer-action" data-action="reject" data-user="%d" data-nonce="%s">%s</button>',
				$user->ID,
				esc_attr( $nonce ),
				esc_html__( 'Reject', 'quest-asap' )
			);
		} elseif ( $status === 'approved' ) {
			$html .= '<span class="quest-status--active-text">' . esc_html__( 'Active', 'quest-asap' ) . '</span>';
		}

		$html .= sprintf(
			' <a href="%s" class="button button-small">%s</a>',
			esc_url( get_edit_user_link( $user->ID ) ),
			esc_html__( 'Edit', 'quest-asap' )
		);

		return $html;
	}

	protected function get_views(): array {
		$current = sanitize_text_field( $_GET['status'] ?? 'all' );
		$base    = admin_url( 'admin.php?page=quest-sap-dealers' );

		$counts = [
			'all'      => count( get_users( [ 'role__in' => [ 'quest_pending', 'quest_dealer' ], 'number' => 0 ] ) ),
			'pending'  => count( get_users( [ 'role' => 'quest_pending', 'number' => 0 ] ) ),
			'approved' => count( get_users( [ 'meta_key' => 'quest_account_status', 'meta_value' => 'approved', 'number' => 0 ] ) ),
		];

		$views = [];
		foreach ( $counts as $key => $count ) {
			$class = $current === $key ? ' class="current"' : '';
			$url   = $key === 'all' ? $base : add_query_arg( 'status', $key, $base );
			$label = ucfirst( $key );
			$views[ $key ] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $url ), $class, $label, $count );
		}

		return $views;
	}
}
