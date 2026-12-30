<?php
defined( 'ABSPATH' ) || exit;

/**
 * Trang tổng quan của menu Proselay: việc cần làm để bắt đầu, lối vào nhanh, bài Proselay gần đây
 * và chi phí AI theo tháng.
 */
class SCSEO_Dashboard {

	const SLUG = 'scseo-dashboard';

	public static function page() {
		$key      = scseo_ai_ready();
		$provider = scseo_providers()[ scseo_provider() ]['label'];
		$tokens   = false;
		$s        = scseo_settings();
		foreach ( scseo_tokens() as $name => $def ) {
			$tokens = $tokens || $s[ 'token_' . $name ] !== $def[1];
		}
		$settings = admin_url( 'admin.php?page=scseo-settings' );
		$recent   = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 6,
				'orderby'        => 'modified',
				'meta_key'       => '_scseo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		$totals = get_option( 'scseo_usage_totals', array() );
		$totals = is_array( $totals ) ? array_reverse( $totals, true ) : array();
		?>
		<div class="wrap smc-dash">
			<h1><?php esc_html_e( 'Proselay', 'proselay-ai-article-designer' ); ?></h1>

			<div class="smc-dash-actions">
				<?php do_action( 'scseo_dashboard_actions' ); ?>
				<a class="button button-hero<?php echo class_exists( 'SCSEO_Writer' ) ? '' : ' button-primary'; ?>" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><?php esc_html_e( 'Convert an existing post', 'proselay-ai-article-designer' ); ?></a>
			</div>
			<p class="description"><?php esc_html_e( 'To convert a post, open it in the editor and click "Design with Proselay". Proselay posts stay in your normal Posts list, marked with a badge.', 'proselay-ai-article-designer' ); ?></p>
			<?php if ( ! class_exists( 'SCSEO_Writer' ) ) : ?>
				<p class="description"><?php esc_html_e( 'Proselay Pro adds an AI writer with photos and internal links, converting many posts at once, and a content plan that writes and publishes posts on a schedule.', 'proselay-ai-article-designer' ); ?> <a href="<?php echo esc_url( scseo_fs()->get_upgrade_url() ); ?>"><?php esc_html_e( 'See Pro plans', 'proselay-ai-article-designer' ); ?></a></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Getting started', 'proselay-ai-article-designer' ); ?></h2>
			<ul class="smc-dash-steps">
				<li class="<?php echo $key ? 'is-done' : ''; ?>">
					<?php
					echo $key
						/* translators: %s: AI provider name, e.g. Claude (Anthropic). */
						? esc_html( sprintf( __( 'AI connected: %s', 'proselay-ai-article-designer' ), $provider ) )
						: esc_html__( 'Connect an AI provider: use the one connected to WordPress, or choose Claude, ChatGPT or Gemini and paste your API key.', 'proselay-ai-article-designer' );
					?>
					<?php if ( ! $key ) : ?>
						<a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Open Settings', 'proselay-ai-article-designer' ); ?></a>
					<?php endif; ?>
				</li>
				<li class="<?php echo $tokens ? 'is-done' : ''; ?>">
					<?php esc_html_e( 'Match your site style: click "Detect from site" in Settings so designs use your colours and fonts.', 'proselay-ai-article-designer' ); ?>
					<?php if ( ! $tokens ) : ?>
						<a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Open Settings', 'proselay-ai-article-designer' ); ?></a>
					<?php endif; ?>
				</li>
				<li class="<?php echo '' !== scseo_pexels_key() ? 'is-done' : ''; ?>">
					<?php esc_html_e( 'Get better free photos: add a free Pexels API key.', 'proselay-ai-article-designer' ); ?>
					<?php if ( '' === scseo_pexels_key() ) : ?>
						<a href="https://www.pexels.com/api/" target="_blank" rel="noopener"><?php esc_html_e( 'Get a free key', 'proselay-ai-article-designer' ); ?></a> · <a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Open Settings', 'proselay-ai-article-designer' ); ?></a>
					<?php endif; ?>
				</li>
				<li class="<?php echo $recent ? 'is-done' : ''; ?>"><?php esc_html_e( 'Create your first Proselay post.', 'proselay-ai-article-designer' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Recent Proselay posts', 'proselay-ai-article-designer' ); ?></h2>
			<?php if ( ! $recent ) : ?>
				<p><?php esc_html_e( 'No Proselay posts yet.', 'proselay-ai-article-designer' ); ?></p>
			<?php else : ?>
				<table class="widefat striped smc-dash-table">
					<thead><tr><th><?php esc_html_e( 'Post', 'proselay-ai-article-designer' ); ?></th><th><?php esc_html_e( 'Status', 'proselay-ai-article-designer' ); ?></th><th><?php esc_html_e( 'Last changed', 'proselay-ai-article-designer' ); ?></th><th><?php esc_html_e( 'AI cost', 'proselay-ai-article-designer' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $recent as $p ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( scseo_composer_url( $p->ID ) ); ?>"><?php echo esc_html( get_the_title( $p ) ); ?></a></td>
							<td><?php echo esc_html( get_post_status_object( $p->post_status ) ? get_post_status_object( $p->post_status )->label : $p->post_status ); ?></td>
							<td><?php echo esc_html( human_time_diff( (int) get_post_modified_time( 'U', true, $p ) ) ); ?></td>
							<td><?php echo esc_html( scseo_format_cost( scseo_post_cost( $p->ID ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><a href="<?php echo esc_url( scseo_list_url() ); ?>"><?php esc_html_e( 'All Proselay posts', 'proselay-ai-article-designer' ); ?></a></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'AI usage', 'proselay-ai-article-designer' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Estimated from the tokens each task used and the provider\'s list prices. Your provider\'s bill is the exact amount. Costs are shown for models with known prices.', 'proselay-ai-article-designer' ); ?></p>
			<?php if ( ! $totals ) : ?>
				<p><?php esc_html_e( 'No AI tasks yet.', 'proselay-ai-article-designer' ); ?></p>
			<?php else : ?>
				<table class="widefat striped smc-dash-table">
					<thead><tr><th><?php esc_html_e( 'Month', 'proselay-ai-article-designer' ); ?></th><th><?php esc_html_e( 'AI tasks', 'proselay-ai-article-designer' ); ?></th><th><?php esc_html_e( 'Tokens (in / out)', 'proselay-ai-article-designer' ); ?></th><th><?php esc_html_e( 'Estimated cost', 'proselay-ai-article-designer' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $totals as $month => $m ) : ?>
						<tr>
							<td><?php echo esc_html( date_i18n( 'F Y', strtotime( $month . '-01' ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $m['runs'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $m['in'] ) . ' / ' . number_format_i18n( (int) $m['out'] ) ); ?></td>
							<td>
								<?php
								echo esc_html( scseo_format_cost( (float) $m['cost'] ) );
								if ( ! empty( $m['unpriced'] ) ) {
									/* translators: %d: number of AI tasks whose model price is unknown. */
									echo ' <span class="description">' . esc_html( sprintf( _n( '(+%d task with unknown price)', '(+%d tasks with unknown price)', (int) $m['unpriced'], 'proselay-ai-article-designer' ), (int) $m['unpriced'] ) ) . '</span>';
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
