<?php defined( 'WPINC' ) || exit;

/**
 * The main class for getting the XML-code of the product.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    5.14.0 (15-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds
 */

/**
 * The main class for getting the XML-code of the product.
 *
 * @since      0.1.0
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 * @depends    classes:     WC_Product_Variation
 *                          Y4YM_Get_Unit_Offer
 *                          (Y4YM_Get_Unit_Offer_Simple)
 *                          (Y4YM_Get_Unit_Offer_Varible)
 *             traits:      Y4YM_T_Get_Post_Id
 *                          Y4YM_T_Get_Feed_Id;
 *                          Y4YM_T_Get_Product
 *                          Y4YM_T_Get_Skip_Reasons_Arr
 */
class Y4YM_Get_Unit {

	use Y4YM_T_Get_Post_Id;
	use Y4YM_T_Get_Feed_Id;
	use Y4YM_T_Get_Product;
	use Y4YM_T_Get_Skip_Reasons_Arr;

	/**
	 * Result XML code.
	 * @var string
	 */
	protected $result_xml;

	/**
	 * Result products prices array for Yandex Market API.
	 * @var array
	 */
	protected $result_api_products_prices = [];

	/**
	 * Result products stocks array for Yandex Market API.
	 * @var array
	 */
	protected $result_api_products_stocks = [];

	/**
	 * Product IDs in YML feed.
	 * @var string
	 */
	protected $ids_in_xml = '';

	/**
	 * The rows for the reports (`Y4YM_Reports`): one per offer, exported or skipped.
	 * @var array
	 */
	protected $items_arr = [];

	/**
	 * `true` - the offer was taken from the cache, so `items_arr` is not known (see `is_from_cache`).
	 * @var bool
	 */
	protected $from_cache = false;

