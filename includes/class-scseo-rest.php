<?php
defined( 'ABSPATH' ) || exit;

class SCSEO_Rest {

	const NS = 'scseo/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$text  = self::arg( 'string', 'sanitize_text_field' );
		$long  = self::arg( 'string', 'sanitize_textarea_field' );
		$key   = self::arg( 'string', 'sanitize_key' );
		$color = self::arg( 'string', 'sanitize_hex_color' );
		$int   = self::arg( 'integer', 'absint' );
		$post  = array( 'post_id' => array( 'required' => true ) + $int );
		$job   = array( 'id' => $key );
		$url   = self::arg(
			'string',
			function ( $value ) {
				return esc_url_raw( $value );
			}
		);

		// Method, path, callback, arguments, permission (default: can).
		$routes = array(
			array( 'GET', '/state', 'state', array( 'post' => array( 'required' => true ) + $int ) ),
			array(
				'POST',
				'/convert',
				'convert',
				$post + array(
					'mode'         => $key,
					'instructions' => $long,
					'primary'      => $color,
					'accent'       => $color,
				),
			),
			array( 'POST', '/revert', 'revert', $post ),
			array( 'POST', '/edit', 'edit', $post + array( 'comments' => self::arg( 'array', array( __CLASS__, 'clean_comments' ) ) ) ),
			array(
				'POST',
				'/checked',
				'checked',
				$post + array(
					'hash'   => $key,
					'issues' => $int,
				),
			),
			array( 'POST', '/restore', 'restore', $post + array( 'version' => $key ) ),
			array( 'POST', '/publish', 'publish', $post + array( 'date' => $text ), 'can_publish' ),
			array(
				'POST',
				'/colors',
				'colors',
				$post + array(
					'primary' => $color,
					'accent'  => $color,
				),
			),
			array(
				'GET',
				'/images',
				'images',
				array(
					'q'      => $text,
					'source' => $key,
					'page'   => $int,
				),
			),
			array(
				'POST',
				'/images/import',
				'import_image',
				$post + array(
					'provider' => $key,
					'id'       => $text,
					'query'    => $text,
				),
			),
			array(
				'POST',
				'/swap',
				'swap',
				$post + array(
					'old'        => $url,
					'attachment' => $int,
				),
			),
			array( 'GET', '/jobs/(?P<id>[a-z0-9]+)', 'job', $job ),
			array( 'POST', '/jobs/(?P<id>[a-z0-9]+)/run', 'run', $job ),
		);
		foreach ( $routes as $r ) {
			register_rest_route(
				self::NS,
				$r[1],
				array(
					'methods'             => $r[0],
					'callback'            => array( __CLASS__, $r[2] ),
					'args'                => $r[3],
					'permission_callback' => array( __CLASS__, isset( $r[4] ) ? $r[4] : 'can' ),
				)
			);
		}
	}

	/** Definition of one REST argument: its type is validated first, then the value is sanitized. */
	private static function arg( $type, $sanitize ) {
		return array(
			'type'              => $type,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => $sanitize,
		);
	}

	/** Comments for the AI: [ [ note, quote, html ], ... ]. */
	public static function clean_comments( $comments ) {
		$out = array();
		foreach ( (array) $comments as $c ) {
			$get   = function ( $k ) use ( $c ) {
				return is_array( $c ) && isset( $c[ $k ] ) && is_string( $c[ $k ] ) ? $c[ $k ] : '';
			};
			$out[] = array(
				'note'  => sanitize_textarea_field( $get( 'note' ) ),
				'quote' => sanitize_textarea_field( $get( 'quote' ) ),
				// Snippet of the post that shows the AI which element is meant. It is only used as prompt text and never printed;
				// the HTML the AI returns goes through SCSEO_Posts::clean_html().
				'html'  => wp_check_invalid_utf8( $get( 'html' ), true ),
			);
		}
		return $out;
	}

	public static function can() {
		return current_user_can( scseo_cap() );
	}

	/** Đăng và lên lịch: ngoài quyền dùng plugin còn cần quyền sửa bài này và quyền đăng của loại bài đó. */
	public static function can_publish( $req ) {
		$id = (int) $req['post_id'];
		return self::can() && $id && current_user_can( 'edit_post', $id ) && scseo_can_publish( $id );
	}

	/**
	 * Bài hợp lệ để thao tác, hoặc WP_Error.
	 *
	 * @param bool $need_smart false: nhận cả bài viết thường (để chuyển sang Proselay).
	 */
	private static function post_from( $req, $param = 'post_id', $need_smart = true ) {
		$id   = (int) $req[ $param ];
		$post = $id ? get_post( $id ) : null;
		$ok   = $post && current_user_can( 'edit_post', $id ) && ( scseo_is_smart( $id ) || ( ! $need_smart && scseo_can_convert( $post ) ) );
		return $ok ? $post : new WP_Error( 'scseo_not_found', __( 'Post not found.', 'proselay-ai-article-designer' ), array( 'status' => 404 ) );
	}

	private static function fail( $message, $status = 400 ) {
		return new WP_Error( 'scseo_error', $message, array( 'status' => $status ) );
	}

	public static function state_of( $post ) {
		$id       = $post->ID;
		$draft    = SCSEO_Posts::get_draft( $id );
		$brief    = get_post_meta( $id, '_scseo_brief', true );
		$brief    = is_array( $brief ) ? $brief : array();
		$versions = array();
		foreach ( array_reverse( SCSEO_Posts::get_versions( $id ) ) as $v ) {
			$versions[] = array(
				'id'   => $v['id'],
				'time' => wp_date( 'H:i d/m/Y', $v['time'] ),
				'note' => $v['note'],
			);
		}
		$job       = SCSEO_Jobs::active_for_post( $id );
		$scheduled = 'future' === $post->post_status;
		// Từ khoá đã dùng để tìm từng ảnh: gợi ý sẵn khi đổi ảnh.
		$queries = array();
		foreach ( isset( $brief['images'] ) ? (array) $brief['images'] : array() as $img ) {
			$view = SCSEO_Stock::view( (int) $img );
			if ( $view && '' !== $view['query'] ) {
				$queries[ $view['url'] ] = $view['query'];
			}
		}
		return array(
			'post_id'      => $id,
			'title'        => $post->post_title,
			'status'       => $post->post_status,
			'smart'        => scseo_is_smart( $id ),
			'can_publish'  => scseo_can_publish( $id ),
			'live'         => scseo_is_live( $post ),
			'scheduled'    => $scheduled,
			'date_label'   => $scheduled ? mysql2date( 'H:i d/m/Y', $post->post_date ) : '',
			// Giá trị cho ô chọn ngày giờ: lịch hiện tại, hoặc 8 giờ sáng mai theo giờ của site.
			'date_input'   => $scheduled ? mysql2date( 'Y-m-d\TH:i', $post->post_date ) : wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) . 'T08:00',
			'permalink'    => get_permalink( $id ),
			'edit_url'     => scseo_wp_edit_url( $id ),
			'preview_url'  => add_query_arg(
				array(
					'scseo_preview' => 1,
					'preview'     => 'true',
				),
				get_permalink( $id )
			),
			'has_draft'    => '' !== $draft['html'],
			'dirty'        => SCSEO_Posts::is_dirty( $id ),
			'can_revert'   => SCSEO_Posts::can_revert( $id ),
			'hash'         => SCSEO_Posts::draft_hash( $id ),
			'checked'      => SCSEO_Posts::checked( $id ),
			'versions'     => $versions,
			'colors'       => SCSEO_Posts::get_colors( $id ),
			'instructions' => isset( $brief['instructions'] ) ? $brief['instructions'] : '',
			'mode'         => isset( $brief['mode'] ) ? $brief['mode'] : 'keep',
			'job'          => $job ? SCSEO_Jobs::public_view( $job ) : null,
			'img_queries'  => (object) $queries,
		);
	}

	public static function state( $req ) {
		$post = self::post_from( $req, 'post', false );
		return is_wp_error( $post ) ? $post : self::state_of( $post );
	}

	/**
	 * Chuyển bài viết thường sang Proselay, hoặc tạo lại thiết kế của bài đã chuyển.
	 * Chất liệu luôn là bài gốc viết bằng trình soạn thảo thường.
	 */
	public static function convert( $req ) {
		$post = self::post_from( $req, 'post_id', false );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$job = SCSEO_Posts::start_convert( $post, $req['mode'], $req['instructions'], $req['primary'], $req['accent'] );
		return is_wp_error( $job ) ? $job : array( 'job_id' => $job );
	}

	public static function revert( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( SCSEO_Jobs::active_for_post( $post->ID ) ) {
			return self::fail( __( 'The AI is working on this post. Please wait until it finishes.', 'proselay-ai-article-designer' ), 409 );
		}
		$res = SCSEO_Posts::revert( $post->ID );
		return is_wp_error( $res ) ? $res : array( 'edit_url' => scseo_wp_edit_url( $post->ID ) );
	}

	public static function edit( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id    = $post->ID;
		$draft = SCSEO_Posts::get_draft( $id );
		if ( '' === $draft['html'] ) {
			return self::fail( __( 'The post has no content to revise.', 'proselay-ai-article-designer' ) );
		}
		if ( SCSEO_Jobs::active_for_post( $id ) ) {
			return self::fail( __( 'The AI is working on this post. Please wait until it finishes.', 'proselay-ai-article-designer' ), 409 );
		}
		$comments = array();
		foreach ( (array) $req['comments'] as $c ) {
			$note = isset( $c['note'] ) ? trim( (string) $c['note'] ) : '';
			if ( '' !== $note ) {
				$comments[] = array(
					'note'  => $note,
					'quote' => isset( $c['quote'] ) ? mb_substr( trim( (string) $c['quote'] ), 0, 600 ) : '',
					'html'  => isset( $c['html'] ) ? mb_substr( trim( (string) $c['html'] ), 0, 2000 ) : '',
				);
			}
		}
		if ( ! $comments ) {
			return self::fail( __( 'No comments yet.', 'proselay-ai-article-designer' ) );
		}
		$brief = get_post_meta( $id, '_scseo_brief', true );
		return array(
			'job_id' => SCSEO_Jobs::create(
				'edit',
				$id,
				array(
					'comments' => $comments,
					'images'   => isset( $brief['images'] ) ? (array) $brief['images'] : array(),
				)
			),
		);
	}

	public static function run( $req ) {
		$job = SCSEO_Jobs::get( $req['id'] );
		if ( ! $job || ( $job['post_id'] && ! current_user_can( 'edit_post', $job['post_id'] ) ) ) {
			return self::fail( __( 'Task not found.', 'proselay-ai-article-designer' ), 404 );
		}
		SCSEO_Jobs::run( $job['id'] );
		return SCSEO_Jobs::public_view( SCSEO_Jobs::get( $job['id'] ) );
	}

	public static function job( $req ) {
		$job = SCSEO_Jobs::get( $req['id'] );
		if ( ! $job || ( $job['post_id'] && ! current_user_can( 'edit_post', $job['post_id'] ) ) ) {
			return self::fail( __( 'Task not found.', 'proselay-ai-article-designer' ), 404 );
		}
		nocache_headers();
		return SCSEO_Jobs::public_view( $job );
	}

	/** Trình duyệt đã kiểm tra thiết kế hiện tại ở khổ điện thoại. */
	public static function checked( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		// Thiết kế đã đổi trong lúc kiểm tra thì kết quả không còn đúng.
		if ( hash_equals( SCSEO_Posts::draft_hash( $post->ID ), (string) $req['hash'] ) ) {
			update_post_meta(
				$post->ID,
				'_scseo_checked',
				array(
					'hash'   => (string) $req['hash'],
					'issues' => max( 0, min( 99, (int) $req['issues'] ) ),
				)
			);
		}
		return array( 'ok' => true );
	}

	public static function restore( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! SCSEO_Posts::restore( $post->ID, (string) $req['version'] ) ) {
			return self::fail( __( 'Version not found.', 'proselay-ai-article-designer' ), 404 );
		}
		return self::state_of( $post );
	}

	/** Đổi màu chủ đạo và màu phụ của bài. Bài dùng biến màu nên đổi ngay, không cần AI tạo lại. */
	public static function colors( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		SCSEO_Posts::set_colors( $post->ID, $req['primary'], $req['accent'] );
		return self::state_of( $post );
	}

	public static function publish( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( '' === SCSEO_Posts::get_draft( $post->ID )['html'] ) {
			return self::fail( __( 'The post has no content yet.', 'proselay-ai-article-designer' ) );
		}
		$res = SCSEO_Posts::publish( $post->ID, trim( (string) $req['date'] ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return self::state_of( get_post( $post->ID ) );
	}

	/** Tìm ảnh miễn phí để đổi ảnh trong bài. */
	public static function images( $req ) {
		$items = SCSEO_Stock::search( (string) $req['q'], (string) $req['source'], (int) $req['page'] );
		if ( is_wp_error( $items ) ) {
			return self::fail( $items->get_error_message(), 502 );
		}
		foreach ( $items as &$item ) {
			unset( $item['download'] );
		}
		return array( 'items' => $items );
	}

	/** Tải một ảnh miễn phí về Thư viện ảnh để dùng trong bài. */
	public static function import_image( $req ) {
		$id = (int) $req['post_id'];
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			return self::fail( __( 'You are not allowed to add images to this post.', 'proselay-ai-article-designer' ), 403 );
		}
		$att = SCSEO_Stock::import( (string) $req['provider'], (string) $req['id'], $id, sanitize_text_field( (string) $req['query'] ) );
		if ( is_wp_error( $att ) ) {
			return self::fail( $att->get_error_message(), 502 );
		}
		return SCSEO_Stock::view( $att );
	}

	/** Đổi một ảnh trong bài Proselay, không cần gọi AI. */
	public static function swap( $req ) {
		$post = self::post_from( $req );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$att = (int) $req['attachment'];
		if ( ! wp_attachment_is_image( $att ) ) {
			return self::fail( __( 'The new image is not valid.', 'proselay-ai-article-designer' ) );
		}
		$res = SCSEO_Posts::swap_image( $post->ID, (string) $req['old'], $att );
		return is_wp_error( $res ) ? $res : self::state_of( get_post( $post->ID ) );
	}
}
