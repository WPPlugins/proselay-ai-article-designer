<?php
defined( 'ABSPATH' ) || exit;

/** Quyền cần có để dùng Proselay. */
function scseo_cap() {
	return apply_filters( 'scseo_capability', 'manage_options' );
}

/** Các biến thiết kế: tên => [nhãn, giá trị mặc định]. */
function scseo_tokens() {
	return array(
		'primary'      => array( __( 'Primary color', 'proselay-ai-article-designer' ), '#2563eb' ),
		'accent'       => array( __( 'Accent color', 'proselay-ai-article-designer' ), '#f59e0b' ),
		'text'         => array( __( 'Text color', 'proselay-ai-article-designer' ), '#1f2937' ),
		'bg'           => array( __( 'Page background', 'proselay-ai-article-designer' ), '#ffffff' ),
		'muted'        => array( __( 'Muted text color', 'proselay-ai-article-designer' ), 'color-mix(in srgb, var(--smc-text) 65%, var(--smc-bg))' ),
		'surface'      => array( __( 'Block background', 'proselay-ai-article-designer' ), 'color-mix(in srgb, var(--smc-text) 5%, var(--smc-bg))' ),
		'border'       => array( __( 'Border color', 'proselay-ai-article-designer' ), 'color-mix(in srgb, var(--smc-text) 14%, var(--smc-bg))' ),
		'radius'       => array( __( 'Corner radius', 'proselay-ai-article-designer' ), '12px' ),
		'font-heading' => array( __( 'Heading font', 'proselay-ai-article-designer' ), 'inherit' ),
		'font-body'    => array( __( 'Body font', 'proselay-ai-article-designer' ), 'inherit' ),
	);
}

/**
 * Các nhà cung cấp AI dùng được: mã => [ tên, ô lưu key, hằng số trong wp-config.php, ô lưu model, model gợi ý, model mặc định, nơi lấy key ].
 * Ô model nhận cả mã model khác danh sách gợi ý, để dùng được model mới ra mà không phải cập nhật plugin.
 */
function scseo_providers() {
	return array(
		// AI Client của WordPress 7.0 trở lên: nhà cung cấp và key do chủ site đặt ở Settings > Connectors, plugin không giữ key.
		'wordpress' => array(
			'label'   => __( 'WordPress AI (Settings > Connectors)', 'proselay-ai-article-designer' ),
			'key'     => '',
			'const'   => '',
			'model'   => 'model_wordpress',
			'models'  => array(),
			'default' => '',
			'get_key' => '',
			'note'    => '',
		),
		'claude' => array(
			'label'   => 'Claude (Anthropic)',
			'key'     => 'api_key',
			'const'   => 'SCSEO_API_KEY',
			'model'   => 'model',
			'models'  => array(
				'claude-opus-5-5'   => __( 'Claude Opus 5.5 (highest quality)', 'proselay-ai-article-designer' ),
				'claude-sonnet-5-5' => __( 'Claude Sonnet 5.5 (faster and cheaper)', 'proselay-ai-article-designer' ),
				'claude-haiku-5-5'  => __( 'Claude Haiku 5.5 (cheapest)', 'proselay-ai-article-designer' ),
			),
			'default' => 'claude-opus-5-5',
			'get_key' => 'https://platform.claude.com/',
			'note'    => __( 'Pay as you go; you need to buy credit first.', 'proselay-ai-article-designer' ),
		),
		'openai' => array(
			'label'   => 'ChatGPT (OpenAI)',
			'key'     => 'openai_key',
			'const'   => 'SCSEO_OPENAI_KEY',
			'model'   => 'model_openai',
			'models'  => array(
				'gpt-6-astra' => __( 'GPT-6 Astra (highest quality)', 'proselay-ai-article-designer' ),
				'gpt-6.1-sol' => __( 'GPT-6.1 Sol (balanced quality and price)', 'proselay-ai-article-designer' ),
				'gpt-6-luna'  => __( 'GPT-6 Luna (cheapest)', 'proselay-ai-article-designer' ),
			),
			'default' => 'gpt-6.1-sol',
			'get_key' => 'https://platform.openai.com/api-keys',
			'note'    => __( 'Pay as you go; you need to buy credit first.', 'proselay-ai-article-designer' ),
		),
		'gemini' => array(
			'label'   => 'Google Gemini',
			'key'     => 'gemini_key',
			'const'   => 'SCSEO_GEMINI_KEY',
			'model'   => 'model_gemini',
			'models'  => array(
				'gemini-4-argon'         => __( 'Gemini 4 Argon (highest quality, paid)', 'proselay-ai-article-designer' ),
				'gemini-3.1-pro-preview' => __( 'Gemini 3.1 Pro Preview (paid)', 'proselay-ai-article-designer' ),
				'gemini-3.8-flash'       => __( 'Gemini 3.8 Flash (free tier available)', 'proselay-ai-article-designer' ),
				'gemini-3.6-flash'       => __( 'Gemini 3.6 Flash (free tier available)', 'proselay-ai-article-designer' ),
				'gemini-3.5-flash-lite'  => __( 'Gemini 3.5 Flash-Lite (free tier available, fastest)', 'proselay-ai-article-designer' ),
			),
			'default' => 'gemini-3.8-flash',
			'get_key' => 'https://aistudio.google.com/apikey',
			'note'    => __( 'Flash models have a free tier (rate limited; on the free tier Google may use the data you send to improve its products). Pro and Argon are paid only.', 'proselay-ai-article-designer' ),
		),
	);
}

