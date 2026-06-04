<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLM_Content_Collector {

	private const BATCH_SIZE = 200;

	private array $settings;

	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Returns content grouped by post type.
	 * Shape: [ 'page' => [ ['title'=>'', 'url'=>'', 'excerpt'=>'', 'modified'=>''], ... ], ... ]
	 */
	public function collect(): array {
		$post_types  = $this->settings['post_types'] ?? [ 'page', 'post' ];
		$exclude_ids = $this->parse_exclude_ids( $this->settings['exclude_ids'] ?? '' );
		$result      = [];

		foreach ( $post_types as $post_type ) {
			$result[ $post_type ] = $this->query_post_type( $post_type, $exclude_ids );
		}

		return $result;
	}

	private function query_post_type( string $post_type, array $exclude_ids ): array {
		$items  = [];
		$page   = 1;

		do {
			$args = [
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => self::BATCH_SIZE,
				'paged'          => $page,
				'post__not_in'   => $exclude_ids,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'no_found_rows'  => false,
				'fields'         => 'all',
			];

			$query     = new WP_Query( $args );
			$max_pages = $query->max_num_pages;

			foreach ( $query->posts as $post ) {
				if ( $this->should_skip( $post ) ) {
					continue;
				}

				$items[] = [
					'title'       => get_the_title( $post ),
					'url'         => get_permalink( $post ),
					'excerpt'     => $this->get_excerpt( $post ),
					'modified'    => get_the_modified_date( 'Y-m-d', $post ),
					'raw_content' => $this->get_full_content( $post ),
				];
			}

			wp_reset_postdata();
			$page++;
		} while ( $page <= $max_pages );

		return $items;
	}

	/**
	 * Returns true for posts that should be excluded from llms.txt.
	 */
	private function should_skip( WP_Post $post ): bool {
		// Password-protected content.
		if ( ! empty( $post->post_password ) ) {
			return true;
		}

		// Noindex via Yoast SEO.
		if ( $this->is_yoast_noindex( $post ) ) {
			return true;
		}

		// Noindex via RankMath.
		if ( $this->is_rankmath_noindex( $post ) ) {
			return true;
		}

		return false;
	}

	private function is_yoast_noindex( WP_Post $post ): bool {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return false;
		}

		$robots = get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );

		// Yoast stores '1' for explicit noindex, '2' for explicit index, '' for default.
		return '1' === (string) $robots;
	}

	private function is_rankmath_noindex( WP_Post $post ): bool {
		if ( ! defined( 'RANK_MATH_VERSION' ) ) {
			return false;
		}

		$robots = get_post_meta( $post->ID, 'rank_math_robots', true );

		// RankMath stores a serialized array of robot directives.
		if ( ! is_array( $robots ) ) {
			return false;
		}

		return in_array( 'noindex', $robots, true );
	}

	/**
	 * Returns rendered post content by running it through the_content filters.
	 * This ensures ACF blocks, page builders, and other filter-driven content
	 * (including ACF's acf_the_content) is included rather than raw post_content.
	 */
	private function get_full_content( WP_Post $wp_post ): string {
		// Set up the global $post so ACF and page-builder filters resolve field
		// data for the correct post when apply_filters( 'the_content' ) runs.
		global $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$post = $wp_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $wp_post );

		$content = apply_filters( 'the_content', $wp_post->post_content );

		wp_reset_postdata();

		return $content;
	}

	private function get_excerpt( WP_Post $post ): string {
		if ( ! empty( $post->post_excerpt ) ) {
			return wp_strip_all_tags( $post->post_excerpt );
		}

		// Fall back to rendered content so ACF-driven pages aren't left blank.
		$content = wp_strip_all_tags( strip_shortcodes( $this->get_full_content( $post ) ) ); // phpcs:ignore -- $post is WP_Post
		$content = preg_replace( '/\s+/', ' ', $content );
		$content = trim( $content );

		if ( strlen( $content ) <= 160 ) {
			return $content;
		}

		return rtrim( substr( $content, 0, 157 ) ) . '…';
	}

	private function parse_exclude_ids( string $raw ): array {
		if ( empty( trim( $raw ) ) ) {
			return [];
		}

		return array_values(
			array_filter(
				array_map( 'intval', explode( ',', $raw ) ),
				fn( int $id ) => $id > 0
			)
		);
	}
}
