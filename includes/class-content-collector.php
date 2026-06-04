<?php
defined( 'ABSPATH' ) || exit;

class WM_LLM_Content_Collector {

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
		$args = [
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'post__not_in'   => $exclude_ids,
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'fields'         => 'all',
		];

		$query = new WP_Query( $args );
		$items = [];

		foreach ( $query->posts as $post ) {
			// Skip password-protected and private posts.
			if ( ! empty( $post->post_password ) ) {
				continue;
			}

			$items[] = [
				'title'    => get_the_title( $post ),
				'url'      => get_permalink( $post ),
				'excerpt'  => $this->get_excerpt( $post ),
				'modified' => get_the_modified_date( 'Y-m-d', $post ),
			];
		}

		wp_reset_postdata();

		return $items;
	}

	private function get_excerpt( WP_Post $post ): string {
		if ( ! empty( $post->post_excerpt ) ) {
			return wp_strip_all_tags( $post->post_excerpt );
		}

		$content = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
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