/** Nhà cung cấp AI đang dùng. */
function scseo_provider() {
	$s = scseo_settings();
	if ( isset( scseo_providers()[ $s['provider'] ] ) && ( 'wordpress' !== $s['provider'] || scseo_has_ai_client() ) ) {
		return $s['provider'];
	}
	// Chưa chọn: dùng key đã khai báo trong wp-config.php nếu có, không thì AI Client của WordPress.
	foreach ( scseo_providers() as $id => $p ) {
		if ( '' !== $p['const'] && defined( $p['const'] ) && constant( $p['const'] ) ) {
			return $id;
		}
	}
	return scseo_has_ai_client() ? 'wordpress' : 'claude';
}

/** WordPress có AI Client (từ 7.0) và chủ site không tắt AI. */
function scseo_has_ai_client() {
	return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_get_connectors' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai();
}

/** Đã có ít nhất một nhà cung cấp AI được kết nối ở Settings > Connectors. Chỉ xem cấu hình, không gọi ra ngoài. */
function scseo_ai_client_ready() {
	if ( ! scseo_has_ai_client() ) {
		return false;
	}
	foreach ( wp_get_connectors() as $c ) {
		if ( 'ai_provider' !== $c['type'] || empty( $c['plugin']['is_active'] ) || ! call_user_func( $c['plugin']['is_active'] ) ) {
			continue;
		}
		$auth = $c['authentication'];
		if ( 'none' === $auth['method']
			|| ( ! empty( $auth['setting_name'] ) && '' !== (string) get_option( $auth['setting_name'], '' ) )
			|| ( ! empty( $auth['constant_name'] ) && defined( $auth['constant_name'] ) && constant( $auth['constant_name'] ) )
			|| ( ! empty( $auth['env_var_name'] ) && getenv( $auth['env_var_name'] ) ) ) {
			return true;
		}
	}
	return false;
}

/** Lời nhắc khi chưa kết nối AI. */
function scseo_not_ready_message() {
	if ( 'wordpress' === scseo_provider() ) {
		return __( 'No AI provider is connected yet. Connect one in Settings > Connectors, or choose another AI connection in Proselay > Settings.', 'proselay-ai-article-designer' );
	}
	/* translators: %s: AI provider name, e.g. Google Gemini. */
	return sprintf( __( 'No %s API key yet. Enter it in Proselay > Settings.', 'proselay-ai-article-designer' ), scseo_providers()[ scseo_provider() ]['label'] );
}

/** Mã model hợp lệ (chữ, số, dấu chấm, gạch ngang...). */
function scseo_clean_model( $model ) {
	$model = trim( (string) $model );
	return preg_match( '#^[a-z0-9][a-z0-9._:/-]{1,80}$#i', $model ) ? $model : '';
}

/** Model đang dùng của nhà cung cấp. */
function scseo_model( $provider = '' ) {
	$p     = scseo_providers()[ $provider ? $provider : scseo_provider() ];
	$s     = scseo_settings();
	$model = scseo_clean_model( $s[ $p['model'] ] );
	return '' !== $model ? $model : $p['default'];
}

function scseo_defaults() {
	$d = array(
		'api_key'    => '',
		'provider'     => '',
		'model_wordpress' => '',
		'model'        => 'claude-opus-5-5',
		'openai_key'   => '',
		'model_openai' => 'gpt-6.1-sol',
		'gemini_key'   => '',
		'model_gemini' => 'gemini-3.8-flash',
		'effort'     => 'medium',
		'width'      => '760',
		'style_note' => '',
		'pexels_key' => '',
		'delete_data' => '',
	);
	foreach ( scseo_tokens() as $key => $def ) {
		$d[ 'token_' . $key ] = $def[1];
	}
	return $d;
}

