<?php defined( 'WPINC' ) || exit;

/**
 * Reports page: the choice of the feed (only when there are several).
 *
 * @version    5.14.0 (15-12-2026)
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page/views/
 *
 * @param $view_arr['feeds_arr']
 * @param $view_arr['feed_id']
 */

if ( count( $view_arr['feeds_arr'] ) < 2 ) {
	printf( '<input type="hidden" name="feed_id" value="%s" />', esc_attr( $view_arr['feed_id'] ) );
	return;
}
?>
<p>
	<label>
		<?php esc_html_e( 'Feed', 'yml-for-yandex-market' ); ?>:
		<select name="feed_id" onchange="this.form.submit()">
			<?php foreach ( $view_arr['feeds_arr'] as $feed_id => $label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $feed_id ),
					selected( $view_arr['feed_id'], (string) $feed_id, false ),
					esc_html( $label )
				);
			} ?>
		</select>
	</label>
</p>