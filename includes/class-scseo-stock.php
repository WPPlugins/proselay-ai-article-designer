<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ảnh miễn phí trên internet: Pexels (cần key miễn phí), Wikimedia Commons (không cần key), Openverse (dự phòng, vì chỉ
 * cho khoảng 10 lượt tìm mỗi ngày khi không đăng ký). Chỉ nhận ảnh CC0, phạm vi công cộng và CC BY; ảnh CC BY được tự
 * ghi nguồn khi hiển thị (SCSEO_Render::credits). Ảnh được tải về Thư viện của site để không phụ thuộc vào trang ngoài.
 * Ảnh đã tải được đánh dấu bằng meta _scseo_stock_key nên chọn lại cùng ảnh thì dùng lại, không tải lần nữa.
 */
class SCSEO_Stock {

	const MAX_BYTES = 15 * MB_IN_BYTES;

	/** Các nguồn dùng được: mã => tên. Nguồn đầu tiên là nguồn mặc định. */
	public static function sources() {
		$out = array();
		if ( '' !== scseo_pexels_key() ) {
			$out['pexels'] = 'Pexels';
		}
		$out['wikimedia'] = 'Wikimedia Commons';
		$out['openverse'] = 'Openverse';
		return $out;
	}

	/**
	 * Ảnh không được đề xuất dù giấy phép cho phép. Kho công cộng có cả ảnh tang vật, hồ sơ vụ án: ví dụ tìm "modern kitchen"
	 * trên Wikimedia ra hàng loạt ảnh hồ sơ Epstein (tên file EFTA000...), không thể đặt vào bài của doanh nghiệp.
	 */
	private static function unsafe( $item ) {
		$pattern = apply_filters( 'scseo_stock_block_pattern', '/\bEFTA[\s_-]*\d+|epstein|\busvi[\s_-]+img|crime[\s_-]+scene|\bevidence\b|\bautopsy\b|\bcorpse\b|\bmugshot\b|\bnude\b|\bnaked\b/i' );
		return $pattern && preg_match( $pattern, $item['alt'] . ' ' . rawurldecode( $item['link'] ) );
	}

	/** Nguồn đang từ chối vì quá nhiều lượt tìm: bỏ qua tới khi hết hạn, không gọi dồn dập. */
	private static function is_blocked( $source ) {
		return (bool) get_transient( 'scseo_stock_wait_' . $source );
	}

