<?php
defined( 'ABSPATH' ) || exit;

class SCSEO_Admin {

	/** Hook của trang trình soạn Proselay (trang ẩn, không có trong menu). */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'load-post.php', array( __CLASS__, 'lock_editor' ) );
		add_filter( 'use_block_editor_for_post', array( __CLASS__, 'no_block_editor' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 10, 2 );
		add_filter( 'redirect_post_location', array( __CLASS__, 'after_save' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_action( 'admin_post_scseo_revert', array( __CLASS__, 'revert' ) );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * Menu Proselay: Tổng quan và Cài đặt. Bài Proselay nằm chung danh sách Bài viết (xem SCSEO_List);
	 * trình soạn Proselay là trang ẩn, mở từ danh sách Bài viết.
	 */
	public static function menu() {
		add_menu_page( __( 'Proselay', 'proselay-ai-article-designer' ), 'Proselay', scseo_cap(), SCSEO_Dashboard::SLUG, array( 'SCSEO_Dashboard', 'page' ), 'dashicons-layout' );
		add_submenu_page( SCSEO_Dashboard::SLUG, __( 'Proselay', 'proselay-ai-article-designer' ), __( 'Dashboard', 'proselay-ai-article-designer' ), scseo_cap(), SCSEO_Dashboard::SLUG, array( 'SCSEO_Dashboard', 'page' ) );
		add_submenu_page( SCSEO_Dashboard::SLUG, __( 'Proselay: Settings', 'proselay-ai-article-designer' ), __( 'Settings', 'proselay-ai-article-designer' ), 'manage_options', 'scseo-settings', array( 'SCSEO_Settings', 'page' ) );
		// Menu cha rỗng: trang vẫn mở được theo địa chỉ nhưng không hiện trong menu.
		self::$hook = (string) add_submenu_page( '', 'Proselay', 'Proselay', scseo_cap(), 'scseo-composer', array( __CLASS__, 'page' ) );
		add_action( 'load-' . self::$hook, array( __CLASS__, 'load_composer' ) );
	}

	/** Trang ẩn không có tiêu đề trong menu: đặt tiêu đề cho thẻ <title>. Mở mà không có bài thì về danh sách bài Proselay. */
	public static function load_composer() {
		$GLOBALS['title'] = 'Proselay'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( ! self::current_post() ) {
			wp_safe_redirect( scseo_list_url() );
			exit;
		}
	}

	/** Bài đang mở trong trình soạn (theo ?post=), hoặc null. */
	private static function current_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id   = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		$post = $id ? get_post( $id ) : null;
		return ( $post && current_user_can( 'edit_post', $id ) && ( scseo_is_smart( $id ) || scseo_can_convert( $post ) ) ) ? $post : null;
	}

	public static function page() {
		if ( self::current_post() ) {
			self::composer();
		}
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . SCSEO_Dashboard::SLUG === $hook ) {
			wp_enqueue_style( 'scseo-write', SCSEO_URL . 'assets/write.css', array(), SCSEO_VERSION );
			return;
		}
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			self::editor_assets();
			// Nút "Revert to original post" ở hộp Proselay: hỏi lại trước khi bỏ thiết kế.
			wp_add_inline_script( 'common', 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("[data-scseo-confirm]");if(a&&!window.confirm(a.getAttribute("data-scseo-confirm"))){e.preventDefault();}});' );
			return;
		}
		$post = self::$hook === $hook ? self::current_post() : null;
		if ( ! $post ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is verified below, before it is used.
		$go = isset( $_GET['scseo_go'] ) ? sanitize_text_field( wp_unslash( $_GET['scseo_go'] ) ) : '';
		wp_enqueue_style( 'scseo-admin', SCSEO_URL . 'assets/admin.css', array(), SCSEO_VERSION );
		self::picker_assets( $post->ID );
		wp_enqueue_script( 'scseo-check', SCSEO_URL . 'assets/check.js', array(), SCSEO_VERSION, true );
		wp_enqueue_script( 'scseo-admin', SCSEO_URL . 'assets/admin.js', array( 'scseo-picker', 'scseo-check', 'wp-i18n' ), SCSEO_VERSION, true );
		wp_set_script_translations( 'scseo-admin', 'proselay-ai-article-designer', SCSEO_DIR . 'languages' );
		wp_localize_script(
			'scseo-admin',
			'SCSEO_ADMIN',
			array(
				'rest'      => esc_url_raw( rest_url( SCSEO_Rest::NS ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'state'     => SCSEO_Rest::state_of( $post ),
				'composer'  => scseo_composer_url( $post->ID ),
				// Vừa bấm "Chuyển sang Proselay" ở trình soạn thảo: bắt đầu ngay.
				'autostart' => ! scseo_is_smart( $post->ID ) && $go && wp_verify_nonce( $go, 'scseo_go_' . $post->ID ),
				'site'      => array(
					'primary' => self::hex( 'primary' ),
					'accent'  => self::hex( 'accent' ),
				),
				'hasKey'    => scseo_ai_ready(),
			)
		);
	}

	/** Hộp chọn ảnh miễn phí (và ảnh trong Thư viện) để đổi ảnh trong bài. */
	public static function picker_assets( $post_id ) {
		wp_enqueue_media( array( 'post' => $post_id ) );
		wp_enqueue_style( 'scseo-write', SCSEO_URL . 'assets/write.css', array(), SCSEO_VERSION );
		wp_enqueue_script( 'scseo-picker', SCSEO_URL . 'assets/picker.js', array( 'wp-i18n' ), SCSEO_VERSION, true );
		wp_set_script_translations( 'scseo-picker', 'proselay-ai-article-designer', SCSEO_DIR . 'languages' );
		wp_localize_script(
			'scseo-picker',
			'SCSEO_PICK',
			array(
				'rest'    => esc_url_raw( rest_url( SCSEO_Rest::NS ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'postId'  => (int) $post_id,
				'sources' => SCSEO_Stock::sources(),
			)
		);
	}

	/** Trình soạn thảo của bài viết thường: nút "Chuyển sang Proselay" và hộp "AI viết bài". */
	private static function editor_assets() {
		$post = get_post();
		if ( ! $post || ! current_user_can( scseo_cap() ) || scseo_is_smart( $post->ID ) || ! post_type_supports( $post->post_type, 'editor' ) || '' !== scseo_page_builder( $post->ID ) ) {
			return;
		}
		wp_enqueue_style( 'scseo-write', SCSEO_URL . 'assets/write.css', array(), SCSEO_VERSION );
		wp_enqueue_script( 'scseo-editor', SCSEO_URL . 'assets/editor.js', array( 'wp-i18n' ), SCSEO_VERSION, true );
		wp_set_script_translations( 'scseo-editor', 'proselay-ai-article-designer', SCSEO_DIR . 'languages' );
		wp_localize_script(
			'scseo-editor',
			'SCSEO_EDITOR',
			array(
				'url'  => scseo_convert_url( $post->ID ),
				'live' => scseo_is_live( $post ),
			)
		);
	}

	/** Trình soạn thảo cổ điển: lưu bài xong thì sang trình soạn Proselay. */
	public static function after_save( $location, $post_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- runs in redirect_post_location, after WordPress verified the post form nonce.
		if ( ! empty( $_POST['scseo_convert'] ) && current_user_can( scseo_cap() ) && scseo_can_convert( $post_id ) ) {
			return scseo_convert_url( $post_id );
		}
		return $location;
	}

	/** Màu của site dạng #rrggbb để đặt vào ô chọn màu (ô này chỉ nhận dạng đó). */
	private static function hex( $token ) {
		$s = scseo_settings();
		$v = trim( $s[ 'token_' . $token ] );
		if ( preg_match( '/^#([0-9a-f]{3})$/i', $v, $m ) ) {
			return strtolower( '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] );
		}
		if ( preg_match( '/^#[0-9a-f]{6}$/i', $v ) ) {
			return strtolower( $v );
		}
		if ( preg_match( '/^rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)/i', $v, $m ) ) {
			return sprintf( '#%02x%02x%02x', min( 255, $m[1] ), min( 255, $m[2] ), min( 255, $m[3] ) );
		}
		$defaults = scseo_tokens();
		return $defaults[ $token ][1];
	}

	private static function composer() {
		?>
		<div class="wrap smc-wrap">
			<div class="smc-top">
				<a class="smc-back" href="<?php echo esc_url( scseo_list_url( get_post_type( self::current_post() ) ) ); ?>" title="<?php esc_attr_e( 'Proselay posts', 'proselay-ai-article-designer' ); ?>">←</a>
				<strong id="smc-title" class="smc-title"></strong>
				<span id="smc-status" class="smc-state"></span>
				<span class="smc-spacer"></span>
				<div class="smc-seg" id="smc-device" title="<?php esc_attr_e( 'Preview width', 'proselay-ai-article-designer' ); ?>">
					<button type="button" data-w="100%" class="is-on"><?php esc_html_e( 'Desktop', 'proselay-ai-article-designer' ); ?></button>
					<button type="button" data-w="820px"><?php esc_html_e( 'Tablet', 'proselay-ai-article-designer' ); ?></button>
					<button type="button" data-w="390px"><?php esc_html_e( 'Mobile', 'proselay-ai-article-designer' ); ?></button>
				</div>
				<div class="smc-seg" id="smc-mode" title="<?php esc_attr_e( 'Comment: highlight or click part of the post to pick what to change. Try it: click around as a reader would.', 'proselay-ai-article-designer' ); ?>">
					<button type="button" data-mode="comment" class="is-on"><?php esc_html_e( 'Comment', 'proselay-ai-article-designer' ); ?></button>
					<button type="button" data-mode="try"><?php esc_html_e( 'Try it', 'proselay-ai-article-designer' ); ?></button>
				</div>
				<button type="button" id="smc-revert" class="button" hidden title="<?php esc_attr_e( 'The post content goes back to the version written in the editor before conversion', 'proselay-ai-article-designer' ); ?>"><?php esc_html_e( 'Revert to original post', 'proselay-ai-article-designer' ); ?></button>
				<a id="smc-meta" class="button" title="<?php esc_attr_e( 'Title, categories, featured image, permalink', 'proselay-ai-article-designer' ); ?>"><?php esc_html_e( 'Post details', 'proselay-ai-article-designer' ); ?></a>
				<a id="smc-view" class="button" target="_blank" rel="noopener" hidden><?php esc_html_e( 'View post', 'proselay-ai-article-designer' ); ?></a>
				<div class="smc-sched">
					<button type="button" id="smc-schedule" class="button" hidden><?php esc_html_e( 'Schedule', 'proselay-ai-article-designer' ); ?></button>
					<div id="smc-sched-pop" class="smc-pop" hidden>
						<label class="smc-label" for="smc-date"><?php esc_html_e( 'Publish date and time', 'proselay-ai-article-designer' ); ?></label>
						<input type="datetime-local" id="smc-date">
						<p class="smc-hint">
							<?php
							/* translators: %s: site time zone, e.g. Asia/Ho_Chi_Minh. */
							echo esc_html( sprintf( __( 'In the site time zone (%s).', 'proselay-ai-article-designer' ), wp_timezone_string() ) );
							?>
						</p>
						<button type="button" id="smc-sched-ok" class="button button-primary"><?php esc_html_e( 'Schedule post', 'proselay-ai-article-designer' ); ?></button>
					</div>
				</div>
				<button type="button" id="smc-publish" class="button button-primary" disabled><?php esc_html_e( 'Publish', 'proselay-ai-article-designer' ); ?></button>
			</div>
			<div id="smc-notice" class="smc-notice" hidden></div>
			<div class="smc-main">
				<div class="smc-stage">
					<div class="smc-frame-box"><iframe id="smc-frame" title="<?php esc_attr_e( 'Preview', 'proselay-ai-article-designer' ); ?>"></iframe></div>
					<div id="smc-busy" class="smc-busy" hidden><div class="smc-spinner"></div><p id="smc-busy-text"></p><small><?php esc_html_e( 'This can take a few minutes. Do not close this page.', 'proselay-ai-article-designer' ); ?></small></div>
				</div>
				<aside class="smc-side">
					<nav class="smc-tabs">
						<button type="button" data-tab="edit" class="is-on"><?php esc_html_e( 'Comments', 'proselay-ai-article-designer' ); ?> <span id="smc-count"></span></button>
						<button type="button" data-tab="design"><?php esc_html_e( 'Design', 'proselay-ai-article-designer' ); ?></button>
						<button type="button" data-tab="versions"><?php esc_html_e( 'Versions', 'proselay-ai-article-designer' ); ?></button>
					</nav>

					<section data-pane="edit">
						<p class="smc-hint" id="smc-edit-hint"><?php echo wp_kses_post( __( 'Highlight text (or click part of the post), write a comment and click <strong>Add comment</strong>. Do this for each thing to change, then click <strong>Ask AI to revise all</strong>. To replace a photo: click the photo, then <strong>Replace photo</strong>.', 'proselay-ai-article-designer' ) ); ?></p>
						<div id="smc-selected" class="smc-selected" hidden><span id="smc-selected-text"></span><button type="button" id="smc-swap" class="button button-small" hidden><?php esc_html_e( 'Replace photo', 'proselay-ai-article-designer' ); ?></button><button type="button" id="smc-unselect" class="button-link"><?php esc_html_e( 'Clear selection', 'proselay-ai-article-designer' ); ?></button></div>
						<textarea id="smc-note" rows="4" placeholder="<?php esc_attr_e( 'For example: turn this part into a slider, make the heading stand out more, add a comparison table here.', 'proselay-ai-article-designer' ); ?>"></textarea>
						<button type="button" class="button smc-full" id="smc-add"><?php esc_html_e( 'Add comment', 'proselay-ai-article-designer' ); ?></button>
						<ol id="smc-pending" class="smc-pending"></ol>
						<button type="button" class="button button-primary button-large smc-full" id="smc-send" disabled><?php esc_html_e( 'Ask AI to revise all', 'proselay-ai-article-designer' ); ?></button>
					</section>

					<section data-pane="design" hidden>
						<p class="smc-hint" id="smc-design-hint"></p>
						<div class="smc-colors">
							<label class="smc-label" for="smc-primary"><?php esc_html_e( 'Primary color', 'proselay-ai-article-designer' ); ?>
								<span class="smc-color"><input type="color" id="smc-primary"><code></code></span>
							</label>
							<label class="smc-label" for="smc-accent"><?php esc_html_e( 'Accent color', 'proselay-ai-article-designer' ); ?>
								<span class="smc-color"><input type="color" id="smc-accent"><code></code></span>
							</label>
						</div>
						<button type="button" class="button-link" id="smc-colors-reset" hidden><?php esc_html_e( 'Use the site colors again', 'proselay-ai-article-designer' ); ?></button>
						<label class="smc-label" for="smc-textmode"><?php esc_html_e( 'Text handling', 'proselay-ai-article-designer' ); ?></label>
						<select id="smc-textmode">
							<option value="keep"><?php esc_html_e( 'Keep my wording, only restyle it', 'proselay-ai-article-designer' ); ?></option>
							<option value="rewrite"><?php esc_html_e( 'Let the AI rewrite and expand', 'proselay-ai-article-designer' ); ?></option>
						</select>
						<label class="smc-label" for="smc-instructions"><?php esc_html_e( 'Design instructions (optional)', 'proselay-ai-article-designer' ); ?></label>
						<textarea id="smc-instructions" rows="3" placeholder="<?php esc_attr_e( 'For example: show the process as a timeline, end with a contact block.', 'proselay-ai-article-designer' ); ?>"></textarea>
						<button type="button" class="button button-primary button-large smc-full" id="smc-convert"><?php esc_html_e( 'Design with Proselay', 'proselay-ai-article-designer' ); ?></button>
					</section>

					<section data-pane="versions" hidden>
						<p class="smc-hint"><?php esc_html_e( 'Each time the AI creates or revises the post, a version is saved that you can restore.', 'proselay-ai-article-designer' ); ?></p>
						<ul id="smc-versions" class="smc-versions"></ul>
					</section>
				</aside>
			</div>
		</div>
		<?php
	}

	/* ---------- Khoá nội dung ở màn hình sửa bài mặc định ---------- */

	public static function no_block_editor( $use, $post ) {
		return scseo_is_smart( $post->ID ) ? false : $use;
	}

	public static function lock_editor() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		if ( scseo_is_smart( $id ) ) {
			remove_post_type_support( get_post_type( $id ), 'editor' );
		}
	}

	public static function meta_box( $post_type, $post ) {
		if ( ! $post instanceof WP_Post || ! current_user_can( scseo_cap() ) ) {
			return;
		}
		if ( scseo_is_smart( $post->ID ) ) {
			// Cùng chỗ với nút "Chuyển sang Proselay" của bài thường.
			add_meta_box(
				'smc-box',
				'Proselay',
				function ( $post ) {
					echo '<p>' . esc_html__( 'The post content is edited in the Proselay editor. Title, categories, featured image, publish date and so on are edited here as usual.', 'proselay-ai-article-designer' ) . '</p>';
					echo '<p><a class="button button-primary" href="' . esc_url( scseo_composer_url( $post->ID ) ) . '">' . esc_html__( 'Open Proselay editor', 'proselay-ai-article-designer' ) . '</a></p>';
					if ( SCSEO_Posts::can_revert( $post->ID ) ) {
						echo '<p><a class="button" href="' . esc_url( self::revert_url( $post->ID ) ) . '" data-scseo-confirm="' . esc_attr( self::revert_ask() ) . '">' . esc_html__( 'Revert to original post', 'proselay-ai-article-designer' ) . '</a></p>';
					}
				},
				$post_type,
				'side',
				'high'
			);
		} elseif ( '' !== scseo_page_builder( $post->ID ) ) {
			add_meta_box(
				'smc-box',
				'Proselay',
				function ( $post ) {
					echo '<p>' . esc_html( scseo_page_builder_message( scseo_page_builder( $post->ID ) ) ) . '</p>';
				},
				$post_type,
				'side'
			);
		} elseif ( post_type_supports( $post_type, 'editor' ) && is_post_type_viewable( $post_type ) ) {
			add_meta_box(
				'smc-convert-box',
				'Proselay',
				function () {
					echo '<p>' . esc_html__( 'Once the post is written and has its photos, let the AI restyle it into a post with its own design.', 'proselay-ai-article-designer' ) . '</p>';
					echo '<p><button type="button" class="button button-primary" id="smc-convert">' . esc_html__( 'Design with Proselay', 'proselay-ai-article-designer' ) . '</button></p>';
					echo '<p class="description" id="smc-convert-msg">' . esc_html__( 'The post is saved before converting.', 'proselay-ai-article-designer' ) . '</p>';
				},
				$post_type,
				'side',
				'high'
			);
		}
	}

	private static function revert_ask() {
		return __( 'Revert to original post: the post content goes back to exactly the version written in the editor before conversion; the AI design and its versions are deleted. Continue?', 'proselay-ai-article-designer' );
	}

	private static function revert_url( $post_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=scseo_revert&post=' . (int) $post_id ), 'scseo_revert_' . (int) $post_id );
	}

	/** Nút "Chuyển về bài viết gốc" ở màn hình sửa bài. */
	public static function revert() {
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line.
		check_admin_referer( 'scseo_revert_' . $id );
		if ( ! current_user_can( scseo_cap() ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this post.', 'proselay-ai-article-designer' ) );
		}
		if ( SCSEO_Jobs::active_for_post( $id ) ) {
			wp_die( esc_html__( 'The AI is working on this post. Wait until it finishes, then try again.', 'proselay-ai-article-designer' ) );
		}
		$res = SCSEO_Posts::revert( $id );
		if ( is_wp_error( $res ) ) {
			wp_die( esc_html( $res->get_error_message() ) );
		}
		wp_safe_redirect( scseo_wp_edit_url( $id ) );
		exit;
	}

	public static function row_action( $actions, $post ) {
		if ( ! current_user_can( scseo_cap() ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		if ( scseo_is_smart( $post->ID ) ) {
			// "Chỉnh sửa" đã mở trình soạn Proselay; tiêu đề, danh mục, ảnh đại diện... sửa ở màn hình sửa bài của WordPress.
			$actions['smc'] = '<a href="' . esc_url( scseo_wp_edit_url( $post->ID ) ) . '">' . esc_html__( 'Post details', 'proselay-ai-article-designer' ) . '</a>';
		}
		return $actions;
	}
}
