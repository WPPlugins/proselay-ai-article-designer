<?php
defined( 'ABSPATH' ) || exit;

/**
 * Proselay trong danh sách Bài viết của WordPress (không có danh sách riêng):
 * - badge "Proselay" cạnh tiêu đề, cột "Proselay" và bộ lọc "Proselay" / "AI đã viết";
 * - link "Chỉnh sửa" của bài Proselay mở thẳng trình soạn Proselay.
 * Chuyển sang Proselay (và chuyển về bài viết gốc) chỉ làm trong màn hình sửa bài, không làm từ danh sách.
 */
class SCSEO_List {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_filter( 'get_edit_post_link', array( __CLASS__, 'edit_link' ), 10, 3 );
		add_filter( 'display_post_states', array( __CLASS__, 'badge' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Loại bài chuyển được sang Proselay: công khai và có trình soạn thảo. */
	public static function types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' !== $type && post_type_supports( $type, 'editor' ) ) {
				$out[] = $type;
			}
		}
		return $out;
	}

	public static function register() {
		if ( ! current_user_can( scseo_cap() ) ) {
			return;
		}
		foreach ( self::types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
			add_filter( "views_edit-{$type}", array( __CLASS__, 'views' ) );
		}
	}

	/* ---------- Badge, cột và bộ lọc ---------- */

	/**
	 * Badge cạnh tiêu đề bài, như nhãn "Bản nháp" của WordPress. Chỉ dùng HTML ở danh sách bài;
	 * nơi khác (menu, chọn trang...) WordPress có thể in nhãn dạng chữ thường.
	 */
	public static function badge( $states, $post ) {
		if ( ! scseo_is_smart( $post->ID ) ) {
			return $states;
		}
		$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$states['smc']   = $screen && 'edit' === $screen->base
			? '<span class="smc-badge" title="' . esc_attr__( 'This post is displayed with Proselay', 'proselay-ai-article-designer' ) . '">✦ Proselay</span>'
			: 'Proselay';
		return $states;
	}


	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['smc'] = 'Proselay';
			}
		}
		return isset( $out['smc'] ) ? $out : $out + array( 'smc' => 'Proselay' );
	}

	public static function column( $col, $post_id ) {
		if ( 'smc' !== $col ) {
			return;
		}
		if ( scseo_is_smart( $post_id ) ) {
			$job = SCSEO_Jobs::active_for_post( $post_id );
			// Badge đã nằm cạnh tiêu đề: cột chỉ ghi tình trạng của thiết kế.
			if ( $job ) {
				echo '<span class="smc-col is-busy">' . esc_html__( 'AI is working…', 'proselay-ai-article-designer' ) . '</span>';
			} elseif ( '' === SCSEO_Posts::get_draft( $post_id )['html'] ) {
				echo '<span class="description">' . esc_html__( 'No design yet', 'proselay-ai-article-designer' ) . '</span>';
			} elseif ( scseo_is_live( $post_id ) && SCSEO_Posts::is_dirty( $post_id ) ) {
				echo '<span class="smc-col is-warn">' . esc_html__( 'New design awaiting review', 'proselay-ai-article-designer' ) . '</span>';
			} elseif ( scseo_is_live( $post_id ) ) {
				echo '<span class="smc-col is-on">' . esc_html__( '✓ Live', 'proselay-ai-article-designer' ) . '</span>';
			} else {
				// Nháp, đã lên lịch...: WordPress đã ghi trạng thái cạnh tiêu đề.
				echo '<span class="smc-col">' . esc_html__( '✓ Design ready', 'proselay-ai-article-designer' ) . '</span>';
			}
			self::cost_line( $post_id );
			return;
		}
		$write = class_exists( 'SCSEO_Writer' ) ? SCSEO_Writer::get( $post_id ) : array(); // AI Writer chỉ có ở bản Pro.
		if ( ! empty( $write['html'] ) ) {
			echo '<span class="smc-col">' . esc_html__( 'Written by AI', 'proselay-ai-article-designer' ) . '</span><br><span class="description">';
			/* translators: %s: approximate number of words in the post. */
			echo esc_html( sprintf( _n( '~%s word, not converted', '~%s words, not converted', (int) $write['words'], 'proselay-ai-article-designer' ), number_format_i18n( (int) $write['words'] ) ) );
			echo '</span>';
			self::cost_line( $post_id );
		} elseif ( ! empty( $write['outline'] ) ) {
			echo '<span class="description">' . esc_html__( 'Outline ready', 'proselay-ai-article-designer' ) . '</span>';
		} else {
			echo '<span aria-hidden="true">—</span>';
		}
	}

	/** Dòng "Chi phí AI: $0.12" dưới tình trạng của bài, nếu biết giá. */
	private static function cost_line( $post_id ) {
		$cost = scseo_format_cost( scseo_post_cost( $post_id ) );
		if ( '' !== $cost ) {
			/* translators: %s: estimated AI cost in US dollars, e.g. $0.12. */
			echo '<br><span class="description">' . esc_html( sprintf( __( 'AI cost: about %s', 'proselay-ai-article-designer' ), $cost ) ) . '</span>';
		}
	}

	private static function count( $type, $filter ) {
		$q = new WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_query'     => self::meta_query( $filter ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		return (int) $q->found_posts;
	}

	private static function meta_query( $filter ) {
		if ( 'smart' === $filter ) {
			return array(
				array(
					'key'     => '_scseo',
					'compare' => 'EXISTS',
				),
			);
		}
		return array(
			array(
				'key'     => '_scseo_write',
				'compare' => 'EXISTS',
			),
			array(
				'key'     => '_scseo',
				'compare' => 'NOT EXISTS',
			),
		);
	}

	private static function current_filter() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$f = isset( $_GET['scseo_filter'] ) ? sanitize_key( wp_unslash( $_GET['scseo_filter'] ) ) : '';
		return in_array( $f, array( 'smart', 'ai' ), true ) ? $f : '';
	}

	public static function views( $views ) {
		$type   = get_current_screen() ? get_current_screen()->post_type : 'post';
		$active = self::current_filter();
		$labels = array(
			'smart' => 'Proselay',
			'ai'    => __( 'Written by AI, not converted', 'proselay-ai-article-designer' ),
		);
		if ( ! class_exists( 'SCSEO_Writer' ) ) {
			unset( $labels['ai'] );
		}
		foreach ( $labels as $key => $label ) {
			$n = self::count( $type, $key );
			if ( ! $n && $key !== $active ) {
				continue;
			}
			$url           = add_query_arg(
				array(
					'post_type'  => $type,
					'scseo_filter' => $key,
				),
				admin_url( 'edit.php' )
			);
			$views[ 'scseo_' . $key ] = '<a href="' . esc_url( $url ) . '"' . ( $key === $active ? ' class="current" aria-current="page"' : '' ) . '>'
				. esc_html( $label ) . ' <span class="count">(' . (int) $n . ')</span></a>';
		}
		if ( $active && isset( $views['all'] ) ) {
			$views['all'] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views['all'] );
		}
		return $views;
	}

	public static function filter_query( $q ) {
		$f = self::current_filter();
		if ( ! $f || ! is_admin() || ! $q->is_main_query() || 'edit' !== ( get_current_screen() ? get_current_screen()->base : '' ) ) {
			return;
		}
		$q->set( 'meta_query', self::meta_query( $f ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	/**
	 * "Chỉnh sửa" bài Proselay (danh sách bài, thanh quản trị) mở trình soạn Proselay.
	 * Chỉ đổi link để hiển thị: các link dạng 'url'/'raw' mà WordPress dùng để chuyển trang sau khi lưu vẫn giữ nguyên.
	 */
	public static function edit_link( $link, $post_id, $context ) {
		if ( 'display' !== $context || ! scseo_is_smart( $post_id ) || ! current_user_can( scseo_cap() ) ) {
			return $link;
		}
		return esc_url( scseo_composer_url( $post_id ) );
	}

	public static function assets( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'scseo-write', SCSEO_URL . 'assets/write.css', array(), SCSEO_VERSION );
	}
}
