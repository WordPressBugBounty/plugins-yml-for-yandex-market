<?php defined( 'WPINC' ) || exit;

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    5.14.0 (15-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 * 
 * @since      0.1.0
 * @package    Y4YM
 * @subpackage Y4YM/admin
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class Y4YM_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since 0.1.0
	 * @access private
	 * @var string $plugin_name The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since 0.1.0
	 * @access private
	 * @va string $version The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since 0.1.0
	 * @param string $plugin_name  The name of this plugin.
	 * @param string $version The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Registers all administrative hooks and actions through the given loader.
	 *
	 * This method sets up the plugin's backend functionality by attaching callbacks for:
	 * - Enqueuing admin styles and scripts.
	 * - Loading auxiliary classes on `init`.
	 * - Integrating with WooCommerce product data (tabs, fields, variations, inventory).
	 * - Saving custom meta data for products and variations.
	 * - Adding the plugin menu item to the WordPress admin sidebar.
	 * - Handling form submissions and displaying admin notices.
	 * - Supporting AJAX requests (e.g. Select2 search).
	 * - Extending feedback with additional diagnostic information.
	 *
	 * The loader ensures proper priority and execution context for each hook.
	 *
	 * @since   1.0.0
	 * @access  public
	 *
	 * @param Y4YM_Loader $loader The loader instance responsible for managing WordPress hooks in the admin area.
	 *
	 * @return void
	 */
	public function init_hooks( Y4YM_Loader $loader ) {

		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_styles' );
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_scripts' );

		// вызываем служебные классы в админке
		$loader->add_action( 'init', $this, 'enqueue_classes' );

		// добавляем вкладку на страницу товара вукомерц
		$loader->add_action( 'woocommerce_product_data_tabs', $this, 'add_woocommerce_product_data_tab' );
		$loader->add_action( 'admin_footer', $this, 'set_product_data_tab_icon' );
		$loader->add_action( 'woocommerce_product_data_panels', $this, 'add_fields_to_product_data_tab' );
		$loader->add_action( 'woocommerce_product_options_sku', $this, 'add_fields_to_inventory_product_data_tab' );
		$loader->add_action( 'save_post', $this, 'save_product_post_meta', 50, 3 );
		$loader->add_action( 'woocommerce_product_after_variable_attributes', $this, 'add_fields_to_variable_settings', 10, 3 );
		$loader->add_action( 'woocommerce_save_product_variation', $this, 'save_variation_product_post_meta', 10, 2 );
		$loader->add_action( 'plugin_action_links', $this, 'add_plugin_action_links', 10, 4 );

		// печатаем скрипты в футере админки
		$loader->add_action(
			'admin_footer',
			$this,
			'print_admin_footer_script',
			99
		);

		// Add menu item
		$loader->add_action( 'admin_menu', $this, 'add_plugin_admin_menu' );

		// слушаем кнопку сабмита
		$loader->add_action( 'admin_init', $this, 'listen_submits' );

		// выводим различные оповещения
		$loader->add_action( 'admin_init', $this, 'notices' );

		// Фильтр в перую очередь для того, чтобы работало сохранение настроек если мультиселект пуст.
		$loader->add_filter(
			'y4ym_f_flag_save_if_empty',
			$this,
			'flag_save_if_empty',
			10,
			2
		);

		// select2 - place 1 from 5
		// https://github.com/woocommerce/selectWoo
		// https://rudrastyh.com/wordpress/select2-for-metaboxes-with-ajax.html	
		$loader->add_action(
			'wp_ajax_y4ym_select2', // wp_ajax_{action}
			$this,
			'select2_get_posts_ajax_callback'
		);

		// дополнительная информация для фидбэка
		$loader->add_action( 'y4ym_f_feedback_additional_info', $this, 'feedback_additional_info', 11 );

	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Y4YM_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Y4YM_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */
		wp_enqueue_style( 'jquery-ui-core' );

		wp_enqueue_style(
			$this->plugin_name,
			plugin_dir_url( __FILE__ ) . 'css/y4ym-admin.css',
			[],
			$this->version,
			'all'
		);

		// Color Picker - place 1 from 4
		wp_enqueue_style( 'wp-color-picker' );

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    0.1.0
	 * 
	 * @return void
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Y4YM_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Y4YM_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( 'jquery-ui-core' );
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_script(
			$this->plugin_name,
			plugin_dir_url( __FILE__ ) . 'js/y4ym-admin.js',
			[ 'jquery-ui-sortable', 'jquery' ],
			$this->version,
			false
		);

		// Color Picker - place 2 from 4
		wp_enqueue_script( 'wp-color-picker' );

		// select2 - place 2 from 5
		wp_enqueue_style(
			'select2',
			plugin_dir_url( __FILE__ ) . 'css/select2.min.css',
			[],
			$this->version,
			true // $in_footer = true
		);
		wp_enqueue_script(
			'select2',
			plugin_dir_url( __FILE__ ) . 'js/select2.min.js',
			[ 'jquery' ],
			$this->version,
			true
		);
		// Select2 integration script (наш custom)
		wp_enqueue_script(
			'wplspms_orders',
			plugin_dir_url( __FILE__ ) . 'js/select2.js',
			[ 'jquery', 'select2' ],
			$this->version,
			true
		);
		// end select2 - place 2 from 5

	}

	/**
	 * Register the classes for the admin area.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function enqueue_classes() {

		new Y4YM_Feedback( [
			'plugin_version' => Y4YM_PLUGIN_VERSION,
			'logs_url' => Y4YM_PLUGIN_UPLOADS_DIR_URL . '/' . Y4YM_Error_Log::get_log_file_name(),
			'logs_path' => Y4YM_PLUGIN_UPLOADS_DIR_PATH . '/' . Y4YM_Error_Log::get_log_file_name()
		] );
		new ICPD_Promo( 'y4ym' );

	}

	/**
	 * Print scripts in the footer of the admin panel.
	 * 
	 * Function for `admin_footer` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @param string $data The data to print.
	 * 
	 * @return void
	 */
	public function print_admin_footer_script( $data ) {

		// Color Picker - place 3 from 4
		// https://wp-kama.ru/id_4621/vyibora-tsveta-iris-color-picker-v-wordpress.html 
		// http://automattic.github.io/Iris/
		?>
		<script type="text/javascript">jQuery(document).ready(function ($) {
				var myOptions = {
					// устанавливает цвет по умолчанию, также цвет по умолчанию из атрибута value у input
					defaultColor: false,
					// функция обратного вызова, срабатывающая каждый раз при выборе цвета (когда водите мышкой по палитре)
					change: function (event, ui) { },
					// функция обратного вызова, срабатывающая при очистке (сбросе) цвета
					clear: function () { },
					// спрятать ли выбор цвета при загрузке палитра будет появляться при клике
					hide: true,
					// показывать ли группу стандартных цветов внизу палитры 
					// можно добавить свои цвета указав их в массиве: ['#125', '#459', '#78b', '#ab0', '#de3', '#f0f']
					palettes: true
				}
				$('#y4ym_color_picker').wpColorPicker(myOptions);
			});</script>
	<?php // HACK: по хорошему нужно в цикле парсить поля с ColorPicker и выводит ID в скрипте автоматически 

	}

	/**
	 * The callback function. Usage in `select2` fields.
	 * 
	 * Function for `wp_ajax_y4ym_select2` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function select2_get_posts_ajax_callback() {

		// we will pass post IDs and titles to this array
		$return = [];

		// you can use WP_Query, query_posts() or get_posts() here - it doesn't matter
		$search_results = new WP_Query( [
			's' => $_GET['q'], // the search query
			'post_status' => 'publish', // if you don't want drafts to be returned
			'post_type' => [ 'product', 'product_variation' ],
			'ignore_sticky_posts' => 1,
			'posts_per_page' => 50 // how much to show at once
		] );
		if ( $search_results->have_posts() ) {
			while ( $search_results->have_posts() ) {
				$search_results->the_post();
				// shorten the title a little
				$title = ( mb_strlen( $search_results->post->post_title ) > 50 ) ? mb_substr( $search_results->post->post_title, 0, 49 ) . '...' : $search_results->post->post_title;
				$return[] = [ $search_results->post->ID, $title . ' (' . $search_results->post->post_name . ')' ]; // array( Post ID, Post Title )
			}
		}
		echo json_encode( $return );
		die;

	}

	/**
	 * Register the administration menu for this plugin into the WordPress Dashboard menu. 
	 * Add a settings page for this plugin to the Admin menu.
	 * Function for `admin_menu` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function add_plugin_admin_menu() {

		add_menu_page(
			'YML for Yandex Market',
			__( 'Y4YM', 'yml-for-yandex-market' ),
			'manage_woocommerce',
			$this->plugin_name,
			[ $this, 'display_plugin_settings_page' ],
			plugin_dir_url( __FILE__ ) . 'icons/yml-18x18.svg',
			56
		);

		add_submenu_page(
			$this->plugin_name,
			__( 'Reports', 'yml-for-yandex-market' ),
			__( 'Reports', 'yml-for-yandex-market' ),
			'manage_woocommerce',
			$this->plugin_name . '-reports',
			[ $this, 'display_plugin_reports_page' ]
		);

		add_submenu_page(
			$this->plugin_name,
			__( 'Debug page', 'yml-for-yandex-market' ),
			__( 'Debug page', 'yml-for-yandex-market' ),
			'manage_woocommerce',
			$this->plugin_name . '-debug',
			[ $this, 'display_plugin_debug_page' ]
		);

		add_submenu_page(
			$this->plugin_name,
			__( 'Extensions', 'yml-for-yandex-market' ),
			sprintf(
				'<span style="font-weight: 700; text-transform: uppercase;">%s</span>',
				__( 'More features', 'yml-for-yandex-market' )
			),
			'manage_woocommerce',
			$this->plugin_name . '-extensions',
			[ $this, 'display_plugin_extensions_page' ]
		);

	}

	/**
	 * Render the Settings page for this plugin.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function display_plugin_settings_page() {

		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/settings-page/class-y4ym-settigs-page.php';
		$settings_page = new Y4YM_Settings_Page();
		$settings_page->render();

	}

	/**
	 * Render the Reports page: the result of the last build of the feed (what every product gave to the feed,
	 * why it was skipped and what went wrong).
	 *
	 * @since 5.14.0
	 *
	 * @return void
	 */
	public function display_plugin_reports_page() {

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/reports-page/class-y4ym-reports-page.php';
		$reports_page = new Y4YM_Reports_Page();
		$reports_page->render();

	}

	/**
	 * Render the Debug page for this plugin.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function display_plugin_debug_page() {

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/debug-page/class-y4ym-debug-page.php';
		$debug_page = new Y4YM_Debug_Page();
		$debug_page->render();

	}

	/**
	 * Render the Extensions page for this plugin.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function display_plugin_extensions_page() {

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/extensions-page/class-y4ym-extensions-page.php';
		$debug_page = new Y4YM_Extensions_Page();
		$debug_page->render();

	}

	/**
	 * Listen submits buttons. 
	 * 
	 * Function for `admin_init` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function listen_submits() {

		// сохранение настроек фида
		if ( isset( $_REQUEST['y4ym_submit_action'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'y4ym_nonce_action', 'y4ym_nonce_field' ) ) {
				$this->save_plugin_option();
			}
		}

		// создание фида
		if ( isset( $_REQUEST['y4ym_submit_action_add_new_feed'] ) ) {
			if ( ! empty( $_POST )
				&& check_admin_referer( 'y4ym_nonce_action_add_new_feed', 'y4ym_nonce_field_add_new_feed' ) ) {
				$this->add_new_feed();
			}
		}

		// массовое удаление фидов по чекбоксу checkbox_xml_file
		if ( isset( $_GET['y4ym_form_id'] ) && ( $_GET['y4ym_form_id'] === 'y4ym_wp_list_table' ) ) {
			if ( is_array( $_GET['checkbox_xml_file'] ) && ! empty( $_GET['checkbox_xml_file'] ) ) {
				if ( check_admin_referer( 'y4ym_nonce_action_f', 'y4ym_nonce_field_f' ) ) {
					if ( $_GET['action'] === 'delete' || $_GET['action2'] === 'delete' ) {
						$this->delete_feed();
					}

					if ( $_GET['action'] === 'recreate_feed' || $_GET['action2'] === 'recreate_feed' ) {
						$this->recreate_feed();
					}
				}
			}
		}

		// дублировать фид
		if ( isset( $_GET['feed_id'] )
			&& isset( $_GET['_wpnonce'] )
			&& isset( $_GET['action'] )
			&& sanitize_text_field( $_GET['action'] ) === 'duplicate'
		) {
			$feed_id = (string) sanitize_text_field( $_GET['feed_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nonce_duplicate' . $feed_id ) ) {
				$this->duplicate_feed( $feed_id );
			}
		}

		// проверка API
		if ( isset( $_REQUEST['y4ym_check_action'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'y4ym_nonce_action', 'y4ym_nonce_field' ) ) {
				if ( ! current_user_can( 'manage_woocommerce' ) ) {
					return;
				}
				$feed_id = isset( $_GET['feed_id'] ) ? (string) sanitize_text_field( $_GET['feed_id'] ) : '1';
				$obj = new Y4YM_Api( [ 'feed_id' => $feed_id ] );
				$result = $obj->get_campaigns();
				if ( true === $result['status'] ) {
					$class = 'success';
					$message = sprintf( '<strong style="font-weight: 700;">%1$s!</strong>',
						__( 'API connection was successful', 'yml-for-yandex-market' )
					);
				} else {
					$class = 'error';
					$message = sprintf(
						'<strong style="%1$s">%2$s!</strong><br/>
					<strong style="%1$s">error_code:</strong> %3$s. <strong style="%1$s">error_msg:</strong> %4$s',
						'font-weight: 700;',
						__( 'API connection error', 'yml-for-yandex-market' ),
						esc_html( $result['errors'][0]->code ),
						esc_html( $result['errors'][0]->message )
					);
					Y4YM_Error_Log::record( $result );
				}
				new Y4YM_Set_Admin_Notices( $message, $class );
			}
		}

		// сохранение опций на странице отладки
		if ( isset( $_REQUEST['y4ym_submit_action_debug_options'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'y4ym_nonce_action', 'y4ym_nonce_field' ) ) {
				$this->save_debug_options();
			}
		}

		// очистка файла логов
		if ( isset( $_REQUEST['y4ym_submit_action_clear_logs'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'y4ym_nonce_action', 'y4ym_nonce_field' ) ) {
				$this->clear_logs();
			}
		}

	}

	/**
	 * Show notifications in the admin panel. 
	 * 
	 * Function for `admin_init` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function notices() {

		if ( is_multisite() ) {
			$plugin_notifications = get_blog_option( get_current_blog_id(), 'y4ym_plugin_notifications', 'enabled' );
			$settings_arr = get_blog_option( get_current_blog_id(), 'y4ym_settings_arr', [] );
		} else {
			$plugin_notifications = get_option( 'y4ym_plugin_notifications', 'enabled' );
			$settings_arr = get_option( 'y4ym_settings_arr', [] );
		}
		if ( $plugin_notifications === 'disabled' ) {
			return;
		}
		if ( ! empty( $settings_arr ) ) {
			$feed_ids_arr = array_keys( $settings_arr );
			if ( ! empty( $feed_ids_arr ) ) {

				for ( $i = 0; $i < count( $feed_ids_arr ); $i++ ) {
					$feed_id_str = (string) $feed_ids_arr[ $i ];

					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_status_sborki'] ) ) {
						$status_sboki = $settings_arr[ $feed_id_str ]['y4ym_status_sborki'];

						switch ( $status_sboki ) {
							case '1':
								new Y4YM_Set_Admin_Notices(
									sprintf( '<span class="y4ym_bold">Y4YM:</span> Feed #%s. %s.',
										$feed_id_str,
										__( 'Creating feed headers', 'yml-for-yandex-market' )
									),
									'success'
								);
								break;
							case '2':
								$last_element_feed = (int) Y4YM_Options::get(
									'y4ym_last_element_feed_' . $feed_id_str,
									0
								);
								new Y4YM_Set_Admin_Notices(
									sprintf( '<span class="y4ym_bold">Y4YM:</span> Feed #%s. %s. %s: %s',
										$feed_id_str,
										__( 'Creating temporary feed files', 'yml-for-yandex-market' ),
										__( 'The number of processed products', 'yml-for-yandex-market' ),
										$last_element_feed
									),
									'success'
								);
								break;
							case '3':
								new Y4YM_Set_Admin_Notices(
									sprintf( '<span class="y4ym_bold">Y4YM:</span> Feed #%s. %s.',
										$feed_id_str,
										__( 'Gluing the feed', 'yml-for-yandex-market' )
									),
									'success'
								);
								break;
							case '4':
								new Y4YM_Set_Admin_Notices(
									sprintf( '<span class="y4ym_bold">Y4YM:</span> Feed #%s. %s...',
										$feed_id_str,
										__( 'Completing the assembly', 'yml-for-yandex-market' )
									),
									'success'
								);
								break;
						}

					}
				}
			}
		}

	}

	/**
	 * Save the plugin option.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function save_plugin_option() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$feed_id = isset( $_POST['y4ym_feed_id_for_save'] )
			? sanitize_text_field( wp_unslash( $_POST['y4ym_feed_id_for_save'] ) )
			: '';
		// Feed IDs are always positive integers. Anything else (e.g. `1/../../..`) is a path traversal attempt,
		// since the feed ID is later used as a part of a file system path.
		if ( ! ctype_digit( $feed_id ) ) {
			Y4YM_Error_Log::record( 'SECURITY: Invalid feed_id detected: ' . $feed_id );
			new Y4YM_Set_Admin_Notices(
				__( 'Invalid feed ID', 'yml-for-yandex-market' ),
				'error'
			);
			return;
		}
		Y4YM_Options::settings_update(
			'y4ym_date_save_set',
			current_time( 'timestamp', 1 ),
			'no',
			$feed_id,
			'y4ym'
		);

		$plugin_date = new Y4YM_Data();
		$options_name_and_default_date_arr = $plugin_date->get_opts_name_and_def_date( 'public' );
		foreach ( $options_name_and_default_date_arr as $option_name => $value ) {
			$save_if_empty = 'no';
			$save_if_empty = apply_filters(
				'y4ym_f_flag_save_if_empty',
				$save_if_empty,
				[ 'opt_name' => $option_name ]
			);
			$this->save_plugin_set( $option_name, $feed_id, $save_if_empty );
		}
		new Y4YM_Set_Admin_Notices( __( 'Updated', 'yml-for-yandex-market' ), 'success' );

		$planning_result = Y4YM_Cron_Manager::cron_starting_feed_creation_task_planning( $feed_id );
		if ( true === $planning_result ) {
			new Y4YM_Set_Admin_Notices(
				sprintf( '%s. %s: %s',
					__(
						'The task of creating the feed has been queued for completion',
						'yml-for-yandex-market'
					),
					__( 'Feed ID', 'yml-for-yandex-market' ),
					$feed_id
				),
				'success'
			);
		}

	}

	/**
	 * Save plugin settings.
	 * 
	 * @param string $option_name
	 * @param string $feed_id
	 * @param string $save_if_empty Maybe: `empty_str`, `empty_arr` or `no`.
	 * 
	 * @return void
	 */
	private function save_plugin_set( $option_name, $feed_id, $save_if_empty = 'no' ) {

		if ( isset( $_POST[ $option_name ] ) ) {
			if ( is_array( $_POST[ $option_name ] ) ) {
				// массивы храним отдельно от других параметров
				// ? может стоит очищать через wp_kses_post_deep()
				Y4YM_Options::update( $option_name . $feed_id, $_POST[ $option_name ] );
			} else {
				$option_value = preg_replace( '#<script(.*?)>(.*?)</script>#is', '', $_POST[ $option_name ] );
				Y4YM_Options::settings_update( $option_name, $option_value, 'no', $feed_id, 'y4ym' );
			}
		} else {
			if ( 'empty_str' === $save_if_empty ) {
				Y4YM_Options::settings_update(
					$option_name,
					'',
					'no',
					$feed_id,
					'y4ym'
				);
			}
			if ( 'empty_arr' === $save_if_empty ) {
				// массивы храним отдельно от других параметров
				Y4YM_Options::update( sprintf( '%s%s', $option_name, $feed_id ), [] );
			}
		}

	}

	/**
	 * Add new feed.
	 * - Creates feed ID folder;
	 * - Adds an element to the array stored in the `y4ym_settings_arr` option;
	 * - Increase option `y4ym_last_feed_id` it by one;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function add_new_feed() {

		$errors = null;
		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'y4ym_settings_arr', [] );
			$last_feed_id = (int) get_blog_option( get_current_blog_id(), 'y4ym_last_feed_id', '0' );
		} else {
			$settings_arr = get_option( 'y4ym_settings_arr', [] );
			$last_feed_id = (int) get_option( 'y4ym_last_feed_id', '0' );
		}
		$new_feed_id_str = (string) $last_feed_id + 1;

		$name_dir = Y4YM_PLUGIN_UPLOADS_DIR_PATH . '/feed' . $new_feed_id_str;
		if ( ! wp_mkdir_p( $name_dir ) ) {
			$errors = sprintf( 'Y4YM: Y4YM_Admin: %1$s "%2$s" %3$s; %4$s: class-y4ym-admin.php; %5$s: %6$s',
				__( 'Folder creation error', 'yml-for-yandex-market' ),
				$name_dir,
				__( 'during the creation of a new feed', 'yml-for-yandex-market' ),
				__( 'Line', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				__LINE__
			);
			error_log( $errors, 0 );
		}

		if ( null === $errors ) {
			$plugin_date = new Y4YM_Data();
			$settings_arr[ $new_feed_id_str ] = $plugin_date->get_opts_name_and_def_date( 'all' );
			if ( is_multisite() ) {
				update_blog_option( get_current_blog_id(), 'y4ym_settings_arr', $settings_arr );
				update_blog_option( get_current_blog_id(), 'y4ym_last_feed_id', $new_feed_id_str );
			} else {
				update_option( 'y4ym_settings_arr', $settings_arr );
				update_option( 'y4ym_last_feed_id', $new_feed_id_str );
			}

			$url = sprintf(
				'%s?page=%s&action=%s&feed_id=%s&current_display=%s',
				admin_url(),
				esc_attr( $_REQUEST['page'] ),
				'edit',
				esc_attr( $new_feed_id_str ),
				'settings_feed',
			);
			wp_safe_redirect( $url );
		} else {
			new Y4YM_Set_Admin_Notices(
				sprintf( '%s. ID = %s',
					__(
						'Feed creation error. Failed to create a folder for temporary files',
						'yml-for-yandex-market'
					),
					esc_html( $new_feed_id_str )
				),
				'error'
			);
		}

	}

	/**
	 * Delete feed.
	 * - Remove feed ID folder;
	 * - Remove feed file;
	 * - Remove an element to the array stored in the `y4ym_settings_arr` option;
	 * - Clear CRON scheduled;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function delete_feed() {

		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'y4ym_settings_arr', [] );
		} else {
			$settings_arr = get_option( 'y4ym_settings_arr', [] );
		}

		$checkbox_xml_file_arr = $_GET['checkbox_xml_file'];
		for ( $i = 0; $i < count( $checkbox_xml_file_arr ); $i++ ) {

			// защита от CVSS 6.8 уязвимостей
			$raw_feed_id = $checkbox_xml_file_arr[ $i ] ?? '';
			// Проверяем: только цифры
			if ( ! ctype_digit( (string) $raw_feed_id ) ) {
				// Логируем подозрительную попытку
				Y4YM_Error_Log::record( 'SECURITY: Invalid feed_id detected: ' . $raw_feed_id );
				continue; // ? возможно стоит делать return, а не шерстить цикл дальше
			}
			$feed_id_str = (string) $raw_feed_id;

			y4ym_remove_directory( Y4YM_PLUGIN_UPLOADS_DIR_PATH . '/feed' . $feed_id_str );
			Y4YM_Reports::delete_feed( $feed_id_str );

			if ( isset( $settings_arr[ $feed_id_str ] ) ) {
				unset( $settings_arr[ $feed_id_str ] );
				if ( is_multisite() ) {
					delete_blog_option( get_current_blog_id(), 'y4ym_last_element_feed_' . $feed_id_str );
				} else {
					delete_option( 'y4ym_last_element_feed_' . $feed_id_str );
				}
			}

			wp_clear_scheduled_hook( 'y4ym_cron_start_feed_creation', [ $feed_id_str ] );
			wp_clear_scheduled_hook( 'y4ym_cron_sborki', [ $feed_id_str ] );

			new Y4YM_Set_Admin_Notices(
				sprintf( '%s ID = %s %s',
					__( 'Feed with', 'yml-for-yandex-market' ),
					esc_html( $feed_id_str ),
					__( 'has been successfully deleted', 'yml-for-yandex-market' )
				),
				'success'
			);
		}

		if ( is_multisite() ) {
			update_blog_option( get_current_blog_id(), 'y4ym_settings_arr', $settings_arr );
		} else {
			update_option( 'y4ym_settings_arr', $settings_arr );
		}

	}

	/**
	 * Recreate feed.
	 * - Plans tasks for creating a feed;
	 * - Print notice.
	 *
	 * @since 5.13.2
	 * 
	 * @return void
	 */
	private function recreate_feed() {

		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'y4ym_settings_arr', [] );
		} else {
			$settings_arr = get_option( 'y4ym_settings_arr', [] );
		}

		$checkbox_xml_file_arr = $_GET['checkbox_xml_file'];
		$delay_second = 0;
		for ( $i = 0; $i < count( $checkbox_xml_file_arr ); $i++ ) {

			// защита от CVSS 6.8 уязвимостей
			$raw_feed_id = $checkbox_xml_file_arr[ $i ] ?? '';
			// Проверяем: только цифры
			if ( ! ctype_digit( (string) $raw_feed_id ) ) {
				// Логируем подозрительную попытку
				Y4YM_Error_Log::record( 'SECURITY: Invalid feed_id detected: ' . $raw_feed_id );
				continue; // ? возможно стоит делать return, а не шерстить цикл дальше
			}
			$feed_id_str = (string) $raw_feed_id;

			if ( isset( $settings_arr[ $feed_id_str ] ) ) {
				unset( $settings_arr[ $feed_id_str ] );
				if ( is_multisite() ) {
					delete_blog_option( get_current_blog_id(), 'y4ym_last_element_feed_' . $feed_id_str );
				} else {
					delete_option( 'y4ym_last_element_feed_' . $feed_id_str );
				}
			}

			wp_clear_scheduled_hook( 'y4ym_cron_start_feed_creation', [ $feed_id_str ] );
			wp_clear_scheduled_hook( 'y4ym_cron_sborki', [ $feed_id_str ] );

			$planning_result = Y4YM_Cron_Manager::cron_starting_feed_creation_task_planning( $feed_id_str, $delay_second );
			if ( true === $planning_result ) {
				new Y4YM_Set_Admin_Notices(
					sprintf( '%s %s %s ID = %s',
						__( 'The task of creating the feed has been queued for completion', 'yml-for-yandex-market' ),
						__( 'for', 'yml-for-yandex-market' ),
						__( 'Feed', 'yml-for-yandex-market' ),
						esc_html( $feed_id_str )
					),
					'success'
				);
				$delay_second += 5;
			}

			$url = sprintf(
				'%s?page=yml-for-yandex-market',
				admin_url()
			);
			wp_safe_redirect( $url );

		}

	}

	/**
	 * Duplicate feed.
	 * - Creates feed ID folder;
	 * - Adds an element to the array stored in the `y4ym_settings_arr` option;
	 * - Increase option `y4ym_last_feed_id` it by one;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @param string $feed_id
	 * 
	 * @return void
	 */
	private function duplicate_feed( $feed_id ) {

		$errors = null;
		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'y4ym_settings_arr', [] );
			$last_feed_id = (int) get_blog_option( get_current_blog_id(), 'y4ym_last_feed_id', '0' );
		} else {
			$settings_arr = get_option( 'y4ym_settings_arr', [] );
			$last_feed_id = (int) get_option( 'y4ym_last_feed_id', '0' );
		}
		$new_feed_id_str = (string) $last_feed_id + 1;

		$name_dir = Y4YM_PLUGIN_UPLOADS_DIR_PATH . '/feed' . $new_feed_id_str;
		if ( ! wp_mkdir_p( $name_dir ) ) {
			$errors = sprintf( 'Y4YM: Y4YM_Admin: %1$s "%2$s" %3$s; %4$s: class-y4ym-admin.php; %5$s: %6$s',
				__( 'Folder creation error', 'yml-for-yandex-market' ),
				$name_dir,
				__( 'during the duplicate of a new feed', 'yml-for-yandex-market' ),
				__( 'Line', 'yml-for-yandex-market' ),
				__( 'File', 'yml-for-yandex-market' ),
				__LINE__
			);
			error_log( $errors, 0 );
		}

		if ( null === $errors ) {
			$new_data_arr = $settings_arr[ $feed_id ];
			// обнулим часть значений т.к фид-клон ещё не создавался
			$new_data_arr['y4ym_feed_url'] = '';
			$new_data_arr['y4ym_feed_path'] = '';
			$new_data_arr['y4ym_date_sborki_start'] = '-'; // 'Y-m-d H:i
			$new_data_arr['y4ym_date_sborki_end'] = '-'; // 'Y-m-d H:i
			$new_data_arr['y4ym_date_save_set'] = '1'; // '1' = never updated - timestamp format
			$new_data_arr['y4ym_count_products_in_feed'] = '-1';

			$settings_arr[ $new_feed_id_str ] = $new_data_arr;
			if ( is_multisite() ) {
				update_blog_option( get_current_blog_id(), 'y4ym_settings_arr', $settings_arr );
				update_blog_option( get_current_blog_id(), 'y4ym_last_feed_id', $new_feed_id_str );
			} else {
				update_option( 'y4ym_settings_arr', $settings_arr );
				update_option( 'y4ym_last_feed_id', $new_feed_id_str );
			}

			$url = sprintf(
				'%s?page=%s&action=%s&feed_id=%s&current_display=%s',
				admin_url(),
				esc_attr( $_REQUEST['page'] ),
				'edit',
				esc_attr( $new_feed_id_str ),
				'settings_feed',
			);
			wp_safe_redirect( $url );
		} else {
			new Y4YM_Set_Admin_Notices(
				sprintf( '%s. ID = %s',
					__(
						'Feed duplicate error. Failed to create a folder for temporary files',
						'yml-for-yandex-market'
					),
					esc_html( $new_feed_id_str )
				),
				'error'
			);
		}

	}

	/**
	 * Save the plugin debug options.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function save_debug_options() {

		if ( isset( $_POST['y4ym_keeplogs'] ) ) {
			$keeplogs = sanitize_text_field( $_POST['y4ym_keeplogs'] );
		} else {
			$keeplogs = 'disabled';
		}

		if ( isset( $_POST['y4ym_plugin_notifications'] ) ) {
			$plugin_notifications = sanitize_text_field( $_POST['y4ym_plugin_notifications'] );
		} else {
			$plugin_notifications = 'disabled';
		}

		if ( is_multisite() ) {
			update_blog_option( get_current_blog_id(), 'y4ym_keeplogs', $keeplogs );
			update_blog_option( get_current_blog_id(), 'y4ym_plugin_notifications', $plugin_notifications );
		} else {
			update_option( 'y4ym_keeplogs', $keeplogs );
			update_option( 'y4ym_plugin_notifications', $plugin_notifications );
		}
		new Y4YM_Set_Admin_Notices( __( 'Updated', 'yml-for-yandex-market' ), 'success' );

	}

	/**
	 * Clear plugin logs.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function clear_logs() {

		$logs_file_name = Y4YM_PLUGIN_UPLOADS_DIR_PATH . '/' . Y4YM_Error_Log::get_log_file_name();
		if ( file_exists( $logs_file_name ) ) {
			$res = wp_delete_file( $logs_file_name );
		} else {
			$res = false;
		}
		if ( true === $res ) {
			$message = __( 'Logs were cleared', 'yml-for-yandex-market' );
			$class = 'success';
		} else {
			$message = __(
				'Error accessing log file. The log file may have been deleted previously',
				'yml-for-yandex-market'
			);
			$class = 'warning';
		}
		new Y4YM_Set_Admin_Notices( $message, $class );

	}

	/**
	 * Флаг для того, чтобы работало сохранение настроек если мультиселект пуст.
	 * Function for `y4ym_f_flag_save_if_empty` action-hook.
	 * 
	 * @param string $save_if_empty
	 * @param array $args_arr
	 * 
	 * @return string
	 */
	public function flag_save_if_empty( $save_if_empty, $args_arr ) {

		if ( ! empty( $_GET ) && isset( $_GET['tab'] ) && $_GET['tab'] === 'offer_data_tab' ) {
			if ( $args_arr['opt_name'] === 'y4ym_params_arr'
				|| $args_arr['opt_name'] === 'y4ym_consists_arr'
				|| $args_arr['opt_name'] === 'y4ym_property_arr'
			) {
				$save_if_empty = 'empty_arr';
			}
		}
		if ( ! empty( $_GET ) && isset( $_GET['tab'] ) && $_GET['tab'] === 'filtration_tab' ) {
			if ( $args_arr['opt_name'] === 'y4ym_no_group_id_arr'
				|| $args_arr['opt_name'] === 'y4ym_add_in_name_arr'
			) {
				$save_if_empty = 'empty_arr';
			}
		}
		return $save_if_empty;

	}

	/**
	 * Дополнительная информация для формы обратной связи.
	 * 
	 * Function for `y4ym_f_feedback_additional_info` action-hook.
	 * 
	 * @param string $additional_info
	 * 
	 * @return string
	 */
	public function feedback_additional_info( $additional_info ) {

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
					$additional_info .= sprintf( '<h2>Feed # %s</h2>', $feed_id_str );
					// URL-фида
					if ( isset( $settings_arr[ $feed_id_str ]['y4ym_feed_url'] ) ) {
						$feed_url = $settings_arr[ $feed_id_str ]['y4ym_feed_url'];
						$feed_rules = $settings_arr[ $feed_id_str ]['y4ym_yml_rules'];
						$сount_products_in_feed = $settings_arr[ $feed_id_str ]['y4ym_count_products_in_feed'];
						$date_sborki_start = $settings_arr[ $feed_id_str ]['y4ym_date_sborki_start'];
						$date_sborki_end = $settings_arr[ $feed_id_str ]['y4ym_date_sborki_end'];
						$additional_info .= sprintf( '<p>URL: %s</p>', urldecode( $feed_url ) );
						$additional_info .= sprintf( '<p>Придерживаться правил: %s</p>', $feed_rules );
						$additional_info .= sprintf( '<p>Количество тегов offer: %s</p>', $сount_products_in_feed );
						$additional_info .= sprintf( '<p>Начало последней генерации: %s</p>', $date_sborki_start );
						$additional_info .= sprintf( '<p>Конец последней генерации: %s</p>', $date_sborki_end );
					} else {
						$additional_info .= sprintf( '<p>URL: %s</p>', '-' );
					}
				}
			}
		}
		return $additional_info;

	}

	/**
	 * Adds a tab to the product editing page WooCommerce. 
	 * 
	 * Function for `woocommerce_product_data_tabs` filter-hook.
	 * 
	 * @param array $tabs
	 *
	 * @return array
	 */
	public static function add_woocommerce_product_data_tab( $tabs ) {

		$tabs['y4ym_individual_settings_tab'] = [
			'label' => __( 'YML for Yandex Market', 'yml-for-yandex-market' ), // название вкладки
			'target' => 'y4ym_individual_settings_tab', // идентификатор вкладки
			'class' => [ 'hide_if_grouped' ], // классы управления видимостью вкладки в зависимости от типа товара
			'priority' => 70 // приоритет вывода
		];
		return $tabs;

	}

	/**
	 * Print styles in the footer of the admin panel. Adds an icon for the YML for Yandex Market tab.
	 * 
	 * Function for `admin_footer` action-hook.
	 * 
	 * @see https://rawgit.com/woothemes/woocommerce-icons/master/demo.html
	 * 
	 * @param string $data The data to print.
	 *
	 * @return void
	 */
	public function set_product_data_tab_icon( $data ) {

		printf(
			'<style>#woocommerce-product-data ul.wc-tabs li.%s_options a::before {content: url("%s");}</style>',
			'y4ym_individual_settings_tab',
			esc_html( plugin_dir_url( __FILE__ ) ) . 'icons/yml-13x13.svg'
		);

	}

	/**
	 * Function for `woocommerce_product_data_panels` filter-hook.
	 * 
	 * @return void
	 */
	public static function add_fields_to_product_data_tab() {
		global $post; ?>
		<div id="y4ym_individual_settings_tab" class="panel woocommerce_options_panel">
			<div class="options_group">
				<h2>
					<strong class="y4ym_uppercase"><?php esc_html_e(
						'Individual product settings for YML-feed',
						'yml-for-yandex-market' ); ?></strong>
				</h2>
			</div>
			<?php do_action( 'y4ym_prepend_individual_settings_tab', $post ); ?>
			<div class="options_group">
				<h2>
					<strong><?php esc_html_e(
						'Individual product settings for Yandex for sellers',
						'yml-for-yandex-market' ); ?></strong>
				</h2>
				<div class="y4ym_notice inline notice woocommerce-message">
					<p>
						<?php esc_html_e( 'Here you can set up individual settings for Yandex for sellers', 'yml-for-yandex-market' ); ?>.
						<a target="_blank" href="//yandex.ru/support/marketplace/ru/assortment/fields/">
							<?php esc_html_e( 'Read more on Yandex', 'yml-for-yandex-market' ); ?>
						</a>.
					</p>
				</div>
				<?php
				woocommerce_wp_text_input( [
					'id' => '_yfym_market_category_id',
					'label' => sprintf(
						'%s <i>[market_category_id]</i>',
						__( 'Market category ID', 'yml-for-yandex-market' )
					),
					'description' => __(
						'Do not confuse it with the "market_category" parameter',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_market_sku',
					'label' => sprintf(
						'%s <i>[market-sku]</i>',
						__( 'Product ID on Yandex', 'yml-for-yandex-market' )
					),
					'description' => __( 'Product ID on Yandex or other marketplace', 'yml-for-yandex-market' ),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_tn_ved_code',
					'label' => sprintf(
						'%s ТН ВЭД <i>[tn-ved-codes]</i>',
						__( 'Code', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <code>|</code>. <a target="_blank" href="%s">%s</a>',
						__( 'If you need to specify multiple values, separate them with a', 'yml-for-yandex-market' ),
						'//yandex.ru/support2/marketplace/ru/assortment/fields/#tn-ved-code',
						__( 'Read more on Yandex', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_ctru_code',
					'label' => sprintf(
						'%s КТРУ <i>[ctru_code]</i>',
						__( 'Code', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <code>|</code>. <a target="_blank" href="%s">%s</a>',
						__( 'If you need to specify multiple values, separate them with a', 'yml-for-yandex-market' ),
						'//yandex.ru/support/marketplace/ru/assortment/auto/yml-file#ctru-code',
						__( 'Read more on Yandex', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_select( [
					'id' => '_yfym_cargo_types',
					'label' => sprintf(
						'%s <i>[cargo-types]</i>',
						__( "I'll product marking", "yml-for-yandex-market" )
					),
					'description' => sprintf( '%s. <a target="_blank" href="%s">%s</a>',
						__( 'Optional element', 'yml-for-yandex-market' ),
						'//yandex.ru/support2/marketplace/ru/assortment/fields/#cz',
						__( 'Read more on Yandex', 'yml-for-yandex-market' )
					),
					'options' => [
						'default' => __( 'Default', 'yml-for-yandex-market' ),
						'disabled' => __( 'Disabled', 'yml-for-yandex-market' ),
						'yes' => 'CIS_REQUIRED'
					],
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_video_url',
					'label' => sprintf( '%s <i>[video]</i>', __( 'Video', 'yml-for-yandex-market' ) ),
					'description' => sprintf( '%s <strong>video</strong></strong>',
						__( 'Video URL', 'yml-for-yandex-market' )
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_min_quantity',
					'label' => sprintf(
						'%s <i>[min-quantity]</i>',
						__( 'Minimum number of products', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s. %s: %s',
						__( 'Minimum number of products per order', 'yml-for-yandex-market' ),
						__( 'For these categories only', 'yml-for-yandex-market' ),
						'"Автошины", "Грузовые шины", "Мотошины", "Диски"'
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_step_quantity',
					'label' => sprintf(
						'%s <i>[step-quantity]</i>',
						__( 'Quantum of sale', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s: %s',
						__( 'For these categories only', 'yml-for-yandex-market' ),
						'"Автошины", "Грузовые шины", "Мотошины", "Диски"'
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_warranty_days',
					'label' => sprintf(
						'%s (%s) <i>[warranty-days]</i>',
						__( 'The warranty period', 'yml-for-yandex-market' ),
						__( 'days', 'yml-for-yandex-market' )
					),
					'placeholder' => '256',
					'description' => sprintf( '%s. %s: <strong>P2Y6M10D</strong>',
						__( 'The number of days of the warranty period', 'yml-for-yandex-market' ),
						__(
							'The number that you specify here will be converted to a format ISO 8601 like',
							'yml-for-yandex-market'
						)
					),
					'desc_tip' => 'true',
					'type' => 'number',
					'custom_attributes' => [
						'step' => '1',
						'min' => '0'
					]
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_comment_warranty',
					'label' => sprintf(
						'%s <i>[comment-warranty]</i>',
						__( 'Comment on the warranty', 'yml-for-yandex-market' )
					),
					'placeholder' => '',
					'description' => __( 'Comment on the warranty', 'yml-for-yandex-market' ),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				?>
			</div>
			<div class="options_group">

				<h2><strong>
						<?php esc_html_e( 'VAT rate', 'yml-for-yandex-market' ); ?> &
						<?php esc_html_e( 'Сondition', 'yml-for-yandex-market' ); ?>
					</strong></h2>
				<?php
				woocommerce_wp_select( [
					'id' => '_yfym_individual_vat',
					'label' => sprintf( '%s <i>[vat]</i>', __( 'VAT rate', 'yml-for-yandex-market' ) ),
					'options' => [
						'global' => __( 'Use global settings', 'yml-for-yandex-market' ),
						'NO_VAT' => __( 'No VAT', 'yml-for-yandex-market' ) . ' (NO_VAT)',
						'VAT_0' => '0% (VAT_0)',
						'VAT_5' => '5% (VAT_5)',
						'VAT_7' => '7% (VAT_7)',
						'VAT_10' => '10% (VAT_10)',
						'VAT_10_110' => '10/110 (VAT_10_110)',
						'VAT_18' => '18% (VAT_18)',
						'VAT_18_118' => '18/118 (VAT_18_118)',
						'VAT_20' => '20% (VAT_20)',
						'VAT_20_120' => '20/120 VAT_20_120)',
						'VAT_22' => '22% (VAT_22)',
						'vat22' => sprintf( '22%% (vat22) (%s)',
							__( 'Use it only if VAT_22 failed', 'yml-for-yandex-market' )
						),
						'VAT_22_120' => '22/120 VAT_22_120)'
					],
					'description' => sprintf( '%s <strong>vat</strong>. <a target="_blank" href="%s">%s</a>',
						__( 'Optional element', 'yml-for-yandex-market' ),
						'//yandex.ru/support2/marketplace/ru/assortment/fields/#vat',
						__( 'Read more on Yandex', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true'
				] );
				woocommerce_wp_select( [
					'id' => '_yfym_condition',
					'label' => sprintf(
						'%s <i>[condition]</i>',
						__( 'Сondition', 'yml-for-yandex-market' )
					),
					'options' => [
						'default' => __( 'Default', 'yml-for-yandex-market' ),
						'disabled' => __( 'Disabled', 'yml-for-yandex-market' ),
						'showcasesample' => __( 'Showcase sample', 'yml-for-yandex-market' ) . ' (showcasesample)',
						'reduction' => __( 'Reduction', 'yml-for-yandex-market' ) . ' (reduction)',
						'fashionpreowned' => __( 'Fashionpreowned', 'yml-for-yandex-market' ) . ' (fashionpreowned)',
						'preowned' => __( 'Fashionpreowned', 'yml-for-yandex-market' ) . ' (preowned)',
						'likenew' => __( 'Like New', 'yml-for-yandex-market' ) . ' (likenew)'
					],
					'description' => __( 'Optional element', 'yml-for-yandex-market' ) . ' <strong>condition</strong>',
					'desc_tip' => 'true'
				] );
				woocommerce_wp_select( [
					'id' => '_yfym_quality',
					'label' => sprintf(
						'%s <i>[condition quality]</i>',
						__( 'Quality', 'yml-for-yandex-market' )
					),
					'options' => [
						'default' => __( 'Default', 'yml-for-yandex-market' ),
						'perfect' => __( 'Perfect', 'yml-for-yandex-market' ),
						'excellent' => __( 'Excellent', 'yml-for-yandex-market' ),
						'good' => __( 'Good', 'yml-for-yandex-market' ),
					],
					'description' => sprintf( '%s <strong>quality</strong> %s <strong>condition</strong>',
						__( 'Required element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_reason',
					'label' => sprintf(
						'%s <i>[condition reason]</i>',
						__( 'Reason', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>reason</strong> %s <strong>condition</strong>',
						__( 'Required element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				?>
			</div>
			<div class="options_group">
				<div class="y4ym_notice inline notice woocommerce-message">
					<p>
						<?php esc_html_e( 'Here you can set up individual options terms for this product', 'yml-for-yandex-market' ); ?>.
						<a target="_blank" href="//yandex.ru/support2/marketplace/ru/assortment/fields/#delivery">
							<?php esc_html_e( 'Read more on Yandex', 'yml-for-yandex-market' ); ?>
						</a>.
					</p>
				</div>
				<?php
				woocommerce_wp_select( [
					'id' => '_yfym_individual_delivery',
					'label' => sprintf( '%s <i>[delivery]</i>', __( 'Delivery', 'yml-for-yandex-market' ) ),
					'options' => [
						'global' => __( 'Use global settings', 'yml-for-yandex-market' ),
						'' => __( 'Disabled', 'yml-for-yandex-market' ),
						'false' => 'False',
						'true' => 'True'
					],
					'description' => sprintf( '%s <strong>delivery</strong>',
						__( 'Optional element', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_days',
					'label' => sprintf(
						'%s <i>[delivery-option days]</i>',
						__( 'Delivery days', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>days</strong> %s <strong>delivery-option</strong>',
						__( 'Required element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_cost',
					'label' => sprintf(
						'%s <i>[delivery-option cost]</i>',
						__( 'Delivery cost', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>cost</strong> %s <strong>delivery-option</strong>',
						__( 'Optional element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'number',
					'custom_attributes' => [
						'step' => '0.01',
						'min' => '0'
					]
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_order_before',
					'label' => sprintf(
						'%s <i>[delivery-option order-before]</i>',
						__( 'The time', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>order-before</strong> %s <strong>delivery-option</strong>. %s',
						__( 'Optional element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' ),
						__( 'The time in which you need to place an order to get it at this time', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				?>
			</div>
			<div class="options_group">
				<div class="y4ym_notice inline notice woocommerce-message">
					<p>
						<?php esc_html_e( 'Here you can configure the pickup conditions for this product', 'yml-for-yandex-market' ); ?>.
						<a target="_blank" href="//yandex.ru/support/marketplace/ru/assortment/fields/#pickup">
							<?php esc_html_e( 'Read more on Yandex', 'yml-for-yandex-market' ); ?>
						</a>.
					</p>
				</div>
				<?php
				woocommerce_wp_select( [
					'id' => '_yfym_individual_pickup',
					'label' => sprintf( '%s <i>[pickup]</i>', __( 'Delivery', 'yml-for-yandex-market' ) ),
					'options' => [
						'global' => __( 'Use global settings', 'yml-for-yandex-market' ),
						'' => __( 'Disabled', 'yml-for-yandex-market' ),
						'false' => 'False',
						'true' => 'True'
					],
					'description' => sprintf( '%s <strong>pickup</strong>',
						__( 'Optional element', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_pickup_days',
					'label' => sprintf(
						'%s <i>[pickup-option days]</i>',
						__( 'Delivery days', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>days</strong> %s <strong>pickup-option</strong>',
						__( 'Required element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_pickup_cost',
					'label' => sprintf(
						'%s <i>[pickup-option cost]</i>',
						__( 'Delivery cost', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>cost</strong> %s <strong>pickup-option</strong>',
						__( 'Optional element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'number',
					'custom_attributes' => [
						'step' => '0.01',
						'min' => '0'
					]
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_pickup_order_before',
					'label' => sprintf(
						'%s <i>[pickup-option order-before]</i>',
						__( 'The time', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <strong>order-before</strong> %s <strong>pickup-option</strong>. %s',
						__( 'Optional element', 'yml-for-yandex-market' ),
						__( 'of attribute', 'yml-for-yandex-market' ),
						__(
							'The time in which you need to place an order to get it at this time',
							'yml-for-yandex-market'
						)
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				?>
			</div>
			<div class="options_group">
				<h2>
					<strong><?php esc_html_e( 'Individual product settings for Yandex Direct', 'yml-for-yandex-market' ); ?></strong>
				</h2>
				<div class="y4ym_notice inline notice woocommerce-message">
					<p>
						<?php esc_html_e( 'Here you can set up individual settings for Yandex Direct', 'yml-for-yandex-market' ); ?>.
						<a target="_blank" href="//yandex.ru/support/direct/feeds/requirements-yml.html">
							<?php esc_html_e( 'Read more on Yandex', 'yml-for-yandex-market' ); ?>
						</a>.
					</p>
				</div>
				<?php
				woocommerce_wp_text_input( [
					'id' => '_yfym_market_category',
					'label' => sprintf(
						'%s <i>[market_category]</i>',
						__( 'Market category', 'yml-for-yandex-market' )
					),
					'description' => __(
						'The product category in which it should be placed on Yandex Market',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_custom_score',
					'label' => sprintf( '%s <i>[custom_score]</i>', __( 'Custom elements', 'yml-for-yandex-market' ) ),
					'description' => __( 'The value is zero or any positive integer', 'yml-for-yandex-market' ),
					'desc_tip' => 'true',
					'type' => 'number',
					'custom_attributes' => [
						'step' => '1',
						'min' => '0'
					]
				] );
				for ( $i = 0; $i < 5; $i++ ) {
					$post_meta_name = '_yfym_custom_label_' . (string) $i;
					woocommerce_wp_text_input( [
						'id' => $post_meta_name,
						'label' => sprintf(
							'%s <i>[custom_label_%s]</i>',
							__( 'Custom elements', 'yml-for-yandex-market' ),
							(string) $i
						),
						'description' => sprintf( '%s. %s. %s',
							__( 'Custom elements', 'yml-for-yandex-market' ),
							__( 'An arbitrary description', 'yml-for-yandex-market' ),
							__(
								'Latin and Cyrillic letters, numbers. The length of one element is up to 175 characters',
								'yml-for-yandex-market'
							)
						),
						'desc_tip' => 'true',
						'type' => 'text'
					] );
				}
				?>
			</div>
			<div class="options_group">
				<h2>
					<strong><?php esc_html_e( 'Individual product settings for', 'yml-for-yandex-market' ); ?> Flowwow</strong>
				</h2>
				<div class="y4ym_notice inline notice woocommerce-message">
					<p>
						<?php esc_html_e( 'Here you can set up individual settings for', 'yml-for-yandex-market' ); ?> Flowwow.
						<a target="_blank"
							href="//seller-docs.flowwow.com/2.-upravlenie-tovarami/2.11-import-yml-1/trebovaniya-k-yml-i-xml-failam">
							<?php esc_html_e( 'Read more', 'yml-for-yandex-market' ); ?>
						</a>.
					</p>
				</div>
				<?php
				woocommerce_wp_select( [
					'id' => '_yfym_compliance_document_type',
					'label' => sprintf(
						'%s <i>[compliance_document_type]</i>',
						__( 'Compliance document', 'yml-for-yandex-market' )
					),
					'options' => [
						'default' => __( 'Default', 'yml-for-yandex-market' ),
						'disabled' => __( 'Disabled', 'yml-for-yandex-market' ),
						'1' => __( 'Declaration of compliance', 'yml-for-yandex-market' ),
						'2' => __( 'Certificate of compliance', 'yml-for-yandex-market' ),
						'3' => __( 'Certificate of state registration', 'yml-for-yandex-market' ),
						'4' => __( 'The product is not subject to conformity assessment', 'yml-for-yandex-market' )
					],
					'description' => __( 'Optional element', 'yml-for-yandex-market' ) . ' <strong>compliance_document_type</strong>',
					'desc_tip' => 'true'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_compliance_document_link',
					'label' => sprintf(
						'%s (ID) <i>[compliance_document_link]</i>',
						__( 'Compliance document link', 'yml-for-yandex-market' )
					),
					'description' => __(
						'Link to the compliance document',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				?>compliance_document_link
			</div>
			<div class="options_group">
				<h2>
					<strong><?php esc_html_e( 'Individual product settings for Youla', 'yml-for-yandex-market' ); ?></strong>
				</h2>
				<div class="y4ym_notice inline notice woocommerce-message">
					<p>
						<?php esc_html_e( 'Here you can set up individual settings for Youla', 'yml-for-yandex-market' ); ?>.
						<a target="_blank" href="//cloud.mail.ru/public/rRMD/V66Ywbmy6?weblink=rRMD/V66Ywbmy6">
							<?php esc_html_e( 'Read more', 'yml-for-yandex-market' ); ?>
						</a>.
					</p>
				</div>
				<?php
				woocommerce_wp_text_input( [
					'id' => '_yfym_youlacategoryid',
					'label' => sprintf(
						'%s (ID) <i>[youlaCategoryId]</i>',
						__( 'Youla category', 'yml-for-yandex-market' )
					),
					'description' => __(
						'The product category in which it should be placed on Youla',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_youlasubcategoryid',
					'label' => sprintf(
						'%s (ID) <i>[youlaSubcategoryId]</i>',
						__( 'Youla subcategory', 'yml-for-yandex-market' )
					),
					'description' => __(
						'The product category in which it should be placed on Youla',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				?>
			</div>
			<div class="options_group">
				<h2>
					<strong><?php esc_html_e( 'Other', 'yml-for-yandex-market' ); ?></strong>
				</h2>
				<?php

				woocommerce_wp_text_input( [
					'id' => '_yfym_okpd2',
					'label' => sprintf(
						'%s ОКПД2 <i>[okpd2]</i>',
						__( 'Code', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s <code>|</code>. <a target="_blank" href="%s">%s</a>',
						__( 'If you need to specify multiple values, separate them with a', 'yml-for-yandex-market' ),
						'//help.aliexpress-cis.com/help/article/upload-yml-file#heading-trebovaniya-k-faylu',
						__( 'Read more on AliExpress', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_credit_template',
					'label' => sprintf(
						'%s <i>[credit-template]</i>',
						__( 'Credit program identifier', 'yml-for-yandex-market' )
					),
					'placeholder' => '',
					'description' => sprintf(
						'%s',
						__( 'Credit program identifier', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_supplier',
					'label' => sprintf( '%s <i>[supplier]</i>', 'ОГРН/ОГРНИП' ),
					'description' => sprintf(
						'<a target="_blank" href="//yandex.ru/support/partnermarket/registration/marketplace.html">%s</a>',
						__( 'Read more on Yandex', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_min_price',
					'label' => sprintf(
						'%s <i>[min_price]</i>',
						__( 'Minimum price', 'yml-for-yandex-market' )
					),
					'placeholder' => '0',
					'description' => __( 'Minimum price', 'yml-for-yandex-market' ),
					'type' => 'number',
					'desc_tip' => 'true',
					'custom_attributes' => [
						'step' => '0.01',
						'min' => '0'
					]
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_minorder',
					'label' => sprintf(
						'%s <i>[minorder]</i>',
						__( 'Minimum order', 'yml-for-yandex-market' )
					),
					'description' => '',
					'type' => 'text',
					'desc_tip' => 'true'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_additional_expenses',
					'label' => sprintf(
						'%s <i>[additional_expenses]</i>',
						__( 'Additional costs for the product', 'yml-for-yandex-market' )
					),
					'placeholder' => '0',
					'description' => '',
					'type' => 'number',
					'desc_tip' => 'true',
					'custom_attributes' => [
						'step' => '1',
						'min' => '0'
					]
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_cofinance_price',
					'label' => sprintf(
						'%s <i>[cofinance_price]</i>',
						__( 'Threshold for discounts', 'yml-for-yandex-market' )
					),
					'placeholder' => '0',
					'description' => __( 'Threshold for receiving discounts in Yandex Market', 'yml-for-yandex-market' ),
					'type' => 'number',
					'desc_tip' => 'true',
					'custom_attributes' => [
						'step' => '1',
						'min' => '0'
					]
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_purchase_price',
					'label' => sprintf(
						'%s <i>[purchase_price]</i>',
						__( 'Purchase price', 'yml-for-yandex-market' )
					),
					'placeholder' => '0',
					'description' => __( 'Purchase price', 'yml-for-yandex-market' ),
					'type' => 'number',
					'desc_tip' => 'true',
					'custom_attributes' => [
						'step' => '1',
						'min' => '0'
					]
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_keywords',
					'label' => sprintf(
						'%s <i>[keywords]</i>',
						__( 'Keywords', 'yml-for-yandex-market' )
					),
					'placeholder' => sprintf( '%1$s_1, %1$s_2, ... %1$s_N',
						__( 'Keywords', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%1$s_1, %1$s_2, ... %1$s_N',
						__( 'Keywords', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_certificate',
					'label' => sprintf(
						'%s <i>[certificate]</i>',
						__( 'Certificate', 'yml-for-yandex-market' )
					),
					'placeholder' => '',
					'description' => __(
						'The number of the document for the product: certificate, declaration of conformity, etc',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_comment_validity_days',
					'label' => sprintf(
						'%s <i>[comment-validity-days]</i>',
						__( 'Comment on the validity days', 'yml-for-yandex-market' )
					),
					'placeholder' => '',
					'description' => __(
						'No longer than 250 characters and no special characters',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_service_life_days',
					'label' => sprintf(
						'%s (%s) <i>[service-life-days]</i>',
						__( 'Service life days', 'yml-for-yandex-market' ),
						__( 'days', 'yml-for-yandex-market' )
					),
					'placeholder' => '256',
					'description' => sprintf( '%s. %s: <strong>P2Y6M10D</strong>',
						__( 'The number of service life days', 'yml-for-yandex-market' ),
						__(
							'The number that you specify here will be converted to a format ISO 8601 like',
							'yml-for-yandex-market'
						)
					),
					'desc_tip' => 'true',
					'type' => 'number',
					'custom_attributes' => [
						'step' => '1',
						'min' => '0'
					]
				] );
				woocommerce_wp_text_input( [
					'id' => '_yfym_comment_life_days',
					'label' => sprintf(
						'%s <i>[comment-life-days]</i>',
						__( 'Comment on the life days', 'yml-for-yandex-market' )
					),
					'placeholder' => '',
					'description' => __(
						'No longer than 250 characters and no special characters',
						'yml-for-yandex-market'
					),
					'desc_tip' => 'true',
					'type' => 'text'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_max_quantity',
					'label' => sprintf(
						'%s <i>[max-quantity]</i>',
						__( 'Maximum number of products', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s.',
						__( 'Maximum number of products per order', 'yml-for-yandex-market' )
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );

				woocommerce_wp_select( [
					'id' => '_yfym_okei',
					'label' => sprintf(
						'%s <i>[okei id="XXX">Упаковка</okei]</i>',
						__(
							'Identifier of the unit type',
							'yml-for-yandex-market'
						)
					),
					'options' => [
						'default' => __( 'Default', 'yml-for-yandex-market' )
					] + Y4YM_Registry::to_key_value_pairs( Y4YM_Registry::get_okei_list() ),
					'description' => sprintf( '%s. "Общероссийскому классификатору единиц измерения"',
						__( 'Identifier of the unit type according to', 'yml-for-yandex-market' )
					),
					'desc_tip' => 'true'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_packagetype',
					'label' => sprintf(
						'%s <i>[packageType]</i>',
						__( 'The type of packaging', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s.',
						__(
							'The type of packaging according to the directory on the Supplier Portal',
							'yml-for-yandex-market'
						)
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );

				woocommerce_wp_select( [
					'id' => '_yfym_region',
					'label' => sprintf(
						'%s <i>[region]</i>',
						__( 'Region', 'yml-for-yandex-market' )
					),
					'options' => [
						'default' => __( 'Default', 'yml-for-yandex-market' )
					] + Y4YM_Registry::to_key_value_pairs( Y4YM_Registry::get_regions_list() ),
					'description' => sprintf( '%s.',
						__(
							'Identifier of the region',
							'yml-for-yandex-market'
						)
					),
					'desc_tip' => 'true'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_ppcategory',
					'label' => sprintf(
						'%s <i>[ppCategory]</i>',
						__( 'The product category from the directory on the Supplier Portal', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s.',
						__( 'The product category from the directory on the Supplier Portal', 'yml-for-yandex-market' )
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );

				woocommerce_wp_text_input( [
					'id' => '_yfym_ste',
					'label' => sprintf(
						'%s <i>[ste]</i>',
						__( 'The CTE ID', 'yml-for-yandex-market' )
					),
					'description' => sprintf( '%s.',
						__(
							'The CTE ID on the Supplier Portal',
							'yml-for-yandex-market'
						)
					),
					'type' => 'text',
					'desc_tip' => 'true'
				] );
				?>
			</div>
			<?php do_action( 'y4ym_append_individual_settings_tab', $post ); ?>
		</div>
		<?php
	}

	/**
	 * Adding fields to the "Inventory" tab.
	 * 
	 * Function for `woocommerce_product_options_stock` action-hook.
	 * 
	 * @return void
	 */
	function add_fields_to_inventory_product_data_tab() {

		woocommerce_wp_text_input( [
			'id' => '_yfym_barcode',
			'label' => __( 'Barcode for YML', 'yml-for-yandex-market' ),
			'placeholder' => sprintf( '%s: 978020137962', __( 'For example', 'yml-for-yandex-market' ) ),
			'description' => sprintf( '%s "_yfym_barcode" %s. %s get_post_meta',
				__( 'The data of this field is stored in the', 'yml-for-yandex-market' ),
				__( 'meta field', 'yml-for-yandex-market' ),
				__( 'You can always display them in your website template using', 'yml-for-yandex-market' )
			),
			'type' => 'text',
			'desc_tip' => true
		] );

	}

	/**
	 * Save woocommerce product meta field. 
	 * 
	 * Function for `save_post` action-hook.
	 * 
	 * @param int $post_id
	 * @param WP_Post $post Post object.
	 * @param bool $update (`true` — это обновление записи; `false` — это добавление новой записи).
	 * 
	 * @return void
	 */
	public function save_product_post_meta( $post_id, $post, $update ) {

		if ( $post->post_type !== 'product' ) {
			return; // если это не товар вукомерц
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return; // если это ревизия
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return; // если это автосохранение ничего не делаем
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return; // если юзер не имеет прав
		}

		$post_meta_arr = [
			'_yfym_market_category_id',
			'_yfym_market_sku',
			'_yfym_tn_ved_code',
			'_yfym_ctru_code',
			'_yfym_cargo_types',
			'_yfym_video_url',
			'_yfym_individual_delivery',
			'_yfym_cost',
			'_yfym_days',
			'_yfym_order_before',
			'_yfym_individual_pickup',
			'_yfym_pickup_cost',
			'_yfym_pickup_days',
			'_yfym_pickup_order_before',
			'_yfym_individual_vat',
			'_yfym_condition',
			'_yfym_reason',
			'_yfym_market_category',
			'_yfym_custom_score',
			'_yfym_custom_label_0',
			'_yfym_custom_label_1',
			'_yfym_custom_label_2',
			'_yfym_custom_label_3',
			'_yfym_custom_label_4',
			'_yfym_quality',
			'_yfym_warranty_days',
			'_yfym_comment_warranty',
			'_yfym_compliance_document_type',
			'_yfym_compliance_document_link',
			'_yfym_youlacategoryid',
			'_yfym_youlasubcategoryid',
			'_yfym_okpd2',
			'_yfym_credit_template',
			'_yfym_supplier',
			'_yfym_min_quantity',
			'_yfym_step_quantity',
			'_yfym_barcode',
			'_yfym_min_price',
			'_yfym_minorder',
			'_yfym_additional_expenses',
			'_yfym_cofinance_price',
			'_yfym_purchase_price',
			'_yfym_keywords',
			'_yfym_certificate',
			'_yfym_comment_validity_days',
			'_yfym_service_life_days',
			'_yfym_comment_life_days',
			'_yfym_max_quantity',
			'_yfym_okei',
			'_yfym_packagetype',
			'_yfym_region',
			'_yfym_ppcategory',
			'_yfym_ste'
		];
		$post_meta_arr = apply_filters(
			'y4ym_f_post_meta_arr',
			$post_meta_arr
		);
		$this->save_post_meta( $post_meta_arr, $post_id );
		Y4YM_Feed_Updater::run_feeds_upd( $post_id );

	}

	/**
	 * Save post meta.
	 * 
	 * @param array $post_meta_arr
	 * @param int $post_id
	 * 
	 * @return void
	 */
	private function save_post_meta( $post_meta_arr, $post_id ) {

		for ( $i = 0; $i < count( $post_meta_arr ); $i++ ) {
			$meta_name = $post_meta_arr[ $i ];
			if ( isset( $_POST[ $meta_name ] ) ) {
				if ( empty( $_POST[ $meta_name ] ) ) {
					delete_post_meta( $post_id, $meta_name );
				} else {
					update_post_meta(
						$post_id,
						$meta_name,
						sanitize_text_field( $_POST[ $meta_name ] )
					);
				}
			}
		}

	}

	/**
	 * Add fields to variable settings.
	 * 
	 * Function for `woocommerce_product_after_variable_attributes` action-hook.
	 * 
	 * @param int     $loop           Position in the loop.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Post data. 
	 * 
	 * @return void
	 */
	public function add_fields_to_variable_settings( $loop, $variation_data, $variation ) {

		echo '<div>';
		woocommerce_wp_text_input( [
			'id' => '_yfym_barcode[' . $variation->ID . ']',
			'label' => __( 'Barcode for YML', 'yml-for-yandex-market' ),
			'placeholder' => sprintf( '%s: 978020137962', __( 'For example', 'yml-for-yandex-market' ) ),
			'description' => sprintf( '%s "_yfym_barcode" %s. %s get_post_meta',
				__( 'The data of this field is stored in the', 'yml-for-yandex-market' ),
				__( 'meta field', 'yml-for-yandex-market' ),
				__( 'You can always display them in your website template using', 'yml-for-yandex-market' )
			),
			'type' => 'text',
			'desc_tip' => 'true',
			'wrapper_class' => 'variable_description0_field form-row form-row-full',
			'value' => get_post_meta( $variation->ID, '_yfym_barcode', true )
		] );
		echo '</div>';

	}

	/**
	 * Save pwoocommerce variation product meta field. 
	 * 
	 * Function for `woocommerce_save_product_variation` action-hook.
	 * 
	 * @param int $post_id
	 * 
	 * @return void
	 */
	public function save_variation_product_post_meta( $post_id ) {

		if ( wp_is_post_revision( $post_id ) ) {
			return; // если это ревизия
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return; // если это автосохранение ничего не делаем
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return; // проверяем права юзера
		}

		// обращаем внимание на двойное подчёркивание в $woocommerce__yfym_barcode
		$woocommerce__yfym_barcode = $_POST['_yfym_barcode'][ $post_id ];
		if ( isset( $woocommerce__yfym_barcode ) && ! empty( $woocommerce__yfym_barcode ) ) {
			update_post_meta( $post_id, '_yfym_barcode', esc_attr( $woocommerce__yfym_barcode ) );
		} else {
			update_post_meta( $post_id, '_yfym_barcode', '' );
		}

	}

	/**
	 * Function for `plugin_action_links` filter-hook.
	 * 
	 * @param string[] $actions     An array of plugin action links. By default this can include `activate`, `deactivate`, and `delete`. With Multisite active this can also include `network_active` and `network_only` items.
	 * @param string   $plugin_file Path to the plugin file relative to the plugins directory.
	 * @param array    $plugin_data An array of plugin data. See get_plugin_data() and the {@see 'plugin_row_meta'} filter for the list of possible values.
	 * @param string   $context     The plugin context. By default this can include `all`,
	 * `active`, `inactive`, `recently_activated`, `upgrade`, `mustuse`, `dropins`, and `search`.
	 *
	 * @return string[]
	 */
	public function add_plugin_action_links( $actions, $plugin_file, $plugin_data, $context ) {

		if ( false === strpos( $plugin_file, 'yml-for-yandex-market/yml-for-yandex-market.php' ) ) {
			// проверка, что у нас текущий плагин
			return $actions;
		}

		$settings_link = sprintf( '<a style="%s" href="%sadmin.php?page=%s">%s</a>',
			'color: green; font-weight: 700;',
			admin_url(),
			'yml-for-yandex-market-extensions',
			__( 'More features', 'yml-for-yandex-market' )
		);
		array_unshift( $actions, $settings_link );

		$settings_link = sprintf( '<a href="%sadmin.php?page=%s">%s</a>',
			admin_url(),
			'yml-for-yandex-market',
			__( 'Settings', 'yml-for-yandex-market' )
		);
		array_unshift( $actions, $settings_link );

		return $actions;

	}

}
