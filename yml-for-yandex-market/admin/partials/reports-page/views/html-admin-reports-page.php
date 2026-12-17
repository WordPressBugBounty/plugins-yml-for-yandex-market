<?php defined( 'WPINC' ) || exit;

/**
 * Reports page.
 *
 * @version    5.14.0 (15-12-2026)
 * @package    Y4YM
 * @subpackage Y4YM/admin/partials/reports-page/views/
 *
 * @param $view_arr['page_slug']
 * @param $view_arr['feeds_arr']    `[ feed_id => label ]`.
 * @param $view_arr['settings_url']
 * @param $view_arr['feed_id']      Only if there are feeds.
 * @param $view_arr['table']        Only if there are feeds. `Y4YM_Reports_List_Table`, the items are prepared.
 * @param $view_arr['state']        Only if there are feeds.
 * @param $view_arr['counts']       Only if there are feeds.
 * @param $view_arr['top_reasons']  Only if there are feeds.
 * @param $view_arr['last_build']   Only if there are feeds.
 * @param $view_arr['is_building']  Only if there are feeds.
 */
?>
<div id="y4ym_wrap" class="wrap">

	<div id="icon-options-general" class="icon32"></div>
	<h1><?php printf( '%s - %s',
		'YML for Yandex Market',
		esc_html__( 'Reports', 'yml-for-yandex-market' )
	); ?></h1>

	<?php if ( [] === $view_arr['feeds_arr'] ) : ?>

		<div class="notice notice-info">
			<p>
				<?php esc_html_e( 'There are no feeds yet', 'yml-for-yandex-market' ); ?>
				<a href="<?php echo esc_url( $view_arr['settings_url'] ); ?>"><?php
					 esc_html_e( 'Create a feed', 'yml-for-yandex-market' );
					 ?></a>
			</p>
		</div>

	<?php else : ?>

		<p class="description"><?php
		esc_html_e(
			'The result of the last build of the feed: which products got into the feed, why the others were skipped and what went wrong',
			'yml-for-yandex-market'
		);
		?></p>
		<p class="description"><?php
		esc_html_e(
			'Products that do not take part in the build are not included in the report: unpublished ones and products from the categories excluded in the feed settings',
			'yml-for-yandex-market'
		);
		?></p>

		<?php if ( true === $view_arr['is_building'] ) : ?>
			<div class="notice notice-info inline">
				<p><?php
				esc_html_e(
					'The feed is being built right now. The report will be complete when the build is finished',
					'yml-for-yandex-market'
				);
				?></p>
			</div>
		<?php endif; ?>

		<form method="get" id="y4ym-reports-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( $view_arr['page_slug'] ); ?>" />
			<?php
			include_once __DIR__ . '/html-admin-reports-page-feed-switcher.php';
			include_once __DIR__ . '/html-admin-reports-page-summary.php';

			$view_arr['table']->views();
			if ( '' !== $view_arr['state'] ) {
				printf( '<input type="hidden" name="state" value="%s" />', esc_attr( $view_arr['state'] ) );
			}
			$view_arr['table']->display();
			?>
		</form>

	<?php endif; ?>

</div> <!-- .wrap -->