function scseo_settings() {
	$saved = get_option( 'scseo_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), scseo_defaults() );
}

/** Key của nhà cung cấp AI (mặc định: nhà cung cấp đang dùng). Khai báo trong wp-config.php thì ưu tiên. */
function scseo_api_key( $provider = '' ) {
	$p = scseo_providers()[ $provider ? $provider : scseo_provider() ];
	if ( '' === $p['key'] ) {
		return ''; // AI Client của WordPress tự giữ key.
	}
	if ( defined( $p['const'] ) && constant( $p['const'] ) ) {
		return (string) constant( $p['const'] );
	}
	$s = scseo_settings();
	return (string) $s[ $p['key'] ];
}

/** Đã có key để gọi AI chưa (chế độ thử thì không cần key). */
function scseo_ai_ready() {
	return ( 'wordpress' === scseo_provider() ? scseo_ai_client_ready() : '' !== scseo_api_key() ) || ( defined( 'SCSEO_MOCK_AI' ) && SCSEO_MOCK_AI );
}

/** Key của Pexels (ảnh miễn phí). Rỗng thì tìm ảnh trên Wikimedia Commons và Openverse. */
function scseo_pexels_key() {
	if ( defined( 'SCSEO_PEXELS_KEY' ) && SCSEO_PEXELS_KEY ) {
		return SCSEO_PEXELS_KEY;
	}
	$s = scseo_settings();
	return (string) $s['pexels_key'];
}

/** Đếm chữ như công cụ SEO tiếng Việt: mỗi tiếng cách nhau bằng khoảng trắng là một chữ. Không tính chữ trong ảnh và chú thích ảnh. */
function scseo_word_count( $html ) {
	$html  = preg_replace( '#<(figure|figcaption|script|style)\b[^>]*>.*?</\1\s*>#is', ' ', (string) $html );
	$text  = html_entity_decode( wp_strip_all_tags( preg_replace( '#<[^>]+>#', ' $0 ', $html ) ), ENT_QUOTES, 'UTF-8' );
	$words = preg_split( '/\s+/u', trim( $text ) );
	return count( preg_grep( '/[\p{L}\p{N}]/u', $words ) );
}

function scseo_is_smart( $post_id ) {
	return $post_id && (bool) get_post_meta( $post_id, '_scseo', true );
}

/** Bài đang hiện ra ngoài site (đã đăng hoặc riêng tư). */
function scseo_is_live( $post ) {
	return in_array( get_post_status( $post ), array( 'publish', 'private' ), true );
}

/** Người dùng hiện tại có quyền đăng loại bài này không (tác giả cộng tác chỉ được viết, không được đăng). */
function scseo_can_publish( $post ) {
	$type = get_post_type_object( get_post_type( $post ) );
	return $type && current_user_can( $type->cap->publish_posts );
}

/** Bài viết thường có thể chuyển sang Proselay không. */
function scseo_can_convert( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'attachment' === $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
		return false;
	}
	$type = get_post_type_object( $post->post_type );
	return $type && $type->public && ( post_type_supports( $post->post_type, 'editor' ) || scseo_is_smart( $post->ID ) );
}

function scseo_composer_url( $post_id ) {
	return add_query_arg( 'post', (int) $post_id, admin_url( 'admin.php?page=scseo-composer' ) );
}

/** Danh sách bài (của WordPress) lọc theo bài Proselay. */
function scseo_list_url( $post_type = 'post' ) {
	$args = array( 'scseo_filter' => 'smart' );
	if ( $post_type && 'post' !== $post_type ) {
		$args['post_type'] = $post_type;
	}
	return add_query_arg( $args, admin_url( 'edit.php' ) );
}

/** Màn hình sửa bài của WordPress (tiêu đề, danh mục, ảnh đại diện...). Link "Chỉnh sửa" của bài Proselay thì mở trình soạn Proselay. */
function scseo_wp_edit_url( $post_id ) {
	return admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' );
}

/** Mở trình soạn và bắt đầu chuyển bài ngay. */
function scseo_convert_url( $post_id ) {
	return add_query_arg( 'scseo_go', wp_create_nonce( 'scseo_go_' . (int) $post_id ), scseo_composer_url( $post_id ) );
}