	/**
	 * The main class for getting the XML-code of the product.
	 *
	 * @param string|int $post_id
	 * @param string|int $feed_id
	 * @param string|int $date_successful_feed_update timestamp format. Example: `1794426267`.
	 * @param string|int $date_save_set timestamp format. Example: `1794426267`.
	 */
	public function __construct( $post_id, $feed_id, $date_successful_feed_update = 0, $date_save_set = 0 ) {

		$this->post_id = (int) $post_id;
		$this->feed_id = (string) $feed_id;

		$args_arr = [ 'post_id' => $post_id, 'feed_id' => $feed_id ];
		do_action( 'y4ym_before_wc_get_product', $args_arr );
		$product = wc_get_product( $post_id );
		if ( empty( $product ) ) {
			$this->result_xml = '';
			array_push(
				$this->skip_reasons_arr,
				__( 'There is no product with this ID', 'yml-for-yandex-market' )
			);
			return;
		}
		// если это вариация товара, то выходим
		if ( $product instanceof WC_Product_Variation ) {
			$this->result_xml = '';
			array_push(
				$this->skip_reasons_arr,
				__( 'This is the ID of a product variation, not the product itself', 'yml-for-yandex-market' )
			);
			return;
		}
		$this->product = $product;
		unset( $product );

		do_action( 'y4ym_after_wc_get_product', $args_arr, $this->get_product() );
		if ( null === $this->get_product()->get_date_modified() ) {
			$date_product_modified = (int) 0;
		} else {
			$date_product_modified = strtotime( $this->get_product()->get_date_modified() );
		}
		$data_from_cache = 'no';
		if (
			( (int) $date_successful_feed_update > 0 )
			&& ( (int) $date_save_set > 0 )
			// && ( (int) $date_product_modified < (int) $date_successful_feed_update )
			// && ( (int) $date_product_modified > (int) $date_save_set )
			&& ( (int) $date_successful_feed_update > $date_product_modified )
			&& ( (int) $date_successful_feed_update > $date_save_set )
		) {
			// если дата обновления фида ПОЗЖЕ даты обновления товара
			// и дата обновления фида ПОЗЖЕ даты обновления настроек фида пробуем взять данные из КЭШа
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; %2$s (ID: %3$s, %4$s > %5$s, %4$s > %6$s). %7$s; %8$s: %9$s; %10$s: %11$s',
				$this->get_feed_id(),
				__( 'The product was updated earlier than the YML feed', 'yml-for-yandex-market' ),
				$this->get_product()->get_id(),
				$date_successful_feed_update,
				$date_product_modified,
				$date_save_set,
				__( 'Requesting data from the cache', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-get-unit.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
			$data_from_cache = $this->get_result_from_tmp(); // если данные в кэше есть, тут будет `yes`
		} else {
			// нельзя брать данные из КЭШа
		}

		if ( $data_from_cache === 'no' ) {
			$this->create_code(); // создаём код одного простого или вариативного товара и заносим в $result_xml
		} else {
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; NOTICE: %2$s ID = %3$s %4$s %3$s.tmp; %5$s: %6$s; %7$s: %8$s',
				$this->get_feed_id(),
				__( 'For the product with', 'yml-for-yandex-market' ),
				$post_id,
				__( 'the data is taken from the file', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-get-unit.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
		}

	}

	/**
	 * Get result XML code.
	 * 
	 * @return string
	 */
	public function get_result() {
		return $this->result_xml;
	}

	/**
	 * Get result products prices array for Yandex Market API.
	 * 
	 * @return array
	 */
	public function get_result_api_products_prices() {
		return $this->result_api_products_prices;
	}

	/**
	 * Get result products prices array for Yandex Market API.
	 * 
	 * @return array
	 */
	public function get_result_api_products_stocks() {
		return $this->result_api_products_stocks;
	}

	/**
	 * Get product IDs in xml feed.
	 * 
	 * @return string
	 */
	public function get_ids_in_xml() {
		return $this->ids_in_xml;
	}

	/**
	 * Get the rows for the reports: what every offer of the product gave to the feed.
	 *
	 * @return array Each: `offer_id`, `state` (`exported` | `skipped`), `reasons` (texts).
	 *               Empty if the offer was taken from the cache: the rows of the last build are still true then.
	 */
	public function get_items_arr() {
		return $this->items_arr;
	}

	/**
	 * Was the offer taken from the cache.
	 *
	 * @return bool
	 */
	public function is_from_cache() {
		return $this->from_cache;
	}

	/**
	 * Saves the result of the product to the reports.
	 *
	 * If the offer was taken from the cache, the rows of the last build are kept and only marked as rows of this
	 * build: the product and the settings have not changed since, so the reasons are the same.
	 *
	 * @param int $run_id The number of the build (see `Y4YM_Generation_XML::get_run_id`).
	 *
	 * @return void
	 */
	public function save_items( $run_id ) {

		if ( empty( $this->product ) ) {
			return;
		}
		if ( $this->from_cache ) {
			Y4YM_Reports::touch_product( $this->get_feed_id(), $this->get_product()->get_id(), $run_id );
			return;
		}
		Y4YM_Reports::replace_product( $this->get_feed_id(), $this->get_product()->get_id(), $run_id, $this->items_arr );

	}

	/**
	 * Remembers the result of one offer for the reports.
	 *
	 * @param Y4YM_Get_Unit_Offer $offer_obj
	 * @param int $offer_id
	 * @param bool $exported
	 *
	 * @return void
	 */
	protected function add_item( Y4YM_Get_Unit_Offer $offer_obj, $offer_id, $exported ) {

		$reasons = $exported ? [] : $offer_obj->get_skip_reason_texts();
		if ( ! $exported && [] === $reasons ) {
			// пропущен, но причину никто не назвал (например, фильтр разработчика вернул пустой XML)
			$reasons[] = __( 'The offer was not created', 'yml-for-yandex-market' );
		}
		$this->items_arr[] = [
			'offer_id' => (int) $offer_id,
			'state' => $exported ? Y4YM_Reports::STATE_EXPORTED : Y4YM_Reports::STATE_SKIPPED,
			'reasons' => $reasons
		];

	}

	/**
	 * Creates the YML code of the product.
	 * 
	 * @return string
	 */
	protected function create_code() {

		if ( $this->get_product()->is_type( 'variable' ) ) {
			$variations_arr = $this->get_product()->get_available_variations();
			$variations_arr = apply_filters(
				'y4ym_f_variations_arr',
				$variations_arr,
				[
					'product' => $this->get_product()
				],
				$this->get_feed_id()
			);

			$variation_count = count( $variations_arr );
			$seen_offers = [];
			$stopped = false;
			if ( $variation_count > 256 ) {
				Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; WARNING: %2$s (%3$s; ID = %4$s); %5$s: %6$s; %7$s: %8$s',
					$this->get_feed_id(),
					__( 'A variation product has more than 256 variations', 'yml-for-yandex-market' ),
					$variation_count,
					$this->get_product()->get_id(),
					__( 'File', 'yml-for-yandex-market' ),
					'class-y4ym-get-unit.php',
					__( 'Line', 'yml-for-yandex-market' ),
					__LINE__
				) );
			}
			for ( $i = 0; $i < $variation_count; $i++ ) {
				$offer_id = $variations_arr[ $i ]['variation_id'];
				$offer = new WC_Product_Variation( $offer_id ); // получим вариацию

				$args_arr = [
					'feed_id' => $this->get_feed_id(),
					'product' => $this->get_product(),
					'offer' => $offer,
					'variation_count' => $variation_count
				];

				$offer_variable_obj = new Y4YM_Get_Unit_Offer_Variable( $args_arr );
				$r = $this->set_result( $offer_variable_obj );
				$exported = true === $r && ! empty( $offer_variable_obj->get_product_xml() );
				if ( $exported ) {
					$this->ids_in_xml .= sprintf( '%s;%s;%s;%s%s',
						$this->get_product()->get_id(),
						$offer->get_id(),
						$offer_variable_obj->get_feed_price(),
						$offer_variable_obj->get_feed_category_id(),
						PHP_EOL
					);
				}
				$this->add_item( $offer_variable_obj, $offer->get_id(), $exported );
				$seen_offers[ (int) $offer->get_id() ] = true;

				$stop_flag = false;
				$stop_flag = apply_filters(
					'y4ym_f_after_variable_offer_stop_flag',
					$stop_flag,
					[
						'i' => $i,
						'variation_count' => $variation_count,
						'product' => $this->get_product(),
						'offer' => $offer
					],
					$this->get_feed_id()
				);
				if ( true === $stop_flag ) {
					$stopped = true;
					break;
				}
			}

			// WooCommerce не отдаёт «недоступные» вариации (без цены, отключённые, скрытые без наличия):
			// в фид они не попадают, но пользователь должен видеть, что и почему
			if ( ! $stopped ) {
				foreach ( $this->get_product()->get_children() as $child_id ) {
					if ( isset( $seen_offers[ (int) $child_id ] ) ) {
						continue;
					}
					$this->items_arr[] = [
						'offer_id' => (int) $child_id,
						'state' => Y4YM_Reports::STATE_SKIPPED,
						'reasons' => [
							__(
								'WooCommerce does not offer this variation for sale (no price, disabled, or out of stock and hidden)',
								'yml-for-yandex-market'
							)
						]
					];
				}
			}

			// у вариативного товара нет ни одной вариации - иначе он просто не появится в отчёте
			if ( [] === $this->items_arr ) {
				$this->items_arr[] = [
					'offer_id' => (int) $this->get_product()->get_id(),
					'state' => Y4YM_Reports::STATE_SKIPPED,
					'reasons' => [ __( 'The variable product has no variations', 'yml-for-yandex-market' ) ]
				];
			}
		} else {
			$args_arr = [
				'feed_id' => $this->get_feed_id(),
				'product' => $this->get_product()
			];
			$offer_simple_obj = new Y4YM_Get_Unit_Offer_Simple( $args_arr );
			$r = $this->set_result( $offer_simple_obj );
			$exported = true === $r && ! empty( $offer_simple_obj->get_product_xml() );
			if ( $exported ) {
				$this->ids_in_xml .= sprintf( '%s;%s;%s;%s%s',
					$this->get_product()->get_id(),
					$this->get_product()->get_id(),
					$offer_simple_obj->get_feed_price(),
					$offer_simple_obj->get_feed_category_id(),
					PHP_EOL
				);
			}
			$this->add_item( $offer_simple_obj, $this->get_product()->get_id(), $exported );
		}

		return $this->get_result();

	}

