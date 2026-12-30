<?php
defined( 'ABSPATH' ) || exit;

/**
 * Hàng đợi nền cho tác vụ AI (chạy vài phút).
 *
 * Tác vụ không phụ thuộc trình duyệt của admin: khi tạo, plugin gọi một yêu cầu nền tới chính site
 * (không chờ trả lời) và đặt thêm một lịch WP-Cron làm dự phòng. Trình duyệt chỉ hỏi trạng thái;
 * nếu sau vài giây tác vụ vẫn chưa chạy (site chặn yêu cầu nền), trình duyệt gọi /run để tự chạy.
 * Một khoá trong bảng options bảo đảm mỗi tác vụ chỉ chạy ở một nơi.
 *
 * Tác vụ bị dừng giữa chừng (máy chủ cắt, mất kết nối tới AI, AI quá tải) được tự chạy lại tối đa
 * MAX_ATTEMPTS lần. Tác vụ viết bài lưu lại ảnh đã tải để lần chạy lại không phải tải lại.
 */
class SCSEO_Jobs {

	const TTL          = 3 * HOUR_IN_SECONDS;
	const STALE        = 150; // Giây không có tín hiệu thì coi như tác vụ đã bị máy chủ dừng.
	const MAX_ATTEMPTS = 3;
	const HOOK         = 'scseo_run_job';
	const AJAX         = 'scseo_run_job';

	/** Mã tác vụ đang chạy trong request này, để dọn dẹp nếu PHP dừng giữa chừng. */
	private static $current = null;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( __CLASS__, 'ajax_run' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_run' ) );
	}

	private static function key( $id ) {
		return 'scseo_job_' . $id;
	}

	private static function lock_name( $id ) {
		return 'scseo_job_lock_' . $id;
	}

