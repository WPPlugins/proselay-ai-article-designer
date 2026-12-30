<?php
defined( 'ABSPATH' ) || exit;

/** Hiển thị ngoài trang: nạp CSS/JS cho bài Proselay và dựng bản xem trước của bản đang soạn. */
class SCSEO_Render {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'the_content', array( __CLASS__, 'preview_content' ), 0 );
		add_filter( 'the_content', array( __CLASS__, 'credits' ), 15 );
		add_filter( 'the_content', array( __CLASS__, 'late_css' ), 20 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
	}

	/** Đang xem trước bản đang soạn trong khung của trình soạn Proselay. */
	public static function is_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; the edit_post capability is checked below.
		if ( empty( $_GET['scseo_preview'] ) || ! is_singular() ) {
			return false;
		}
		$id = get_queried_object_id();
		return scseo_is_smart( $id ) && current_user_can( 'edit_post', $id );
	}

	public static function admin_bar( $show ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return ( isset( $_GET['scseo_preview'] ) || isset( $_GET['scseo_probe'] ) ) ? false : $show;
	}

	/** Các bài Proselay có trong trang hiện tại. */
	private static function smart_posts() {
		global $wp_query;
		$ids = array();
		foreach ( isset( $wp_query->posts ) ? (array) $wp_query->posts : array() as $p ) {
			if ( scseo_is_smart( $p->ID ) ) {
				$ids[] = $p->ID;
			}
		}
		return $ids;
	}

	private static function assets() {
		if ( wp_style_is( 'scseo-base', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'scseo-base', SCSEO_URL . 'assets/base.css', array(), SCSEO_VERSION );
		wp_add_inline_style( 'scseo-base', scseo_tokens_css() );
		wp_enqueue_script( 'scseo-front', SCSEO_URL . 'assets/front.js', array(), SCSEO_VERSION, true );
		// Nhãn nút của khung xem ảnh lớn (front.js không dùng wp-i18n để trang ngoài không phải tải thêm script).
		wp_localize_script(
			'scseo-front',
			'SCSEO_FRONT',
			array(
				'close' => __( 'Close', 'proselay-ai-article-designer' ),
				'prev'  => __( 'Previous', 'proselay-ai-article-designer' ),
				'next'  => __( 'Next', 'proselay-ai-article-designer' ),
			)
		);
	}

	public static function enqueue() {
		if ( ! self::smart_posts() ) {
			return;
		}
		self::assets();
		foreach ( self::smart_posts() as $id ) {
			self::post_css( $id );
		}
		if ( self::is_preview() ) {
			nocache_headers();
			wp_enqueue_script( 'scseo-preview', SCSEO_URL . 'assets/preview.js', array(), SCSEO_VERSION, true );
		}
	}

	private static function css_for( $id ) {
		if ( self::is_preview() && get_queried_object_id() === $id ) {
			$draft = SCSEO_Posts::get_draft( $id );
			return SCSEO_Posts::colors_css( $id ) . SCSEO_CSS::scope( $draft['css'], $id );
		}
		return (string) get_post_meta( $id, '_scseo_css', true );
	}

	/** Nạp CSS riêng của một bài qua hàng đợi style của WordPress (gọi nhiều lần vẫn chỉ in một lần). */
	private static function post_css( $id ) {
		$handle = 'scseo-post-' . (int) $id;
		if ( wp_style_is( $handle, 'registered' ) ) {
			return;
		}
		$css = SCSEO_CSS::escape_tags( self::css_for( $id ) );
		wp_register_style( $handle, false, array( 'scseo-base' ), SCSEO_VERSION );
		if ( '' !== $css ) {
			wp_add_inline_style( $handle, $css );
		}
		wp_enqueue_style( $handle );
	}

	/** Bài hiện ra ở nơi không nằm trong truy vấn chính (widget, khối danh sách bài...): nạp CSS khi gặp nội dung của bài. */
	public static function late_css( $content ) {
		$id = get_the_ID();
		if ( $id && ! is_feed() && false !== strpos( $content, 'smc-p' . $id ) && scseo_is_smart( $id ) ) {
			self::assets();
			self::post_css( $id );
		}
		return $content;
	}

	/**
	 * Ghi nguồn cho ảnh CC BY (giấy phép bắt buộc). Làm lúc hiển thị nên luôn đúng với ảnh đang có trong bài, kể cả sau khi đổi ảnh.
	 * Ảnh đứng riêng trong bài thường: chú thích ngay dưới ảnh. Ảnh nằm trong thiết kế (slider, thẻ...): gom ở cuối bài để không vỡ bố cục.
	 */
	public static function credits( $content ) {
		// Không lẫn vào đoạn trích tự động của bài.
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}
		// Ảnh đại diện do theme hiển thị, nằm ngoài nội dung: ghi nguồn ở cuối bài.
		$cover = is_singular() && get_the_ID() === get_queried_object_id() ? (int) get_post_thumbnail_id() : 0;
		if ( ! $cover && false === strpos( $content, 'wp-image-' ) ) {
			return $content;
		}
		$done    = array();
		$content = preg_replace_callback(
			'#(<figure\b[^>]*\bwp-block-image\b[^>]*>\s*(?:<a\b[^>]*>\s*)?<img\b[^>]*\bwp-image-(\d+)\b[^>]*>\s*(?:</a>\s*)?)(</figure>)#i',
			function ( $m ) use ( &$done ) {
				$credit = SCSEO_Stock::credit( (int) $m[2] );
				if ( '' === $credit ) {
					return $m[0];
				}
				$done[ (int) $m[2] ] = true;
				return $m[1] . '<figcaption class="wp-element-caption smc-credit" style="font-size:.75em;opacity:.8">' . $credit . '</figcaption>' . $m[3];
			},
			$content
		);
		preg_match_all( '#<img\b[^>]*\bwp-image-(\d+)\b#i', $content, $all );
		$rest = array();
		foreach ( array_unique( array_merge( array_filter( array( $cover ) ), array_map( 'intval', $all[1] ) ) ) as $id ) {
			$credit = isset( $done[ $id ] ) ? '' : SCSEO_Stock::credit( $id );
			if ( '' !== $credit ) {
				$rest[] = $credit;
			}
		}
		if ( $rest ) {
			$content .= '<p class="smc-credits" style="font-size:.75em;opacity:.8">' . esc_html__( 'Photo credits:', 'proselay-ai-article-designer' ) . ' ' . implode( '; ', $rest ) . '</p>';
		}
		return $content;
	}

	/** Khi xem trước: thay nội dung bài bằng bản đang soạn. */
	public static function preview_content( $content ) {
		if ( ! self::is_preview() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		$draft = SCSEO_Posts::get_draft( get_the_ID() );
		if ( '' === $draft['html'] ) {
			return $content;
		}
		// Late escaping: clean_html() runs wp_kses() with an allow-list, so stored meta is never trusted.
		return SCSEO_Posts::wrap( get_the_ID(), SCSEO_Posts::clean_html( $draft['html'] ) );
	}
}
