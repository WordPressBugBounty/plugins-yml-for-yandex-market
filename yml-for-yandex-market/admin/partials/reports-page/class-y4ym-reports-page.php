<?php defined( 'WPINC' ) || exit;

/**
 * The class return the Reports page of the plugin YML for Yandex Market.
 *
 * @link       https://icopydoc.ru
 * @since      5.14.0
 * @version    5.14.0 (15-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page
 */

/**
 * The class return the Reports page of the plugin YML for Yandex Market: what every product gave to the feed
 * during the last build, why it was skipped and what went wrong on the side of the plugin.
 *
 * The class only collects the data; the HTML is in the `views` folder.
 *
 * @since      5.14.0
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 * @depends    classes:     Y4YM_Reports
 *                          Y4YM_Reports_List_Table
 *                          Y4YM_Options
 */
class Y4YM_Reports_Page {

	/**
	 * The slug of the page.
	 */
	const PAGE_SLUG = 'yml-for-yandex-market-reports';

	/**
	 * Render the reports page.
	 *
	 * @return void
	 */
	public function render() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page', 'yml-for-yandex-market' ) );
		}
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		require_once __DIR__ . '/class-y4ym-reports-list-table.php';

		$feeds_arr = $this->get_feeds_arr();
		$view_arr = [
			'page_slug' => self::PAGE_SLUG,
			'feeds_arr' => $feeds_arr,
			'settings_url' => admin_url( 'admin.php?page=yml-for-yandex-market' )
		];

		if ( [] !== $feeds_arr ) {
			$feed_id = $this->get_current_feed_id( $feeds_arr );
			$table = new Y4YM_Reports_List_Table( $feed_id );
			$table->prepare_items();

			$view_arr['feed_id'] = $feed_id;
			$view_arr['table'] = $table;
			$view_arr['state'] = $table->get_state_value();
			$view_arr['counts'] = Y4YM_Reports::counts( $feed_id );
			$view_arr['top_reasons'] = Y4YM_Reports::top_reasons( $feed_id, 5 );
			$view_arr['last_build'] = $this->get_last_build( $feed_id );
			$view_arr['is_building'] = -1 !== (int) Y4YM_Options::settings_get(
				'y4ym_status_sborki',
				-1,
				$feed_id,
				'y4ym'
			);
		}

		include_once __DIR__ . '/views/html-admin-reports-page.php';

	}

	/**
	 * The list of the feeds: `[ feed_id => label ]`.
	 *
	 * @return array
	 */
	private function get_feeds_arr() {

		$settings_arr = Y4YM_Options::get( 'y4ym_settings_arr', [] );
		$feeds_arr = [];
		foreach ( is_array( $settings_arr ) ? $settings_arr : [] as $feed_id => $data ) {
			$feed_id = (string) $feed_id;
			if ( ! ctype_digit( $feed_id ) ) {
				continue; // ID фида - всегда число
			}
			$assignment = is_array( $data ) && ! empty( $data['y4ym_feed_assignment'] )
				? (string) $data['y4ym_feed_assignment']
				: '';
			$feeds_arr[ $feed_id ] = sprintf(
				'%1$s #%2$s%3$s',
				__( 'Feed', 'yml-for-yandex-market' ),
				$feed_id,
				'' !== $assignment ? ' - ' . $assignment : ''
			);
		}
		return $feeds_arr;

	}

	/**
	 * The feed chosen on the page, or the first one.
	 *
	 * @param array $feeds_arr
	 *
	 * @return string
	 */
	private function get_current_feed_id( array $feeds_arr ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the choice of the feed to show, nothing is changed
		$feed_id = isset( $_REQUEST['feed_id'] ) ? sanitize_key( wp_unslash( $_REQUEST['feed_id'] ) ) : '';
		if ( ! isset( $feeds_arr[ $feed_id ] ) ) {
			$keys = array_keys( $feeds_arr );
			$feed_id = (string) reset( $keys );
		}
		return $feed_id;

	}

	/**
	 * When the feed was built last time.
	 *
	 * @param string $feed_id
	 *
	 * @return string Ready for output (in the format of the site) or an empty string.
	 */
	private function get_last_build( $feed_id ) {

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$date_sborki_end = (string) Y4YM_Options::settings_get( 'y4ym_date_sborki_end', '-', $feed_id, 'y4ym' );
		if ( '' !== $date_sborki_end && '-' !== $date_sborki_end ) {
			return mysql2date( $format, $date_sborki_end );
		}
		$built_at = Y4YM_Reports::last_built_at( $feed_id );
		return '' === $built_at ? '' : mysql2date( $format, $built_at );

	}

}