	private static function clean_id( $id ) {
		return preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $id ) );
	}

	public static function create( $type, $post_id, $payload ) {
		$id  = strtolower( wp_generate_password( 20, false ) );
		$job = array(
			'id'        => $id,
			'type'      => $type,
			'post_id'   => (int) $post_id,
			'status'    => 'queued',
			'attempts'  => 0,
			'chars'     => 0,
			'stage'     => '',
			'message'   => '',
			'heartbeat' => time(),
			'token'     => wp_generate_password( 32, false ),
			'payload'   => $payload,
		);
		set_transient( self::key( $id ), $job, self::TTL );
		if ( $post_id ) {
			update_post_meta( $post_id, '_scseo_job', $id );
		}
		self::dispatch( $id );
		return $id;
	}

	/**
	 * Khởi động tác vụ ở nền: một yêu cầu không chờ tới admin-ajax và một lịch WP-Cron dự phòng.
	 *
	 * @param int $delay Số giây chờ trước khi chạy (dùng khi chạy lại sau lỗi tạm thời).
	 */
	public static function dispatch( $id, $delay = 0 ) {
		$job = get_transient( self::key( $id ) );
		if ( ! is_array( $job ) ) {
			return;
		}
		wp_schedule_single_event( time() + $delay, self::HOOK, array( $id ) );
		if ( $delay > 0 || ! apply_filters( 'scseo_async_dispatch', true, $id ) ) {
			return;
		}
		wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a WordPress core filter, used the same way as WP-Cron when the site calls itself.
				'body'      => array(
					'action' => self::AJAX,
					'id'     => $id,
					'token'  => $job['token'],
				),
			)
		);
	}

	/** Điểm nhận yêu cầu nền. Không cần đăng nhập; xác thực bằng mã bí mật riêng của tác vụ. */
	public static function ajax_run() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- background request without a login session; authenticated with the secret per-job token, compared with hash_equals() below.
		$id    = isset( $_POST['id'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['id'] ) ) ) : '';
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		// phpcs:enable
		$job = $id ? get_transient( self::key( $id ) ) : null;
		if ( is_array( $job ) && '' !== $token && hash_equals( (string) $job['token'], $token ) ) {
			self::run( $id );
		}
		wp_die( '', '', array( 'response' => 200 ) );
	}

	public static function get( $id ) {
		$job = get_transient( self::key( self::clean_id( $id ) ) );
		if ( ! is_array( $job ) ) {
			return null;
		}
		if ( 'running' === $job['status'] && time() - $job['heartbeat'] > self::STALE ) {
			$job = self::interrupted( $job, __( 'The server stopped the task halfway (usually a hosting time limit). Please try again.', 'proselay-ai-article-designer' ) );
		} elseif ( 'queued' === $job['status'] && time() - $job['heartbeat'] > self::STALE + 60 ) {
			// Chưa nơi nào chạy được tác vụ (yêu cầu nền bị chặn, WP-Cron tắt): thử khởi động lại.
			$job['heartbeat'] = time();
			set_transient( self::key( $job['id'] ), $job, self::TTL );
			self::dispatch( $job['id'] );
		}
		return $job;
	}

	/**
	 * Tác vụ bị dừng giữa chừng: xếp lại hàng đợi nếu còn lượt, ngược lại báo lỗi.
	 *
	 * @return array Tác vụ sau khi cập nhật.
	 */
	private static function interrupted( $job, $message ) {
		delete_option( self::lock_name( $job['id'] ) );
		if ( (int) $job['attempts'] < self::MAX_ATTEMPTS ) {
			$job['status']    = 'queued';
			$job['heartbeat'] = time();
			$job['stage']     = __( 'The task was interrupted; retrying…', 'proselay-ai-article-designer' );
			set_transient( self::key( $job['id'] ), $job, self::TTL );
			self::dispatch( $job['id'] );
		} else {
			$job['status']  = 'error';
			$job['message'] = $message;
			$job['payload'] = null;
			set_transient( self::key( $job['id'] ), $job, self::TTL );
		}
		return $job;
	}

	public static function update( $id, $patch ) {
		$job = get_transient( self::key( $id ) );
		if ( is_array( $job ) ) {
			$job = array_merge( $job, $patch );
			set_transient( self::key( $id ), $job, self::TTL );
		}
	}

	/** Lưu một kết quả giữa chừng vào tác vụ, để lần chạy lại dùng luôn. */
	public static function remember( $id, $key, $value ) {
		$job = get_transient( self::key( $id ) );
		if ( is_array( $job ) && is_array( $job['payload'] ) ) {
			$job['payload'][ $key ] = $value;
			set_transient( self::key( $id ), $job, self::TTL );
		}
	}

	/** Thông tin gửi về trình duyệt; kết quả chỉ có ở tác vụ lên outline và viết bài. */
	public static function public_view( $job ) {
		return array(
			'id'       => $job['id'],
			'type'     => $job['type'],
			'status'   => $job['status'],
			'attempts' => isset( $job['attempts'] ) ? (int) $job['attempts'] : 0,
			'chars'    => (int) $job['chars'],
			'stage'    => isset( $job['stage'] ) ? $job['stage'] : '',
			'message'  => $job['message'],
			'result'   => isset( $job['result'] ) ? $job['result'] : null,
			'cost'     => isset( $job['cost'] ) ? $job['cost'] : '',
		);
	}

	/** Tác vụ đang chạy của một bài, nếu có. */
	public static function active_for_post( $post_id ) {
		$id  = get_post_meta( $post_id, '_scseo_job', true );
		$job = $id ? self::get( $id ) : null;
		return ( $job && in_array( $job['status'], array( 'queued', 'running' ), true ) ) ? $job : null;
	}

	/**
	 * Giữ quyền chạy tác vụ. add_option không ghi đè dòng đã có (khoá duy nhất theo option_name),
	 * nên chỉ một request giành được khoá.
	 */
	private static function claim( $id ) {
		$name = self::lock_name( $id );
		if ( add_option( $name, time(), '', false ) ) {
			return true;
		}
		// Khoá cũ của một lần chạy đã chết (PHP bị dừng trước khi kịp mở khoá).
		$since = (int) get_option( $name );
		if ( $since && time() - $since > self::STALE ) {
			delete_option( $name );
			return add_option( $name, time(), '', false );
		}
		return false;
	}

	private static function release( $id ) {
		delete_option( self::lock_name( $id ) );
		wp_clear_scheduled_hook( self::HOOK, array( $id ) );
		if ( self::$current === $id ) {
			self::$current = null;
		}
	}

	/** Lỗi đáng thử lại: mất kết nối, AI quá tải, AI trả về rỗng. */
	private static function retryable( $err ) {
		$data = $err->get_error_data();
		return is_array( $data ) && ! empty( $data['retry'] );
	}

	/** PHP dừng giữa chừng (hết thời gian chạy, hết bộ nhớ): xếp lại tác vụ ngay, không chờ hết hạn tín hiệu. */
	public static function on_shutdown() {
		if ( null === self::$current ) {
			return;
		}
		$id            = self::$current;
		self::$current = null;
		$job           = get_transient( self::key( $id ) );
		if ( is_array( $job ) && 'running' === $job['status'] ) {
			$err = error_get_last();
			$msg = ( $err && false !== stripos( $err['message'], 'execution time' ) )
				? __( 'The hosting time limit stopped the task before the AI finished. Ask your host to raise max_execution_time, or choose a faster AI model in Settings.', 'proselay-ai-article-designer' )
				: __( 'The server stopped the task halfway (usually a hosting time limit). Please try again.', 'proselay-ai-article-designer' );
			self::interrupted( $job, $msg ); // Mở khoá rồi mới xếp lại hàng đợi.
		} else {
			delete_option( self::lock_name( $id ) );
		}
	}

	public static function run( $id ) {
		$id  = self::clean_id( $id );
		$job = get_transient( self::key( $id ) );
		if ( ! is_array( $job ) || 'queued' !== $job['status'] || ! self::claim( $id ) ) {
			return;
		}
		// Đọc lại sau khi giữ khoá: một request khác có thể vừa chạy xong.
		$job = get_transient( self::key( $id ) );
		if ( ! is_array( $job ) || 'queued' !== $job['status'] ) {
			self::release( $id );
			return;
		}
		self::$current = $id;
		register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$job['attempts'] = (int) $job['attempts'] + 1;
		self::update(
			$id,
			array(
				'status'    => 'running',
				'attempts'  => $job['attempts'],
				'heartbeat' => time(),
			)
		);

		SCSEO_AI::reset_usage();
		$res   = self::work( $job );
		$usage = scseo_record_usage( $job['post_id'], $job['type'], SCSEO_AI::usage() );
		if ( $usage && null !== $usage['cost'] ) {
			// Tác vụ có thể gồm nhiều lượt chạy (bài dài chia phần, tìm ảnh rồi viết): báo tổng chi phí.
			$spent = ( isset( $job['spent'] ) ? (float) $job['spent'] : 0.0 ) + $usage['cost'];
			self::update(
				$id,
				array(
					'spent' => $spent,
					'cost'  => scseo_format_cost( $spent ),
				)
			);
		}

		if ( is_array( $res ) && ! empty( $res['continue'] ) ) {
			// Còn phần chưa làm: xếp lượt chạy mới ngay.
			self::update(
				$id,
				array(
					'status'    => 'queued',
					'attempts'  => 0,
					'heartbeat' => time(),
				)
			);
			self::release( $id );
			self::dispatch( $id );
			return;
		}

		if ( is_wp_error( $res ) ) {
			if ( self::retryable( $res ) && $job['attempts'] < self::MAX_ATTEMPTS ) {
				self::update(
					$id,
					array(
						'status'    => 'queued',
						'heartbeat' => time(),
						'stage'     => __( 'The AI service had a temporary problem; retrying shortly…', 'proselay-ai-article-designer' ),
					)
				);
				self::release( $id );
				self::dispatch( $id, 20 * $job['attempts'] );
				return;
			}
			self::update(
				$id,
				array(
					'status'  => 'error',
					'message' => $res->get_error_message(),
					'payload' => null,
				)
			);
			self::release( $id );
			do_action( 'scseo_job_finished', $id );
			return;
		}

		self::update(
			$id,
			array(
				'status'  => 'done',
				'message' => $res['note'],
				'result'  => $res['result'],
				'payload' => null,
			)
		);
		self::release( $id );
		/** Tác vụ đã kết thúc (xong hoặc lỗi); bản Pro dùng để làm bước kế tiếp trong lịch. */
		do_action( 'scseo_job_finished', $id );
	}

	/**
	 * Thiết kế bài: bài thường một lần gọi AI; bài dài chia theo phần, mỗi lượt chạy làm một phần
	 * (lượt chạy mới có thời gian chạy riêng), lưu kết quả vào tác vụ rồi xếp lượt tiếp theo.
	 *
	 * @return array|WP_Error [ html, css ] khi xong; [ continue => true ] khi còn phần.
	 */
	private static function generate_step( $job, $p, $tick ) {
		$id = $job['id'];
		if ( ! isset( $p['_parts'] ) ) {
			$parts = SCSEO_AI::split_material( $p['content'] );
			if ( count( $parts ) < 2 ) {
				return SCSEO_AI::generate( $p, $tick );
			}
			preg_match_all( '#<h2\b[^>]*>(.*?)</h2>#is', $p['content'], $m );
			$p['_parts']   = $parts;
			$p['_outline'] = $m[1];
			$p['_html']    = array();
			$p['_css']     = '';
			self::update( $id, array( 'payload' => $p ) );
		}
		$k     = count( $p['_html'] );
		$n     = count( $p['_parts'] );
		$piece = $p['_parts'][ $k ];
		self::update(
			$id,
			array(
				/* translators: 1: part number, 2: number of parts. */
				'stage'     => sprintf( __( 'Designing part %1$d of %2$d…', 'proselay-ai-article-designer' ), $k + 1, $n ),
				'chars'     => 0,
				'heartbeat' => time(),
			)
		);
		$brief = array(
			'content' => $piece,
			'images'  => SCSEO_AI::images_in( $piece, $p['images'] ),
		) + $p;
		$res   = SCSEO_AI::generate(
			$brief,
			$tick,
			array(
				'index'   => $k + 1,
				'count'   => $n,
				'outline' => $p['_outline'],
				'css'     => $p['_css'],
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		// Mỗi phần tự đóng gói trọn vẹn: thẻ thừa hay thiếu của một phần không lan sang phần khác.
		$p['_html'][] = force_balance_tags( $res['html'] );
		$p['_css']    = trim( $p['_css'] . "\n" . $res['css'] );
		if ( count( $p['_html'] ) < $n ) {
			// Lưu phần vừa xong; lần chạy lại (nếu lỗi) bắt đầu từ phần kế tiếp.
			self::update(
				$id,
				array(
					'payload'  => $p,
					'attempts' => 0,
				)
			);
			return array( 'continue' => true );
		}
		return array(
			'html' => implode( "\n", $p['_html'] ),
			'css'  => $p['_css'],
		);
	}

	/**
	 * Làm phần việc của tác vụ.
	 *
	 * @return array|WP_Error [ note, result ]
	 */
	private static function work( $job ) {
		/**
		 * Thay phần việc của tác vụ (dùng trong test). Trả về mảng [ note, result ] hoặc WP_Error để bỏ qua phần việc thật.
		 */
		$pre = apply_filters( 'scseo_pre_job_work', null, $job );
		if ( null !== $pre ) {
			return $pre;
		}
		$id   = $job['id'];
		$last = 0;
		$tick = function ( $chars ) use ( $id, &$last ) {
			if ( time() - $last >= 2 ) {
				$last = time();
				self::update(
					$id,
					array(
						'chars'     => $chars,
						'heartbeat' => $last,
					)
				);
			}
		};

		$post_id = $job['post_id'];
		$p       = $job['payload'];
		$result  = null;
		if ( 'generate' === $job['type'] ) {
			$p['colors'] = SCSEO_Posts::get_colors( $post_id );
			$res         = self::generate_step( $job, $p, $tick );
			if ( is_wp_error( $res ) || ! empty( $res['continue'] ) ) {
				return $res;
			}
			$note = scseo_is_smart( $post_id ) ? __( 'Redesign', 'proselay-ai-article-designer' ) : __( 'Design with Proselay', 'proselay-ai-article-designer' );
			SCSEO_Posts::mark_smart( $post_id, $p['source'] );
			SCSEO_Posts::save_draft( $post_id, $res['html'], $res['css'], $note );
			return array(
				'note'   => $note,
				'result' => $result,
			);
		}

		if ( 'edit' !== $job['type'] ) {
			return new WP_Error( 'scseo_type', __( 'This task needs a feature that is no longer installed.', 'proselay-ai-article-designer' ) );
		}

		$res = SCSEO_AI::edit( SCSEO_Posts::get_draft( $post_id ), $p['comments'], $p['images'], SCSEO_Posts::get_colors( $post_id ), $tick );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$note = '' !== $res['summary'] ? $res['summary'] : __( 'Revised from comments', 'proselay-ai-article-designer' );
		SCSEO_Posts::save_draft( $post_id, $res['html'], $res['css'], $note );
		return array(
			'note'   => $note,
			'result' => $result,
		);
	}
}
