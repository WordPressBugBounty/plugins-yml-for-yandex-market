<?php defined( 'WPINC' ) || exit;

/**
 * Reports page: the summary of the feed (when it was built and the most frequent reasons).
 *
 * @version    5.14.0 (15-12-2026)
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page/views/
 *
 * @param $view_arr['table']
 * @param $view_arr['counts']      `[ 'exported' => int, 'skipped' => int, 'error' => int ]`.
 * @param $view_arr['top_reasons'] `[ reason => count ]`.
 * @param $view_arr['last_build']
 */

if ( 0 === array_sum( $view_arr['counts'] ) ) {
	return; // фид ещё не собирался с момента появления отчётов
}
?>
<div class="y4ym-postbox postbox y4ym-reports-summary">
	<p>
		<?php if ( '' !== $view_arr['last_build'] ) {
			printf( '<strong>%1$s:</strong> %2$s. ',
				esc_html__( 'Last build', 'yml-for-yandex-market' ),
				esc_html( $view_arr['last_build'] )
			);
		}
		printf( '%1$s: %2$s, %3$s: %4$s',
			esc_html__( 'In the feed', 'yml-for-yandex-market' ),
			esc_html( number_format_i18n( $view_arr['counts'][ Y4YM_Reports::STATE_EXPORTED ] ) ),
			esc_html__( 'skipped', 'yml-for-yandex-market' ),
			esc_html( number_format_i18n( $view_arr['counts'][ Y4YM_Reports::STATE_SKIPPED ] ) )
		);
		if ( $view_arr['counts'][ Y4YM_Reports::STATE_ERROR ] > 0 ) {
			printf( ', <span class="y4ym-reports-summary__errors">%1$s: %2$s</span>',
				esc_html__( 'errors', 'yml-for-yandex-market' ),
				esc_html( number_format_i18n( $view_arr['counts'][ Y4YM_Reports::STATE_ERROR ] ) )
			);
		}
		echo '.'; ?>
	</p>

	<?php if ( [] !== $view_arr['top_reasons'] ) : ?>
		<p><strong><?php esc_html_e( 'Why the products were not included in the feed', 'yml-for-yandex-market' ); ?>:</strong>
		</p>
		<ul>
			<?php foreach ( $view_arr['top_reasons'] as $reason => $count ) {
				printf(
					'<li><a href="%1$s">%2$s</a> &mdash; %3$s</li>',
					esc_url( $view_arr['table']->get_page_url( [
						'state' => '',
						'y4ym_reason' => $reason,
						'y4ym_search' => '',
						'paged' => ''
					] ) ),
					esc_html( $reason ),
					esc_html( number_format_i18n( $count ) )
				);
			} ?>
		</ul>
	<?php endif; ?>
</div>