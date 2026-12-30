<?php
defined( 'ABSPATH' ) || exit;

/**
 * Dữ liệu có cấu trúc FAQPage (JSON-LD) cho phần Hỏi đáp của bài Proselay và bài do AI viết.
 *
 * - Bài Proselay: mỗi <details> có <summary> là một câu hỏi, phần còn lại là câu trả lời.
 * - Bài do AI viết: các <h3> trong mục FAQ (theo outline) là câu hỏi, các đoạn sau đó là câu trả lời.
 * Không in nếu bài đã có khối FAQ của Yoast hoặc Rank Math (họ tự in schema), hoặc khi bộ lọc scseo_faq_schema trả về false.
 */
class SCSEO_Schema {

	const MIN_QUESTIONS = 2;

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_faq' ), 30 );
	}

	public static function print_faq() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
			return;
		}
		$faq = self::faq_for( $post );
		if ( count( $faq ) < self::MIN_QUESTIONS || ! apply_filters( 'scseo_faq_schema', true, $post, $faq ) ) {
			return;
		}
		$data = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => array(),
		);
		foreach ( $faq as $qa ) {
			$data['mainEntity'][] = array(
				'@type'          => 'Question',
				'name'           => $qa['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $qa['a'],
				),
			);
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD encoded by wp_json_encode(); JSON_HEX_TAG prevents closing the script tag.
	}

	/**
	 * Câu hỏi và trả lời của bài: [ [ q, a ], ... ].
	 */
	public static function faq_for( $post ) {
		$html = (string) $post->post_content;
		if ( false !== strpos( $html, 'wp:yoast/faq-block' ) || false !== strpos( $html, 'wp:rank-math/faq-block' ) ) {
			return array();
		}
		if ( scseo_is_smart( $post->ID ) ) {
			return self::from_details( $html );
		}
		$write = class_exists( 'SCSEO_Writer' ) ? SCSEO_Writer::get( $post->ID ) : array();
		if ( ! empty( $write['html'] ) && ! empty( $write['outline'] ) ) {
			foreach ( (array) $write['outline'] as $s ) {
				if ( isset( $s['kind'], $s['heading'] ) && 'faq' === $s['kind'] ) {
					return self::from_headings( $html, (string) $s['heading'] );
				}
			}
		}
		return array();
	}

	private static function dom( $html ) {
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		// Thêm khoảng trắng sau thẻ khối để chữ của các đoạn liền nhau không dính vào nhau.
		$html = preg_replace( '#(</(p|li|div|h[1-6]|td|th|tr|dd|dt|blockquote|figcaption)>|<br\s*/?>)#i', '$1 ', $html );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $doc;
	}

	private static function text( $node ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $node->textContent ) );
	}

	/** <details><summary>Câu hỏi</summary>Trả lời</details>. */
	public static function from_details( $html ) {
		$out = array();
		foreach ( self::dom( $html )->getElementsByTagName( 'details' ) as $d ) {
			$q = '';
			$a = '';
			foreach ( $d->childNodes as $child ) {
				if ( XML_ELEMENT_NODE === $child->nodeType && 'summary' === strtolower( $child->nodeName ) && '' === $q ) {
					$q = self::text( $child );
				} else {
					$a .= ' ' . self::text( $child );
				}
			}
			$a = trim( $a );
			if ( '' !== $q && '' !== $a ) {
				$out[] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
		return $out;
	}

	/** Mục FAQ của bài viết thường: <h2>tiêu đề FAQ</h2> rồi các <h3>câu hỏi</h3> và đoạn trả lời, tới <h2> kế tiếp. */
	public static function from_headings( $html, $heading ) {
		$out    = array();
		$inside = false;
		$cur    = null;
		$want   = mb_strtolower( trim( $heading ) );
		$root   = self::dom( $html )->getElementsByTagName( 'div' )->item( 0 );
		foreach ( $root ? $root->childNodes : array() as $node ) {
			if ( XML_ELEMENT_NODE !== $node->nodeType ) {
				continue;
			}
			$tag = strtolower( $node->nodeName );
			if ( 'h2' === $tag ) {
				if ( $inside ) {
					break;
				}
				$inside = mb_strtolower( self::text( $node ) ) === $want;
				continue;
			}
			if ( ! $inside ) {
				continue;
			}
			if ( 'h3' === $tag ) {
				if ( $cur && '' !== $cur['a'] ) {
					$out[] = $cur;
				}
				$cur = array(
					'q' => self::text( $node ),
					'a' => '',
				);
			} elseif ( $cur ) {
				$cur['a'] = trim( $cur['a'] . ' ' . self::text( $node ) );
			}
		}
		if ( $cur && '' !== $cur['a'] ) {
			$out[] = $cur;
		}
		return $out;
	}
}
