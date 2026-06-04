<?php
/**
 * Tests for WM_LLM_File_Writer auto-regeneration hooks.
 */
class Test_Auto_Regeneration extends WP_UnitTestCase {

	private WM_LLM_File_Writer $writer;

	public function set_up(): void {
		parent::set_up();
		$this->writer = WM_LLM_File_Writer::get_instance();

		// Ensure auto_regenerate is on and post types include 'post' and 'page'.
		update_option( 'wm_llm_settings', array_merge(
			WM_LLM_Plugin::default_settings(),
			[ 'auto_regenerate' => true, 'post_types' => [ 'post', 'page' ] ]
		) );
	}

	public function tear_down(): void {
		parent::tear_down();
		delete_transient( 'wm_llm_regen_lock' );
		wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );
	}

	// -------------------------------------------------------------------------
	// is_tracked_post_type
	// -------------------------------------------------------------------------

	public function test_tracked_post_type_returns_true_for_enabled_type(): void {
		$this->assertTrue( $this->call_private( 'is_tracked_post_type', [ 'post' ] ) );
	}

	public function test_tracked_post_type_returns_false_for_disabled_type(): void {
		$this->assertFalse( $this->call_private( 'is_tracked_post_type', [ 'attachment' ] ) );
	}

	public function test_tracked_post_type_returns_false_when_auto_regenerate_off(): void {
		update_option( 'wm_llm_settings', array_merge(
			WM_LLM_Plugin::default_settings(),
			[ 'auto_regenerate' => false ]
		) );
		$this->assertFalse( $this->call_private( 'is_tracked_post_type', [ 'post' ] ) );
	}

	// -------------------------------------------------------------------------
	// on_post_status_transition
	// -------------------------------------------------------------------------

	public function test_draft_to_publish_schedules_regeneration(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );

		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->on_post_status_transition( 'publish', 'draft', $post );

		$this->assertNotFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	public function test_publish_to_draft_schedules_regeneration(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'publish' ] );

		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->on_post_status_transition( 'draft', 'publish', $post );

		$this->assertNotFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	public function test_publish_to_trash_schedules_regeneration(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'publish' ] );

		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->on_post_status_transition( 'trash', 'publish', $post );

		$this->assertNotFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	public function test_draft_to_draft_does_not_schedule(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );

		wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );
		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->on_post_status_transition( 'draft', 'draft', $post );

		$this->assertFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	public function test_untracked_post_type_transition_does_not_schedule(): void {
		$post = self::factory()->post->create_and_get( [
			'post_status' => 'draft',
			'post_type'   => 'attachment',
		] );

		wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );
		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->on_post_status_transition( 'publish', 'draft', $post );

		$this->assertFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	// -------------------------------------------------------------------------
	// maybe_regenerate_on_save
	// -------------------------------------------------------------------------

	public function test_save_published_post_schedules_regeneration(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'publish' ] );

		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->maybe_regenerate_on_save( $post->ID, $post );

		$this->assertNotFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	public function test_save_draft_does_not_schedule(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'draft' ] );

		wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );
		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->maybe_regenerate_on_save( $post->ID, $post );

		$this->assertFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	// -------------------------------------------------------------------------
	// maybe_regenerate_on_delete / wp_trash_post
	// -------------------------------------------------------------------------

	public function test_delete_tracked_post_schedules_regeneration(): void {
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'publish' ] );

		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->maybe_regenerate_on_delete( $post->ID );

		$this->assertNotFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	public function test_delete_untracked_post_type_does_not_schedule(): void {
		$post = self::factory()->post->create_and_get( [
			'post_status' => 'publish',
			'post_type'   => 'attachment',
		] );

		wp_clear_scheduled_hook( 'wm_llm_cron_regenerate' );
		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->maybe_regenerate_on_delete( $post->ID );

		$this->assertFalse( wp_next_scheduled( 'wm_llm_cron_regenerate' ) );
	}

	// -------------------------------------------------------------------------
	// schedule_regenerate debounce
	// -------------------------------------------------------------------------

	public function test_debounce_prevents_duplicate_schedule(): void {
		delete_transient( 'wm_llm_regen_lock' );
		$this->writer->schedule_regenerate();
		$first = wp_next_scheduled( 'wm_llm_cron_regenerate' );

		// Second call within the lock window should be a no-op.
		$this->writer->schedule_regenerate();
		$second = wp_next_scheduled( 'wm_llm_cron_regenerate' );

		$this->assertSame( $first, $second );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function call_private( string $method, array $args = [] ): mixed {
		$ref = new ReflectionMethod( WM_LLM_File_Writer::class, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( $this->writer, $args );
	}
}
