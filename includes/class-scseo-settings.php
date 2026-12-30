<?php
defined( 'ABSPATH' ) || exit;

class SCSEO_Settings {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_setting(
			'scseo_settings',
			'scseo_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $in ) {
		$old = scseo_settings();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		$out['provider'] = isset( $in['provider'] ) && is_string( $in['provider'] ) && isset( scseo_providers()[ $in['provider'] ] ) ? $in['provider'] : $old['provider'];
		$out['model_wordpress'] = isset( $in['model_wordpress'] ) ? scseo_clean_model( $in['model_wordpress'] ) : '';
		foreach ( scseo_providers() as $id => $p ) {
			if ( '' === $p['key'] ) {
				continue;
			}
			// Để trống ô API key nghĩa là giữ key cũ.
			$key              = isset( $in[ $p['key'] ] ) ? trim( (string) $in[ $p['key'] ] ) : '';
			$out[ $p['key'] ] = '' !== $key ? sanitize_text_field( $key ) : $old[ $p['key'] ];
			if ( ! empty( $in[ 'clear_' . $p['key'] ] ) ) {
				$out[ $p['key'] ] = '';
			}
			$model              = isset( $in[ $p['model'] ] ) ? scseo_clean_model( $in[ $p['model'] ] ) : '';
			$out[ $p['model'] ] = '' !== $model ? $model : $p['default'];
		}
		$pexels            = isset( $in['pexels_key'] ) ? trim( (string) $in['pexels_key'] ) : '';
		$out['pexels_key'] = '' !== $pexels ? sanitize_text_field( $pexels ) : $old['pexels_key'];
		if ( ! empty( $in['clear_pexels'] ) ) {
			$out['pexels_key'] = '';
		}
		$out['effort']     = isset( $in['effort'] ) && in_array( $in['effort'], array( 'low', 'medium', 'high' ), true ) ? $in['effort'] : 'medium';
		$out['width']      = (string) max( 320, min( 1600, isset( $in['width'] ) ? (int) $in['width'] : 760 ) );
		$out['style_note'] = isset( $in['style_note'] ) ? sanitize_textarea_field( $in['style_note'] ) : '';
		$out['delete_data'] = empty( $in['delete_data'] ) ? '' : '1';
		foreach ( scseo_tokens() as $name => $def ) {
			$val                     = isset( $in[ 'token_' . $name ] ) ? scseo_clean_token( sanitize_text_field( $in[ 'token_' . $name ] ) ) : '';
			$out[ 'token_' . $name ] = '' !== $val ? $val : $def[1];
		}
		return $out;
	}

