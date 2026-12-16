<?php defined( 'WPINC' ) || exit;

/**
 * This class is responsible for creating the feed.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    5.14.0 (15-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds
 */

/**
 * This class is responsible for creating the feed.
 * 
 * Depends on the classes: `Y4YM_Get_Unit`, `Y4YM_Get_Paired_Tag`, `WP_Query`, `ZipArchive`, `DOMDocument`.
 * Depends on the constants: `Y4YM_SITE_UPLOADS_DIR_PATH`, `Y4YM_SITE_UPLOADS_URL`
 *
 * @since      0.1.0
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class Y4YM_Generation_XML {

	use Y4YM_T_Common_Currency_Switcher;
	use Y4YM_T_Common_Feed_Rules;

	/**
	 * Feed ID.
	 * @var string
	 */
	protected $feed_id;

	/**
	 * Status sborki.
	 * @var int
	 */
	protected $status_sborki;

	/**
	 * Step export.
	 * @var int
	 */
	protected $step_export;

	/**
	 * XML code.
	 * @var string
	 */
	protected $result_xml = '';

	/**
	 * Is WP_Filesystem already initialized?
	 * @var bool
	 */
	private $filesystem_initialized = false;

	/**
	 * The errors of the last failed `check_xml_fragment` (for the reports).
	 * @var array
	 */
	protected $last_xml_errors = [];

	/**
	 * Starts feed generation.
	 * 
	 * @param string|int $feed_id Feed ID.
	 */
	public function __construct( $feed_id ) {

		$this->feed_id = (string) $feed_id;
		$this->status_sborki = (int) Y4YM_Options::settings_get(
			'y4ym_status_sborki',
			-1,
			$this->get_feed_id(),
			'y4ym'
		);
		$this->step_export = (int) Y4YM_Options::settings_get(
			'y4ym_step_export',
			25,
			$this->get_feed_id(),
			'y4ym'
		);

	}

	/**
	 * Run the quick generation of the feed.
	 * 
	 * @return void
	 */
	public function quick_generation() {

		$date_sborki_start = current_time( 'Y-m-d H:i' );
		Y4YM_Options::settings_update(
			'y4ym_date_sborki_start',
			$date_sborki_start,
			'no',
			$this->get_feed_id(),
			'y4ym'
		);
		$result_xml = $this->get_feed_header();
		new Y4YM_Write_File( $result_xml, '-1.tmp', $this->get_feed_id() );
		$result_xml = $this->get_feed_footer( 'quick_generation(); line ' . __LINE__ );
		// обновляем временный файл фида
		if ( is_multisite() ) {
			$feed_tmp_full_file_name = sprintf( '%1$s-feed-yml-%2$s-tmp.xml',
				$this->get_prefix_feed(),
				get_current_blog_id()
			);
		} else {
			$feed_tmp_full_file_name = sprintf( '%1$s-feed-yml-0-tmp.xml',
				$this->get_prefix_feed()
			);
		}
		$r = new Y4YM_Write_File( $result_xml, $feed_tmp_full_file_name, $this->get_feed_id() );
		$result = $r->get_result();
		if ( false === $result ) {
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s. (%3$s); %4$s: %5$s; %6$s: %7$s',
				$this->get_feed_id(),
				__( 'An error occurred when writing the temporary feed file', 'yml-for-yandex-market' ),
				$feed_tmp_full_file_name,
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
		} else {
			$res_rename = $this->rename_feed_file( 'quick_generation' );
			// ? может ли быть тут проблема с тем, что мы переименовываем и сразу пробуем архивировать в один заход
			if ( true === $res_rename ) {
				$this->archiving();
				Y4YM_Options::settings_update(
					'y4ym_date_sborki_end',
					current_time( 'Y-m-d H:i' ),
					'no',
					$this->get_feed_id(),
					'y4ym'
				);
				Y4YM_Options::settings_update(
					'y4ym_date_successful_feed_update',
					current_time( 'timestamp', 1 ),
					'no',
					$this->get_feed_id(),
					'y4ym'
				);
			}
		}

	}

	/**
	 * Run the creation of the feed.
	 * 
	 * @return void
	 */
	public function run() {

		$result_xml = '';

		switch ( $this->get_status_sborki() ) {
			case -1:

				// сборка завершена
				Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; `status_sborki` = -1. %2$s; %3$s: %4$s; %5$s: %6$s',
					$this->get_feed_id(),
					__( 'Just in case, we disable the CRON task', 'yml-for-yandex-market' ),
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				) );
				wp_clear_scheduled_hook( 'y4ym_cron_sborki', [ $this->get_feed_id() ] );

				break;
			case 1:

				/**
				 * сборка начата. 
				 * на этом шаге мы:
				 *    - обнуляем счётчик обработанных элементов в фиде
				 *    - создаём пустой временный файл фида `/y4ym/feed{1}/{1}-feed-yml-0-tmp.xml`
				 *    - создаём временный файл, в котором будет заголовок фида `/y4ym/feed{1}/-1.tmp`
				 *    - создаём временный файл с id-шниками товаров, попавших в фид `/y4ym/feed{1}/ids-in-xml-feed-{1}.tmp`
				 */

				$date_sborki_start = current_time( 'Y-m-d H:i' );
				Y4YM_Options::settings_update(
					'y4ym_date_sborki_start',
					$date_sborki_start,
					'no',
					$this->get_feed_id(),
					'y4ym'
				);
				Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; INFO: `status_sborki` = 1. %2$s (%3$s); %4$s: %5$s; %6$s: %7$s',
					$this->get_feed_id(),
					__( 'We started creating a feed', 'yml-for-yandex-market' ),
					$date_sborki_start,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				) );

				// новый номер сборки: по нему в конце убираются из отчётов товары, ушедшие из фида
				Y4YM_Options::settings_update(
					'y4ym_reports_run_id',
					(string) time(),
					'no',
					$this->get_feed_id(),
					'y4ym'
				);

				// обнуляем счётчик обработанных элементов фида
				Y4YM_Options::update(
					'y4ym_last_element_feed_' . $this->get_feed_id(),
					0,
					'no'
				);

				// создаём пустой временный файл фида
				if ( is_multisite() ) {
					$feed_tmp_full_file_name = sprintf( '%1$s-feed-yml-%2$s-tmp.xml',
						$this->get_prefix_feed(),
						get_current_blog_id()
					);
				} else {
					$feed_tmp_full_file_name = sprintf( '%1$s-feed-yml-0-tmp.xml',
						$this->get_prefix_feed()
					);
				}
				$r = new Y4YM_Write_File( $result_xml, $feed_tmp_full_file_name, $this->get_feed_id() );
				$result = $r->get_result();
				if ( false === $result ) {
					Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s `%3$s`. %4$s; %5$s: %6$s; %7$s: %8$s',
						$this->get_feed_id(),
						__( 'An error occurred while creating an empty temporary feed file', 'yml-for-yandex-market' ),
						$feed_tmp_full_file_name,
						__( 'The creation of the feed has been stopped', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
					$this->stop( 'creating_temporary_feed_error' );
					return;
				}

				// создаём временный файл, в котором будет заголовок фида
				$result_xml = $this->get_feed_header();
				$r = new Y4YM_Write_File( $result_xml, '-1.tmp', $this->get_feed_id() );
				if ( false === $result ) {
					Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s `%3$s`. %4$s; %5$s: %6$s; %7$s: %8$s',
						$this->get_feed_id(),
						__( 'An error occurred while creating a temporary feed file', 'yml-for-yandex-market' ),
						'-1.tmp',
						__( 'The creation of the feed has been stopped', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
					$this->stop( 'creating_temporary_feed_error' );
					return;
				}

				// создаём временный файл с id-шниками товаров, попавших в фид
				$r = new Y4YM_Write_File(
					'-1;;;' . PHP_EOL,
					sprintf( 'ids-in-xml-feed-%s.tmp', $this->get_feed_id() ),
					$this->get_feed_id(),
					'create',
					Y4YM_PLUGIN_UPLOADS_DIR_PATH,
					'no_trim' // ! сохраняем символ переноса на другую строку
				);
				if ( false === $result ) {
					Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s `%3$s`. %4$s; %5$s: %6$s; %7$s: %8$s',
						$this->get_feed_id(),
						__( 'An error occurred while creating an empty temporary feed file', 'yml-for-yandex-market' ),
						sprintf( 'ids-in-xml-feed-%s.tmp', $this->get_feed_id() ),
						__( 'The creation of the feed has been stopped', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
					$this->stop( 'creating_temporary_feed_error' );
					return;
				}

				$planning_result = Y4YM_Cron_Manager::cron_sborki_task_planning( $this->get_feed_id() );
				if ( false === $planning_result ) {
					Y4YM_Error_Log::record( sprintf(
						'FEED #%1$s; ERROR: %2$s `y4ym_cron_sborki` %3$s 1; %4$s: %5$s; %6$s: %7$s',
						$this->get_feed_id(),
						__( 'Failed to schedule a CRON task', 'yml-for-yandex-market' ),
						__( 'on step', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
				} else {
					$this->set_status_sborki( 2 );
				}

				break;
			case 2:

				// создание временных файлов товаров, входящих в фид
				$last_element_feed = (int) Y4YM_Options::get(
					'y4ym_last_element_feed_' . $this->get_feed_id(),
					0
				);
				Y4YM_Error_Log::record(
					sprintf( 'FEED #%1$s; INFO: %2$s (status_sborki = %3$s, last_element_feed = %4$s); %5$s: %6$s; %7$s: %8$s',
						$this->get_feed_id(),
						__( 'We continue to create the feed', 'yml-for-yandex-market' ),
						$this->get_status_sborki(),
						$last_element_feed,
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					)
				);

				// сразу запланируем задачу через 32 секунды
				$planning_result = Y4YM_Cron_Manager::cron_sborki_task_planning( $this->get_feed_id(), 32 );
				if ( false === $planning_result ) {
					Y4YM_Error_Log::record( sprintf(
						'FEED #%1$s; ERROR: %2$s `y4ym_cron_sborki` %3$s 2; %4$s: %5$s; %6$s: %7$s',
						$this->get_feed_id(),
						__( 'Failed to schedule a CRON task', 'yml-for-yandex-market' ),
						__( 'on step', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
				}

				$time_start = time();
				$step_export = (int) Y4YM_Options::settings_get(
					'y4ym_step_export',
					500,
					$this->get_feed_id(),
					'y4ym'
				);
				$args = apply_filters(
					'y4ym_f_query_args',
					[
						'post_type' => 'product',
						'post_status' => 'publish',
						'posts_per_page' => $step_export,
						'offset' => $last_element_feed,
						'relation' => 'AND',
						'orderby' => 'ID',
						'fields' => 'ids'
					],
					$this->get_feed_id()
				);
				Y4YM_Error_Log::record( sprintf(
					'FEED #%1$s; %2$s =>',
					$this->get_feed_id(),
					__( 'Sending a request to the database', 'yml-for-yandex-market' )
				) );
				Y4YM_Error_Log::record( $args );
				Y4YM_Error_Log::record( json_encode( $args ) );
				$products_query = new \WP_Query( $args );
				$query_time = (int) time() - $time_start;
				Y4YM_Error_Log::record( sprintf(
					'FEED #%1$s; %2$s: %3$s; %4$s: %5$s; %6$s: %7$s',
					$this->get_feed_id(),
					__( 'The query time to the database was', 'yml-for-yandex-market' ),
					$query_time,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				) );
				$script_execution_time = (int) Y4YM_Options::settings_get(
					'y4ym_script_execution_time',
					'26',
					$this->get_feed_id(),
					'y4ym'
				);
				if ( $query_time > $script_execution_time ) {
					Y4YM_Error_Log::record( sprintf(
						'FEED #%1$s; WARNING: %2$s: %3$s > %4$s. %5$s "%6$s" %7$s %8$s %9$s; %10$s: %11$s; %12$s: %13$s',
						$this->get_feed_id(),
						__( 'The query time to the database was', 'yml-for-yandex-market' ),
						$query_time,
						$script_execution_time,
						__(
							'If you experience freezes when creating the feed, try increasing the',
							'yml-for-yandex-market'
						),
						__( 'The maximum script execution time', 'yml-for-yandex-market' ),
						__( 'parameter to', 'yml-for-yandex-market' ),
						$query_time + 5,
						__( 'points', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
				}
				if ( $products_query->have_posts() ) {
					Y4YM_Error_Log::record( sprintf(
						'FEED #%1$s; %2$s: %3$s; %4$s: %5$s; %6$s: %7$s',
						$this->get_feed_id(),
						__( 'The number of records returned by the server', 'yml-for-yandex-market' ),
						count( $products_query->posts ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
					$date_successful_feed_update = Y4YM_Options::settings_get(
						'y4ym_date_successful_feed_update',
						50,
						$this->get_feed_id(),
						'y4ym'
					);
					$date_save_set = Y4YM_Options::settings_get(
						'y4ym_date_save_set',
						50,
						$this->get_feed_id(),
						'y4ym'
					);
					$result_api_products_prices = [];
					$result_api_products_stocks = [];
					for ( $i = 0; $i < count( $products_query->posts ); $i++ ) {
						$product_id = $products_query->posts[ $i ];
						Y4YM_Error_Log::record( sprintf(
							'FEED #%1$s; INFO: %2$s ID = %3$s; %4$s: %5$s; %6$s: %7$s',
							$this->get_feed_id(),
							__( 'Getting started with the product', 'yml-for-yandex-market' ),
							$product_id,
							__( 'File', 'yml-for-yandex-market' ),
							'class-y4ym-generation-xml.php',
							__( 'Line', 'yml-for-yandex-market' ),
							__LINE__
						) );
						$result_get_unit_obj = new Y4YM_Get_Unit(
							$product_id,
							$this->get_feed_id(),
							$date_successful_feed_update, // ! позволяет нам в случае чего вернуть кэш-данные товара
							$date_save_set // ! позволяет нам в случае чего вернуть кэш-данные товара
						);
						$result_xml = $result_get_unit_obj->get_result();

						// $result_api_products_prices = array_merge( $result_api_products_prices, $result_get_unit_obj->get_result_api_products_prices() );
						// $result_api_products_stocks = array_merge( $result_api_products_stocks, $result_get_unit_obj->get_result_api_products_stocks() );
						// вместо array_merge в цикле:
						foreach ( $result_get_unit_obj->get_result_api_products_prices() as $item ) {
							$result_api_products_prices[] = $item;
						}
						foreach ( $result_get_unit_obj->get_result_api_products_stocks() as $item ) {
							$result_api_products_stocks[] = $item;
						}

						// Remove hex and control characters from PHP string
						$result_xml = y4ym_remove_special_characters( $result_xml );
						new Y4YM_Write_File(
							$result_xml,
							sprintf( '%s.tmp', $product_id ),
							$this->get_feed_id()
						);
						$ids_in_xml = $result_get_unit_obj->get_ids_in_xml();
						$ids_in_xml = sprintf( $ids_in_xml, $product_id, PHP_EOL );
						new Y4YM_Write_File(
							$ids_in_xml,
							sprintf( 'ids-in-xml-feed-%s.tmp', $this->get_feed_id() ),
							$this->get_feed_id(),
							'append'
						);
						$result_get_unit_obj->save_items( $this->get_run_id() ); // отчёты: что товар дал в фид

						$time_end = time();
						$time = $time_end - $time_start;
						if ( $time > $script_execution_time ) {
							$this->send_batch_to_yandex_api( $result_api_products_prices, $result_api_products_stocks );
							// Очищаем только если отправили
							$result_api_products_prices = [];
							$result_api_products_stocks = [];
							break;
						} else {
							$last_element_feed++;
						}

						if (
							count( $result_api_products_prices ) >= 30
							|| count( $result_api_products_stocks ) >= 30
						) {
							$this->send_batch_to_yandex_api( $result_api_products_prices, $result_api_products_stocks );

							// Очищаем только если отправили
							$result_api_products_prices = [];
							$result_api_products_stocks = [];
						}
						//Y4YM_Error_Log::record(
						//	'$product_id = ' . $product_id
						//);
						// usleep( 200000 ); // притормозим на 0,2 секунды
					}
					if ( ! empty( $result_api_products_prices ) || ! empty( $result_api_products_stocks ) ) {
						$this->send_batch_to_yandex_api( $result_api_products_prices, $result_api_products_stocks );
					}
					Y4YM_Options::update(
						'y4ym_last_element_feed_' . $this->get_feed_id(),
						$last_element_feed,
						'no'
					);
				} else {
					Y4YM_Error_Log::record( sprintf(
						'FEED #%1$s; %2$s: 0; %3$s: %4$s; %5$s: %6$s',
						$this->get_feed_id(),
						__( 'The number of records returned by the server', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
					$this->set_status_sborki( 3 );
				}

				break;
			case 3:

				// сразу запланируем задачу через 32 секунды
				$planning_result = Y4YM_Cron_Manager::cron_sborki_task_planning( $this->get_feed_id(), 32 );

				// постов нет, пишем концовку файла
				$last_element_feed = (int) Y4YM_Options::get(
					'y4ym_last_element_feed_' . $this->get_feed_id(),
					0
				);
				Y4YM_Error_Log::record(
					sprintf( 'FEED #%1$s; INFO: %2$s (status_sborki = %3$s, last_element_feed = %4$s); %5$s: %6$s; %7$s: %8$s',
						$this->get_feed_id(),
						__( 'We continue to create the feed', 'yml-for-yandex-market' ),
						$this->get_status_sborki(),
						$last_element_feed,
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					)
				);
				// все товары пройдены: товары, которых в этой сборке не было, ушли из фида - убираем их из отчётов
				if ( $this->get_run_id() > 0 ) {
					Y4YM_Reports::purge_stale( $this->get_feed_id(), $this->get_run_id() );
				}

				$result_xml = $this->get_feed_footer( 'run(); case 3; line ' . __LINE__ );
				// обновляем временный файл фида
				if ( is_multisite() ) {
					$feed_tmp_full_file_name = sprintf( '%1$s-feed-yml-%2$s-tmp.xml',
						$this->get_prefix_feed(),
						get_current_blog_id()
					);
				} else {
					$feed_tmp_full_file_name = sprintf( '%1$s-feed-yml-0-tmp.xml',
						$this->get_prefix_feed()
					);
				}
				$r = new Y4YM_Write_File( $result_xml, $feed_tmp_full_file_name, $this->get_feed_id() );
				$result = $r->get_result();
				if ( false === $result ) {
					Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s. %3$s; %4$s: %5$s; %6$s: %7$s',
						$this->get_feed_id(),
						__( 'In this step, an error occurred while creating a temporary feed file', 'yml-for-yandex-market' ),
						__( 'The creation of the feed has been stopped', 'yml-for-yandex-market' ),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					) );
					$this->stop( 'creating_temporary_feed_error' );
					return;
				}
				$res_rename = $this->rename_feed_file( 'case_3' );
				if ( true === $res_rename ) {
					$this->set_status_sborki( 4 );
				} else {
					$this->stop( 'rename_error' );
				}

				break;
			case 4:

				Y4YM_Error_Log::record(
					sprintf( 'FEED #%1$s; INFO: %2$s (status_sborki = %3$s); %4$s: %5$s; %6$s: %7$s',
						$this->get_feed_id(),
						__( 'Checking whether the feed needs to be archived', 'yml-for-yandex-market' ),
						$this->get_status_sborki(),
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					)
				);
				$this->archiving();
				Y4YM_Options::settings_update(
					'y4ym_date_sborki_end',
					current_time( 'Y-m-d H:i' ),
					'no',
					$this->get_feed_id(),
					'y4ym'
				);
				Y4YM_Options::settings_update(
					'y4ym_date_successful_feed_update',
					current_time( 'timestamp', 1 ),
					'no',
					$this->get_feed_id(),
					'y4ym'
				);
				$this->stop( 'success' );

				break;
			default:

				$this->stop( 'success' );

		} // end switch ( $this->get_status_sborki() )

	} // end run()

	/**
	 * Get feed header.
	 * 
	 * @return string
	 */
	public function get_feed_header() {

		$yml_rules = $this->get_feed_rules();
		$result_xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
		$format_date = Y4YM_Options::settings_get(
			'y4ym_format_date',
			'rfc_short',
			$this->get_feed_id(),
			'y4ym'
		);
		switch ( $format_date ) {
			case 'rfc_short':

				// 2022-07-17T17:47;
				$catalog_date = (string) current_time( 'Y-m-d\TH:i' );

				break;
			case 'rfc':

				// 2022-07-17T17:47:19+03:00
				$catalog_date = (string) current_time( 'c' );

				break;
			default:

				// время в unix формате 2022-03-21 17:47
				$catalog_date = (string) current_time( 'Y-m-d H:i' );
		}

		$tag_attributes_arr = [ 'date' => $catalog_date ];
		if ( $yml_rules === 'zakupki_mos' ) {
			$tag_attributes_arr['xmlns'] = 'http://market.zakupki.mos.ru/spIntegration/Yml/1.0';
		}
		$result_xml .= new Y4YM_Get_Open_Tag( 'yml_catalog', $tag_attributes_arr );
		$result_xml .= new Y4YM_Get_Open_Tag( 'shop' );
		$shop_name = stripslashes(
			Y4YM_Options::settings_get( 'y4ym_shop_name',
				get_bloginfo( 'name' ),
				$this->get_feed_id(),
				'y4ym' )
		);
		$result_xml .= new Y4YM_Get_Paired_Tag( 'name', esc_html( $shop_name ) );
		$company_name = stripslashes(
			Y4YM_Options::settings_get(
				'y4ym_company_name',
				'',
				$this->get_feed_id(),
				'y4ym'
			)
		);
		if ( ! empty( $company_name ) ) {
			$result_xml .= new Y4YM_Get_Paired_Tag( 'company', esc_html( $company_name ) );
		}
		$res_home_url = apply_filters( 'y4ym_home_url', home_url( '/' ), $this->get_feed_id() );
		$result_xml .= new Y4YM_Get_Paired_Tag( 'url', y4ym_replace_domain( $res_home_url, $this->get_feed_id() ) );
		$result_xml .= new Y4YM_Get_Paired_Tag( 'platform', 'WordPress - YML for Yandex Market' );
		$result_xml .= new Y4YM_Get_Paired_Tag( 'version', get_bloginfo( 'version' ) );
		$result_xml .= $this->get_currencies();
		$result_xml .= $this->get_delivery_pickup();
		if ( $yml_rules === 'zakupki_mos' ) {
			$result_xml .= new Y4YM_Get_Closed_Tag( 'shop' );
		}
		$result_xml .= $this->get_categories();
		$result_xml = apply_filters(
			'y4ym_f_before_offers',
			$result_xml,
			[
				'yml_rules' => $yml_rules
			],
			$this->get_feed_id()
		);
		$result_xml .= new Y4YM_Get_Open_Tag( 'offers' );
		return $result_xml;

	}

	/**
	 * Get `currencies` tag.
	 * 
	 * @see https://yandex.ru/support/merchants/ru/elements/currencies.html
	 * 
	 * @param string $tag_name
	 * @param string $result_xml
	 * 
	 * @return string Example: `<currencies><currency id="RUB" rate="1"/></currencies>`.
	 */
	public function get_currencies( $tag_name = 'currencies', $result_xml = '' ) {

		$currencies = Y4YM_Options::settings_get(
			'y4ym_currencies',
			'enabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( $currencies === 'enabled' ) {
			$currency_id_xml = $this->common_currency_switcher( 'get_currencies' );
			$attr_arr = [ 'id' => $currency_id_xml, 'rate' => '1' ];
			$result_xml = new Y4YM_Get_Open_Tag( 'currencies' );
			$result_xml .= new Y4YM_Get_Open_Tag( 'currency', $attr_arr, true );
			$result_xml .= new Y4YM_Get_Closed_Tag( 'currencies' );
		}

		return $result_xml;

	}

	/**
	 * Get YML list of categories.
	 * 
	 * @param string $result_xml
	 * 
	 * @return string
	 */
	protected function get_categories( $result_xml = '' ) {

		$yml_rules = $this->get_feed_rules();
		if ( $yml_rules === 'sales_terms' || $yml_rules === 'sets' ) {
			return $result_xml;
		}
		$categories_yml = '';
		$all_parent_flag = false;
		$all_parent_flag = apply_filters(
			'y4ym_f_all_parent_flag',
			$all_parent_flag,
			$this->get_feed_id()
		);
		$args_terms_arr = [
			'hide_empty' => false,
			'taxonomy' => 'product_cat'
		];
		$args_terms_arr = apply_filters(
			'y4ym_f_args_terms_arr',
			$args_terms_arr,
			$this->get_feed_id()
		);
		$terms = get_terms( $args_terms_arr );
		$count = count( $terms );
		if ( $count > 0 ) {
			foreach ( $terms as $term ) {
				$skip_flag_category = false;
				$skip_flag_category = apply_filters(
					'y4ym_f_skip_flag_category',
					$skip_flag_category,
					[
						'terms' => $terms,
						'term' => $term
					],
					$this->get_feed_id()
				);
				if ( true === $skip_flag_category ) {
					continue;
				}
				if ( $term->parent == 0 || true === $all_parent_flag ) {
					// у категории НЕТ родительской категории или настройками задано делать все родительскими
					$categories_attr_arr = [
						'id' => $term->term_id
					];
					$categories_attr_arr = apply_filters(
						'y4ym_f_categories_attr_arr',
						$categories_attr_arr,
						[
							'terms' => $terms,
							'term' => $term
						],
						$this->get_feed_id()
					);
					$categories_yml .= new Y4YM_Get_Paired_Tag(
						'category',
						$term->name,
						$categories_attr_arr
					);
				} else {
					// у категории ЕСТЬ родительская категория
					$categories_attr_arr = [
						'id' => $term->term_id,
						'parentId' => $term->parent
					];
					$categories_attr_arr = apply_filters(
						'y4ym_f_categories_attr_arr',
						$categories_attr_arr,
						[
							'terms' => $terms,
							'term' => $term
						],
						$this->get_feed_id()
					);
					$categories_yml .= new Y4YM_Get_Paired_Tag(
						'category',
						$term->name,
						$categories_attr_arr
					);
				}
			}
		}

		$result_xml .= new Y4YM_Get_Open_Tag( 'categories' );
		$categories_yml = apply_filters(
			'y4ym_f_categories',
			$categories_yml,
			[],
			$this->get_feed_id()
		);
		$result_xml .= $categories_yml;
		$result_xml = apply_filters(
			'y4ym_f_append_categories',
			$result_xml,
			$this->get_feed_id()
		);
		$result_xml .= new Y4YM_Get_Closed_Tag( 'categories' );

		return $result_xml;

	}

	/**
	 * Get tags `delivery-options` and `pickup-options`.
	 * 
	 * @param string $result_xml
	 * 
	 * @return string
	 */
	protected function get_delivery_pickup( $result_xml = '' ) {

		$flag = false;
		$rules_name = $this->get_feed_rules();
		$rules_obj = new Y4YM_Rules_List();
		$rules_arr = $rules_obj->get_rules_arr();
		if ( isset( $rules_arr[ $rules_name ] ) ) {
			for ( $i = 0; $i < count( $rules_arr[ $rules_name ] ); $i++ ) {
				if ( $rules_arr[ $rules_name ][ $i ] === 'delivery_options' ) {
					$flag = true;
					break;
				}
			}
		}
		if ( false === $flag ) {
			return $result_xml;
		}

		$postfix_arr = [ '', '2' ];
		for ( $i = 0; $i < count( $postfix_arr ); $i++ ) {
			$postfix = $postfix_arr[ $i ];
			$delivery_options = Y4YM_Options::settings_get(
				'y4ym_delivery_options' . $postfix,
				'disabled',
				$this->get_feed_id(),
				'y4ym'
			);
			if ( $delivery_options === 'enabled' ) {
				$cost = Y4YM_Options::settings_get(
					'y4ym_delivery_cost' . $postfix,
					'0',
					$this->get_feed_id(),
					'y4ym'
				);
				$days = Y4YM_Options::settings_get(
					'y4ym_delivery_days' . $postfix,
					'1',
					$this->get_feed_id(),
					'y4ym'
				);
				$order_before = Y4YM_Options::settings_get(
					'y4ym_order_before' . $postfix,
					'',
					$this->get_feed_id(),
					'y4ym'
				);

				$attr_arr = [ 'cost' => $cost, 'days' => $days ];
				if ( ! empty( $order_before ) ) {
					$attr_arr['order-before'] = $order_before;
				}
				$result_xml .= new Y4YM_Get_Open_Tag( 'delivery-options' );
				$result_xml .= new Y4YM_Get_Open_Tag( 'option', $attr_arr, true );
				$result_xml .= new Y4YM_Get_Closed_Tag( 'delivery-options' );
			}
		}

		$pickup_options = Y4YM_Options::settings_get(
			'y4ym_pickup_options',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( $pickup_options === 'enabled' ) {
			$cost = Y4YM_Options::settings_get(
				'y4ym_pickup_cost',
				'0',
				$this->get_feed_id(),
				'y4ym'
			);
			$days = Y4YM_Options::settings_get(
				'y4ym_pickup_days',
				'1',
				$this->get_feed_id(),
				'y4ym'
			);
			$order_before = Y4YM_Options::settings_get(
				'y4ym_pickup_order_before',
				'',
				$this->get_feed_id(),
				'y4ym'
			);

			$attr_arr = [ 'cost' => $cost, 'days' => $days ];
			if ( ! empty( $order_before ) ) {
				$attr_arr['order-before'] = $order_before;
			}
			$result_xml .= new Y4YM_Get_Open_Tag( 'pickup-options' );
			$result_xml .= new Y4YM_Get_Open_Tag( 'option', $attr_arr, true );
			$result_xml .= new Y4YM_Get_Closed_Tag( 'pickup-options' );
		}

		return $result_xml;

	}

	/**
	 * Get body of XML feed. All tags between the `offers` tag.
	 * 
	 * @param string $result_xml
	 * 
	 * @return string
	 */
	protected function get_feed_body( $result_xml = '' ) {

		$ids_in_xml_path = sprintf(
			'%1$s/y4ym/feed%2$s/ids-in-xml-feed-%2$s.tmp',
			Y4YM_SITE_UPLOADS_DIR_PATH,
			$this->get_feed_id()
		);
		$file_content = file_get_contents( $ids_in_xml_path );
		if ( false === $file_content || '' === trim( $file_content ) ) {
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s (path = %3$s); %4$s: %5$s; %6$s: %7$s',
				$this->get_feed_id(),
				__( 'The list of product IDs in the feed is empty or the temporary file has been deleted', 'yml-for-yandex-market' ),
				$ids_in_xml_path,
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
			return $result_xml;
		}
		$ids_in_xml_arr = $this->get_ids_in_xml_arr( $file_content );

		$products_count = 0;
		$name_dir = Y4YM_SITE_UPLOADS_DIR_PATH . '/y4ym/feed' . $this->get_feed_id();
		foreach ( $ids_in_xml_arr as $key => $value ) {

			$product_id = (int) $key;
			$filename = sprintf( '%s/%s.tmp', $name_dir, $product_id );

			if ( ! file_exists( $filename ) || ! is_readable( $filename ) ) {
				// в лог не пишем, но в отчётах товар, который должен был попасть в фид, помечаем ошибкой
				Y4YM_Reports::mark_error( $this->get_feed_id(), $product_id, [
					__( 'The cache file of the product was not found, the product is not in the feed', 'yml-for-yandex-market' ),
					basename( $filename )
				] );
				continue;
			}

			$offer_xml = @file_get_contents( $filename );
			if ( false === $offer_xml ) {
				Y4YM_Reports::mark_error( $this->get_feed_id(), $product_id, [
					__( 'The cache file of the product could not be read, the product is not in the feed', 'yml-for-yandex-market' ),
					basename( $filename )
				] );
				Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s {%3$s}; %4$s: %5$s; %6$s: %7$s',
					$this->get_feed_id(),
					__( 'Error reading the file', 'yml-for-yandex-market' ),
					$filename,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				) );
				continue;
			}

			if ( trim( $offer_xml ) === '' ) {
				continue;
			}

			// это условие нужно потому, что заголовок фида хранится в tmp-файле
			// с отрицательным значением и проверять его не надо
			if ( $product_id > 0 ) {

				if ( $this->check_xml_fragment( $offer_xml, $filename ) === 'not_valid' ) {
					Y4YM_Reports::mark_error( $this->get_feed_id(), $product_id, array_merge(
						[ __( 'The XML code of the product is not valid, the product is excluded from the feed', 'yml-for-yandex-market' ) ],
						$this->last_xml_errors
					) );
					continue;
				}

			}

			$result_xml .= $offer_xml;
			$products_count++;

		}

		Y4YM_Options::settings_update(
			'y4ym_count_products_in_feed',
			$products_count,
			'-1',
			$this->get_feed_id(),
			'y4ym'
		);

		return $result_xml;

	}

	/**
	 * Checking XML fragment.
	 * 
	 * @param string $offer_xml
	 * @param string $filename
	 * 
	 * @return string Maybe `valid` or `not_valid`.
	 */
	public function check_xml_fragment( $offer_xml, $filename ) {

		// Добавляем временный общий корневой элемент вокруг всего содержимого
		$wrapped_xml_content = "<wrapper>" . $offer_xml . "</wrapper>";
		// Включаем обработку внутренних ошибок
		libxml_use_internal_errors( true );
		try {
			// Создаем объект DOMDocument
			$dom = new DOMDocument();

			// Загружаем преобразованный XML
			$dom_result = $dom->loadXML( $wrapped_xml_content );

			// Проверяем успешность загрузки
			if ( ! $dom_result || ! empty( libxml_get_errors() ) ) {
				throw new Exception(
					sprintf( '%s {%s}',
						__(
							'Error checking the XML fragment',
							'yml-for-yandex-market'
						),
						$filename
					)
				);
			}
		} catch (\Exception $e) {
			$errors_list = '';
			$this->last_xml_errors = [];
			foreach ( libxml_get_errors() as $error ) {
				// для отчётов; строка и колонка - внутри фрагмента товара (с учётом обёртки `<wrapper>`)
				$this->last_xml_errors[] = sprintf(
					'%1$s: %2$s, %3$s: %4$s - %5$s',
					__( 'Line', 'yml-for-yandex-market' ),
					$error->line,
					__( 'Column', 'yml-for-yandex-market' ),
					$error->column,
					trim( $error->message )
				);
				$errors_list .= sprintf(
					'%1$s: %2$s, %3$s: %4$s - %5$s',
					__( 'Line', 'yml-for-yandex-market' ),
					$error->line,
					__( 'Column', 'yml-for-yandex-market' ),
					$error->column,
					$error->message
				);
			}
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s {%3$s [%4$s]}; %5$s: %6$s; %7$s: %8$s',
				$this->get_feed_id(),
				__( 'Error reading the file', 'yml-for-yandex-market' ),
				$e->getMessage(),
				$errors_list,
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
			libxml_clear_errors();
			return 'not_valid';
		}

		libxml_clear_errors();
		return 'valid';

	}

	/**
	 * Get feed footer.
	 * 
	 * @param string $tracing For debug.
	 * 
	 * @return string
	 */
	public function get_feed_footer( $tracing = '' ) {

		$result_xml = '';
		if ( $tracing !== 'sumulation' ) {
			$result_xml .= $this->get_feed_body( $result_xml );
			if ( empty( $result_xml ) ) {
				Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; ERROR: %2$s (%3$s); %4$s: %5$s; %6$s: %7$s',
					$this->get_feed_id(),
					__( 'Data loss when writing a feed file', 'yml-for-yandex-market' ),
					$tracing,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				) );
				return $result_xml;
			}
		}
		$result_xml .= new Y4YM_Get_Closed_Tag( 'offers' );

		$yml_rules = $this->get_feed_rules();
		if ( $yml_rules == 'yandex_direct' ||
			$yml_rules == 'yandex_direct_free_from' ||
			$yml_rules == 'yandex_direct_combined' ||
			$yml_rules == 'all_elements' ) {
			$collection_id = Y4YM_Options::settings_get(
				'y4ym_collection_id',
				'disabled',
				$this->get_feed_id(),
				'y4ym'
			);
			if ( 'enabled' === $collection_id ) {
				$result_xml .= $this->get_collections();
			}
		}

		if ( $yml_rules !== 'zakupki_mos' ) {
			$result_xml .= new Y4YM_Get_Closed_Tag( 'shop' );
		}
		$result_xml .= new Y4YM_Get_Closed_Tag( 'yml_catalog' );
		return $result_xml;

	}

	/**
	 * Get YML list of collections.
	 * 
	 * @param string $result_xml
	 * 
	 * @return string
	 */
	public function get_collections( $result_xml = '' ) {

		$collections_yml = '';
		$args_terms_arr = [
			'hide_empty' => false,
			'taxonomy' => 'yfym_collection'
		];
		$args_terms_arr = apply_filters(
			'y4ym_f_collection_args_terms_arr',
			$args_terms_arr,
			$this->get_feed_id()
		);
		$terms = get_terms( $args_terms_arr );
		$count = count( $terms );
		if ( $count > 0 ) {
			foreach ( $terms as $term ) {
				$skip_flag_collection = false;
				$skip_flag_collection = apply_filters(
					'y4ym_f_skip_flag_collection',
					$skip_flag_collection,
					[
						'terms' => $terms,
						'term' => $term
					],
					$this->get_feed_id()
				);
				if ( true === $skip_flag_collection ) {
					continue;
				}
				// у категории НЕТ родительской категории или настройками задано делать все родительскими
				$collection_attr_arr = [
					'id' => $term->term_id
				];
				$collection_attr_arr = apply_filters(
					'y4ym_f_collection_attr_arr',
					$collection_attr_arr,
					[
						'terms' => $terms,
						'term' => $term
					],
					$this->get_feed_id()
				);
				$collections_yml .= new Y4YM_Get_Open_Tag( 'collection', [ 'id' => $term->term_id ] );
				if ( get_term_meta( $term->term_id, 'yfym_collection_url', true ) !== '' ) {
					$yfym_collection_url = get_term_meta( $term->term_id, 'yfym_collection_url', true );
					$collections_yml .= new Y4YM_Get_Paired_Tag( 'url', htmlspecialchars( $yfym_collection_url, ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
				}
				if ( get_term_meta( $term->term_id, 'yfym_collection_picture', true ) !== '' ) {
					$yfym_collection_picture = get_term_meta( $term->term_id, 'yfym_collection_picture', true );
					$collections_yml .= new Y4YM_Get_Paired_Tag( 'picture', htmlspecialchars( $yfym_collection_picture, ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
				}
				if ( get_term_meta( $term->term_id, 'yfym_collection_num_product_picture', true ) !== '' ) {
					$collection_num_product_picture = (int) get_term_meta( $term->term_id, 'yfym_collection_num_product_picture', true );
				} else {
					$collection_num_product_picture = 0;
				}
				if ( $collection_num_product_picture > 0 ) {
					$args = [
						'post_type' => 'product',
						'post_status' => 'publish',
						'posts_per_page' => $collection_num_product_picture,
						'tax_query' => [
							'relation' => 'AND',
							[
								'taxonomy' => 'yfym_collection',
								'field' => 'id',
								'terms' => $term->term_id,
								'operator' => 'IN'
							]
						],
						'relation' => 'AND',
						'orderby' => 'ID',
						'fields' => 'ids'
					];
					$collection_query = new \WP_Query( $args );
					if ( $collection_query->have_posts() ) {
						for ( $i = 0; $i < count( $collection_query->posts ); $i++ ) {
							$product_id = $collection_query->posts[ $i ];
							$thumb_id = get_post_thumbnail_id( $product_id );
							$thumb_url = wp_get_attachment_image_src( $thumb_id, 'full', true );
							$collections_yml .= new Y4YM_Get_Paired_Tag(
								'picture',
								htmlspecialchars( $thumb_url[0], ENT_QUOTES | ENT_XML1, 'UTF-8' )
							);
						}
						wp_reset_query();
					}
				}

				$collections_yml .= new Y4YM_Get_Paired_Tag( 'name', $term->name );
				if ( ! empty( $term->description ) ) {
					$collections_yml .= new Y4YM_Get_Paired_Tag( 'description', $term->description );
				}
				$collections_yml .= new Y4YM_Get_Closed_Tag( 'collection' );
			}
		}

		$result_xml .= new Y4YM_Get_Open_Tag( 'collections' );
		$collections_yml = apply_filters(
			'y4ym_f_collection',
			$collections_yml,
			[],
			$this->get_feed_id()
		);
		$result_xml .= $collections_yml;
		$result_xml = apply_filters(
			'yfym_append_collection_filter',
			$result_xml,
			$this->get_feed_id()
		);
		$result_xml .= new Y4YM_Get_Closed_Tag( 'collections' );

		return $result_xml;

	}

	/**
	 * Stops the creation of the feed.
	 * 
	 * @param string $reason_stop
	 * 
	 * @return void
	 */
	public function stop( $reason_stop = 'success' ) {

		if ( 'once' === Y4YM_Options::settings_get(
			'y4ym_run_cron',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		) ) {
			// если была одноразовая сборка - переводим переключатель в `отключено`
			Y4YM_Options::settings_update(
				'y4ym_run_cron',
				'disabled',
				'no',
				$this->get_feed_id(),
				'y4ym'
			);
		}
		$this->set_status_sborki( -1 );
		wp_clear_scheduled_hook( 'y4ym_cron_sborki', [ $this->get_feed_id() ] );
		do_action( 'y4ym_after_construct', $this->get_feed_id(), $reason_stop );

	}

	/**
	 * Getting product IDs in an XML feed.
	 * 
	 * @param string $file_content Содержимое файла.
	 * 
	 * @return array Возвращает массив в котором ключи - это id товаров в БД WordPress, попавшие в фид.
	 */
	protected function get_ids_in_xml_arr( $file_content ) {

		if ( '' === trim( $file_content ) ) {
			return [];
		}

		$res_arr = [];
		$file_content_string_arr = explode( PHP_EOL, $file_content );

		// Проходим по всем строкам, включая последнюю (если она есть)
		// Важно: explode может вернуть элементы с пустыми строками в конце
		foreach ( $file_content_string_arr as $line ) {
			$line = trim( $line );
			if ( empty( $line ) ) {
				continue; // Пропускаем пустые строки
			}

			$parts = explode( ';', $line );
			$id = isset( $parts[0] ) ? trim( $parts[0] ) : '';

			if ( ! empty( $id ) ) {
				$res_arr[ (int) $id ] = ''; // Ключуем сразу как int
			}
		}
		return $res_arr;

	}

	/**
	 * Set and save status sborki.
	 * 
	 * @param int $status_sborki
	 * 
	 * @return void
	 */
	private function set_status_sborki( $status_sborki ) {

		Y4YM_Options::settings_update(
			'y4ym_status_sborki',
			(string) $status_sborki,
			'no',
			$this->get_feed_id(),
			'y4ym'
		);
		$this->status_sborki = (int) $status_sborki;

	}

	/**
	 * Set batch to Yandex Market API.
	 * 
	 * @param array $prices
	 * @param array $stocks
	 * 
	 * @return void
	 */
	private function send_batch_to_yandex_api( array $prices, array $stocks ): void {

		if ( empty( $prices ) && empty( $stocks ) ) {
			return;
		}
		$api_mode = Y4YM_Options::settings_get(
			'y4ym_api_mode',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( $this->get_feed_rules() === 'yandex_market_api' ) {
			// если у нас API правило - игнорируем опцию 'y4ym_api_mode'
			$api_mode = 'enabled';
		}
		if ( $api_mode === 'disabled' ) {
			return;
		}

		$yandex_api = new Y4YM_Api( [ 'feed_id' => $this->get_feed_id() ] );
		$yandex_api->update_products_prices( $prices );
		$yandex_api->update_products_stocks( $stocks );

	}

	/**
	 * Get feed ID.
	 * 
	 * @return string
	 */
	protected function get_feed_id() {
		return $this->feed_id;
	}

	/**
	 * Get prefix of feed.
	 * 
	 * @return string
	 */
	protected function get_prefix_feed() {
		if ( $this->get_feed_id() === '1' ) {
			return '';
		} else {
			return $this->get_feed_id();
		}
	}

	/**
	 * Get status sborki.
	 * 
	 * @return string
	 */
	protected function get_status_sborki() {
		return $this->status_sborki;
	}

	/**
	 * The number of the current build of the feed (for the reports, see `Y4YM_Reports`).
	 *
	 * @return int `0` if the feed has not been built since the reports appeared.
	 */
	public function get_run_id() {

		return (int) Y4YM_Options::settings_get( 'y4ym_reports_run_id', 0, $this->get_feed_id(), 'y4ym' );

	}

	/**
	 * Get step export.
	 * 
	 * @return string
	 */
	protected function get_step_export() {
		return $this->step_export;
	}

	/**
	 * Перименовывает временный файл фида `/y4ym/feed{1}/{1}-feed-yml-0-tmp.xml` в основной.
	 * 
	 * @param string $callback `case_3` or `quick_generation`.
	 * 
	 * @return bool
	 */
	private function rename_feed_file( string $callback = 'case_3' ) {

		Y4YM_Error_Log::record(
			sprintf( 'FEED #%1$s; INFO: run Y4YM_Generation_XML->rename_feed_file(), callback = `%2$s`; %3$s: %4$s; %5$s: %6$s',
				$this->get_feed_id(),
				$callback,
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			)
		);

		// Блокировка от повторного переименования несколькими CRON-запусками.
		$lock_key = 'y4ym_rename_lock_' . $this->get_feed_id();
		if ( get_transient( $lock_key ) ) {
			Y4YM_Error_Log::record(
				sprintf(
					'FEED #%1$s; INFO: %2$s (callback = `%3$s`); %4$s: %5$s; %6$s: %7$s',
					$this->get_feed_id(),
					__( 'Skip rename — lock is active, another task already processing', 'yml-for-yandex-market' ),
					$callback,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				)
			);
			return true; // ? может лучше тут вернуть false
		}

		// Устанавливаем блокировку на 15 секунд — этого достаточно для переименования файла.
		set_transient( $lock_key, '1', 15 );

		if ( empty( $this->get_prefix_feed() ) ) {
			$folder_index = '1';
		} else {
			$folder_index = $this->get_prefix_feed();
		}

		// Путь к временному файлу
		if ( is_multisite() ) {
			$feed_tmp_full_file_name = sprintf( '%1$s/feed%2$s/%3$s-feed-yml-%4$s-tmp.xml',
				Y4YM_PLUGIN_UPLOADS_DIR_PATH,
				$folder_index,
				$this->get_prefix_feed(),
				get_current_blog_id()
			);
		} else {
			$feed_tmp_full_file_name = sprintf( '%1$s/feed%2$s/%3$s-feed-yml-0-tmp.xml',
				Y4YM_PLUGIN_UPLOADS_DIR_PATH,
				$folder_index,
				$this->get_prefix_feed()
			);
		}

		$feed_file_meta_obj = new Y4YM_Feed_File_Meta( $this->get_feed_id() );

		// /home/site.ru/public_html/wp-content/uploads/feed-yml-0.xml
		$feed_new_path = sprintf( '%s/%s',
			Y4YM_SITE_UPLOADS_DIR_PATH,
			$feed_file_meta_obj->get_feed_full_filename( true )
		);

		// https://site.ru/wp-content/uploads/feed-yml-2.xml
		$feed_new_url = sprintf(
			'%1$s/%2$s',
			Y4YM_SITE_UPLOADS_URL,
			$feed_file_meta_obj->get_feed_full_filename()
		);

		// Инициализация WP_Filesystem
		if ( ! $this->init_filesystem() ) {
			Y4YM_Error_Log::record(
				sprintf( 'FEED #%1$s; ERROR: %2$s %3$s (WP_Filesystem initialization failed), callback = `%4$s`; %5$s: %6$s; %7$s: %8$s',
					$this->get_feed_id(),
					__( "I can't initialize WP_Filesystem for renaming", "yml-for-yandex-market" ),
					$feed_tmp_full_file_name,
					$callback,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				)
			);
			delete_transient( $lock_key );
			return false;
		}

		global $wp_filesystem;

		// Проверяем: если tmp-файла нет, то, возмоожно, другая CRON задача уже всё сделала. Выходим.
		if ( ! $wp_filesystem->exists( $feed_tmp_full_file_name ) ) {
			Y4YM_Error_Log::record(
				sprintf(
					'FEED #%1$s; INFO: %2$s (%3$s); callback = `%4$s`; %5$s: %6$s; %7$s: %8$s',
					$this->get_feed_id(),
					__( 'The temporary feed file no longer exists, skipping rename', 'yml-for-yandex-market' ),
					__( 'the temporary file is likely already being processed by another task', 'yml-for-yandex-market' ),
					$callback,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				)
			);
			delete_transient( $lock_key );
			return true;
		}

		// Удаляем старый файл, если он существует
		$feed_old_path = Y4YM_Options::settings_get(
			'y4ym_feed_path',
			'',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( ! empty( $feed_old_path ) && $wp_filesystem->exists( $feed_old_path ) ) {
			// Удаляем старый файл фида $feed_old_path
			if ( ! $wp_filesystem->delete( $feed_old_path ) ) {
				$last_error = error_get_last();
				Y4YM_Error_Log::record(
					sprintf( 'FEED #%1$s; ERROR: %2$s `%3$s`, last_error="%4$s", method = %5$s; %6$s: %7$s; %8$s: %9$s',
						$this->get_feed_id(),
						__( "Couldn't delete the old feed file", "yml-for-yandex-market" ),
						$feed_old_path,
						$last_error ? $last_error['message'] : 'no PHP error reported',
						isset( $wp_filesystem->method ) ? $wp_filesystem->method : 'unknown',
						__( 'File', 'yml-for-yandex-market' ),
						'class-y4ym-generation-xml.php',
						__( 'Line', 'yml-for-yandex-market' ),
						__LINE__
					)
				);
			}
		}

		// Переименовываем файл
		// $wp_filesystem->move( $from, $to ) — безопасная альтернатива rename()
		if ( ! $wp_filesystem->move( $feed_tmp_full_file_name, $feed_new_path, true ) ) {
			$last_error = error_get_last();
			Y4YM_Error_Log::record(
				sprintf(
					'FEED #%1$s; ERROR: %2$s `%3$s` %4$s `%5$s`, last_error="%6$s", method = %7$s, callback = `%8$s`; %9$s: %10$s; %11$s: %12$s',
					$this->get_feed_id(),
					__( "I can't rename the feed file from", "yml-for-yandex-market" ),
					$feed_tmp_full_file_name,
					__( 'to', 'yml-for-yandex-market' ),
					$feed_new_path,
					$last_error ? $last_error['message'] : 'no PHP error reported',
					isset( $wp_filesystem->method ) ? $wp_filesystem->method : 'unknown',
					$callback,
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				)
			);

			// выведем в лог все разрешенные mime-типы
			$allowed_mimes = get_allowed_mime_types();
			$yml_present = isset( $allowed_mimes['yml'] ) ? 'YES (' . $allowed_mimes['yml'] . ')' : 'NO';
			Y4YM_Error_Log::record(
				sprintf(
					'FEED #%1$s; MIME CHECK: yml=%2$s; all_mimes=%3$s; %4$s: %5$s; %6$s: %7$s',
					$this->get_feed_id(),
					$yml_present,
					print_r( $allowed_mimes, true ),
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				)
			);

			// и список всех зарегистрированных колбэков на хуке, чтобы увидеть, кто и с каким приоритетом висит
			global $wp_filter;
			$mime_hooks_info = [];
			if ( isset( $wp_filter['upload_mimes'] ) ) {
				foreach ( $wp_filter['upload_mimes'] as $priority => $callbacks ) {
					foreach ( $callbacks as $cb ) {
						$call_back = $cb['callback']; // ! юзаем call_back, тк callback у нас есть в аргументах текущего метода

						if ( is_array( $call_back ) ) {
							// Метод класса: [ $object, 'method' ] или [ 'Class', 'method' ]
							if ( is_object( $call_back[0] ) ) {
								$name = get_class( $call_back[0] ) . '->' . $call_back[1];
							} elseif ( is_string( $call_back[0] ) ) {
								$name = $call_back[0] . '::' . $call_back[1];
							} else {
								$name = 'array callback (unknown)';
							}
						} elseif ( $call_back instanceof \Closure ) {
							// Анонимная функция: попробуем получить имя файла и строку, если возможно
							$ref = new \ReflectionFunction( $call_back );
							$file = $ref->getFileName();
							$line = $ref->getStartLine();
							$name = sprintf( 'Closure (%s, line %d)', basename( $file ), $line );
						} elseif ( is_string( $call_back ) || is_callable( $call_back ) ) {
							// Обычная именованная функция
							$name = (string) $call_back;
						} else {
							$name = 'unknown callback type';
						}

						$mime_hooks_info[] = "priority={$priority}: {$name}";
					}
				}
			}
			Y4YM_Error_Log::record(
				sprintf(
					'FEED #%1$s; UPLOAD_MIMES HOOKS: %2$s; %3$s: %4$s; %5$s: %6$s',
					$this->get_feed_id(),
					implode( '; ', $mime_hooks_info ),
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-generation-xml.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				)
			);
			// Удаляем блокировку при ошибке переименования.
			delete_transient( $lock_key );
			return false;
		}

		// Обновляем пути и URL в настройках
		Y4YM_Options::settings_update(
			'y4ym_feed_path',
			$feed_new_path,
			'no',
			$this->get_feed_id(),
			'y4ym'
		);
		Y4YM_Options::settings_update(
			'y4ym_feed_url',
			$feed_new_url,
			'no',
			$this->get_feed_id(),
			'y4ym'
		);

		Y4YM_Error_Log::record(
			sprintf( 'FEED #%1$s; SUCCESS: %2$s (path = %3$s; url = %4$s), callback = `%5$s`; %6$s: %6$s; %8$s: %9$s',
				$this->get_feed_id(),
				__( 'The temporary feed file has been successfully renamed to the main one', 'yml-for-yandex-market' ),
				$feed_tmp_full_file_name,
				$feed_new_url,
				$callback,
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			)
		);

		// Удаляем блокировку после успешного переименования.
		delete_transient( $lock_key );

		return true;

	}

	/**
	 * Инициализирует WP_Filesystem. Обязательно использовать перед любыми операциями с файлами.
	 *
	 * @return bool
	 */
	private function init_filesystem() {

		if ( $this->filesystem_initialized ) {
			return true;
		}

		// Загружаем функции WordPress для работы с файловой системой
		require_once ABSPATH . 'wp-admin/includes/file.php';

		// Инициализируем
		$creds = request_filesystem_credentials( '', '', false, false, null );
		if ( false === $creds ) {
			return false;
		}

		if ( ! WP_Filesystem( $creds ) ) {
			return false;
		}

		$this->filesystem_initialized = true;
		return true;

	}

	/**
	 * Archiving to ZIP.
	 * 
	 * @return void
	 */
	private function archiving() {

		$archive_to_zip = Y4YM_Options::settings_get(
			'y4ym_archive_to_zip',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( $archive_to_zip === 'enabled' ) {
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; %2$s; %3$s: %4$s; %5$s: %6$s',
				$this->get_feed_id(),
				__( 'Starting archiving the feed', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );

			$feed_file_meta_obj = new Y4YM_Feed_File_Meta( $this->get_feed_id() );

			$zip = new ZipArchive();
			$zip->open(
				Y4YM_SITE_UPLOADS_DIR_PATH . '/' . $feed_file_meta_obj->get_feed_full_filename(),
				ZipArchive::CREATE | ZipArchive::OVERWRITE
			);
			$zip->addFile(
				sprintf( '%s/%s',
					Y4YM_SITE_UPLOADS_DIR_PATH,
					$feed_file_meta_obj->get_feed_full_filename( true )
				),
				$feed_file_meta_obj->get_feed_full_filename( true )
			);
			$zip->close();
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; SUCCESS: %2$s; %3$s: %4$s; %5$s: %6$s',
				$this->get_feed_id(),
				__( 'The archiving was successful', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-generation-xml.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
		}

	}

}
