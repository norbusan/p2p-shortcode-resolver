<?php
/**
 * Plugin Name: P2P Shortcode Resolver
 * Description: Resolves legacy [p2p type="slug" value="post-slug"]link text[/p2p] shortcodes into links to the referenced post.
 * Version: 1.0.0
 * Author: Norbert
 * License: GPL-2.0-or-later
 * Text Domain: p2p-shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class P2P_Shortcode_Resolver {

	const SHORTCODE = 'p2p';
	const CACHE_GROUP = 'p2p_shortcode';

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Render the [p2p] shortcode.
	 *
	 * Supported attributes:
	 *   type  - lookup field. Currently "slug" (post_name) and "id" are supported.
	 *   value - the value to look up.
	 *
	 * Inner content is used as link text. If empty, the post title is used.
	 * If the target cannot be resolved, the inner content (or value) is
	 * returned as plain text so the page never breaks.
	 */
	public static function render( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'type'  => '',
				'value' => '',
				'slug'  => '',
				'id'    => '',
				'name'  => '',
			),
			$atts,
			self::SHORTCODE
		);

		list( $type, $value ) = self::normalize_lookup( $atts );

		if ( '' === $value ) {
			return self::fallback( $content, '' );
		}

		$post = self::lookup( $type, $value );

		if ( ! $post ) {
			return self::fallback( $content, $value );
		}

		$url   = get_permalink( $post );
		$label = self::resolve_label( $content, $post );

		return sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			$label
		);
	}

	/**
	 * Figure out the lookup type/value from any supported attribute shape:
	 *   [p2p type="slug" value="foo"]    (legacy Posts 2 Posts form)
	 *   [p2p slug="foo"]                 (shorthand)
	 *   [p2p name="foo"]                 (shorthand alias)
	 *   [p2p id="123"]                   (shorthand)
	 */
	public static function normalize_lookup_public( $atts ) {
		return self::normalize_lookup( $atts );
	}

	protected static function normalize_lookup( $atts ) {
		$type  = strtolower( trim( (string) $atts['type'] ) );
		$value = trim( (string) $atts['value'] );

		if ( '' === $value ) {
			if ( '' !== trim( (string) $atts['slug'] ) ) {
				return array( 'slug', trim( (string) $atts['slug'] ) );
			}
			if ( '' !== trim( (string) $atts['name'] ) ) {
				return array( 'slug', trim( (string) $atts['name'] ) );
			}
			if ( '' !== trim( (string) $atts['id'] ) ) {
				return array( 'id', trim( (string) $atts['id'] ) );
			}
		}

		if ( '' === $type ) {
			$type = 'slug';
		}

		return array( $type, $value );
	}

	protected static function lookup( $type, $value ) {
		$cache_key = $type . ':' . $value;
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached ? get_post( $cached ) : null;
		}

		$post = null;

		switch ( $type ) {
			case 'id':
				$post = get_post( (int) $value );
				break;
			case 'slug':
			case 'post_name':
			case 'name':
			default:
				$post = self::get_post_by_slug( $value );
				break;
		}

		if ( $post && 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) {
			$post = null;
		}

		wp_cache_set( $cache_key, $post ? $post->ID : 0, self::CACHE_GROUP, HOUR_IN_SECONDS );

		return $post;
	}

	protected static function get_post_by_slug( $slug ) {
		$post_types = get_post_types( array( 'public' => true ) );
		$found      = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => array_values( $post_types ),
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'suppress_filters' => false,
			)
		);

		return $found ? $found[0] : null;
	}

	protected static function resolve_label( $content, $post ) {
		$content = (string) $content;
		if ( '' !== trim( $content ) ) {
			return do_shortcode( $content );
		}
		return esc_html( get_the_title( $post ) );
	}

	protected static function fallback( $content, $value ) {
		$content = (string) $content;
		if ( '' !== trim( $content ) ) {
			return do_shortcode( $content );
		}
		return esc_html( $value );
	}
}

add_action( 'init', array( 'P2P_Shortcode_Resolver', 'init' ) );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-p2p-cli.php';
}
