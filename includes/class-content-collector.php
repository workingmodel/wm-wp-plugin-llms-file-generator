<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLMS_Content_Collector {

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
	 * Returns the best available text content for a post.
	 *
	 * Priority:
	 *  1. post_content (Gutenberg / classic editor)
	 *  2. ACF fields — recursively extracts text values via get_fields()
	 *
	 * ACF stores its data in post meta, not post_content, so apply_filters('the_content')
	 * on an empty post_content returns nothing. We call get_fields() directly instead.
	 */
	private function get_full_content( WP_Post $wp_post ): string {
		// Use post_content when it has meaningful text.
		$content = trim( wp_strip_all_tags( strip_shortcodes( $wp_post->post_content ) ) );

		if ( strlen( $content ) > 20 ) {
			return $wp_post->post_content;
		}

		// Attempt ACF extraction if ACF is active.
		if ( function_exists( 'get_fields' ) ) {
			$acf_text = $this->extract_acf_text( $wp_post->ID );
			if ( $acf_text ) {
				return $acf_text;
			}
		}

		// Final fallback — return raw post_content even if sparse.
		return $wp_post->post_content;
	}

	/**
	 * Recursively walks ACF field values for a post and concatenates all text.
	 * Skips non-text field types (images, files, post objects, etc.).
	 */
	private function extract_acf_text( int $post_id ): string {
		$fields = get_fields( $post_id );

		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return '';
		}

		return trim( $this->walk_acf_fields( $fields ) );
	}

	private function walk_acf_fields( mixed $value ): string {
		// Skip attachments entirely — image/file fields return WP_Post objects
		// whose serialised metadata (filename, mime type, dates) would pollute output.
		if ( $value instanceof WP_Post ) {
			if ( 'attachment' === $value->post_type ) {
				return '';
			}
			// Relationship fields pointing to real posts — use the post title only.
			return trim( get_the_title( $value ) ) . ' ';
		}

		if ( is_array( $value ) ) {
			// ACF image/file fields also return arrays with 'url', 'mime_type', etc.
			// If the array has a 'mime_type' key it's a media object — skip it.
			if ( isset( $value['mime_type'] ) || isset( $value['url'] ) && isset( $value['width'] ) ) {
				return '';
			}
			$parts = '';
			foreach ( $value as $item ) {
				$parts .= $this->walk_acf_fields( $item );
			}
			return $parts;
		}

		if ( is_string( $value ) ) {
			// Decode HTML entities and normalize non-breaking spaces (\xc2\xa0).
			$text = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = str_replace( "\xc2\xa0", ' ', $text );
			$text = trim( wp_strip_all_tags( $text ) );

			// Skip blank strings, bare URLs, and short tokens (IDs, slugs, status words).
			if ( ! $text || strlen( $text ) <= 2 ) {
				return '';
			}
			if ( filter_var( $text, FILTER_VALIDATE_URL ) ) {
				return '';
			}
			// Skip strings that look like WP attachment metadata remnants:
			// mime types, date strings, status words.
			if ( preg_match( '/^(image|video|audio|application)\//', $text ) ) {
				return '';
			}
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $text ) ) {
				return '';
			}
			if ( in_array( $text, [ 'inherit', 'publish', 'draft', 'private', 'trash', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg' ], true ) ) {
				return '';
			}

			return $text . ' ';
		}

		return '';
	}

	private function get_excerpt( WP_Post $post ): string {
		if ( ! empty( $post->post_excerpt ) ) {
			$excerpt = html_entity_decode( wp_strip_all_tags( $post->post_excerpt ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			return str_replace( "\xc2\xa0", ' ', $excerpt );
		}

		// Fall back to rendered content so ACF-driven pages aren't left blank.
		$content = wp_strip_all_tags( strip_shortcodes( $this->get_full_content( $post ) ) ); // phpcs:ignore -- $post is WP_Post
		$content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$content = str_replace( "\xc2\xa0", ' ', $content );
		$content = trim( preg_replace( '/\s+/u', ' ', $content ) );

		if ( mb_strlen( $content, 'UTF-8' ) <= 160 ) {
			return $content;
		}

		// Use mb_substr so we never cut in the middle of a multibyte character.
		return rtrim( mb_substr( $content, 0, 157, 'UTF-8' ) ) . '…';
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