	/**
	 * Get result from tmp file.
	 * 
	 * @return string `yes` - данные из кэша получены; `no` - кэш данных нет либо стоит запрет.
	 */
	protected function get_result_from_tmp() {

		$ignore_cache = Y4YM_Options::settings_get(
			'y4ym_ignore_cache',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( $ignore_cache === 'enabled' ) {
			// если `enabled` - игнорируем кэш-файлы плагина
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; %2$s; %3$s: %4$s; %5$s: %6$s',
				$this->get_feed_id(),
				__( 'The data could not be received. The cache usage ban is enabled', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-get-unit.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
			return 'no';
		}

		$tmp_file_path = sprintf(
			'%1$s/feed%2$s/%3$s.tmp',
			Y4YM_PLUGIN_UPLOADS_DIR_PATH,
			$this->get_feed_id(),
			$this->get_product()->get_id()
		);
		if ( file_exists( $tmp_file_path ) ) {
			$file_content = file_get_contents( $tmp_file_path );
		} else {
			$file_content = false;
		}
		if ( false === $file_content ) {
			Y4YM_Error_Log::record( sprintf( 'FEED #%1$s; WARNING: %2$s (%3$s); %4$s: %5$s; %6$s: %7$s',
				$this->get_feed_id(),
				__( 'Error when receiving data from the CACHE file', 'yml-for-yandex-market' ),
				$tmp_file_path,
				__( 'File', 'yml-for-yandex-market' ),
				'class-y4ym-get-unit.php',
				__( 'Line', 'yml-for-yandex-market' ),
				__LINE__
			) );
			return 'no';
		} else {
			// по кэшу нельзя узнать, почему товар или вариации пропущены: если строк отчёта нет (первая сборка
			// после обновления плагина), собираем товар заново, чтобы отчёт был полным
			if ( ! Y4YM_Reports::has_product( $this->get_feed_id(), $this->get_product()->get_id() ) ) {
				return 'no';
			}
			$this->from_cache = true;
			$this->result_xml = $file_content;
			$this->ids_in_xml = sprintf( '%s;%s;%s;%s%s',
				$this->get_product()->get_id(),
				'', // $offer->get_id()
				'', // $offer_variable_obj->get_feed_price(),
				'', // $offer_variable_obj->get_feed_category_id(),
				PHP_EOL // ! когда мы тянем товары из кэша, то теряется часть данных... но используем ли мы их?
			);
			return 'yes';
		}

	}

	/**
	 * Set result.
	 * 
	 * @param Y4YM_Get_Unit_Offer $offer_obj
	 * 
	 * @return bool
	 */
	protected function set_result( Y4YM_Get_Unit_Offer $offer_obj ) {

		if ( ! empty( $offer_obj->get_skip_reasons_arr() ) ) {
			foreach ( $offer_obj->get_skip_reasons_arr() as $value ) {
				array_push( $this->skip_reasons_arr, $value );
			}
		}
		if ( true === $offer_obj->get_do_empty_product_xml() ) {
			$this->result_xml = '';
			return false;
		} else { // если нет причин пропускать товар
			$this->result_xml .= $offer_obj->get_product_xml();
			$this->result_api_products_prices[] = $offer_obj->result_api_products_prices;
			$this->result_api_products_stocks[] = $offer_obj->result_api_products_stocks;
			return true;
		}

	}

}
