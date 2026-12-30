<?php
/**
 * Plugin Name:       Proselay AI Article Designer
 * Description:       Let AI (Claude, ChatGPT or Gemini) turn your posts into visually designed articles with their own HTML/CSS. Edit by leaving comments for the AI; your original post is always kept.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       proselay-ai-article-designer
 */

defined( 'ABSPATH' ) || exit;

// Bản Free và bản Pro cùng được cài: bản nạp trước chạy, bản này chỉ báo cho Freemius biết là nó có mặt.
if ( function_exists( 'scseo_fs' ) ) {
	scseo_fs()->set_basename( false, __FILE__ );
	return;
}

// Khai báo trong if để PHP không tạo hàm này ngay khi đọc file (khi đó kiểm tra ở trên luôn đúng).
if ( ! function_exists( 'scseo_fs' ) ) {
	/**
	 * Freemius: license, dùng thử, cập nhật bản Pro. Chỉ gửi dữ liệu khi người dùng đồng ý ở màn hình opt-in.
	 *
	 * @return Freemius
	 */
	function scseo_fs() {
		global $scseo_fs;
		if ( ! isset( $scseo_fs ) ) {
			require_once __DIR__ . '/vendor/freemius/start.php';
			$scseo_fs = fs_dynamic_init(
				array(
					'id'                  => '49961',
					'slug'                => 'proselay-ai-article-designer',
					'premium_slug'        => 'proselay-ai-article-designer-premium',
					'type'                => 'plugin',
					'public_key'          => 'pk_18eb7bbb01e3c118918634c25eb98',
					'is_premium'          => false,
					'premium_suffix'      => 'Pro',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'trial'               => array(
						'days'               => 7,
						'is_require_payment' => false,
					),
					'menu'                => array(
						'slug'    => 'scseo-dashboard',
						'support' => false,
					),
				)
			);
		}
		return $scseo_fs;
	}
}
scseo_fs();
do_action( 'scseo_fs_loaded' );

define( 'SCSEO_VERSION', '1.0.0' );
define( 'SCSEO_FILE', __FILE__ );
define( 'SCSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCSEO_URL', plugin_dir_url( __FILE__ ) );

require_once SCSEO_DIR . 'includes/functions.php';
require_once SCSEO_DIR . 'includes/class-scseo-css.php';
require_once SCSEO_DIR . 'includes/class-scseo-posts.php';
require_once SCSEO_DIR . 'includes/class-scseo-ai.php';
require_once SCSEO_DIR . 'includes/class-scseo-stock.php';
require_once SCSEO_DIR . 'includes/class-scseo-jobs.php';
require_once SCSEO_DIR . 'includes/class-scseo-rest.php';
require_once SCSEO_DIR . 'includes/class-scseo-render.php';
require_once SCSEO_DIR . 'includes/class-scseo-schema.php';
require_once SCSEO_DIR . 'includes/class-scseo-settings.php';
require_once SCSEO_DIR . 'includes/class-scseo-admin.php';
require_once SCSEO_DIR . 'includes/class-scseo-dashboard.php';
require_once SCSEO_DIR . 'includes/class-scseo-list.php';

require_once SCSEO_DIR . 'includes/uninstall.php';

// Không dùng file uninstall.php: Freemius cần chạy trước để ghi nhận việc gỡ plugin.
scseo_fs()->add_action( 'after_uninstall', 'scseo_uninstall' );
scseo_fs()->add_filter(
	'plugin_icon',
	function () {
		return SCSEO_DIR . 'assets/icon.png';
	}
);

add_action(
	'plugins_loaded',
	function () {
		SCSEO_Posts::init();
		SCSEO_Jobs::init();
		SCSEO_Rest::init();
		SCSEO_Render::init();
		SCSEO_Schema::init();
		if ( is_admin() ) {
			SCSEO_Settings::init();
			SCSEO_Admin::init();
			SCSEO_List::init();
		}
	}
);
