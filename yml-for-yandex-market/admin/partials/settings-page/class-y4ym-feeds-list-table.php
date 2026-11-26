<?php defined( 'WPINC' ) || exit;

/**
 * The this class manages the list of feeds.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    5.10.0 (08-10-2026)
 * @see        https://2web-master.ru/wp_list_table-%E2%80%93-poshagovoe-rukovodstvo.html 
 *             https://wp-kama.ru/function/wp_list_table
 *
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/settings-page
 */

/**
 * The this class manages the list of feeds.
 *
 * @since      0.1.0
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/settings-page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class Y4YM_Feeds_List_Table extends WP_List_Table {

	/**	
	 * Constructor.
	 */
	public function __construct() {

		global $status, $page;
		parent::__construct( [
			// По умолчанию: '' ($this->screen->base);
			// Название для множественного числа, используется во всяких заголовках, например в css классах,
			// в заметках, например 'posts', тогда 'posts' будет добавлен в класс table
			'plural' => '',

			// По умолчанию: ''; Название для единственного числа, например 'post'. 
			'singular' => '',

			// По умолчанию: false; Должна ли поддерживать таблица AJAX. Если true, класс будет вызывать метод 
			// _js_vars() в подвале, чтобы передать нужные переменные любому скрипту обрабатывающему AJAX события.
			'ajax' => false,

			// По умолчанию: null; Строка содержащая название хука, нужного для определения текущей страницы. 
			// Если null, то будет установлен текущий экран.
			'screen' => null
		] );

	}

	/**	
	 * Печатает HTML-форму.
	 * 
	 * @return void
	 */
	public function display_html_form() {

		echo '<form method="get"><input type="hidden" name="y4ym_form_id" value="y4ym_wp_list_table" />';
		wp_nonce_field( 'y4ym_nonce_action_f', 'y4ym_nonce_field_f' );
		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( $_REQUEST['page'] ) );
		$this->prepare_items();
		$this->display();
		echo '</form>';

	}

	/**
	 * Метод get_columns() необходим для маркировки столбцов внизу и вверху таблицы.
	 * 
	 * Ключи в массиве должны быть теми же, что и в массиве данных, иначе соответствующие столбцы
	 * не будут отображены.
	 * 
	 * @return array
	 */
	public function get_columns() {

		$columns = [
			'cb' => '<input type="checkbox" />',
			'col_feed_url' => __( 'Feed URL', 'yml-for-yandex-market' ),
			'col_feed_generation_status' => __( 'Automatic file creation', 'yml-for-yandex-market' ),
			'col_feed_summary' => __( 'Summary', 'yml-for-yandex-market' )
		];
		return $columns;

	}

	/**	
	 * Метод вытаскивает из БД данные, которые будут лежать в таблице $this->table_data();
	 * 
	 * @param array $table_data_arr
	 * 
	 * @return array
	 */
	private function table_data( $table_data_arr = [] ) {

		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'y4ym_settings_arr', [] );
		} else {
			$settings_arr = get_option( 'y4ym_settings_arr', [] );
		}
		if ( ! empty( $settings_arr ) ) {
			$feed_ids_arr = array_keys( $settings_arr );
			if ( ! empty( $feed_ids_arr ) ) {
				for ( $i = 0; $i < count( $feed_ids_arr ); $i++ ) {
					$feed_id_str = (string) $feed_ids_arr[ $i ];

					// --- Данные для колонки 1 ---

					// URL-фида
					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_feed_url'] ) ) {
						$feed_url = $settings_arr[ $feed_id_str ]['y4ym_feed_url'];
					} else {
						$feed_url = '';
					}

					// Назначение фида
					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_feed_assignment'] ) ) {
						$feed_assignment = $settings_arr[ $feed_id_str ]['y4ym_feed_assignment'];
					} else {
						$feed_assignment = '';
					}

					// --- Данные для колонки 2 ---
					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_run_cron'] ) ) {
						$status_cron = $settings_arr[ $feed_id_str ]['y4ym_run_cron'];
					} else {
						$status_cron = 'disabled';
					}

					// --- Данные для колонки 3 ---

					$text_column_feed_summary = '';

					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_count_products_in_feed'] ) ) {
						$offes_total = (int) $settings_arr[ $feed_id_str ]['y4ym_count_products_in_feed'] - (int) 1;
						if ( $offes_total < 0 ) {
							$offes_total = 0;
						}
						$text_column_feed_summary .= sprintf(
							'<strong>%s:</strong> %s<br/>',
							esc_html__( 'Quantity of offer tags', 'yml-for-yandex-market' ),
							$offes_total
						);
					}

					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_date_sborki_start'] ) ) {
						$date_sborki_start = $settings_arr[ $feed_id_str ]['y4ym_date_sborki_start'];
						$text_column_feed_summary .= sprintf(
							'<strong>%s:</strong> %s<br/>',
							__( 'Start of last generation', 'yml-for-yandex-market' ),
							$date_sborki_start
						);
					} else {
						$date_sborki_start = current_time( 'Y-m-d H:i' );
					}

					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_date_sborki_end'] ) ) {
						$date_sborki_end = $settings_arr[ $feed_id_str ]['y4ym_date_sborki_end'];
						if ( $date_sborki_start <= $date_sborki_end ) {
							$text_column_feed_summary .= sprintf(
								'<strong>%s:</strong> %s<br/>',
								esc_html__( 'End of last generation', 'yml-for-yandex-market' ),
								$settings_arr[ $feed_id_str ]['y4ym_date_sborki_end']
							);
						} else {
							if ( $date_sborki_end === '-' ) {
								$text_column_feed_summary .= sprintf(
									'<strong>%s:</strong> -<br/>',
									esc_html__( 'End of last generation', 'yml-for-yandex-market' )
								);
							} else {
								$text_column_feed_summary .= sprintf(
									'<strong>%s:</strong> %s<br/>(%s: %s)<br/>',
									esc_html__( 'End of last generation', 'yml-for-yandex-market' ),
									__( 'The last generation is not completed', 'yml-for-yandex-market' ),
									__( 'The version used is from', 'yml-for-yandex-market' ),
									$date_sborki_end
								);
							}
						}
					}

					// ? возможно удалить в перспективе. Пока в комментах
					// if ( isset( $settings_arr[ $feed_id_str ]['y4ym_critical_errors'] )
					// 	&& ! empty( $settings_arr[ $feed_id_str ]['y4ym_critical_errors'] )
					// ) {
					// 	$text_column_feed_summary .= sprintf(
					// 		'<strong>%s:</strong> %s',
					// 		esc_html__( 'Errors', 'yml-for-yandex-market' ),
					// 		$settings_arr[ $feed_id_str ]['y4ym_critical_errors']
					// 	);
					// }

					$table_data_arr[ $i ] = [
						// 'col_feed_url' => $text_column_feed_url,
						// 'col_feed_generation_status' => $text_column_feed_generation_status,
						'col_feed_summary' => $text_column_feed_summary,
						'feed_id' => $feed_id_str,
						'feed_url' => $feed_url,
						'feed_assignment' => $feed_assignment,
						'status_cron' => $status_cron
					];
				}
			}
		}

		return $table_data_arr;

	}

	/**
	 * Prepares the list of items for displaying.
	 * 
	 * Метод prepare_items определяет два массива, управляющие работой таблицы:
	 * `$hidden` - определяет скрытые столбцы
	 * `$sortable` - определяет, может ли таблица быть отсортирована по этому столбцу.
	 * 
	 * @see https://2web-master.ru/wp_list_table-%E2%80%93-poshagovoe-rukovodstvo.html#screen-options
	 *
	 * @return void
	 */
	public function prepare_items() {

		$columns = $this->get_columns();
		$hidden = [];
		$sortable = $this->get_sortable_columns(); // вызов сортировки
		$this->_column_headers = [ $columns, $hidden, $sortable ];

		$table_data = $this->table_data(); // данные для формирования таблицы

		// пагинация 
		$per_page = 10;
		$current_page = $this->get_pagenum();
		$total_items = count( $table_data );
		$found_data = array_slice( $table_data, ( ( $current_page - 1 ) * $per_page ), $per_page );
		$this->set_pagination_args( [
			'total_items' => $total_items, // Мы должны вычислить общее количество элементов
			'per_page' => $per_page // Мы должны определить, сколько элементов отображается на странице
		] );
		// end пагинация 
		$this->items = $found_data; // $this->items = $this->table_data() // Получаем данные для формирования таблицы

	}

	/**
	 * Данные таблицы.
	 * 
	 * Наконец, метод назначает данные из примера на переменную представления данных класса — items.
	 * Прежде чем отобразить каждый столбец, WordPress ищет методы типа column_{key_name}, например, 
	 * function column_col_feed_url. Такой метод должен быть указан для каждого столбца. Но чтобы не создавать 
	 * эти методы для всех столбцов в отдельности, можно использовать column_default. Эта функция обработает все 
	 * столбцы, для которых не определён специальный метод
	 * 
	 * @param object|array $item
	 * @param string $column_name
	 * 
	 * @return string
	 */
	public function column_default( $item, $column_name ) {

		switch ( $column_name ) {
			case 'col_feed_url':
			case 'col_feed_generation_status':
			case 'col_feed_summary':
				return $item[ $column_name ];
			default:
				return print_r( $item, true ); // Мы отображаем целый массив во избежание проблем
		}

	}

	/**
	 * Gets a list of sortable columns.
	 *
	 * The format is:
	 * - `'internal-name' => 'orderby'`
	 * - `'internal-name' => array( 'orderby', bool, 'abbr', 'orderby-text', 'initially-sorted-column-order' )` -
	 * - `'internal-name' => array( 'orderby', 'asc' )` - The second element sets the initial sorting order.
	 * - `'internal-name' => array( 'orderby', true )`  - The second element makes the initial order descending.
	 *
	 * In the second format, passing true as second parameter will make the initial
	 * sorting order be descending. Following parameters add a short column name to
	 * be used as 'abbr' attribute, a translatable string for the current sorting,
	 * and the initial order for the initial sorted column, 'asc' or 'desc' (default: false).
	 *
	 * Функция сортировки.
	 * Второй параметр в массиве значений $sortable_columns отвечает за порядок сортировки столбца. 
	 * Если значение true, столбец будет сортироваться в порядке возрастания, если значение false, столбец 
	 * сортируется в порядке убывания, или не упорядочивается. Это необходимо для маленького треугольника около 
	 * названия столбца, который указывает порядок сортировки, чтобы строки отображались в правильном направлении
	 * 
	 * @return array
	 */
	public function get_sortable_columns() {

		$sortable_columns = [
			// 'col_feed_url' => [ 'col_feed_url', false ]
		];
		return $sortable_columns;

	}

	/**
	 * Действия.
	 * 
	 * Эти действия появятся, если пользователь проведет курсор мыши над таблицей
	 * column_{key_name} - в данном случае для колонки `col_feed_url` - function column_col_feed_url.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_col_feed_url( $item ) {

		$feed_url = $item['feed_url'] ?? '';
		$feed_assignment = $item['feed_assignment'] ?? '';

		$feed_edit_link = sprintf(
			'?page=%s&action=%s&feed_id=%s&current_display=%s',
			esc_attr( $_REQUEST['page'] ),
			'edit',
			$item['feed_id'],
			'settings_feed'
		);

		$title = sprintf( '<a class="row-title" href="%s">%s #%s %s<br/>(%s)</a>',
			urldecode( $feed_edit_link ),
			__( 'Feed', 'yml-for-yandex-market' ),
			$item['feed_id'],
			! empty( $feed_assignment ) ? ' - ' . $feed_assignment : '',
			! empty( $feed_url ) ? urldecode( $feed_url ) : __( 'This feed has not been created yet', 'yml-for-yandex-market' )
		);

		$actions = [
			'id' => 'ID: ' . $item['feed_id'],
			'edit' => sprintf(
				'<a href="%s">%s</a>',
				$feed_edit_link,
				esc_html__( 'Edit', 'yml-for-yandex-market' )
			),
			'duplicate' => sprintf(
				'<a href="?page=%s&action=%s&feed_id=%s&_wpnonce=%s">%s</a>',
				esc_attr( $_REQUEST['page'] ),
				'duplicate',
				$item['feed_id'],
				wp_create_nonce( 'nonce_duplicate' . $item['feed_id'] ),
				esc_html__( 'Duplicate', 'yml-for-yandex-market' )
			),
			'view' => sprintf(
				'<a href="%s" target="_blank">%s</a>',
				esc_attr( urldecode( $item['feed_url'] ) ),
				esc_html__( 'View the feed', 'yml-for-yandex-market' )
			),
			'save' => sprintf(
				'<a href="%s" download>%s</a>',
				esc_attr( urldecode( $item['feed_url'] ) ),
				esc_html__( 'Download', 'yml-for-yandex-market' )
			)
		];

		return sprintf( '%1$s %2$s', $title, $this->row_actions( $actions ) );

	}

	/**
	 * Column: Feed generation status (with badges).
	 *
	 * @param array $item Item array (должен содержать feed_id и status_cron).
	 * @return string
	 */
	public function column_col_feed_generation_status( $item ) {

		$feed_id = $item['feed_id'] ?? '';
		$feed_status = $item['status_cron'] ?? 'disabled';

		return $this->build_status_column( $feed_status, $feed_id );

	}

	/**
	 * Формирует HTML для колонки статуса генерации фида (бейджи + детали).
	 *
	 * @param string $feed_status Расписание: disabled|once|hourly|daily|...
	 * @param string $feed_id ID фида (для проверки CRON).
	 * @return string
	 */
	private function build_status_column( string $feed_status, string $feed_id ): string {

		// 1. CRON полностью отключён — показываем отдельный статус
		if ( $feed_status === 'disabled' ) {
			$badge_html = sprintf(
				'<span class="y4ym-badge y4ym-badge--disabled">%s</span>',
				esc_html__( 'Disabled', 'yml-for-yandex-market' )
			);
			$detail_html = sprintf(
				'<small style="color:#666; margin-top:4px; display:block">%s</small>',
				esc_html__( 'There are no CRON scheduled feed builds', 'yml-for-yandex-market' )
			);
			return $badge_html . $detail_html;
		}

		// 2. Расписание задано — проверяем CRON
		$cron_sborki = wp_get_scheduled_event( 'y4ym_cron_sborki', [ $feed_id ] );
		$cron_start = wp_get_scheduled_event( 'y4ym_cron_start_feed_creation', [ $feed_id ] );

		$schedule_labels = [
			'once' => __( 'One-time', 'yml-for-yandex-market' ),
			'hourly' => __( 'Hourly', 'yml-for-yandex-market' ),
			'three_hours' => __( 'Every three hours', 'yml-for-yandex-market' ),
			'six_hours' => __( 'Every six hours', 'yml-for-yandex-market' ),
			'twicedaily' => __( 'Twice daily', 'yml-for-yandex-market' ),
			'daily' => __( 'Daily', 'yml-for-yandex-market' ),
			'every_two_days' => __( 'Every two days', 'yml-for-yandex-market' ),
			'weekly' => __( 'Once a week', 'yml-for-yandex-market' )
		];
		$interval_label = $schedule_labels[ $feed_status ] ?? __( 'Custom', 'yml-for-yandex-market' );

		// Сначала проверяем «идёт прямо сейчас»
		if ( false !== $cron_sborki ) {
			$badge_class = 'y4ym-badge--building';
			$badge_label = sprintf(
				'%s — %s — %s',
				__( 'Feed scheduled', 'yml-for-yandex-market' ),
				esc_html( $interval_label ),
				__( 'Building feed now', 'yml-for-yandex-market' )
			);

			$after_time = max( 0, $cron_sborki->timestamp - current_time( 'timestamp', 1 ) );
			$detail_html = sprintf(
				'<div style="margin-top:4px; font-size:12px;"><strong style="color:#905A00">%s:</strong> %s (%s %d %s)</div>',
				esc_html__( 'Next step', 'yml-for-yandex-market' ),
				esc_html( wp_date( 'Y-m-d H:i:s', $cron_sborki->timestamp ) ),
				esc_html__( 'in', 'yml-for-yandex-market' ),
				$after_time,
				esc_html__( 'sec', 'yml-for-yandex-market' )
			);
		} elseif ( false !== $cron_start ) {
			// Запланировано, но ещё не началось
			$badge_class = 'y4ym-badge--active';
			$badge_label = sprintf(
				'%s — %s',
				__( 'Feed scheduled', 'yml-for-yandex-market' ),
				esc_html( $interval_label )
			);

			$detail_html = sprintf(
				'<small style="color:#555; margin-top:4px; display:block">%s:<br/>%s</small>',
				esc_html__( 'The next feed build is scheduled for', 'yml-for-yandex-market' ),
				esc_html( wp_date( 'Y-m-d H:i:s', $cron_start->timestamp ) )
			);
		} else {
			// Расписание в настройках есть, но CRON‑событие не найдено
			$badge_class = 'y4ym-badge--active';
			$badge_label = sprintf(
				'%s — %s',
				__( 'Feed scheduled', 'yml-for-yandex-market' ),
				esc_html( $interval_label )
			);

			$detail_html = sprintf(
				'<small style="color:#555; margin-top:4px; display:block">%s</small>',
				esc_html__( 'Schedule set, no pending task', 'yml-for-yandex-market' )
			);
		}

		$badge_html = sprintf(
			'<span class="y4ym-badge %s">%s</span>',
			esc_attr( $badge_class ),
			esc_html( $badge_label )
		);

		return $badge_html . $detail_html;

	}

	/**
	 * Retrieves the list of bulk actions available for this table.
	 *
	 * The format is an associative array where each element represents either a top level option value and label, or
	 * an array representing an optgroup and its options.
	 *
	 * For a standard option, the array element key is the field value and the array element value is the field label.
	 *
	 * For an optgroup, the array element key is the label and the array element value is an associative array of
	 * options as above.
	 *
	 * Example:
	 *
	 *     [
	 *         'edit'         => 'Edit',
	 *         'delete'       => 'Delete',
	 *         'Change State' => [
	 *             'feature' => 'Featured',
	 *             'sale'    => 'On Sale',
	 *         ]
	 *     ]
	 *
	 * Массовые действия.
	 * Bulk action осуществляются посредством переписывания метода get_bulk_actions() и возврата связанного массива
	 * Этот код просто помещает выпадающее меню и кнопку «применить» вверху и внизу таблицы
	 * 
	 * ВАЖНО! Чтобы работало нужно оборачивать вызов класса в form:
	 * 
	 * <form id="events-filter" method="get"> 
	 * <input type="hidden" name="page" value="<?php echo $_REQUEST['page'] ?>" /> 
	 * <?php $wp_list_table->display(); ?> 
	 * </form> 
	 * 
	 * @return array
	 */
	public function get_bulk_actions() {

		$actions = [
			'recreate_feed' => __( 'Recreate feed', 'yml-for-yandex-market' ),
			'delete' => __( 'Delete', 'yml-for-yandex-market' )
		];
		return $actions;

	}

	/**
	 * Флажки для строк должны быть определены отдельно. Как упоминалось выше, есть метод column_{column} для 
	 * отображения столбца. cb-столбец – особый случай:
	 * 
	 * @param object|array $item
	 * 
	 * @return string
	 */
	public function column_cb( $item ) {

		return sprintf(
			'<input type="checkbox" name="checkbox_xml_file[]" value="%s" />', $item['feed_id']
		);

	}

	/**
	 * Message to be displayed when there are no items.
	 * 
	 * @return void
	 */
	public function no_items() {

		$utm = sprintf(
			'?utm_source=%1$s&utm_medium=documentation&utm_campaign=basic_version&utm_content=settings-page&utm_term=%2$s',
			'yml-for-yandex-market',
			'main-instruction-in-feeds-list'
		);
		printf( '%1$s "%2$s" %3$s. %4$s <a href="%5$s%6$s">%7$s</a>.',
			esc_html__( 'To create your first feed, click on the', 'yml-for-yandex-market' ),
			esc_html__( 'Add New Feed', 'yml-for-yandex-market' ),
			esc_html__( 'button above', 'yml-for-yandex-market' ),
			esc_html__( 'For more information about creating a feed, see', 'yml-for-yandex-market' ),
			'https://icopydoc.ru/kak-sozdat-woocommerce-yml-instruktsiya/',
			esc_url( $utm ),
			esc_html__( 'this guide', 'yml-for-yandex-market' )
		);

	}

}
