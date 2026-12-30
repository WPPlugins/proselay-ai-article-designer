<?php
defined( 'ABSPATH' ) || exit;

/**
 * Gắn phạm vi của từng bài vào CSS do AI viết, để CSS của bài này không lọt sang bài khác hay ra theme.
 * ".smc-card h3" thành ".smc-p12.smc-p12.smc-p12 .smc-card h3" (lặp class để thắng CSS của theme và phần reset).
 */
class SCSEO_CSS {

	const PASS_THROUGH = array( 'keyframes', '-webkit-keyframes', 'font-face', 'property', 'counter-style', 'page' );
	const RECURSE      = array( 'media', 'supports', 'container', 'layer', 'starting-style' );

	public static function scope_class( $post_id ) {
		$c = '.smc-p' . (int) $post_id;
		return $c . $c . $c;
	}

	public static function scope( $css, $post_id ) {
		$css = preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		$css = str_replace( array( '<!--', '-->' ), '', $css );
		$css = self::safe_values( $css );
		return self::escape_tags( trim( self::walk( $css, self::scope_class( $post_id ) ) ) );
	}

	/**
	 * Không để CSS chứa thẻ HTML nào, nhất là thẻ đóng của <style>. Đổi dấu < đứng trước tên thẻ thành mã thoát CSS (\3C)
	 * thay vì xoá: xoá có thể ghép hai nửa còn lại thành thẻ mới. Trình duyệt vẫn đọc \3C trong chuỗi là dấu <.
	 * Phải là bước cuối cùng trước khi in. So sánh trong media query (width < 600px) giữ nguyên.
	 */
	public static function escape_tags( $css ) {
		return preg_replace( '#<(?=[a-z/!?])#i', '\\\\3C ', (string) $css );
	}

	/**
	 * Chặn những gì CSS của bài không được làm: tải tài nguyên từ máy chủ ngoài (theo dõi người đọc, ảnh biến mất
	 * khi máy chủ kia đổi), phủ lên cả trang bằng position: fixed, và các cú pháp cũ chạy được mã.
	 */
	public static function safe_values( $css ) {
		$css = (string) $css;
		// Xoá một đoạn có thể ghép hai bên thành đoạn cấm khác: lặp tới khi không còn gì để đổi.
		for ( $i = 0; $i < 20; $i++ ) {
			$next = self::safe_values_once( $css );
			if ( $next === $css ) {
				return $css;
			}
			$css = $next;
		}
		return ''; // CSS bình thường ổn định sau một, hai lượt; đến đây là cố tình lồng nhau.
	}

	private static function safe_values_once( $css ) {
		// Mã thoát của chữ cái (\75 rl) có thể dùng để giấu url(): đổi về chữ thường trước khi kiểm tra.
		$css = preg_replace_callback(
			'/\\\\([0-9a-f]{1,6})\s?/i',
			function ( $m ) {
				$c = hexdec( $m[1] );
				return ( ( $c >= 0x41 && $c <= 0x5a ) || ( $c >= 0x61 && $c <= 0x7a ) || 0x28 === $c || 0x3a === $c ) ? chr( $c ) : $m[0];
			},
			(string) $css
		);
		$css = preg_replace_callback(
			'/\burl\(\s*(["\']?)(.*?)\1\s*\)/is',
			function ( $m ) {
				return self::trusted_url( $m[2] ) ? $m[0] : 'none';
			},
			$css
		);
		// image-set("a.jpg" 1x, ...) nhận URL không cần url().
		$css = preg_replace_callback(
			'/(?:-webkit-)?image-set\(([^()]*)\)/i',
			function ( $m ) {
				preg_match_all( '/(["\'])(.*?)\1/', $m[1], $urls );
				foreach ( $urls[2] as $u ) {
					if ( ! self::trusted_url( $u ) ) {
						return 'none';
					}
				}
				return $m[0];
			},
			$css
		);
		$css = preg_replace( '/\bposition\s*:\s*fixed\b/i', 'position:absolute', $css );
		return preg_replace( '/expression\s*\(|javascript\s*:|-moz-binding|(?<![\w-])behavior\s*:/i', '', $css );
	}

