<?php
/**
 * WP-CLI command for the P2P Shortcode Resolver plugin.
 *
 * @package p2p-shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Scan posts for [p2p] shortcodes that point at missing targets.
 */
class P2P_Shortcode_CLI {

	/**
	 * Scan all posts for [p2p] shortcodes and report any whose target cannot be resolved.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Restrict the scan to one or more post types (comma-separated). Defaults to all public post types.
	 *
	 * [--post_status=<post_status>]
	 * : Restrict the scan to one or more statuses (comma-separated). Defaults to "publish".
	 *
	 * [--format=<format>]
	 * : Output format. One of: table, csv, json, yaml, count.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * [--include-resolved]
	 * : Also include shortcodes that *do* resolve, in the output. Useful for auditing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp p2p scan
	 *     wp p2p scan --post_type=post,page --format=csv > p2p-broken.csv
	 *     wp p2p scan --post_status=publish,draft --include-resolved
	 *
	 * @when after_wp_load
	 */
	public function scan( $args, $assoc_args ) {
		$post_types = isset( $assoc_args['post_type'] )
			? array_filter( array_map( 'trim', explode( ',', $assoc_args['post_type'] ) ) )
			: array_values( get_post_types( array( 'public' => true ) ) );

		$post_statuses = isset( $assoc_args['post_status'] )
			? array_filter( array_map( 'trim', explode( ',', $assoc_args['post_status'] ) ) )
			: array( 'publish' );

		$include_resolved = ! empty( $assoc_args['include-resolved'] );
		$format           = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';

		global $wpdb;

		$status_placeholders = implode( ', ', array_fill( 0, count( $post_statuses ), '%s' ) );
		$type_placeholders   = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		$sql_template = "SELECT ID, post_title, post_type, post_status, post_content
		                   FROM {$wpdb->posts}
		                  WHERE post_status IN ({$status_placeholders})
		                    AND post_type IN ({$type_placeholders})
		                    AND post_content LIKE %s";

		$query_args = array_merge(
			$post_statuses,
			$post_types,
			array( '%' . $wpdb->esc_like( '[p2p' ) . '%' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- CLI scan over post_content; caching not meaningful for a one-shot audit.
		$candidates = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared just above with array placeholders.
			$wpdb->prepare( $sql_template, $query_args )
		);

		if ( ! $candidates ) {
			WP_CLI::success( 'No posts contain [p2p] shortcodes.' );
			return;
		}

		$rows     = array();
		$scanned  = 0;
		$broken   = 0;
		$resolved = 0;

		$pattern = get_shortcode_regex( array( P2P_Shortcode_Resolver::SHORTCODE ) );

		foreach ( $candidates as $post ) {
			if ( ! preg_match_all( '/' . $pattern . '/s', $post->post_content, $matches, PREG_SET_ORDER ) ) {
				continue;
			}

			foreach ( $matches as $m ) {
				$scanned++;
				$attrs = shortcode_parse_atts( $m[3] );
				if ( ! is_array( $attrs ) ) {
					$attrs = array();
				}
				$attrs = array_merge(
					array( 'type' => '', 'value' => '', 'slug' => '', 'name' => '', 'id' => '' ),
					$attrs
				);
				list( $type, $value ) = P2P_Shortcode_Resolver::normalize_lookup_public( $attrs );
				$inner                = isset( $m[5] ) ? trim( $m[5] ) : '';

				$target = $this->lookup( $type, $value );

				if ( $target ) {
					$resolved++;
					if ( ! $include_resolved ) {
						continue;
					}
				} else {
					$broken++;
				}

				$rows[] = array(
					'post_id'     => $post->ID,
					'post_type'   => $post->post_type,
					'post_status' => $post->post_status,
					'title'       => $post->post_title,
					'type'        => $type,
					'value'       => $value,
					'inner'       => $inner,
					'status'      => $target ? sprintf( 'resolved (#%d)', $target->ID ) : 'BROKEN',
					'edit_url'    => admin_url( 'post.php?action=edit&post=' . $post->ID ),
				);
			}
		}

		if ( ! $rows ) {
			WP_CLI::success(
				sprintf(
					'Scanned %d [p2p] shortcode(s) across %d post(s). All resolved.',
					$scanned,
					count( $candidates )
				)
			);
			return;
		}

		WP_CLI\Utils\format_items(
			$format,
			$rows,
			array( 'post_id', 'post_type', 'post_status', 'title', 'type', 'value', 'inner', 'status', 'edit_url' )
		);

		WP_CLI::log( '' );
		WP_CLI::log(
			sprintf(
				'Scanned %d shortcode(s): %d broken, %d resolved.',
				$scanned,
				$broken,
				$resolved
			)
		);

		if ( $broken > 0 ) {
			WP_CLI::warning( sprintf( '%d [p2p] shortcode(s) could not be resolved.', $broken ) );
		}
	}

	/**
	 * Look up a target post the same way the shortcode does, but without object cache pollution.
	 */
	protected function lookup( $type, $value ) {
		if ( '' === $value ) {
			return null;
		}

		if ( 'id' === $type ) {
			$post = get_post( (int) $value );
			return ( $post && 'publish' === $post->post_status ) ? $post : null;
		}

		$post_types = array_values( get_post_types( array( 'public' => true ) ) );
		$found      = get_posts(
			array(
				'name'             => $value,
				'post_type'        => $post_types,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'suppress_filters' => false,
			)
		);

		return $found ? $found[0] : null;
	}
}

WP_CLI::add_command( 'p2p', 'P2P_Shortcode_CLI' );