/** Giá trị biến CSS: bỏ các ký tự có thể thoát ra khỏi khai báo. */
function scseo_clean_token( $value ) {
	return trim( preg_replace( '/[;{}<>\\\\]/', '', (string) $value ) );
}

/** Khai báo biến --smc-* cho toàn site, theo trang Cài đặt. */
function scseo_tokens_css() {
	$s   = scseo_settings();
	$out = '';
	foreach ( scseo_tokens() as $key => $def ) {
		$val  = scseo_clean_token( $s[ 'token_' . $key ] );
		$out .= '--smc-' . $key . ':' . ( '' === $val ? $def[1] : $val ) . ';';
	}
	return ':root{' . $out . '}';
}

/**
 * ID ảnh trong Thư viện từ URL của ảnh (cả URL của cỡ nhỏ hơn như ten-anh-1024x683.jpg), 0 nếu không phải ảnh của site.
 */
function scseo_attachment_id( $url ) {
	static $cache = array();
	$url = (string) $url;
	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}
	$id      = 0;
	$uploads = wp_get_upload_dir();
	$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
	$base    = (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
	if ( '' !== $path && '' !== $base && 0 === strpos( $path, trailingslashit( $base ) ) ) {
		$full = $uploads['baseurl'] . substr( $path, strlen( $base ) );
		$id   = attachment_url_to_postid( $full );
		if ( ! $id ) {
			// Bỏ đuôi kích thước (-300x200) và đuôi -scaled của ảnh lớn.
			$id = attachment_url_to_postid( preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $full ) );
		}
		if ( ! $id ) {
			$id = attachment_url_to_postid( preg_replace( '/(-\d+x\d+)?(\.[a-z0-9]+)$/i', '-scaled$2', $full ) );
		}
	}
	$cache[ $url ] = (int) $id;
	return $cache[ $url ];
}

/** Tên máy chủ được phép trong url() của CSS bài viết: site, thư mục uploads, và các máy chủ thêm qua bộ lọc. */
function scseo_trusted_hosts() {
	$hosts = array(
		wp_parse_url( home_url(), PHP_URL_HOST ),
		wp_parse_url( site_url(), PHP_URL_HOST ),
		wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_HOST ),
	);
	$hosts = array_map( 'strtolower', array_filter( (array) apply_filters( 'scseo_trusted_hosts', $hosts ) ) );
	return array_values( array_unique( $hosts ) );
}

/**
 * Giá model (USD cho mỗi triệu token): [ vào, ra, đọc cache, ghi cache ].
 * Chỉ có giá đã kiểm tra với bảng giá chính thức; model khác chỉ ghi số token.
 * Thêm hoặc sửa giá bằng bộ lọc scseo_model_prices.
 */
function scseo_model_prices() {
	return (array) apply_filters(
		'scseo_model_prices',
		array(
			// https://platform.claude.com/docs/en/about-claude/pricing (12/2026).
			'claude-opus-5-5'   => array( 4, 20, 0.20, 5 ),
			'claude-sonnet-5-5' => array( 2, 10, 0.10, 2.5 ),
			'claude-haiku-5-5'  => array( 0.10, 0.50, 0.01, 0.125 ),
		)
	);
}

/**
 * Chi phí ước tính (USD) của số token đã dùng, null nếu chưa biết giá của model.
 *
 * @param array $u [ model, in, out, cache_read, cache_write ].
 */
function scseo_usage_cost( $u ) {
	$prices = scseo_model_prices();
	$model  = isset( $u['model'] ) ? (string) $u['model'] : '';
	if ( ! isset( $prices[ $model ] ) ) {
		return null;
	}
	$p = array_values( $prices[ $model ] ) + array( 0, 0, 0, 0 );
	$t = function ( $k ) use ( $u ) {
		return isset( $u[ $k ] ) ? (int) $u[ $k ] : 0;
	};
	return ( $t( 'in' ) * $p[0] + $t( 'out' ) * $p[1] + $t( 'cache_read' ) * $p[2] + $t( 'cache_write' ) * $p[3] ) / 1000000;
}

/** Chi phí dạng "$0.12" (dưới 1 cent ghi "<$0.01"), hoặc chuỗi rỗng nếu chưa biết giá. */
function scseo_format_cost( $cost ) {
	if ( null === $cost ) {
		return '';
	}
	return $cost < 0.01 ? '<$0.01' : '$' . number_format_i18n( $cost, 2 );
}

/**
 * Ghi lại token và chi phí của một lần AI làm việc: vào bài (meta _scseo_usage) và vào tổng theo tháng.
 *
 * @return array|null Lần ghi này: [ time, type, provider, model, in, out, cache_read, cache_write, cost ].
 */
