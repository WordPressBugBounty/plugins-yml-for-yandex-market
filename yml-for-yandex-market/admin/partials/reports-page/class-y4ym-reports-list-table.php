<?php defined( 'WPINC' ) || exit;

/**
 * The list of the offers of a feed: what every product gave to the feed, why it was skipped and what went wrong.
 *
 * @link       https://icopydoc.ru
 * @since      5.14.0
 * @version    5.14.0 (15-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page
 */

/**
 * The list of the offers of a feed (the data comes from `Y4YM_Reports`).
 *
 * One row is one offer: a simple product or a variation.
 *
 * @since      5.14.0
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class Y4YM_Reports_List_Table extends WP_List_Table {

	/**
	 * How many rows are shown per page.
	 * @var int
	 */
	protected $per_page = 50;

	/**
	 * The feed the list is shown for.
	 * @var string
	 */
	protected $feed_id = '';

	/**
	 * Constructor.
	 *
	 * @param string $feed_id
	 */
	public function __construct( $feed_id ) {

		parent::__construct( [
			'plural' => 'y4ym_reports',
			'singular' => 'y4ym_report',
			'ajax' => false,
			'screen' => null
		] );
		$this->feed_id = (string) $feed_id;

	}

	/**
	 * The columns of the table.
	 *
	 * @return array
	 */
	public function get_columns() {

		return [
			'col_product' => __( 'Product', 'yml-for-yandex-market' ),
			'col_result' => __( 'Result', 'yml-for-yandex-market' ),
			'col_built_at' => __( 'Checked', 'yml-for-yandex-market' )
		];

	}

	/**
	 * The links "All / In the feed / Skipped / Errors" above the table.
	 *
	 * @return array
	 */
	protected function get_views() {

		$counts = Y4YM_Reports::counts( $this->feed_id );
		$current = $this->get_state_value();
		$views = [];
		foreach ( [
			'' => [ __( 'All', 'yml-for-yandex-market' ), array_sum( $counts ) ],
			Y4YM_Reports::STATE_EXPORTED => [ __( 'In the feed', 'yml-for-yandex-market' ), $counts[ Y4YM_Reports::STATE_EXPORTED ] ],
			Y4YM_Reports::STATE_SKIPPED => [ __( 'Skipped', 'yml-for-yandex-market' ), $counts[ Y4YM_Reports::STATE_SKIPPED ] ],
			Y4YM_Reports::STATE_ERROR => [ __( 'Errors', 'yml-for-yandex-market' ), $counts[ Y4YM_Reports::STATE_ERROR ] ]
		] as $state => $view ) {
			if ( Y4YM_Reports::STATE_ERROR === $state && 0 === $view[1] && $current !== $state ) {
				continue; // ошибок нет - ссылку не показываем
			}
			$views[ '' === $state ? 'all' : $state ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $this->get_page_url( [ 'state' => $state, 'y4ym_reason' => '', 'paged' => '' ] ) ),
				$current === $state ? ' class="current" aria-current="page"' : '',
				esc_html( $view[0] ),
				esc_html( number_format_i18n( $view[1] ) )
			);
		}
		return $views;

	}

	/**
	 * The search and the filter by the reason above the table.
	 *
	 * @param string $which `top` or `bottom`.
	 *
	 * @return void
	 */
	protected function extra_tablenav( $which ) {

		if ( 'top' !== $which ) {
			return;
		}
		// у предложений, попавших в фид, причин нет
		$reasons = Y4YM_Reports::STATE_EXPORTED === $this->get_state_value()
			? []
			: Y4YM_Reports::top_reasons( $this->feed_id, 30, $this->get_state_value() );
		$current_reason = $this->get_reason_value();

		echo '<div class="alignleft actions">';
		if ( [] !== $reasons ) {
			echo '<select name="y4ym_reason" style="max-width:360px;">';
			printf( '<option value="">%s</option>', esc_html__( 'Any reason', 'yml-for-yandex-market' ) );
			foreach ( $reasons as $reason => $count ) {
				printf(
					'<option value="%1$s" %2$s>%3$s (%4$s)</option>',
					esc_attr( $reason ),
					selected( $current_reason, $reason, false ),
					esc_html( $reason ),
					esc_html( number_format_i18n( $count ) )
				);
			}
			echo '</select>';
		}
		printf(
			'<input type="search" name="y4ym_search" value="%1$s" placeholder="%2$s" />',
			esc_attr( $this->get_search_value() ),
			esc_attr__( 'Product, ID or text of the reason', 'yml-for-yandex-market' )
		);
		printf( '<input type="submit" class="button" value="%s" />', esc_attr__( 'Filter', 'yml-for-yandex-market' ) );
		echo '</div>';

	}

	/**
	 * Prepares the rows of the table.
	 *
	 * @return void
	 */
	public function prepare_items() {

		$this->_column_headers = [ $this->get_columns(), [], [] ];
		$result = Y4YM_Reports::query( [
			'feed_id' => $this->feed_id,
			'state' => $this->get_state_value(),
			'reason' => $this->get_reason_value(),
			'search' => $this->get_search_value(),
			'page' => $this->get_pagenum(),
			'per_page' => $this->per_page
		] );
		$this->items = $result['rows'];
		$this->set_pagination_args( [
			'total_items' => $result['total'],
			'per_page' => $this->per_page
		] );

		// одним запросом подгружаем все товары страницы, а не по запросу на строку
		$ids = [];
		foreach ( $this->items as $row ) {
			$ids[] = $row['product_id'];
			$ids[] = $row['offer_id'];
		}
		if ( [] !== $ids ) {
			_prime_post_caches( array_unique( array_filter( $ids ) ), false, true );
		}

	}

	/**
	 * Column: the product (and the variation).
	 *
	 * @param array $item
	 *
	 * @return string
	 */
	public function column_col_product( $item ) {

		$product = wc_get_product( $item['offer_id'] );
		if ( ! $product ) {
			return sprintf(
				'<span style="color:#8c8f94;">%s #%d</span>',
				esc_html__( 'Deleted product', 'yml-for-yandex-market' ),
				$item['offer_id']
			);
		}
		$name = wp_strip_all_tags( $product->get_name() );
		$edit_url = get_edit_post_link( $item['product_id'] );
		$output = $edit_url
			? sprintf( '<strong><a href="%1$s">%2$s</a></strong>', esc_url( $edit_url ), esc_html( $name ) )
			: sprintf( '<strong>%s</strong>', esc_html( $name ) );

		$details = [ 'ID: ' . $item['product_id'] ];
		if ( $item['offer_id'] !== $item['product_id'] ) {
			$details[] = sprintf( '%s: %d', __( 'variation', 'yml-for-yandex-market' ), $item['offer_id'] );
		}
		if ( '' !== $product->get_sku() ) {
			$details[] = sprintf( '%s: %s', __( 'SKU', 'yml-for-yandex-market' ), $product->get_sku() );
		}
		$output .= sprintf( '<br /><span style="color:#646970;">%s</span>', esc_html( implode( ', ', $details ) ) );
		return $output;

	}

	/**
	 * Column: in the feed, skipped or failed, and why.
	 *
	 * @param array $item
	 *
	 * @return string
	 */
	public function column_col_result( $item ) {

		switch ( $item['state'] ) {
			case Y4YM_Reports::STATE_EXPORTED:

				return sprintf(
					'<span class="y4ym-badge y4ym-badge--active">%s</span>',
					esc_html__( 'In the feed', 'yml-for-yandex-market' )
				);

			case Y4YM_Reports::STATE_ERROR:

				$output = sprintf(
					'<span class="y4ym-badge y4ym-badge--error">%s</span>',
					esc_html__( 'Error', 'yml-for-yandex-market' )
				);

				break;
			default:

				$output = sprintf(
					'<span class="y4ym-badge y4ym-badge--skipped">%s</span>',
					esc_html__( 'Skipped', 'yml-for-yandex-market' )
				);

		}
		if ( [] !== $item['reasons'] ) {
			$output .= '<ul class="y4ym-report-reasons">';
			foreach ( $item['reasons'] as $reason ) {
				$output .= '<li>' . esc_html( $reason ) . '</li>';
			}
			$output .= '</ul>';
		}
		return $output;

	}

	/**
	 * Column: when the product was checked (built) last time.
	 *
	 * The offer taken from the cache is not checked again: its result is the same as at that time.
	 *
	 * @param array $item
	 *
	 * @return string
	 */
	public function column_col_built_at( $item ) {

		if ( '' === $item['built_at'] ) {
			return '<span style="color:#8c8f94;">&mdash;</span>';
		}
		return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['built_at'] ) );

	}

	/**
	 * Only the "Filter" form: there are no bulk actions in this list.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return [];
	}

	/**
	 * The message when there is nothing to show.
	 *
	 * @return void
	 */
	public function no_items() {

		if ( '' !== $this->get_search_value() || '' !== $this->get_reason_value() || '' !== $this->get_state_value() ) {
			esc_html_e( 'Nothing found', 'yml-for-yandex-market' );
			if ( '' !== $this->get_search_value() ) {
				// ищут конкретный товар: подскажем, почему его может не быть в отчёте вовсе
				printf(
					'<br /><span class="description">%s</span>',
					esc_html__(
						'If a product is not published or its category is excluded from the feed, it does not take part in the build and is not included in the report',
						'yml-for-yandex-market'
					)
				);
			}
		} else {
			esc_html_e( 'No data yet. The report is filled in when the feed is built', 'yml-for-yandex-market' );
		}

	}

	/**
	 * The URL of this page with the current filters, changed by `$args`.
	 *
	 * @param array $args
	 *
	 * @return string
	 */
	public function get_page_url( array $args = [] ) {

		$query = array_merge(
			[
				'page' => Y4YM_Reports_Page::PAGE_SLUG,
				'feed_id' => $this->feed_id,
				'state' => $this->get_state_value(),
				'y4ym_reason' => $this->get_reason_value(),
				'y4ym_search' => $this->get_search_value()
			],
			$args
		);
		return add_query_arg( array_map( 'rawurlencode', array_filter( $query, 'strlen' ) ), admin_url( 'admin.php' ) );

	}

	/**
	 * The chosen state.
	 *
	 * @return string `exported`, `skipped`, `error` or empty.
	 */
	public function get_state_value() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter of the list, nothing is changed
		$state = isset( $_REQUEST['state'] ) ? sanitize_key( wp_unslash( $_REQUEST['state'] ) ) : '';
		return in_array( $state, Y4YM_Reports::get_states(), true ) ? $state : '';

	}

	/**
	 * The chosen reason.
	 *
	 * @return string
	 */
	protected function get_reason_value() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only filter of the list, nothing is changed
		return isset( $_REQUEST['y4ym_reason'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['y4ym_reason'] ) )
			: '';
		// phpcs:enable

	}

	/**
	 * The value of the search field.
	 *
	 * @return string
	 */
	protected function get_search_value() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only search in the list, nothing is changed
		return isset( $_REQUEST['y4ym_search'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['y4ym_search'] ) )
			: '';
		// phpcs:enable

	}

}
