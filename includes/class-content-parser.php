<?php
/**
 * Stored HTML extraction and lossless, conservative text locations.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Stored HTML extraction and lossless, conservative text locations.
 */
class Content_Parser {
	/**
	 * Extract stored anchors without rendering or serializing content.
	 *
	 * @param string $content Original stored content bytes.
	 * @return array
	 */
	public static function links( $content ) {
		$processor = new \WP_HTML_Tag_Processor( strip_shortcodes( $content ) );
		$links     = array();
		$blocked   = array();
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = strtolower( $processor->get_tag() );
			// Raw-text elements (script/style/textarea) are already consumed atomically by the HTML API.
			if ( in_array( $tag, array( 'code', 'pre', 'template' ), true ) ) {
				if ( $processor->is_tag_closer() ) {
					array_pop( $blocked );
				} else {
					$blocked[] = $tag;
				}
			}
			if ( 'a' === $tag && ! $processor->is_tag_closer() && ! $blocked ) {
				$href = $processor->get_attribute( 'href' );
				if ( is_string( $href ) ) {
					$links[] = array(
						'url'    => $href,
						'anchor' => '',
					);
				}
			}
		}
		// DOM is optional. Its serialization is never used to change post content.
		if ( class_exists( 'DOMDocument' ) && $links ) {
			$dom      = new \DOMDocument();
			$previous = libxml_use_internal_errors( true );
			$dom->loadHTML( '<?xml encoding="UTF-8">' . strip_shortcodes( $content ), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
			$anchors = array();
			foreach ( $dom->getElementsByTagName( 'a' ) as $node ) {
				$blocked_node = false;
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
				for ( $parent = $node->parentNode; $parent; $parent = $parent->parentNode ) {
					// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
					if ( in_array( strtolower( $parent->nodeName ), array( 'script', 'style', 'code', 'pre', 'textarea', 'template' ), true ) ) {
						$blocked_node = true;
						break;
					}
				}
				if ( ! $blocked_node && $node->hasAttribute( 'href' ) ) {
					// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
					$anchors[ $node->getAttribute( 'href' ) ][] = sanitize_text_field( $node->textContent );
				}
			}
			foreach ( $links as &$link ) {
				if ( ! empty( $anchors[ $link['url'] ] ) ) {
					$link['anchor'] = array_shift( $anchors[ $link['url'] ] );
				}
			}
			unset( $link );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
		return $links;
	}

	/**
	 * Reject block types outside the conservative editing allowlist.
	 *
	 * @param array $blocks Parsed Gutenberg block tree.
	 * @return bool
	 */
	private static function blocks_supported( $blocks ) {
		foreach ( $blocks as $block ) {
			if ( $block['blockName'] && ! in_array( $block['blockName'], array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/group', 'core/columns', 'core/column', 'core/separator', 'core/image' ), true ) ) {
				return false;
			}
			if ( ! self::blocks_supported( $block['innerBlocks'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Reject fragments that split Gutenberg block comments.
	 *
	 * @param string $content Content or independently editable fragment.
	 * @return bool
	 */
	public static function balanced_blocks( $content ) {
		preg_match_all( '~<!--\s*(/?)wp:([a-z0-9_-]+(?:/[a-z0-9_-]+)?)(?:\s+.*?)?\s*(/?)-->~s', $content, $matches, PREG_SET_ORDER );
		$stack = array();
		foreach ( $matches as $match ) {
			if ( '/' === $match[1] ) {
				if ( array_pop( $stack ) !== $match[2] ) {
					return false;
				}
			} elseif ( '/' !== ( $match[3] ?? '' ) ) {
				$stack[] = $match[2];
			}
		}
		return empty( $stack );
	}

	/**
	 * Tokenize supported HTML into eligible text spans with byte offsets.
	 *
	 * @param WP_Post $post Stored published post.
	 * @return array|WP_Error
	 */
	public static function locations( $post ) {
		$content = $post->post_content;
		if ( 1 !== preg_match( '//u', $content ) ) {
			return new \WP_Error( 'encoding', __( 'Unsupported text encoding requires manual editing.', 'kreativ-link-audit-suggestions' ) );
		}
		if ( strlen( $content ) > 1048576 || preg_match( '/(?:elementor-|et_pb_|fl-builder|brxe-|oxy-|vc_row)/i', $content ) ) {
			return new \WP_Error( 'complex', __( 'Large or page-builder-marked content requires manual editing.', 'kreativ-link-audit-suggestions' ) );
		}
		foreach ( array( '_elementor_edit_mode', '_elementor_data', '_et_pb_use_builder', '_fl_builder_enabled', '_bricks_page_content_2', '_oxygen_vsb_use_iframe' ) as $key ) {
			if ( get_post_meta( $post->ID, $key, true ) ) {
				return new \WP_Error( 'builder', __( 'Page-builder content requires manual editing.', 'kreativ-link-audit-suggestions' ) );
			}
		}
		if ( preg_match( '/\[\/?[\p{L}_][^\]]*\]/u', $content ) || ! self::balanced_blocks( $content ) || ! self::blocks_supported( parse_blocks( $content ) ) ) {
			return new \WP_Error( 'structure', __( 'Shortcodes or unsupported blocks require manual editing.', 'kreativ-link-audit-suggestions' ) );
		}
		// Tokenize tags with quoted attributes; retain original byte offsets and bytes.
		$pattern = '~<!--[\s\S]*?-->|</?[a-zA-Z][a-zA-Z0-9:-]*(?:\s+(?:[^\s<>\x22\x27=]+(?:\s*=\s*(?:\x22[^\x22]*\x22|\x27[^\x27]*\x27|[^\s<>\x22\x27=]+))?))*\s*/?>~';
		preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE );
		$stack     = array();
		$locations = array();
		$offset    = 0;
		$allowed   = array( 'p', 'div', 'span', 'em', 'strong', 'b', 'i', 'u', 's', 'del', 'mark', 'small', 'sup', 'sub', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'figure', 'figcaption', 'a', 'code', 'pre', 'br', 'hr', 'img' );
		foreach ( $matches[0] as $match ) {
			$text = substr( $content, $offset, $match[1] - $offset );
			if ( false !== strpos( $text, '<' ) || false !== strpos( $text, '>' ) ) {
				return new \WP_Error( 'html', __( 'Ambiguous HTML requires manual editing.', 'kreativ-link-audit-suggestions' ) );
			}
			if ( $text && ! array_intersect( $stack, array( 'a', 'code', 'pre', 'figure' ) ) ) {
				$locations[] = array(
					'offset' => $offset,
					'text'   => $text,
				);
			}
			$token  = $match[0];
			$offset = $match[1] + strlen( $token );
			if ( 0 === strpos( $token, '<!--' ) ) {
				continue;
			}
			preg_match( '~^<(/?)([a-zA-Z0-9:-]+)~', $token, $parts );
			$tag = strtolower( $parts[2] );
			if ( ! in_array( $tag, $allowed, true ) ) {
				return new \WP_Error( 'html', __( 'Complex HTML requires manual editing.', 'kreativ-link-audit-suggestions' ) );
			}
			if ( '/' === $parts[1] ) {
				if ( array_pop( $stack ) !== $tag ) {
					return new \WP_Error( 'html', __( 'Unbalanced HTML requires manual editing.', 'kreativ-link-audit-suggestions' ) );
				}
			} elseif ( ! in_array( $tag, array( 'br', 'hr', 'img' ), true ) ) {
				if ( '/>' === substr( $token, -2 ) || ( 'a' === $tag && in_array( 'a', $stack, true ) ) ) {
					return new \WP_Error( 'html', __( 'Ambiguous HTML requires manual editing.', 'kreativ-link-audit-suggestions' ) );
				}
				$stack[] = $tag;
			}
		}
		$tail = substr( $content, $offset );
		if ( $stack || false !== strpos( $tail, '<' ) || false !== strpos( $tail, '>' ) ) {
			return new \WP_Error( 'html', __( 'Unbalanced HTML requires manual editing.', 'kreativ-link-audit-suggestions' ) );
		}
		if ( $tail ) {
			$locations[] = array(
				'offset' => $offset,
				'text'   => $tail,
			);
		}
		return $locations;
	}

	/**
	 * Require a unique whole-phrase occurrence within one eligible text span.
	 *
	 * @param WP_Post $post Stored published post.
	 * @param string  $anchor Existing plain-text anchor phrase.
	 * @return array|WP_Error
	 */
	public static function locate( $post, $anchor ) {
		$locations = self::locations( $post );
		if ( is_wp_error( $locations ) ) {
			return $locations;
		}
		if ( strlen( $anchor ) < 4 || strlen( $anchor ) > 180 || count( Suggestion_Engine::words( $anchor ) ) < 2 ) {
			return new \WP_Error( 'anchor', __( 'The anchor needs at least two significant words and must be at most 180 bytes.', 'kreativ-link-audit-suggestions' ) );
		}
		$found = null;
		// Skip references before searching, so matches cannot start in an encoded character.
		$pattern = '~&(?:\#[xX][0-9A-Fa-f]+|\#[0-9]+|[A-Za-z][A-Za-z0-9]*);?(*SKIP)(*FAIL)|(?<![\p{L}\p{N}_])' . preg_quote( $anchor, '~' ) . '(?![\p{L}\p{N}_])~iu';
		foreach ( $locations as $location ) {
			$offset = 0;
			$size   = strlen( $location['text'] );
			while ( $offset < $size && preg_match( $pattern, $location['text'], $matches, PREG_OFFSET_CAPTURE, $offset ) ) {
				$match = $matches[0];
				// Advance by one complete character to detect overlapping duplicate phrases too.
				preg_match( '/^./us', $match[0], $first_character );
				$offset = $match[1] + strlen( $first_character[0] );
				if ( preg_match( '/&(?:\#|[A-Za-z])/', $match[0] ) ) {
					continue;
				}
				if ( null !== $found ) {
					return new \WP_Error( 'ambiguous', __( 'The phrase must occur exactly once in eligible plain text; edit this post manually.', 'kreativ-link-audit-suggestions' ) );
				}
				$context_start = max( 0, $match[1] - 160 );
				$context_end   = min( $size, $match[1] + strlen( $match[0] ) + 160 );
				while ( $context_start < $match[1] && 0x80 === ( ord( $location['text'][ $context_start ] ) & 0xC0 ) ) {
					++$context_start;
				}
				while ( $context_end < $size && 0x80 === ( ord( $location['text'][ $context_end ] ) & 0xC0 ) ) {
					++$context_end;
				}
				$found = array(
					'offset'  => $location['offset'] + $match[1],
					'text'    => $match[0],
					'passage' => html_entity_decode( trim( substr( $location['text'], $context_start, $context_end - $context_start ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				);
			}
		}
		if ( null === $found ) {
			return new \WP_Error( 'ambiguous', __( 'The phrase must occur exactly once in eligible plain text; edit this post manually.', 'kreativ-link-audit-suggestions' ) );
		}
		return $found;
	}
}