	/**
	 * @return array|WP_Error Danh sách [ provider, id, thumb, width, height, alt, author, link ].
	 */
	public static function search( $query, $source = '', $page = 1, $per_page = 24, $landscape = false ) {
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return array();
		}
		$sources = self::sources();
		$source  = isset( $sources[ $source ] ) ? $source : key( $sources );
		$page    = max( 1, (int) $page );
		if ( 'pexels' === $source ) {
			$items = self::pexels_search( $query, $page, $per_page, $landscape );
		} elseif ( 'wikimedia' === $source ) {
			$items = self::wikimedia_search( $query, $page );
		} else {
			$items = self::openverse_search( $query, $page, $per_page );
		}
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		return array_values(
			array_filter(
				$items,
				function ( $item ) {
					return ! self::unsafe( $item );
				}
			)
		);
	}

	/** Wikimedia yêu cầu User-Agent nêu rõ phần mềm và nơi liên hệ. */
	private static function user_agent() {
		return 'Proselay/' . SCSEO_VERSION . ' (WordPress; ' . home_url( '/' ) . ')';
	}

	private static function get_json( $source, $url, $headers = array() ) {
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => $headers + array( 'User-Agent' => self::user_agent() ),
			)
		);
		if ( is_wp_error( $res ) ) {
			/* translators: %s: error message. */
			return new WP_Error( 'scseo_stock', sprintf( __( 'Could not connect to the photo source: %s', 'proselay-ai-article-designer' ), $res->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'scseo_stock', __( 'The photo source refused access. Check the Pexels key in Settings.', 'proselay-ai-article-designer' ) );
		}
		if ( 429 === $code ) {
			$wait = (int) wp_remote_retrieve_header( $res, 'retry-after' );
			set_transient( 'scseo_stock_wait_' . $source, 1, max( 15 * MINUTE_IN_SECONDS, min( DAY_IN_SECONDS, $wait ) ) );
			return new WP_Error( 'scseo_stock_limited', __( 'The photo source is rate limiting searches. Please try again in a few minutes.', 'proselay-ai-article-designer' ) );
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $json ) ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'scseo_stock', sprintf( __( 'The photo source returned error %d.', 'proselay-ai-article-designer' ), $code ) );
		}
		return $json;
	}

	private static function pexels_search( $query, $page, $per_page, $landscape ) {
		$args = array(
			'query'    => $query,
			'page'     => $page,
			'per_page' => min( 80, $per_page ),
		);
		if ( $landscape ) {
			$args['orientation'] = 'landscape';
		}
		// Từ khoá không phải tiếng Anh: báo Pexels ngôn ngữ của site để hiểu đúng từ khoá.
		if ( preg_match( '/[^\x00-\x7F]/', $query ) ) {
			$args['locale'] = str_replace( '_', '-', determine_locale() );
		}
		$json = self::get_json( 'pexels', add_query_arg( array_map( 'rawurlencode', $args ), 'https://api.pexels.com/v1/search' ), array( 'Authorization' => scseo_pexels_key() ) );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$out = array();
		foreach ( isset( $json['photos'] ) ? (array) $json['photos'] : array() as $p ) {
			$out[] = self::pexels_item( $p );
		}
		return $out;
	}

	private static function pexels_item( $p ) {
		return array(
			'provider' => 'pexels',
			'id'       => (string) $p['id'],
			'thumb'    => isset( $p['src']['medium'] ) ? $p['src']['medium'] : '',
			'width'    => (int) $p['width'],
			'height'   => (int) $p['height'],
			'alt'      => isset( $p['alt'] ) ? (string) $p['alt'] : '',
			'author'   => isset( $p['photographer'] ) ? (string) $p['photographer'] : '',
			'link'     => isset( $p['url'] ) ? (string) $p['url'] : '',
			// Ảnh gốc của Pexels rất lớn: lấy bản rộng 1600px.
			'download' => isset( $p['src']['original'] ) ? $p['src']['original'] . '?auto=compress&cs=tinysrgb&w=1600' : '',
			'license'  => 'Pexels License',
		);
	}

	/** Tham số lấy thông tin ảnh của Wikimedia, dùng chung cho tìm và tra theo mã. */
	private static function wikimedia_json( $args ) {
		$args += array(
			'action'                => 'query',
			'format'                => 'json',
			'formatversion'         => '2',
			'prop'                  => 'imageinfo',
			'iiprop'                => 'url|size|mime|extmetadata',
			'iiurlwidth'            => '1280',
			'iiextmetadatafilter'   => 'License|LicenseShortName|LicenseUrl|Artist|ObjectName|Restrictions',
			'iiextmetadatalanguage' => 'en',
		);
		$url   = add_query_arg( array_map( 'rawurlencode', $args ), 'https://commons.wikimedia.org/w/api.php' );
		$json  = self::get_json( 'wikimedia', $url );
		// Máy tìm kiếm của Wikimedia hay báo bận ở lượt đầu của một từ khoá mới; gọi lại sau một lát thì được.
		for ( $try = 1; $try <= 2 && is_array( $json ) && isset( $json['error']['code'] ) && 'cirrussearch-too-busy-error' === $json['error']['code']; $try++ ) {
			sleep( $try );
			$json = self::get_json( 'wikimedia', $url );
		}
		if ( ! is_wp_error( $json ) && isset( $json['error'] ) ) {
			$code = isset( $json['error']['code'] ) ? (string) $json['error']['code'] : '';
			if ( 'cirrussearch-too-busy-error' === $code ) {
				return new WP_Error( 'scseo_stock_busy', __( 'The photo source is busy. Please try again in a moment.', 'proselay-ai-article-designer' ) );
			}
			if ( in_array( $code, array( 'ratelimited', 'maxlag' ), true ) ) {
				set_transient( 'scseo_stock_wait_wikimedia', 1, 15 * MINUTE_IN_SECONDS );
				return new WP_Error( 'scseo_stock_limited', __( 'The photo source is rate limiting searches. Please try again in a few minutes.', 'proselay-ai-article-designer' ) );
			}
			/* translators: %s: error message. */
			return new WP_Error( 'scseo_stock', sprintf( __( 'Could not connect to the photo source: %s', 'proselay-ai-article-designer' ), $code ) );
		}
		return $json;
	}

	private static function wikimedia_search( $query, $page ) {
		$limit = 40;
		// Bỏ các ký tự có nghĩa riêng trong cú pháp tìm của Wikimedia.
		$query = trim( preg_replace( '/[:"~*\\\\\[\]{}()|!-]+/', ' ', $query ) );
		$json  = self::wikimedia_json(
			array(
				'generator'    => 'search',
				'gsrnamespace' => '6',
				'gsrlimit'     => (string) $limit,
				'gsroffset'    => (string) ( ( $page - 1 ) * $limit ),
				'gsrsearch'    => 'filetype:bitmap ' . $query . ' -EFTA -Epstein',
			)
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$pages = isset( $json['query']['pages'] ) ? (array) $json['query']['pages'] : array();
		usort(
			$pages,
			function ( $a, $b ) {
				return ( isset( $a['index'] ) ? $a['index'] : 0 ) - ( isset( $b['index'] ) ? $b['index'] : 0 );
			}
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'wikimedia_item' ), $pages ) ) );
	}

	/** @return array|null null nếu giấy phép không dùng được hoặc ảnh có ràng buộc khác (nhãn hiệu, quyền nhân thân...). */
	public static function wikimedia_item( $p ) {
		$i    = isset( $p['imageinfo'][0] ) ? $p['imageinfo'][0] : array();
		$meta = function ( $k ) use ( $i ) {
			$v = isset( $i['extmetadata'][ $k ]['value'] ) ? (string) $i['extmetadata'][ $k ]['value'] : '';
			return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $v ), ENT_QUOTES, 'UTF-8' ) ) );
		};
		$license = strtolower( $meta( 'License' ) );
		$by      = (bool) preg_match( '/^cc-by-\d/', $license );
		if ( empty( $i['url'] ) || ! ( $by || 'pd' === $license || preg_match( '/^(cc0|cc-zero|cc-pd)/', $license ) ) || '' !== $meta( 'Restrictions' )
			|| ! in_array( isset( $i['mime'] ) ? $i['mime'] : '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return null;
		}
		$large = ! empty( $i['thumburl'] ) ? (string) $i['thumburl'] : (string) $i['url'];
		return array(
			'provider'    => 'wikimedia',
			'id'          => (string) $p['pageid'],
			'thumb'       => str_replace( '/1280px-', '/330px-', $large ),
			'width'       => (int) $i['width'],
			'height'      => (int) $i['height'],
			'alt'         => '' !== $meta( 'ObjectName' ) ? $meta( 'ObjectName' ) : preg_replace( '/^File:|\.\w+$/', '', (string) $p['title'] ),
			'author'      => mb_substr( $meta( 'Artist' ), 0, 120 ),
			'link'        => isset( $i['descriptionurl'] ) ? (string) $i['descriptionurl'] : '',
			'download'    => $large,
			'license'     => $meta( 'LicenseShortName' ),
			'license_url' => $meta( 'LicenseUrl' ),
			'by'          => $by,
		);
	}

	private static function openverse_search( $query, $page, $per_page ) {
		$args = array(
			'q'         => $query,
			'page'      => $page,
			'page_size' => min( 20, $per_page ),
			'license'   => 'cc0,pdm,by',
			'extension' => 'jpg,jpeg,png,webp',
		);
		$json = self::get_json( 'openverse', add_query_arg( array_map( 'rawurlencode', $args ), 'https://api.openverse.org/v1/images/' ) );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$out = array();
		foreach ( isset( $json['results'] ) ? (array) $json['results'] : array() as $r ) {
			$out[] = self::openverse_item( $r );
		}
		return $out;
	}

	private static function openverse_item( $r ) {
		$by = isset( $r['license'] ) && 'by' === $r['license'];
		return array(
			'provider' => 'openverse',
			'id'       => (string) $r['id'],
			'thumb'    => isset( $r['thumbnail'] ) ? (string) $r['thumbnail'] : '',
			'width'    => isset( $r['width'] ) ? (int) $r['width'] : 0,
			'height'   => isset( $r['height'] ) ? (int) $r['height'] : 0,
			'alt'      => isset( $r['title'] ) ? (string) $r['title'] : '',
			'author'   => isset( $r['creator'] ) ? (string) $r['creator'] : '',
			'link'     => isset( $r['foreign_landing_url'] ) ? (string) $r['foreign_landing_url'] : '',
			'download' => isset( $r['url'] ) ? (string) $r['url'] : '',
			'license'     => $by ? trim( 'CC BY ' . ( isset( $r['license_version'] ) ? $r['license_version'] : '' ) ) : strtoupper( isset( $r['license'] ) ? (string) $r['license'] : 'cc0' ),
			'license_url' => isset( $r['license_url'] ) ? (string) $r['license_url'] : '',
			'by'          => $by,
		);
	}

	/** Thông tin một ảnh lấy lại từ nguồn theo mã, để không phải tin địa chỉ tải do trình duyệt gửi lên. */
	private static function lookup( $provider, $id ) {
		if ( 'pexels' === $provider && preg_match( '/^\d{1,12}$/', $id ) && '' !== scseo_pexels_key() ) {
			$json = self::get_json( 'pexels', 'https://api.pexels.com/v1/photos/' . $id, array( 'Authorization' => scseo_pexels_key() ) );
			return is_wp_error( $json ) ? $json : self::pexels_item( $json );
		}
		if ( 'openverse' === $provider && preg_match( '/^[0-9a-f-]{36}$/i', $id ) ) {
			$json = self::get_json( 'openverse', 'https://api.openverse.org/v1/images/' . $id . '/' );
			return is_wp_error( $json ) ? $json : self::openverse_item( $json );
		}
		if ( 'wikimedia' === $provider && preg_match( '/^\d{1,12}$/', $id ) ) {
			$json = self::wikimedia_json( array( 'pageids' => $id ) );
			if ( is_wp_error( $json ) ) {
				return $json;
			}
			$item = isset( $json['query']['pages'][0] ) ? self::wikimedia_item( $json['query']['pages'][0] ) : null;
			if ( $item ) {
				return $item;
			}
		}
		return new WP_Error( 'scseo_stock', __( 'Invalid photo.', 'proselay-ai-article-designer' ) );
	}

	private static function existing( $key ) {
		$ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_scseo_stock_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Tải một ảnh từ nguồn về Thư viện ảnh, gắn vào bài.
	 *
	 * @param array|null $item Thông tin ảnh nếu vừa tìm trên máy chủ (đỡ một lần tra lại). Không bao giờ nhận từ trình duyệt.
	 * @return int|WP_Error ID ảnh trong Thư viện.
	 */
	public static function import( $provider, $id, $post_id, $query = '', $item = null ) {
		$provider = (string) $provider;
		$id       = (string) $id;
		$key      = $provider . ':' . $id;
		$found    = self::existing( $key );
		if ( $found ) {
			return $found;
		}
		$item = $item ? $item : self::lookup( $provider, $id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( '' === $item['download'] ) {
			return new WP_Error( 'scseo_stock', __( 'This photo cannot be downloaded.', 'proselay-ai-article-designer' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( 'smc-stock' );
		$res = wp_safe_remote_get(
			$item['download'],
			array(
				'timeout'             => 60,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => array( 'User-Agent' => self::user_agent() ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			wp_delete_file( $tmp );
			/* translators: %s: photo source, e.g. Pexels. */
			return new WP_Error( 'scseo_stock', sprintf( __( 'Could not download the photo from %s.', 'proselay-ai-article-designer' ), self::label( $provider ) ) );
		}

		$type = wp_get_image_mime( $tmp );
		$exts = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		if ( ! isset( $exts[ $type ] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'scseo_stock', __( 'The downloaded file is not a JPG, PNG or WebP image.', 'proselay-ai-article-designer' ) );
		}
		$name = sanitize_title( mb_substr( '' !== $query ? $query : $item['alt'], 0, 60 ) );
		$name = ( '' !== $name ? $name : 'photo' ) . '-' . $provider . '-' . substr( preg_replace( '/[^a-z0-9]/i', '', $id ), 0, 12 ) . '.' . $exts[ $type ];

		$credit = sprintf(
			/* translators: 1: photographer name, 2: photo source, e.g. Pexels, 3: license, 4: link to the photo page. */
			__( 'Photo: %1$s / %2$s (%3$s) %4$s', 'proselay-ai-article-designer' ),
			'' !== $item['author'] ? $item['author'] : __( 'unknown author', 'proselay-ai-article-designer' ),
			self::label( $provider ),
			$item['license'],
			$item['link']
		);
		$att    = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			(int) $post_id,
			null,
			array( 'post_content' => $credit )
		);
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			return $att;
		}
		update_post_meta( $att, '_scseo_stock_key', $key );
		update_post_meta(
			$att,
			'_scseo_stock',
			array(
				'provider'    => $provider,
				'title'       => $item['alt'],
				'author'      => $item['author'],
				'link'        => $item['link'],
				'license'     => $item['license'],
				'license_url' => isset( $item['license_url'] ) ? $item['license_url'] : '',
				'by'          => ! empty( $item['by'] ),
				'query'       => $query,
			)
		);
		if ( '' !== $item['alt'] ) {
			update_post_meta( $att, '_wp_attachment_image_alt', mb_substr( sanitize_text_field( $item['alt'] ), 0, 200 ) );
		}
		return (int) $att;
	}

	private static function label( $provider ) {
		$names = array(
			'pexels'    => 'Pexels',
			'wikimedia' => 'Wikimedia Commons',
		);
		return isset( $names[ $provider ] ) ? $names[ $provider ] : 'Openverse';
	}

	/**
	 * Các cụm từ để tìm, ngắn dần. Wikimedia bắt khớp mọi từ nên cần rút gọn nhiều lần; Openverse có quá ít lượt tìm nên chỉ thử một lần.
	 *
	 * @return string[]
	 */
	public static function variants( $query, $source ) {
		$words = preg_split( '/\s+/', trim( $query ) );
		$out   = array( implode( ' ', $words ) );
		if ( 'openverse' !== $source && count( $words ) > 2 ) {
			$out[] = implode( ' ', array_slice( $words, 1 ) );
		}
		if ( 'wikimedia' === $source ) {
			$main = array_values( array_diff( array_map( 'strtolower', $words ), array( 'a', 'an', 'the', 'of', 'on', 'in', 'with', 'for', 'and', 'to', 'at', 'from', 'by' ) ) );
			if ( count( $main ) > 2 ) {
				$out[] = implode( ' ', array_slice( $main, 0, 2 ) );
				$out[] = implode( ' ', array_slice( $main, -2 ) );
				$out[] = $main[0] . ' ' . $main[ count( $main ) - 1 ];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Ảnh ứng viên cho một từ khoá, để AI xem và chọn. Đi lần lượt qua các nguồn; không có kết quả thì rút gọn cụm từ
	 * rồi mới sang nguồn kế. Nguồn đang giới hạn lượt tìm thì bỏ qua.
	 *
	 * @param array $used Ảnh đã đưa vào danh sách ứng viên của bài, được bổ sung các ảnh trả về.
	 * @return array [ items => ảnh, limited => có nguồn từ chối vì quá nhiều lượt tìm ].
	 */
	public static function candidates( $query, &$used, $limit = 5 ) {
		$limited = false;
		foreach ( array_keys( self::sources() ) as $source ) {
			foreach ( self::variants( $query, $source ) as $q ) {
				if ( self::is_blocked( $source ) ) {
					$limited = true;
					break;
				}
				$items = self::search( $q, $source, 1, 20, true );
				if ( is_wp_error( $items ) ) {
					if ( 'scseo_stock_busy' === $items->get_error_code() ) {
						continue; // Bận nhất thời: thử cụm từ ngắn hơn.
					}
					$limited = $limited || 'scseo_stock_limited' === $items->get_error_code();
					break;
				}
				$out = array();
				foreach ( $items as $item ) {
					// Cùng một ảnh có thể xuất hiện nhiều lần với kích thước khác nhau: nhận ra qua tiêu đề.
					$key   = $item['provider'] . ':' . $item['id'];
					$same  = 'alt:' . md5( strtolower( preg_replace( '/\s*\(?\d+\)?$/', '', $item['alt'] ) ) );
					$ratio = $item['height'] ? $item['width'] / $item['height'] : 1.5;
					if ( in_array( $key, $used, true ) || ( '' !== $item['alt'] && in_array( $same, $used, true ) )
						|| ( $item['width'] && $item['width'] < 900 ) || $ratio > 2.2 || $ratio < 0.6 ) {
						continue;
					}
					$used[] = $key;
					$used[] = $same;
					$out[]  = $item;
					if ( count( $out ) >= $limit ) {
						break;
					}
				}
				if ( $out ) {
					return array(
						'items'   => $out,
						'limited' => false,
					);
				}
			}
		}
		return array(
			'items'   => array(),
			'limited' => $limited,
		);
	}

	/**
	 * Ảnh thu nhỏ của các ứng viên cho AI xem, tải vài ảnh cùng lúc.
	 *
	 * @param array $items Ảnh ứng viên, khoá bất kỳ.
	 * @return array Cùng khoá: [ mime, data (base64) ]. Ảnh không tải được thì không có trong kết quả.
	 */
	public static function thumbs( $items ) {
		$out      = array();
		$requests = array();
		foreach ( $items as $k => $item ) {
			$url = wp_http_validate_url( $item['thumb'] );
			if ( $url ) {
				$requests[ $k ] = array(
					'url'     => $url,
					'headers' => array( 'User-Agent' => self::user_agent() ),
				);
			}
		}
		foreach ( array_chunk( $requests, 6, true ) as $group ) {
			try {
				$responses = \WpOrg\Requests\Requests::request_multiple(
					$group,
					array(
						'timeout'   => 15,
						'max_bytes' => 1500000,
						'verify'    => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
					)
				);
			} catch ( \Exception $e ) {
				continue;
			}
			foreach ( $responses as $k => $res ) {
				if ( ! is_object( $res ) || empty( $res->success ) ) {
					continue;
				}
				$info = @getimagesizefromstring( $res->body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file is simply skipped.
				if ( $info && strlen( $res->body ) < 1500000 && in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) {
					$out[ $k ] = array(
						'mime' => $info['mime'],
						'data' => base64_encode( $res->body ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- image data for the AI request.
					);
				}
			}
		}
		return $out;
	}

	/** Dòng ghi nguồn (HTML) của ảnh CC BY; rỗng nếu ảnh không bắt buộc ghi nguồn. */
	public static function credit( $att ) {
		$m = get_post_meta( $att, '_scseo_stock', true );
		if ( ! is_array( $m ) || empty( $m['by'] ) ) {
			return '';
		}
		$title   = ! empty( $m['title'] ) ? $m['title'] : __( 'Photo', 'proselay-ai-article-designer' );
		$author  = ! empty( $m['author'] ) ? $m['author'] : __( 'unknown author', 'proselay-ai-article-designer' );
		$license = ! empty( $m['license_url'] ) ? '<a href="' . esc_url( $m['license_url'] ) . '" rel="nofollow noopener" target="_blank">' . esc_html( $m['license'] ) . '</a>' : esc_html( $m['license'] );
		/* translators: 1: photo title linked to its page, 2: photographer, 3: license linked to its text. */
		return sprintf( esc_html__( '%1$s by %2$s, %3$s', 'proselay-ai-article-designer' ), '<a href="' . esc_url( $m['link'] ) . '" rel="nofollow noopener" target="_blank">' . esc_html( wp_html_excerpt( $title, 80, '…' ) ) . '</a>', esc_html( $author ), $license );
	}

	/** Ảnh trong Thư viện ở dạng gửi về trình duyệt. */
	public static function view( $att ) {
		$src   = wp_get_attachment_image_src( $att, 'large' );
		$stock = get_post_meta( $att, '_scseo_stock', true );
		return $src ? array(
			'id'     => (int) $att,
			'url'    => $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => (string) get_post_meta( $att, '_wp_attachment_image_alt', true ),
			'query'  => is_array( $stock ) && isset( $stock['query'] ) ? (string) $stock['query'] : '',
		) : null;
	}
}
