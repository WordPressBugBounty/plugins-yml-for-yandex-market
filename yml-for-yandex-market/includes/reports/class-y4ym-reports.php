<?php defined( 'WPINC' ) || exit;

/**
 * The reports of the feeds: what every product gave to the feed, why it was skipped and what went wrong
 * (the `y4ym_reports` table).
 *
 * @link       https://icopydoc.ru
 * @since      5.14.0
 * @version    5.14.0 (15-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/includes/reports
 */

/**
 * The repository of the `y4ym_reports` table.
 *
 * One row = one offer (a simple product or a variation) of one feed:
 * `state` (`exported` | `skipped` | `error`), `reasons` (JSON list of texts), `reason_main` (the first reason,
 * for grouping), `run_id` (the number of the build), `built_at`.
 *
 * Only the side of the plugin is recorded: the product was skipped by the settings/filters, or the plugin failed
 * to put it into the feed (for example, the XML code of the product is not valid).
 *
 * The table shows the result of the LAST build: a product that left the feed is removed by `purge_stale`.
 *
 * @since      5.14.0
 * @package    Y4YM
 * @subpackage Y4YM/includes/reports
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
final class Y4YM_Reports {

	const STATE_EXPORTED = 'exported';
	const STATE_SKIPPED = 'skipped';
	const STATE_ERROR = 'error';

	/**
	 * The version of the schema of the table. Raise it when the schema changes: then `dbDelta` runs
	 * on the next load of the plugin and adds what is missing.
	 */
	const DB_VERSION = '1';

	/**
	 * The option with the version of the schema.
	 */
	const DB_VERSION_OPTION = 'y4ym_reports_db_version';

	/**
	 * The flag "the table is in place" (the check costs a query, so its answer is kept for a day).
	 */
	const CHECK_TRANSIENT = 'y4ym_reports_table_ok';

	/**
	 * The flag "the table could not be created recently" (to not try on every request).
	 */
	const RETRY_TRANSIENT = 'y4ym_reports_table_retry';

	/**
	 * Get the table name.
	 *
	 * @return string
	 */
	public static function table_name() {

		global $wpdb;
		return $wpdb->prefix . 'y4ym_reports';

	}

	/**
	 * All the states.
	 *
	 * @return array
	 */
	public static function get_states() {

		return [ self::STATE_EXPORTED, self::STATE_SKIPPED, self::STATE_ERROR ];

	}

	/**
	 * Creates (or updates) the table.
	 *
	 * It is safe to call it again: `dbDelta` only adds what is missing. Be careful with the format: `dbDelta` is
	 * picky (two spaces after `PRIMARY KEY`, one field per line).
	 *
	 * @return bool `true` if the table is in place afterwards.
	 */
	public static function create_table() {

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			feed_id VARCHAR(32) NOT NULL DEFAULT '',
			offer_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			product_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			state VARCHAR(20) NOT NULL DEFAULT '',
			reasons LONGTEXT NULL,
			reason_main VARCHAR(255) NOT NULL DEFAULT '',
			run_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			built_at DATETIME NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY feed_offer (feed_id,offer_id),
			KEY product_id (product_id),
			KEY feed_state (feed_id,state)
		) {$charset_collate};";
		dbDelta( $sql );

		delete_transient( self::CHECK_TRANSIENT );
		$created = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $created ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		} else {
			Y4YM_Error_Log::record( sprintf( 'ERROR: Y4YM_Reports: table creation FAILED: %s; %s', $table, $wpdb->last_error ) );
		}
		return $created;

	}

	/**
	 * Creates the table if the schema is outdated or the table is missing.
	 *
	 * A table can disappear without the plugin (a restore from a partial backup, a migration to another hosting),
	 * so in the admin panel and in CRON its presence is checked too (once a day). On the storefront only the version
	 * of the schema is compared: it costs nothing.
	 *
	 * @return void
	 */
	public static function maybe_create_table() {

		if ( (string) get_option( self::DB_VERSION_OPTION, '' ) !== self::DB_VERSION ) {
			if ( false === get_transient( self::RETRY_TRANSIENT ) && ! self::create_table() ) {
				set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
			}
			return;
		}
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return;
		}
		if ( 'yes' === get_transient( self::CHECK_TRANSIENT ) ) {
			return;
		}

		global $wpdb;
		$table = self::table_name();
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			set_transient( self::CHECK_TRANSIENT, 'yes', DAY_IN_SECONDS );
			return;
		}
		// не вышло создать (нет прав у пользователя БД) - подождём час, чтобы не пытаться на каждый запрос
		if ( false === get_transient( self::RETRY_TRANSIENT ) && ! self::create_table() ) {
			set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
		}

	}

	/**
	 * Writes the rows of one product of a feed and removes its rows that this build did not give
	 * (a variation was deleted, or the product is not in the feed any more).
	 *
	 * @param string $feed_id
	 * @param int $product_id
	 * @param int $run_id The number of the build (see `Y4YM_Generation_XML::get_run_id`).
	 * @param array $rows Each: `offer_id`, `state`, `reasons` (array of strings). See `Y4YM_Get_Unit::get_items_arr`.
	 *
	 * @return void
	 */
	public static function replace_product( $feed_id, $product_id, $run_id, array $rows ) {

		global $wpdb;
		$feed_id = (string) $feed_id;
		$product_id = (int) $product_id;
		$run_id = (int) $run_id;
		if ( '' === $feed_id || $product_id <= 0 ) {
			return;
		}
		self::upsert( $feed_id, $product_id, $run_id, $rows );
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE feed_id = %s AND product_id = %d AND run_id <> %d", $feed_id, $product_id, $run_id ) );

	}

	/**
	 * Marks the rows of a product as rows of the given build, without changing them.
	 * For a product whose offer was taken from the cache: nothing has changed, so the old result is still true.
	 *
	 * @param string $feed_id
	 * @param int $product_id
	 * @param int $run_id
	 *
	 * @return void
	 */
	public static function touch_product( $feed_id, $product_id, $run_id ) {

		global $wpdb;
		$wpdb->update(
			self::table_name(),
			[ 'run_id' => (int) $run_id ],
			[ 'feed_id' => (string) $feed_id, 'product_id' => (int) $product_id ],
			[ '%d' ],
			[ '%s', '%d' ]
		);

	}

	/**
	 * Does the feed have rows of the product.
	 *
	 * If the table is not available (could not be created), the answer is `true`: otherwise the cache of the
	 * products would never be used because of the report.
	 *
	 * @param string $feed_id
	 * @param int $product_id
	 *
	 * @return bool
	 */
	public static function has_product( $feed_id, $product_id ) {

		global $wpdb;
		$table = self::table_name();
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE feed_id = %s AND product_id = %d LIMIT 1", (string) $feed_id, (int) $product_id ) );
		$failed = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		return $failed || null !== $found;

	}

	/**
	 * Marks the offers of a product that were in the feed as failed: the plugin could not put the product into
	 * the feed file (for example, the XML code is not valid). The skipped offers are not touched.
	 *
	 * @param string $feed_id
	 * @param int $product_id
	 * @param array $reasons Texts. The first one is used for grouping, so it should not contain details.
	 *
	 * @return void
	 */
	public static function mark_error( $feed_id, $product_id, array $reasons ) {

		global $wpdb;
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return;
		}
		$reasons = self::clean_reasons( $reasons );
		$wpdb->update(
			self::table_name(),
			[
				'state' => self::STATE_ERROR,
				'reasons' => [] === $reasons ? '' : (string) wp_json_encode( $reasons, JSON_UNESCAPED_UNICODE ),
				'reason_main' => self::cut( (string) ( $reasons[0] ?? '' ), 255 )
			],
			[ 'feed_id' => (string) $feed_id, 'product_id' => $product_id, 'state' => self::STATE_EXPORTED ],
			[ '%s', '%s', '%s' ],
			[ '%s', '%d', '%s' ]
		);

	}

	/**
	 * Removes the rows that the given build did not give: the products that left the feed.
	 *
	 * @param string $feed_id
	 * @param int $run_id
	 *
	 * @return void
	 */
	public static function purge_stale( $feed_id, $run_id ) {

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE feed_id = %s AND run_id <> %d", (string) $feed_id, (int) $run_id ) );

	}

	/**
	 * Removes all the rows of a feed (the feed is deleted).
	 *
	 * @param string $feed_id
	 *
	 * @return void
	 */
	public static function delete_feed( $feed_id ) {

		global $wpdb;
		$wpdb->delete( self::table_name(), [ 'feed_id' => (string) $feed_id ], [ '%s' ] );

	}

	/**
	 * Removes the rows of a deleted product or variation.
	 * Function for `deleted_post` action-hook.
	 *
	 * @param int $post_id
	 * @param WP_Post|null $post
	 *
	 * @return void
	 */
	public static function on_post_deleted( $post_id, $post = null ) {

		global $wpdb;
		$type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );
		if ( 'product' !== $type && 'product_variation' !== $type ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE product_id = %d OR offer_id = %d", $post_id, $post_id ) );

	}

	/**
	 * The page of the list.
	 *
	 * @param array $args {
	 *     @type string $feed_id  Required.
	 *     @type string $state    Optional. `exported`, `skipped`, `error` or empty for all.
	 *     @type string $reason   Optional. Only the rows with this main reason.
	 *     @type string $search   Optional. The name of the product, the ID of the product or a text of a reason.
	 *     @type int    $page     Optional. From 1.
	 *     @type int    $per_page Optional.
	 * }
	 *
	 * @return array `[ 'rows' => array, 'total' => int ]`. Row: see `normalize_row`.
	 */
	public static function query( array $args ) {

		global $wpdb;
		$args = wp_parse_args( $args, [
			'feed_id' => '',
			'state' => '',
			'reason' => '',
			'search' => '',
			'page' => 1,
			'per_page' => 50
		] );
		$table = self::table_name();
		$state = in_array( $args['state'], self::get_states(), true ) ? (string) $args['state'] : '';
		$reason = (string) $args['reason'];
		$search = trim( (string) $args['search'] );
		$like = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		$search_id = '' === $search ? 0 : (int) $search;
		$per_page = max( 1, (int) $args['per_page'] );
		$offset = max( 0, ( (int) $args['page'] - 1 ) * $per_page );

		// SQL статический: необязательный фильтр выключается пустым значением (`%s = '' OR ...`),
		// MySQL сворачивает такие константные условия ещё на этапе оптимизации запроса.
		// Условия WHERE в обоих запросах должны совпадать. Значения передаются отдельными аргументами,
		// а не массивом, чтобы PHPCS мог сверить их число с плейсхолдерами
		$feed_id = (string) $args['feed_id'];

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table names are built from $wpdb->prefix, all the values are placeholders
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table}
				WHERE feed_id = %s
					AND ( %s = '' OR state = %s )
					AND ( %s = '' OR reason_main = %s )
					AND ( %s = '' OR reasons LIKE %s OR product_id = %d OR offer_id = %d
						OR product_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_title LIKE %s ) )",
				$feed_id,
				$state, $state,
				$reason, $reason,
				$search, $like, $search_id, $search_id, $like
			)
		);
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE feed_id = %s
					AND ( %s = '' OR state = %s )
					AND ( %s = '' OR reason_main = %s )
					AND ( %s = '' OR reasons LIKE %s OR product_id = %d OR offer_id = %d
						OR product_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_title LIKE %s ) )
				ORDER BY FIELD( state, 'error', 'skipped', 'exported' ), product_id DESC, offer_id ASC
				LIMIT %d OFFSET %d",
				$feed_id,
				$state, $state,
				$reason, $reason,
				$search, $like, $search_id, $search_id, $like,
				$per_page, $offset
			),
			ARRAY_A
		);
		// phpcs:enable

		return [
			'rows' => array_map( [ __CLASS__, 'normalize_row' ], is_array( $rows ) ? $rows : [] ),
			'total' => $total
		];

	}

	/**
	 * How many rows of each state the feed has.
	 *
	 * @param string $feed_id
	 *
	 * @return array `[ 'exported' => int, 'skipped' => int, 'error' => int ]`.
	 */
	public static function counts( $feed_id ) {

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT state, COUNT(*) AS c FROM {$table} WHERE feed_id = %s GROUP BY state", (string) $feed_id ), ARRAY_A );
		$result = array_fill_keys( self::get_states(), 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $result[ (string) $row['state'] ] ) ) {
				$result[ (string) $row['state'] ] = (int) $row['c'];
			}
		}
		return $result;

	}

	/**
	 * The most frequent reasons in the feed (of the skipped and failed offers).
	 *
	 * @param string $feed_id
	 * @param int $limit
	 * @param string $state `skipped`, `error` or empty for both.
	 *
	 * @return array `[ reason => count ]`, the most frequent first.
	 */
	public static function top_reasons( $feed_id, $limit = 10, $state = '' ) {

		global $wpdb;
		$table = self::table_name();
		// всегда два значения для `IN ( %s, %s )`: при выборе одного состояния оно просто повторяется
		$states = in_array( $state, [ self::STATE_SKIPPED, self::STATE_ERROR ], true )
			? [ $state, $state ]
			: [ self::STATE_SKIPPED, self::STATE_ERROR ];
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
				"SELECT reason_main, COUNT(*) AS c FROM {$table} WHERE feed_id = %s AND state IN ( %s, %s ) AND reason_main <> '' GROUP BY reason_main ORDER BY c DESC, reason_main ASC LIMIT %d",
				(string) $feed_id,
				$states[0],
				$states[1],
				max( 1, (int) $limit )
			),
			ARRAY_A
		);
		$result = [];
		foreach ( (array) $rows as $row ) {
			$result[ (string) $row['reason_main'] ] = (int) $row['c'];
		}
		return $result;

	}

	/**
	 * When a product of the feed was checked last time (by the rows).
	 *
	 * @param string $feed_id
	 *
	 * @return string `Y-m-d H:i:s` or an empty string.
	 */
	public static function last_built_at( $feed_id ) {

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built from $wpdb->prefix
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(built_at) FROM {$table} WHERE feed_id = %s", (string) $feed_id ) );

	}

	/**
	 * Writes the rows: inserts the new ones and overwrites the existing ones.
	 *
	 * `REPLACE` by the unique key `feed_offer` (`feed_id` + `offer_id`): the row is written as a whole, the table has
	 * no columns that must survive the rewriting. One query per offer: a product rarely has more than a few dozen.
	 *
	 * @param string $feed_id
	 * @param int $product_id
	 * @param int $run_id
	 * @param array $rows
	 *
	 * @return void
	 */
	private static function upsert( $feed_id, $product_id, $run_id, array $rows ) {

		global $wpdb;
		$table = self::table_name();
		$now = current_time( 'mysql' );
		foreach ( $rows as $row ) {
			$offer_id = isset( $row['offer_id'] ) ? (int) $row['offer_id'] : 0;
			if ( $offer_id <= 0 ) {
				continue;
			}
			$state = isset( $row['state'] ) && in_array( $row['state'], self::get_states(), true )
				? $row['state']
				: self::STATE_SKIPPED;
			$reasons = self::clean_reasons( isset( $row['reasons'] ) ? (array) $row['reasons'] : [] );
			$wpdb->replace(
				$table,
				[
					'feed_id' => $feed_id,
					'offer_id' => $offer_id,
					'product_id' => $product_id,
					'state' => $state,
					'reasons' => [] === $reasons ? '' : (string) wp_json_encode( $reasons, JSON_UNESCAPED_UNICODE ),
					'reason_main' => self::cut( (string) ( $reasons[0] ?? '' ), 255 ),
					'run_id' => $run_id,
					'built_at' => $now
				],
				[ '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%s' ]
			);
		}

	}

	/**
	 * Cleans the list of reasons: plain texts, no empty ones, no repeats.
	 *
	 * @param array $reasons
	 *
	 * @return array
	 */
	private static function clean_reasons( array $reasons ) {

		$result = [];
		foreach ( $reasons as $reason ) {
			$reason = trim( wp_strip_all_tags( (string) $reason ) );
			if ( '' !== $reason && ! in_array( $reason, $result, true ) ) {
				$result[] = $reason;
			}
		}
		return $result;

	}

	/**
	 * Brings a database row to the canonical form.
	 *
	 * @param array $row
	 *
	 * @return array
	 */
	private static function normalize_row( array $row ) {

		$reasons = json_decode( (string) ( $row['reasons'] ?? '' ), true );
		return [
			'feed_id' => (string) ( $row['feed_id'] ?? '' ),
			'offer_id' => (int) ( $row['offer_id'] ?? 0 ),
			'product_id' => (int) ( $row['product_id'] ?? 0 ),
			'state' => (string) ( $row['state'] ?? '' ),
			'reasons' => is_array( $reasons ) ? array_map( 'strval', $reasons ) : [],
			'reason_main' => (string) ( $row['reason_main'] ?? '' ),
			'run_id' => (int) ( $row['run_id'] ?? 0 ),
			'built_at' => (string) ( $row['built_at'] ?? '' )
		];

	}

	/**
	 * Cuts a string to the length of the column (in characters, not bytes).
	 *
	 * @param string $value
	 * @param int $length
	 *
	 * @return string
	 */
	private static function cut( $value, $length ) {

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );

	}

}