	/** URL trong CSS dùng được: đường dẫn trong site, dữ liệu nhúng (ảnh, font), hoặc máy chủ tin cậy (scseo_trusted_hosts). */
	public static function trusted_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || '#' === $url[0] ) {
			return true;
		}
		if ( preg_match( '#^data:(image/(png|jpe?g|gif|webp|avif|svg\+xml)|font/[a-z0-9]+|application/font-woff2?)[;,]#i', $url ) ) {
			return true;
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			return true;
		}
		$host = wp_parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url, PHP_URL_HOST );
		if ( ! $host || ! preg_match( '#^(https?:)?//#i', $url ) ) {
			return false;
		}
		return in_array( strtolower( $host ), scseo_trusted_hosts(), true );
	}

	/**
	 * Lọc thuộc tính style="" của một thẻ: chỉ giữ khai báo dạng "tên: giá trị" hợp lệ, có cả biến CSS (--i: 3).
	 *
	 * @return string CSS đã lọc, rỗng nếu không còn gì.
	 */
	public static function clean_inline( $css ) {
		$out = array();
		$css = (string) $css;
		$len = strlen( $css );
		$i   = 0;
		while ( $i < $len ) {
			$j    = self::scan( $css, $i, ';' );
			$decl = trim( substr( $css, $i, $j - $i ) );
			$i    = $j + 1;
			if ( ! preg_match( '/^(--[a-z0-9_-]+|-?[a-z][a-z-]*)\s*:\s*(.+)$/is', $decl, $m ) ) {
				continue;
			}
			$value = trim( $m[2] );
			// Dấu ngoặc lẻ hoặc dấu = (kiểu red" onclick="...) là dấu hiệu cố thoát khỏi thuộc tính style.
			if ( preg_match( '/[\\\\<>{}@]|expression\s*\(|javascript\s*:|-moz-binding/i', $value ) || false !== strpos( $value, '=' ) || substr_count( $value, '"' ) % 2 || substr_count( $value, "'" ) % 2 ) {
				continue;
			}
			$value = trim( self::safe_values( $value ) );
			if ( 'position' === strtolower( $m[1] ) && 'fixed' === strtolower( $value ) ) {
				$value = 'absolute'; // Không cho phủ lên cả trang.
			}
			if ( '' !== $value ) {
				$out[] = ( 0 === strpos( $m[1], '--' ) ? $m[1] : strtolower( $m[1] ) ) . ':' . $value;
			}
		}
		return implode( ';', $out );
	}

	private static function walk( $css, $scope ) {
		$out = '';
		$len = strlen( $css );
		$i   = 0;
		while ( $i < $len ) {
			$j = self::scan( $css, $i, '{;' );
			if ( $j >= $len ) {
				break;
			}
			$prelude = trim( substr( $css, $i, $j - $i ) );
			if ( ';' === $css[ $j ] ) {
				// @import, @charset...: không cho phép trong CSS của bài.
				$i = $j + 1;
				continue;
			}
			$end  = self::match_brace( $css, $j );
			$body = substr( $css, $j + 1, $end - $j - 1 );
			$i    = $end + 1;
			if ( '' === $prelude ) {
				continue;
			}
			if ( '@' === $prelude[0] ) {
				$name = strtolower( (string) strtok( substr( $prelude, 1 ), " \t\r\n(" ) );
				if ( in_array( $name, self::RECURSE, true ) ) {
					$out .= $prelude . '{' . self::walk( $body, $scope ) . '}';
				} elseif ( in_array( $name, self::PASS_THROUGH, true ) ) {
					$out .= $prelude . '{' . $body . '}';
				}
				continue;
			}
			$out .= self::scope_selectors( $prelude, $scope ) . '{' . trim( $body ) . '}';
		}
		return $out;
	}

	private static function scope_selectors( $prelude, $scope ) {
		$parts = array();
		$len   = strlen( $prelude );
		$i     = 0;
		while ( $i <= $len ) {
			$j   = self::scan( $prelude, $i, ',' );
			$sel = trim( substr( $prelude, $i, $j - $i ) );
			$i   = $j + 1;
			if ( '' === $sel ) {
				continue;
			}
			if ( preg_match( '/^(:root|html|body|\.smc-root)(?![\w-])/i', $sel, $m ) ) {
				$parts[] = $scope . substr( $sel, strlen( $m[0] ) );
			} else {
				$parts[] = $scope . ' ' . $sel;
			}
		}
		return implode( ',', $parts );
	}

	/** Vị trí ký tự đầu tiên thuộc $stops nằm ngoài chuỗi và ngoài ngoặc () []. */
	private static function scan( $css, $i, $stops ) {
		$len   = strlen( $css );
		$depth = 0;
		for ( ; $i < $len; $i++ ) {
			$c = $css[ $i ];
			if ( '\\' === $c ) {
				$i++;
			} elseif ( '"' === $c || "'" === $c ) {
				$i = self::skip_string( $css, $i );
			} elseif ( '(' === $c || '[' === $c ) {
				$depth++;
			} elseif ( ')' === $c || ']' === $c ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( 0 === $depth && false !== strpos( $stops, $c ) ) {
				return $i;
			}
		}
		return $len;
	}

	private static function skip_string( $css, $i ) {
		$len   = strlen( $css );
		$quote = $css[ $i ];
		for ( $i++; $i < $len; $i++ ) {
			if ( '\\' === $css[ $i ] ) {
				$i++;
			} elseif ( $css[ $i ] === $quote ) {
				return $i;
			}
		}
		return $len;
	}

	/** Vị trí dấu } khớp với dấu { tại $open. */
	private static function match_brace( $css, $open ) {
		$len   = strlen( $css );
		$depth = 0;
		for ( $i = $open; $i < $len; $i++ ) {
			$c = $css[ $i ];
			if ( '\\' === $c ) {
				$i++;
			} elseif ( '"' === $c || "'" === $c ) {
				$i = self::skip_string( $css, $i );
			} elseif ( '{' === $c ) {
				$depth++;
			} elseif ( '}' === $c ) {
				$depth--;
				if ( 0 === $depth ) {
					return $i;
				}
			}
		}
		return $len;
	}
}
