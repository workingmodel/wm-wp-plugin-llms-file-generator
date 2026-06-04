<?php
/**
 * Tests for WM_LLM_Full_Content_Formatter.
 */
class Test_Full_Content_Formatter extends WP_UnitTestCase {

	private function make_formatter( array $content = [], array $settings = [] ): WM_LLM_Full_Content_Formatter {
		$defaults = [
			'site_description' => '',
			'full_max_length'  => 100000,
		];
		return new WM_LLM_Full_Content_Formatter( array_merge( $defaults, $settings ), $content );
	}

	private function make_content( array $overrides = [] ): array {
		return [
			'post' => [
				array_merge( [
					'title'       => 'Hello World',
					'url'         => 'https://example.com/hello/',
					'excerpt'     => 'A post about hello.',
					'modified'    => '2026-06-03',
					'raw_content' => 'This is the full body content.',
				], $overrides ),
			],
		];
	}

	public function test_output_starts_with_site_name_h1(): void {
		$output = $this->make_formatter()->render();
		$this->assertStringStartsWith( '# ', $output );
	}

	public function test_output_includes_tagline_blockquote(): void {
		$output = $this->make_formatter()->render();
		$this->assertStringContainsString( '> ', $output );
	}

	public function test_site_description_appears_when_set(): void {
		$output = $this->make_formatter( [], [ 'site_description' => 'We build cool stuff.' ] )->render();
		$this->assertStringContainsString( 'We build cool stuff.', $output );
	}

	public function test_entry_separator_appears(): void {
		$output = $this->make_formatter( $this->make_content() )->render();
		$this->assertStringContainsString( '---', $output );
	}

	public function test_entry_url_appears(): void {
		$output = $this->make_formatter( $this->make_content() )->render();
		$this->assertStringContainsString( 'URL: https://example.com/hello/', $output );
	}

	public function test_entry_title_appears_as_h2(): void {
		$output = $this->make_formatter( $this->make_content() )->render();
		$this->assertStringContainsString( '## Hello World', $output );
	}

	public function test_raw_content_appears_in_output(): void {
		$output = $this->make_formatter( $this->make_content() )->render();
		$this->assertStringContainsString( 'This is the full body content.', $output );
	}

	public function test_html_tags_are_stripped_from_content(): void {
		$content = $this->make_content( [ 'raw_content' => '<p>Hello <strong>world</strong>.</p>' ] );
		$output  = $this->make_formatter( $content )->render();

		$this->assertStringContainsString( 'Hello world.', $output );
		$this->assertStringNotContainsString( '<p>', $output );
		$this->assertStringNotContainsString( '<strong>', $output );
	}

	public function test_shortcodes_are_stripped(): void {
		$content = $this->make_content( [ 'raw_content' => '[gallery ids="1,2,3"] Some text after.' ] );
		$output  = $this->make_formatter( $content )->render();

		$this->assertStringNotContainsString( '[gallery', $output );
		$this->assertStringContainsString( 'Some text after.', $output );
	}

	public function test_gutenberg_block_comments_are_stripped(): void {
		$raw = "<!-- wp:paragraph -->\n<p>Visible text.</p>\n<!-- /wp:paragraph -->";
		$content = $this->make_content( [ 'raw_content' => $raw ] );
		$output  = $this->make_formatter( $content )->render();

		$this->assertStringNotContainsString( '<!-- wp:', $output );
		$this->assertStringContainsString( 'Visible text.', $output );
	}

	public function test_inline_style_blocks_are_stripped(): void {
		$raw     = '<style>.foo { color: red; }</style><p>Clean text.</p>';
		$content = $this->make_content( [ 'raw_content' => $raw ] );
		$output  = $this->make_formatter( $content )->render();

		$this->assertStringNotContainsString( '.foo', $output );
		$this->assertStringContainsString( 'Clean text.', $output );
	}

	public function test_content_truncated_at_max_length(): void {
		// Build content that will exceed a tiny cap.
		$long_raw = str_repeat( 'Lorem ipsum dolor sit amet. ', 500 );
		$content  = $this->make_content( [ 'raw_content' => $long_raw ] );

		$output = $this->make_formatter( $content, [ 'full_max_length' => 1000 ] )->render();

		$this->assertLessThanOrEqual( 1500, strlen( $output ) ); // some slack for the truncation notice
		$this->assertStringContainsString( 'truncated', $output );
	}

	public function test_truncation_notice_shows_when_cap_reached(): void {
		$long_raw = str_repeat( 'x', 5000 );
		$content  = $this->make_content( [ 'raw_content' => $long_raw ] );
		$output   = $this->make_formatter( $content, [ 'full_max_length' => 1000 ] )->render();

		$this->assertStringContainsString( 'truncated', strtolower( $output ) );
	}

	public function test_truncation_notice_reports_correct_omitted_count(): void {
		// 3 entries; header + first entry will exceed 500 chars, so 2 and 3 are omitted.
		$make_item = fn( string $title ) => [
			'title'       => $title,
			'url'         => 'https://example.com/' . sanitize_title( $title ) . '/',
			'excerpt'     => '',
			'modified'    => '2026-06-03',
			'raw_content' => str_repeat( 'word ', 40 ), // ~200 chars each
		];

		$content = [
			'post' => [
				$make_item( 'Post One' ),
				$make_item( 'Post Two' ),
				$make_item( 'Post Three' ),
			],
		];

		// Cap small enough that only the first entry fits after the header.
		$output = $this->make_formatter( $content, [ 'full_max_length' => 500 ] )->render();

		// Should say 2 or 3 omitted — NOT 3 (the total).
		$this->assertMatchesRegularExpression( '/[23] entr(?:y|ies) omitted/i', $output );
		// Must NOT say "3 entries omitted" if at least 1 entry was rendered.
		if ( substr_count( $output, '## Post' ) >= 1 ) {
			$this->assertStringNotContainsString( '3 entries omitted', $output );
		}
	}

	public function test_no_truncation_when_content_fits(): void {
		$content = $this->make_content( [ 'raw_content' => 'Short content.' ] );
		$output  = $this->make_formatter( $content, [ 'full_max_length' => 100000 ] )->render();

		$this->assertStringNotContainsString( 'truncated', strtolower( $output ) );
	}

	public function test_empty_content_array_renders_only_header(): void {
		$output = $this->make_formatter( [] )->render();

		$this->assertStringNotContainsString( '---', $output );
		$this->assertStringNotContainsString( 'URL:', $output );
	}

	public function test_multiple_post_types_all_render(): void {
		$content = [
			'page' => [
				[
					'title'       => 'About',
					'url'         => 'https://example.com/about/',
					'excerpt'     => '',
					'modified'    => '2026-06-01',
					'raw_content' => 'About page content.',
				],
			],
			'post' => [
				[
					'title'       => 'Blog Post',
					'url'         => 'https://example.com/blog-post/',
					'excerpt'     => '',
					'modified'    => '2026-06-02',
					'raw_content' => 'Blog post content.',
				],
			],
		];

		$output = $this->make_formatter( $content )->render();

		$this->assertStringContainsString( 'About page content.', $output );
		$this->assertStringContainsString( 'Blog post content.', $output );
	}
}
