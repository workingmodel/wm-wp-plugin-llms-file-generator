<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLMS_Taxonomy_Collector {

	private array $settings;

	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Returns taxonomy archive entries grouped by taxonomy.
	 * Shape: [ 'category' => [ ['title'=>'', 'url'=>'', 'excerpt'=>'', 'count'=>0], ... ], ... ]
	 */
	public function collect(): array {
		if ( empty( $this->settings['include_taxonomies'] ) ) {
			return [];
		}

		$enabled_taxonomies = (array) ( $this->settings['taxonomies'] ?? [] );

		if ( empty( $enabled_taxonomies ) ) {
			return [];
		}

		$result = [];

		foreach ( $enabled_taxonomies as $taxonomy ) {
			$terms = $this->query_taxonomy( $taxonomy );
			if ( ! empty( $terms ) ) {
				$result[ $taxonomy ] = $terms;
			}
		}

		return $result;
	}

	private function query_taxonomy( string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return [];
		}

		$terms = get_terms( [
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'ASC',
		] );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return [];
		}

		$items = [];

		foreach ( $terms as $term ) {
			$url = get_term_link( $term );

			if ( is_wp_error( $url ) ) {
				continue;
			}

			$items[] = [
				'title'   => $term->name,
				'url'     => $url,
				'excerpt' => $term->description ? wp_strip_all_tags( $term->description ) : '',
				'count'   => (int) $term->count,
			];
		}

		return $items;
	}

	/**
	 * Returns all public taxonomies available to show in settings.
	 */
	public static function get_available_taxonomies(): array {
		$taxonomies = get_taxonomies( [ 'public' => true ], 'objects' );
		$result     = [];

		foreach ( $taxonomies as $tax ) {
			$result[ $tax->name ] = $tax->labels->singular_name . ' (' . $tax->labels->name . ')';
		}

		return $result;
	}
}
