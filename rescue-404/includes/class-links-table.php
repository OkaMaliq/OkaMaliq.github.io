<?php
/**
 * Table of broken links.
 *
 * @package Rescue404
 */

namespace Rescue404;

final class Links_Table extends \WP_List_Table {

	const PER_PAGE = 20;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'rescue_link',
				'plural'   => 'rescue_links',
				'screen'   => 'tools_page_rescue-404',
			)
		);
	}

	public function nonce_name(): string {
		return $this->_args['plural'];
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'path'       => __( 'Broken address', 'rescue-404' ),
			'suggestion' => __( 'Suggested page', 'rescue-404' ),
			'hits'       => __( 'Visits', 'rescue-404' ),
			'referrer'   => __( 'Linked from', 'rescue-404' ),
			'last_seen'  => __( 'Last visit', 'rescue-404' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'hits'      => array( 'hits', true ),
			'last_seen' => array( 'last_seen', true ),
		);
	}

	protected function get_bulk_actions() {
		return array(
			'accept'  => __( 'Redirect to suggested page', 'rescue-404' ),
			'dismiss' => __( 'Dismiss', 'rescue-404' ),
		);
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification -- Sorting only.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'hits';
		$order   = isset( $_GET['order'] ) ? sanitize_key( $_GET['order'] ) : 'desc';
		// phpcs:enable
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'path' );
		$this->items           = Store::links( $orderby, $order, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		$this->set_pagination_args(
			array(
				'total_items' => (int) Store::totals()->links,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No broken links yet. They appear here when a visitor hits a missing page.', 'rescue-404' );
	}

	private function action_url( string $action, object $item ): string {
		return wp_nonce_url(
			Admin::url(
				array(
					'action' => $action,
					'item'   => $item->id,
				)
			),
			'bulk-' . $this->nonce_name()
		);
	}

	protected function column_cb( $item ) {
		/* translators: %s: address. */
		$label = sprintf( __( 'Select %s', 'rescue-404' ), $item->path );
		return sprintf( '<input type="checkbox" name="item[]" value="%d" aria-label="%s">', $item->id, esc_attr( $label ) );
	}

	protected function column_path( $item ) {
		$choose = Admin::url(
			array(
				'tab'  => 'redirects',
				'from' => rawurlencode( $item->path ),
			)
		);
		return '<strong style="overflow-wrap:anywhere">' . esc_html( $item->path ) . '</strong>' . $this->row_actions(
			array(
				'choose'  => '<a href="' . esc_url( $choose ) . '">' . esc_html__( 'Choose a page', 'rescue-404' ) . '</a>',
				'dismiss' => '<a href="' . esc_url( $this->action_url( 'dismiss', $item ) ) . '">' . esc_html__( 'Dismiss', 'rescue-404' ) . '</a>',
			)
		);
	}

	protected function column_suggestion( $item ) {
		$post_id = Store::suggest( $item->path );
		if ( ! $post_id ) {
			return '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'None found', 'rescue-404' ) . '</span>';
		}
		return sprintf(
			'<a href="%s">%s</a><br><a class="button button-small button-primary" style="margin-top:4px" href="%s">%s</a>',
			esc_url( get_permalink( $post_id ) ),
			esc_html( get_the_title( $post_id ) ),
			esc_url( $this->action_url( 'accept', $item ) ),
			esc_html__( 'Redirect here', 'rescue-404' )
		);
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'hits':
				return esc_html( number_format_i18n( $item->hits ) );
			case 'referrer':
				return '' === $item->referrer ? '—' : '<span style="overflow-wrap:anywhere">' . esc_html( $item->referrer ) . '</span>';
			case 'last_seen':
				/* translators: %s: time, such as "5 minutes". */
				return esc_html( sprintf( __( '%s ago', 'rescue-404' ), human_time_diff( strtotime( $item->last_seen . ' UTC' ) ) ) );
		}
		return '';
	}
}