function scseo_record_usage( $post_id, $type, $u ) {
	if ( empty( $u ) || ( empty( $u['in'] ) && empty( $u['out'] ) ) ) {
		return null;
	}
	$u    += array(
		'provider'    => '',
		'model'       => '',
		'in'          => 0,
		'out'         => 0,
		'cache_read'  => 0,
		'cache_write' => 0,
	);
	$entry = array(
		'time' => time(),
		'type' => (string) $type,
	) + $u + array( 'cost' => scseo_usage_cost( $u ) );

	if ( $post_id ) {
		$list   = get_post_meta( $post_id, '_scseo_usage', true );
		$list   = is_array( $list ) ? $list : array();
		$list[] = $entry;
		update_post_meta( $post_id, '_scseo_usage', array_slice( $list, -50 ) );
	}

	$totals = get_option( 'scseo_usage_totals', array() );
	$totals = is_array( $totals ) ? $totals : array();
	$month  = wp_date( 'Y-m' );
	$m      = isset( $totals[ $month ] ) ? $totals[ $month ] : array(
		'runs'     => 0,
		'in'       => 0,
		'out'      => 0,
		'cost'     => 0.0,
		'unpriced' => 0,
	);
	++$m['runs'];
	$m['in']  += (int) $entry['in'] + (int) $entry['cache_read'] + (int) $entry['cache_write'];
	$m['out'] += (int) $entry['out'];
	if ( null === $entry['cost'] ) {
		++$m['unpriced'];
	} else {
		$m['cost'] += $entry['cost'];
	}
	$totals[ $month ] = $m;
	ksort( $totals );
	update_option( 'scseo_usage_totals', array_slice( $totals, -12, null, true ), false );
	return $entry;
}

/** Tổng chi phí AI của một bài (USD), null nếu chưa có lần nào biết giá. */
function scseo_post_cost( $post_id ) {
	$list = get_post_meta( $post_id, '_scseo_usage', true );
	$sum  = null;
	foreach ( is_array( $list ) ? $list : array() as $e ) {
		if ( isset( $e['cost'] ) && null !== $e['cost'] ) {
			$sum = (float) $sum + $e['cost'];
		}
	}
	return $sum;
}

/**
 * Trình dựng trang đang hiển thị bài này thay cho nội dung bài (Elementor, Divi...), '' nếu không có.
 * Các trình dựng này lưu thiết kế riêng và bỏ qua post_content, nên bài viết hay thiết kế của plugin sẽ không hiện ra.
 * Chỉ tính khi trình dựng đang chạy: tắt nó đi thì WordPress lại hiện post_content.
 */
function scseo_page_builder( $post_id ) {
	$meta = function ( $key ) use ( $post_id ) {
		return get_post_meta( $post_id, $key, true );
	};
	$name = '';
	if ( defined( 'ELEMENTOR_VERSION' ) && 'builder' === $meta( '_elementor_edit_mode' ) ) {
		$name = 'Elementor';
	} elseif ( ( defined( 'ET_BUILDER_VERSION' ) || defined( 'ET_CORE_VERSION' ) ) && 'on' === $meta( '_et_pb_use_builder' ) ) {
		$name = 'Divi';
	} elseif ( class_exists( 'FLBuilder' ) && $meta( '_fl_builder_enabled' ) ) {
		$name = 'Beaver Builder';
	} elseif ( defined( 'BRICKS_VERSION' ) && $meta( '_bricks_page_content_2' ) && 'wordpress' !== $meta( '_bricks_editor_mode' ) ) {
		$name = 'Bricks';
	} elseif ( defined( 'CT_VERSION' ) && ( $meta( '_ct_builder_json' ) || $meta( 'ct_builder_json' ) || $meta( 'ct_builder_shortcodes' ) ) ) {
		$name = 'Oxygen';
	} elseif ( defined( '__BREAKDANCE_VERSION' ) && $meta( '_breakdance_data' ) ) {
		$name = 'Breakdance';
	}
	return (string) apply_filters( 'scseo_page_builder', $name, $post_id );
}

/** Lời giải thích khi bài dựng bằng trình dựng trang. */
function scseo_page_builder_message( $name ) {
	/* translators: %s: page builder name, e.g. Elementor. */
	return sprintf( __( 'This post is built with %s, which shows its own design instead of the post content, so a Proselay design would not appear. Create a new post for Proselay, or switch this post back to the WordPress editor first.', 'proselay-ai-article-designer' ), $name );
}
