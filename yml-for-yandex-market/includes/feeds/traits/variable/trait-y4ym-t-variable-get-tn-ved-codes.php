<?php defined( 'WPINC' ) || exit;

/**
 * Trait for variable products.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    5.14.1 (17-12-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds/traits/variable
 */

/**
 * The trait adds `get_tn_ved_codes` method.
 * 
 * This method allows you to return the `tn-ved-codes`, `tn-ved-code` tags.
 *
 * @since      0.1.0
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds/traits/variable
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 * @depends    classes:     Y4YM_Get_Paired_Tag
 *                          Y4YM_Options
 *             methods:     get_product
 *                          get_offer
 *                          get_feed_id
 *                          get_feed_rules
 *             functions:   y4ym_get_nested_tag
 */
trait Y4YM_T_Variable_Get_Tn_Ved_Codes {

	/**
	 * Get `tn-ved-codes`, `tn-ved-code` tags.
	 * 
	 * @see https://yandex.ru/support/marketplace/assortment/fields/index.html
	 * 
	 * @param string $wrapper_tag_name
	 * @param string $result_xml
	 * 
	 * @return string Example: `<tn-ved-codes><tn-ved-code>8517610008</tn-ved-code></tn-ved-codes>`.
	 */
	public function get_tn_ved_codes( $wrapper_tag_name = 'tn-ved-codes', $result_xml = '' ) {

		$tn_ved_code = Y4YM_Options::settings_get(
			'y4ym_tn_ved_codes',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( $tn_ved_code === 'enabled' ) {
			$tag_value = $this->get_variable_product_post_meta( 'tn_ved_code' );

			// если опции нет - пробуем скопировать из другого плагина
			if ( empty( $tag_value ) ) {
				$tag_value = get_post_meta( $this->get_product()->get_id(), '_ip2y_tn_ved_code', true );
				if ( $tag_value !== '' ) {
					update_post_meta( $this->get_product()->get_id(), '_yfym_tn_ved_code', $tag_value );
				}
			}

			if ( ! empty( $tag_value ) ) {
				$yml_rules = $this->get_feed_rules();
				if ( $yml_rules === 'aliexpress' ) {
					$result_xml = $this->get_variable_tag( 'tnved', $tag_value );
				} else {
					$result_xml = y4ym_get_nested_tag( $wrapper_tag_name, 'tn-ved-code', $tag_value );
				}
			}
		}
		$result_xml = apply_filters(
			'y4ym_f_variable_tag_tn_ved_code',
			$result_xml,
			[
				'product' => $this->get_product(),
				'offer' => $this->get_offer()
			],
			$this->get_feed_id()
		);
		return $result_xml;

	}

}
