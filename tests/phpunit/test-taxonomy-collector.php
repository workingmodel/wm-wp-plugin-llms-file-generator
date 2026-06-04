<?php
/**
 * Tests for WM_LLM_Taxonomy_Collector.
 */
class Test_Taxonomy_Collector extends WP_UnitTestCase {

	private function make_collector( array $overrides = [] ): WM_LLM_Taxonomy_Collector {
		$defaults = [
			'include_taxonomies' => true,
			'taxonomies'         => [ 'category' ],
		];
		return new WM_LLM_Taxonomy_Collector( array_merge( $defaults, $overrides ) );
	}

	public function test_returns_empty_when_include_taxonomies_disabled(): void {
		$result = $this->make_collector( [ 'include_taxonomies' => false ] )->collect();

		$this->assertEmpty( $result );
	}

	public function test_returns_empty_when_no_taxonomies_selected(): void {
		$result = $this->make_collector( [ 'taxonomies' => [] ] )->collect();

		$this->assertEmpty( $result );
	}

	public function test_category_with_posts_is_included(): void {
		$term_id = self::factory()->term->create( [
			'taxonomy' => 'category',
			'name'     => 'Tech',
		] );
		$post_id = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		wp_set_post_categories( $post_id, [ $term_id ] );

		$result = $this->make_collector()->collect();

		$this->assertArrayHasKey( 'category', $result );
		$names = array_column( $result['category'], 'title' );
		$this->assertContains( 'Tech', $names );
	}

	public function test_empty_category_is_excluded(): void {
		self::factory()->term->create( [
			'taxonomy' => 'category',
			'name'     => 'Empty Category',
		] );

		$result = $this->make_collector()->collect();
		$names  = array_column( $result['category'] ?? [], 'title' );

		$this->assertNotContains( 'Empty Category', $names );
	}

	public function test_each_term_has_required_keys(): void {
		$term_id = self::factory()->term->create( [ 'taxonomy' => 'category', 'name' => 'Science' ] );
		$post_id = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		wp_set_post_categories( $post_id, [ $term_id ] );

		$result = $this->make_collector()->collect();

		foreach ( $result as $terms ) {
			foreach ( $terms as $term ) {
				$this->assertArrayHasKey( 'title', $term );
				$this->assertArrayHasKey( 'url', $term );
				$this->assertArrayHasKey( 'excerpt', $term );
				$this->assertArrayHasKey( 'count', $term );
			}
		}
	}

	public function test_invalid_taxonomy_is_skipped(): void {
		$result = $this->make_collector( [ 'taxonomies' => [ 'nonexistent_taxonomy' ] ] )->collect();

		$this->assertEmpty( $result );
	}

	public function test_get_available_taxonomies_returns_array(): void {
		$result = WM_LLM_Taxonomy_Collector::get_available_taxonomies();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'category', $result );
	}
}
