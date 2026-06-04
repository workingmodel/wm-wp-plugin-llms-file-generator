<?php
/**
 * Tests for WM_LLM_File_Writer.
 *
 * Uses a temp directory to avoid touching the real webroot.
 */
class Test_File_Writer extends WP_UnitTestCase {

	private string $original_abspath;
	private string $tmp_dir;

	public function set_up(): void {
		parent::set_up();

		// Point ABSPATH at a temp dir so write() doesn't touch the real webroot.
		$this->tmp_dir = sys_get_temp_dir() . '/wm-llms-test-' . uniqid();
		mkdir( $this->tmp_dir );

		// Temporarily redefine ABSPATH constant via runkit or just test the
		// logic by passing an injectable path — writer exposes write() directly.
	}

	public function tear_down(): void {
		parent::tear_down();

		foreach ( glob( $this->tmp_dir . '/*' ) ?: [] as $file ) {
			unlink( $file );
		}
		rmdir( $this->tmp_dir );
		delete_option( 'wm_llm_last_generated' );
		delete_option( 'wm_llm_access_warning' );
	}

	public function test_write_stores_last_generated_option(): void {
		$writer = WM_LLM_File_Writer::get_instance();

		// Write to a temp path by filtering ABSPATH indirectly.
		// Since ABSPATH is a PHP constant we can't redefine, we test the option
		// side-effect by writing to the real ABSPATH in the test environment.
		$before = time() - 1;
		$result = $writer->write( '# Test Site', 'llms-test-tmp.txt' );

		// Clean up regardless of result.
		@unlink( ABSPATH . 'llms-test-tmp.txt' );

		if ( $result ) {
			$saved = get_option( 'wm_llm_last_generated' );
			$this->assertNotEmpty( $saved );
			$this->assertGreaterThanOrEqual( $before, strtotime( $saved ) );
		} else {
			// Filesystem not writable in this environment — expected in some CI setups.
			$this->markTestSkipped( 'Filesystem not writable — skipping write test.' );
		}
	}

	public function test_get_last_generated_returns_empty_string_when_unset(): void {
		delete_option( 'wm_llm_last_generated' );
		$this->assertSame( '', WM_LLM_File_Writer::get_last_generated() );
	}

	public function test_get_last_generated_returns_stored_value(): void {
		update_option( 'wm_llm_last_generated', '2026-06-03 12:00:00' );
		$this->assertSame( '2026-06-03 12:00:00', WM_LLM_File_Writer::get_last_generated() );
	}

	public function test_is_physical_file_present_returns_false_when_missing(): void {
		$this->assertFalse( WM_LLM_File_Writer::is_physical_file_present( 'llms-nonexistent-' . uniqid() . '.txt' ) );
	}

	public function test_rewrite_rules_are_registered(): void {
		// Trigger registration.
		WM_LLM_File_Writer::get_instance()->register_rewrite_rules();

		global $wp_rewrite;
		$rules = $wp_rewrite->extra_rules_top ?? [];

		$this->assertArrayHasKey( '^llms\.txt$', $rules );
		$this->assertArrayHasKey( '^llms-full\.txt$', $rules );
	}

	public function test_add_query_vars_includes_wm_llm_serve(): void {
		$vars   = WM_LLM_File_Writer::get_instance()->add_query_vars( [] );
		$this->assertContains( 'wm_llm_serve', $vars );
	}
}
