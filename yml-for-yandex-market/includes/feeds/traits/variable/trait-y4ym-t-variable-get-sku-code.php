<?php defined( 'WPINC' ) || exit;

/**
 * Trait for variable products.
 *
 * @link       https://icopydoc.ru
 * @since      5.0.2
 * @version    5.13.2 (26-11-2026)
 *
 * @package    Y4YM
 * @subpackage Y4YM/includes/feeds/traits/variable
 */

/**
 * The trait adds `get_sku_code` methods.
 * 
 * This method allows you to return the `sku_code` tag.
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
 */
trait Y4YM_T_Variable_Get_Sku_Code {

	/**
	 * Get `sku_code` tag.
	 * 
	 * @see https://help.aliexpress-cis.com/help/article/upload-yml-file#heading-trebovaniya-k-faylu
	 * 
	 * @param string $tag_name
	 * @param string $result_xml
	 * 
	 * @return string Example: `<sku_code>XL</sku_code>`
	 */
	public function get_sku_code( $tag_name = 'sku_code', $result_xml = '' ) {

		$tag_value = '';

		$sku_code = Y4YM_Options::settings_get(
			'y4ym_sku_code',
			'disabled',
			$this->get_feed_id(),
			'y4ym'
		);
		if ( 'disabled' === $sku_code ) {
			return $result_xml;
		}
		switch ( $sku_code ) {
			case "sku": // выгружать из артикула

				$tag_value = $this->get_offer()->get_sku();
				if ( empty( $tag_value ) ) {
					$tag_value = $this->get_product()->get_sku();
				}

				break;
			case "woocommerce":

				$tag_value = $this->get_offer()->get_global_unique_id();
				if ( empty( $tag_value ) ) {
					$tag_value = $this->get_product()->get_global_unique_id();
				}

				break;
			case "products_id": // выгружать из id вариации

				$tag_value = $this->get_offer()->get_id();

				break;
			case "post_meta":

				$sku_code_post_meta = Y4YM_Options::settings_get(
					'y4ym_sku_code_post_meta',
					'',
					$this->get_feed_id(),
					'y4ym'
				);
				if ( empty( $sku_code_post_meta ) ) {
					$tag_value = '';
				} else {
					$tag_value = get_post_meta( $this->get_offer()->get_id(), $sku_code_post_meta, true );
				}

				break;
			default:

				$tag_value = apply_filters(
					'y4ym_f_variable_tag_value_switch_sku_code',
					'',
					[
						'product' => $this->get_product(),
						'offer' => $this->get_offer(),
						'switch_value' => $sku_code
					],
					$this->get_feed_id()
				);
			// if ( $tag_value == '' ) {
			// 	$tag_value = $this->get_variable_global_attribute_value( $sku_code );
			// }
		}
		$result_xml = $this->get_variable_tag( $tag_name, htmlspecialchars( $tag_value, ENT_QUOTES, 'UTF-8' ) );
		return $result_xml;

	}

}
