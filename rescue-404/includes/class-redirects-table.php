<?php
/**
 * Table of redirects.
 *
 * @package Rescue404
 */

namespace Rescue404;

final class Redirects_Table extends \WP_List_Table {

	const PER_PAGE = 20;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'rescue_redirect',
				'plural'   => 'rescue_redirects',
				'screen'   => 'tools_page_rescue-404',
			)
		);
	}

	public function nonce_name(): string {
		return $this->_args['plural'];
	}

	public function get_columns() {
		return array(
			'cb'     => '<input type="checkbox">',
			'path'   => __( 'Broken address', 'rescue-404' ),
			'target' => __( 'Goes to', 'rescue-404' ),
			'hits'   => __( 'Visits rescued', 'rescue-404' ),
		);
	}

	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'rescue-404' ) );
	}

	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'path' );
		$this->items           = Store::redirects( self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		$this->set_pagination_args(
			array(
				'total_items' => (int) Store::totals()->redirects,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No redirects yet.', 'rescue-404' );
	}

	protected function column_cb( $item ) {
		/* translators: %s: address. */
		$label = sprintf( __( 'Select %s', 'rescue-404' ), $item->path );
		return sprintf( '<input type="checkbox" name="item[]" value="%d" aria-label="%s">', $item->id, esc_attr( $label ) );
	}

	protected function column_path( $item ) {
		$delete = wp_nonce_url(
			Admin::url(
				array(
					'tab'    => 'redirects',
					'action' => 'delete',
					'item'   => $item->id,
				)
			),
			'bulk-' . $this->nonce_name()
		);
		return '<strong style="overflow-wrap:anywhere">' . esc_html( $item->path ) . '</strong>'
			. $this->row_actions( array( 'delete' => '<a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'rescue-404' ) . '</a>' ) );
	}

	protected function column_target( $item ) {
		$url = '/' === $item->target[0] ? home_url( $item->target ) : $item->target;
		return '<a style="overflow-wrap:anywhere" href="' . esc_url( $url ) . '">' . esc_html( $item->target ) . '</a>';
	}

	protected function column_hits( $item ) {
		return esc_html( number_format_i18n( $item->hits ) );
	}
}