	/** Trang để dò màu và font: bài mới nhất đã đăng (không phải bài Proselay), không có thì trang chủ. */
	private static function probe_url() {
		$posts = get_posts(
			array(
				'numberposts' => 1,
				'post_status' => 'publish',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_scseo',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		return add_query_arg( 'scseo_probe', 1, $posts ? get_permalink( $posts[0] ) : home_url( '/' ) );
	}

	public static function page() {
		$s       = scseo_settings();
		wp_enqueue_script( 'scseo-settings', SCSEO_URL . 'assets/settings.js', array( 'wp-i18n' ), SCSEO_VERSION, true );
		wp_set_script_translations( 'scseo-settings', 'proselay-ai-article-designer', SCSEO_DIR . 'languages' );
		wp_localize_script( 'scseo-settings', 'SCSEO_PROBE', array( 'url' => self::probe_url() ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Proselay: Settings', 'proselay-ai-article-designer' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'scseo_settings' ); ?>

				<h2><?php esc_html_e( 'AI connection', 'proselay-ai-article-designer' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="smc-provider"><?php esc_html_e( 'AI provider', 'proselay-ai-article-designer' ); ?></label></th>
						<td>
							<select id="smc-provider" name="scseo_settings[provider]">
								<?php foreach ( scseo_providers() as $id => $p ) : ?>
									<?php
									if ( 'wordpress' === $id && ! scseo_has_ai_client() ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( scseo_provider(), $id ); ?>><?php echo esc_html( $p['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Post content and the photos you choose are sent to this provider for processing; usage is billed to the account of the key.', 'proselay-ai-article-designer' ); ?></p>
						</td>
					</tr>
				</table>
				<?php if ( scseo_has_ai_client() ) : ?>
					<table class="form-table smc-provider-rows" role="presentation" data-provider="wordpress">
						<tr>
							<th scope="row"><?php esc_html_e( 'Connection', 'proselay-ai-article-designer' ); ?></th>
							<td>
								<p><?php echo scseo_ai_client_ready() ? esc_html__( 'An AI provider is connected to this site.', 'proselay-ai-article-designer' ) : esc_html__( 'No AI provider is connected to this site yet.', 'proselay-ai-article-designer' ); ?>
									<?php if ( current_user_can( 'manage_options' ) ) : ?>
										<a href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>"><?php esc_html_e( 'Open Connectors', 'proselay-ai-article-designer' ); ?></a>
									<?php endif; ?>
								</p>
								<p class="description"><?php esc_html_e( 'WordPress keeps the API key and shares the connection with other plugins. Long posts can take several minutes without showing progress; if your host cuts them off, choose a provider above and use your own key instead.', 'proselay-ai-article-designer' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smc-model-wordpress"><?php esc_html_e( 'Model', 'proselay-ai-article-designer' ); ?></label></th>
							<td>
								<input type="text" id="smc-model-wordpress" name="scseo_settings[model_wordpress]" class="regular-text code" value="<?php echo esc_attr( $s['model_wordpress'] ); ?>" placeholder="<?php esc_attr_e( 'Automatic', 'proselay-ai-article-designer' ); ?>">
								<p class="description"><?php esc_html_e( 'Optional. Type an exact model ID to prefer that model.', 'proselay-ai-article-designer' ); ?></p>
							</td>
						</tr>
					</table>
				<?php endif; ?>
				<?php foreach ( scseo_providers() as $id => $p ) : ?>
					<?php
					if ( '' === $p['key'] ) {
						continue;
					}
					?>
					<?php $has = '' !== scseo_api_key( $id ); ?>
					<table class="form-table smc-provider-rows" role="presentation" data-provider="<?php echo esc_attr( $id ); ?>">
						<tr>
							<th scope="row"><label for="smc-key-<?php echo esc_attr( $id ); ?>">
								<?php
								/* translators: %s: AI provider name, e.g. Google Gemini. */
								echo esc_html( sprintf( __( '%s API key', 'proselay-ai-article-designer' ), $p['label'] ) );
								?>
							</label></th>
							<td>
								<?php if ( defined( $p['const'] ) && constant( $p['const'] ) ) : ?>
									<p>
										<?php
										/* translators: %s: PHP constant name, e.g. SCSEO_API_KEY. */
										echo wp_kses_post( sprintf( __( 'Using the key defined in <code>wp-config.php</code> (<code>%s</code>).', 'proselay-ai-article-designer' ), esc_html( $p['const'] ) ) );
										?>
									</p>
								<?php else : ?>
									<input type="password" id="smc-key-<?php echo esc_attr( $id ); ?>" name="scseo_settings[<?php echo esc_attr( $p['key'] ); ?>]" class="regular-text" autocomplete="off"
										placeholder="<?php echo $has ? esc_attr__( 'Saved. Leave empty to keep it.', 'proselay-ai-article-designer' ) : esc_attr__( 'Paste your API key here', 'proselay-ai-article-designer' ); ?>">
									<?php if ( $has ) : ?>
										<label style="margin-left:12px"><input type="checkbox" name="scseo_settings[clear_<?php echo esc_attr( $p['key'] ); ?>]" value="1"> <?php esc_html_e( 'Delete saved key', 'proselay-ai-article-designer' ); ?></label>
									<?php endif; ?>
									<p class="description">
										<?php
										printf(
											/* translators: %s: link to the provider page where the API key is created. */
											esc_html__( 'Get a key at %s.', 'proselay-ai-article-designer' ),
											'<a href="' . esc_url( $p['get_key'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $p['get_key'], PHP_URL_HOST ) ) . '</a>'
										);
										?>
										<?php echo esc_html( $p['note'] ); ?>
									</p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="smc-model-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Model', 'proselay-ai-article-designer' ); ?></label></th>
							<td>
								<?php
								$current = scseo_model( $id );
								$custom  = ! isset( $p['models'][ $current ] );
								?>
								<select id="smc-model-<?php echo esc_attr( $id ); ?>" class="smc-model-pick" data-custom="smc-model-custom-<?php echo esc_attr( $id ); ?>">
									<?php foreach ( $p['models'] as $model => $label ) : ?>
										<option value="<?php echo esc_attr( $model ); ?>" <?php selected( $current, $model ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
									<option value="" <?php selected( $custom ); ?>><?php esc_html_e( 'Other model…', 'proselay-ai-article-designer' ); ?></option>
								</select>
								<?php // Ô gửi đi thật: dropdown chép giá trị vào đây; chọn "Other model…" thì người dùng gõ mã model. ?>
								<input type="text" id="smc-model-custom-<?php echo esc_attr( $id ); ?>" name="scseo_settings[<?php echo esc_attr( $p['model'] ); ?>]" class="regular-text code smc-model-custom"
									value="<?php echo esc_attr( $current ); ?>" placeholder="<?php esc_attr_e( 'Exact model ID', 'proselay-ai-article-designer' ); ?>" <?php echo $custom ? '' : 'hidden'; ?>>
								<p class="description">
									<?php esc_html_e( 'When a new model comes out, choose "Other model…" and type its exact model ID.', 'proselay-ai-article-designer' ); ?>
								</p>
							</td>
						</tr>
					</table>
				<?php endforeach; ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="smc-effort"><?php esc_html_e( 'Reasoning effort', 'proselay-ai-article-designer' ); ?></label></th>
						<td>
							<select id="smc-effort" name="scseo_settings[effort]">
								<option value="low" <?php selected( $s['effort'], 'low' ); ?>><?php esc_html_e( 'Low (faster, cheaper)', 'proselay-ai-article-designer' ); ?></option>
								<option value="medium" <?php selected( $s['effort'], 'medium' ); ?>><?php esc_html_e( 'Medium', 'proselay-ai-article-designer' ); ?></option>
								<option value="high" <?php selected( $s['effort'], 'high' ); ?>><?php esc_html_e( 'High (slower, costs more)', 'proselay-ai-article-designer' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Free stock photos', 'proselay-ai-article-designer' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="smc-pexels"><?php esc_html_e( 'Pexels API key', 'proselay-ai-article-designer' ); ?></label></th>
						<td>
							<?php if ( defined( 'SCSEO_PEXELS_KEY' ) && SCSEO_PEXELS_KEY ) : ?>
								<p>
									<?php
									/* translators: %s: PHP constant name, e.g. SCSEO_API_KEY. */
									echo wp_kses_post( sprintf( __( 'Using the key defined in <code>wp-config.php</code> (<code>%s</code>).', 'proselay-ai-article-designer' ), 'SCSEO_PEXELS_KEY' ) );
									?>
								</p>
							<?php else : ?>
								<input type="password" id="smc-pexels" name="scseo_settings[pexels_key]" class="regular-text" autocomplete="off"
									placeholder="<?php echo '' !== $s['pexels_key'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'proselay-ai-article-designer' ) : esc_attr__( 'Optional', 'proselay-ai-article-designer' ); ?>">
								<?php if ( '' !== $s['pexels_key'] ) : ?>
									<label style="margin-left:12px"><input type="checkbox" name="scseo_settings[clear_pexels]" value="1"> <?php esc_html_e( 'Delete saved key', 'proselay-ai-article-designer' ); ?></label>
								<?php endif; ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: link to pexels.com/api. */
										esc_html__( 'Recommended: Pexels has far more and better photos. Get a free key at %s.', 'proselay-ai-article-designer' ),
										'<a href="https://www.pexels.com/api/" target="_blank" rel="noopener">pexels.com/api</a>'
									);
									?>
									<?php esc_html_e( 'Without a key the plugin searches Wikimedia Commons, then Openverse, which have fewer photos suited to business posts. It only takes public domain, CC0 and CC BY photos; CC BY photos get the required credit line automatically.', 'proselay-ai-article-designer' ); ?>
									<?php esc_html_e( 'Photos are downloaded to the site\'s Media Library; the author and source are noted in the photo description.', 'proselay-ai-article-designer' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Site style', 'proselay-ai-article-designer' ); ?></h2>
				<p>
					<?php esc_html_e( 'The AI uses these values so posts match the site design. Changing them here updates every published Proselay post.', 'proselay-ai-article-designer' ); ?>
					<button type="button" class="button" id="smc-probe"><?php esc_html_e( 'Detect from site', 'proselay-ai-article-designer' ); ?></button>
					<span id="smc-probe-msg" style="margin-left:8px"></span>
				</p>
				<table class="form-table" role="presentation">
					<?php foreach ( scseo_tokens() as $name => $def ) : ?>
						<tr>
							<th scope="row"><label for="smc-t-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $def[0] ); ?></label></th>
							<td>
								<input type="text" class="regular-text code" id="smc-t-<?php echo esc_attr( $name ); ?>" data-token="<?php echo esc_attr( $name ); ?>"
									name="scseo_settings[token_<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $s[ 'token_' . $name ] ); ?>">
								<?php if ( false === strpos( $name, 'font' ) && 'radius' !== $name ) : ?>
									<span class="smc-swatch" style="display:inline-block;width:22px;height:22px;vertical-align:middle;border:1px solid #c3c4c7;border-radius:4px"></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="smc-width"><?php esc_html_e( 'Content column width (px)', 'proselay-ai-article-designer' ); ?></label></th>
						<td><input type="number" id="smc-width" name="scseo_settings[width]" value="<?php echo esc_attr( $s['width'] ); ?>" min="320" max="1600" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="smc-note"><?php esc_html_e( 'Style description', 'proselay-ai-article-designer' ); ?></label></th>
						<td>
							<textarea id="smc-note" name="scseo_settings[style_note]" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'For example: minimal, lots of white space, square corners, no shadows. Friendly tone.', 'proselay-ai-article-designer' ); ?>"><?php echo esc_textarea( $s['style_note'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Optional. A few sentences about the site\'s design taste; the AI will follow it.', 'proselay-ai-article-designer' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Uninstall', 'proselay-ai-article-designer' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Plugin data', 'proselay-ai-article-designer' ); ?></th>
						<td>
							<label><input type="checkbox" name="scseo_settings[delete_data]" value="1" <?php checked( '1', $s['delete_data'] ); ?>> <?php esc_html_e( 'Delete all Proselay data when the plugin is deleted', 'proselay-ai-article-designer' ); ?></label>
							<p class="description"><?php esc_html_e( 'Proselay posts go back to their original content (the designed version stays in the post revisions), and designs, versions, outlines and AI briefs are removed. Photos in the Media Library are kept. Leave this off if you may reinstall the plugin.', 'proselay-ai-article-designer' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
