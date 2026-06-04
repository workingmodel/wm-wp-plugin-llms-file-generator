<?php
/**
 * Tests for WM_LLM_Formatter.
 */
class Test_LLMs_Formatter extends WP_UnitTestCase {

	private function make_formatter( array $content = [], array $taxonomies = [], array $settings = [] ): WM_LLM_Formatter {
		$defaults = [
			'site_description' => '',
		];
		return new WM_LLM_Formatter( array_merge( $defaults, $settings ), $content, $taxonomies );
	}

	public function test_output_starts_with_site_name(): void {
		$output = $this->make_formatter()->render();

		$this->assertStringStartsWith( '# ', $output );
	}

	public function test_tagline_appears_as_blockquote(): void {
		$output = $this->make_formatter()->render();

		$this->assertStringContainsString( '> ', $output );
	}

	public function test_site_description_appears_when_set(): void {
		$output = $this->make_formatter( [], [], [ 'site_description' => 'We build great things.' ] )->render();

		$this->assertStringContainsString( 'We build great things.', $output );
	}

	public function test_post_type_section_heading_appears(): void {
		$content = [
			'post' => [
				[ 'title' => 'Hello', 'url' => 'https://example.com/hello/', 'excerpt' => 'A post.' ],
			],
		];

		$output = $this->make_formatter( $content )->render();

		$this->assertStringContainsString( '## ', $output );
		$this->assertStringContainsString( '- [Hello](https://example.com/hello/): A post.', $output );
	}

	public function test_empty_post_type_section_is_omitted(): void {
		$content = [ 'post' => [] ];
		$output  = $this->make_formatter( $content )->render();

		$this->assertStringNotContainsString( '## ', $output );
	}

	public function test_item_without_excerpt_renders_without_colon(): void {
		$content = [
			'page' => [
				[ 'title' => 'About', 'url' => 'https://example.com/about/', 'excerpt' => '' ],
			],
		];

		$output = $this->make_formatter( $content )->render();

		$this->assertStringContainsString( '- [About](https://example.com/about/)', $output );
		$this->assertStringNotContainsString( '- [About](https://example.com/about/):', $output );
	}

	public function test_taxonomy_section_appears_after_post_types(): void {
		$content = [
			'post' => [
				[ 'title' => 'Post One', 'url' => 'https://example.com/post-one/', 'excerpt' => '' ],
			],
		];
		$taxonomies = [
			'category' => [
				[ 'title' => 'News', 'url' => 'https://example.com/category/news/', 'excerpt' => 'News articles.' ],
			],
		];

		$output = $this->make_formatter( $content, $taxonomies )->render();

		$this->assertStringContainsString( '- [News](https://example.com/category/news/): News articles.', $output );
		// Post type section should come before taxonomy section.
		$this->assertLessThan(
			strpos( $output, 'News' ),
			strpos( $output, 'Post One' )
		);
	}

	public function test_markdown_brackets_in_title_are_escaped(): void {
		$content = [
			'post' => [
				[ 'title' => 'Hello [World]', 'url' => 'https://example.com/', 'excerpt' => '' ],
			],
		];

		$output = $this->make_formatter( $content )->render();

		$this->assertStringContainsString( 'Hello \[World\]', $output );
	}

	public function test_newlines_in_excerpt_are_collapsed(): void {
		$content = [
			'post' => [
				[ 'title' => 'Multi', 'url' => 'https://example.com/', 'excerpt' => "Line one\nLine two" ],
			],
		];

		$output = $this->make_formatter( $content )->render();

		$this->assertStringContainsString( 'Line one Line two', $output );
		$this->assertStringNotContainsString( "\n: ", $output );
	}
}
