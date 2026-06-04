<?php
/**
 * Tests for WM_LLM_Content_Collector.
 *
 * Run with: composer test
 * Requires wp-env or a WP test bootstrap (see tests/bootstrap.php).
 */
class Test_Content_Collector extends WP_UnitTestCase {

	private function make_collector( array $overrides = [] ): WM_LLM_Content_Collector {
		$defaults = [
			'post_types'  => [ 'post', 'page' ],
			'exclude_ids' => '',
		];
		return new WM_LLM_Content_Collector( array_merge( $defaults, $overrides ) );
	}

	public function test_collect_returns_array_keyed_by_post_type(): void {
		$result = $this->make_collector()->collect();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'post', $result );
		$this->assertArrayHasKey( 'page', $result );
	}

	public function test_published_post_is_included(): void {
		$id = self::factory()->post->create( [
			'post_status' => 'publish',
			'post_title'  => 'Hello World',
			'post_type'   => 'post',
		] );

		$result = $this->make_collector()->collect();
		$urls   = array_column( $result['post'], 'url' );

		$this->assertContains( get_permalink( $id ), $urls );
	}

	public function test_draft_post_is_excluded(): void {
		$id = self::factory()->post->create( [
			'post_status' => 'draft',
			'post_title'  => 'Draft Post',
			'post_type'   => 'post',
		] );

		$result = $this->make_collector()->collect();
		$urls   = array_column( $result['post'], 'url' );

		$this->assertNotContains( get_permalink( $id ), $urls );
	}

	public function test_password_protected_post_is_excluded(): void {
		$id = self::factory()->post->create( [
			'post_status'   => 'publish',
			'post_title'    => 'Protected Post',
			'post_password' => 'secret',
			'post_type'     => 'post',
		] );

		$result = $this->make_collector()->collect();
		$urls   = array_column( $result['post'], 'url' );

		$this->assertNotContains( get_permalink( $id ), $urls );
	}

	public function test_excluded_id_is_not_included(): void {
		$id = self::factory()->post->create( [
			'post_status' => 'publish',
			'post_title'  => 'Excluded Post',
			'post_type'   => 'post',
		] );

		$result = $this->make_collector( [ 'exclude_ids' => (string) $id ] )->collect();
		$ids    = array_column( $result['post'], 'url' );

		$this->assertNotContains( get_permalink( $id ), $ids );
	}

	public function test_each_item_has_required_keys(): void {
		self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$result = $this->make_collector()->collect();

		foreach ( $result as $items ) {
			foreach ( $items as $item ) {
				$this->assertArrayHasKey( 'title', $item );
				$this->assertArrayHasKey( 'url', $item );
				$this->assertArrayHasKey( 'excerpt', $item );
				$this->assertArrayHasKey( 'modified', $item );
			}
		}
	}

	public function test_excerpt_falls_back_to_truncated_content(): void {
		$id = self::factory()->post->create( [
			'post_status'  => 'publish',
			'post_excerpt' => '',
			'post_content' => str_repeat( 'Lorem ipsum ', 20 ),
		] );

		$result  = $this->make_collector()->collect();
		$item    = current( array_filter( $result['post'], fn( $i ) => $i['url'] === get_permalink( $id ) ) );

		$this->assertNotEmpty( $item['excerpt'] );
		$this->assertLessThanOrEqual( 160, mb_strlen( $item['excerpt'] ) );
	}

	public function test_explicit_excerpt_takes_priority_over_content(): void {
		$id = self::factory()->post->create( [
			'post_status'  => 'publish',
			'post_excerpt' => 'Custom excerpt text.',
			'post_content' => 'This is the full content and should not appear.',
		] );

		$result = $this->make_collector()->collect();
		$item   = current( array_filter( $result['post'], fn( $i ) => $i['url'] === get_permalink( $id ) ) );

		$this->assertSame( 'Custom excerpt text.', $item['excerpt'] );
	}

	public function test_only_enabled_post_types_are_returned(): void {
		$result = $this->make_collector( [ 'post_types' => [ 'page' ] ] )->collect();

		$this->assertArrayHasKey( 'page', $result );
		$this->assertArrayNotHasKey( 'post', $result );
	}

	public function test_parse_exclude_ids_ignores_non_numeric_values(): void {
		$id = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		// Passing garbage with a valid ID — only the valid ID should be excluded.
		$result = $this->make_collector( [ 'exclude_ids' => "abc, {$id}, 0, -5" ] )->collect();
		$urls   = array_column( $result['post'], 'url' );

		$this->assertNotContains( get_permalink( $id ), $urls );
	}
}
