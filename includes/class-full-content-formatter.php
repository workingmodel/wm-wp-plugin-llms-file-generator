<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLMS_Full_Content_Formatter {

	private const DEFAULT_MAX_LENGTH = 100000; // chars

	private array $settings;
	private array $content;

	public function __construct( array $settings, array $content ) {
		$this->settings = $settings;
		$this->content  = $content;
	}

	public function render(): string {
		$max_length = (int) ( $this->settings['full_max_length'] ?? self::DEFAULT_MAX_LENGTH );
		$max_length = max( 1000, $max_length ); // floor at 1 000 chars

		$output  = $this->render_header();
		$entries = $this->build_entries();
		$total   = count( $entries );

		foreach ( $entries as $index => $entry ) {
			$candidate = $output . $entry;

			if ( strlen( $candidate ) > $max_length ) {
				$omitted = $total - $index;
				$output .= $this->truncation_notice( $omitted );
				break;
			}

			$output = $candidate;
		}

		return $output;
	}

	private function render_header(): string {
		$lines = [];

		$lines[] = '# ' . get_bloginfo( 'name' );
		$lines[] = '';
		$lines[] = '> ' . get_bloginfo( 'description' );
		$lines[] = '';

		$description = trim( $this->settings['site_description'] ?? '' );
		if ( $description ) {
			$lines[] = $description;
			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Returns an array of pre-rendered entry blocks, one per post.
	 */
	private function build_entries(): array {
		$entries = [];

		foreach ( $this->content as $items ) {
			foreach ( $items as $item ) {
				$entries[] = $this->render_entry( $item );
			}
		}

		return $entries;
	}

	private function render_entry( array $item ): string {
		$lines = [];

		$lines[] = '---';
		$lines[] = '';
		$lines[] = '## ' . $item['title'];
		$lines[] = '';
		$lines[] = 'URL: ' . $item['url'];
		$lines[] = '';

		$body = $this->clean_content( $item['raw_content'] ?? '' );

		if ( $body ) {
			$lines[] = $body;
			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Strips shortcodes, Gutenberg block comments, and all HTML tags.
	 * Collapses excess whitespace to readable paragraphs.
	 */
	private function clean_content( string $raw ): string {
		// Remove Gutenberg block comments: <!-- wp:... --> ... <!-- /wp:... -->
		$content = preg_replace( '/<!--\s*\/?wp:[^>]*-->/i', '', $raw );

		// Remove shortcodes.
		$content = strip_shortcodes( $content );

		// Remove inline style and script blocks entirely.
		$content = preg_replace( '#<(style|script)[^>]*>.*?</\1>#is', '', $content );

		// Strip all remaining HTML tags.
		$content = wp_strip_all_tags( $content );

		// Decode HTML entities and normalize non-breaking spaces.
		$content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$content = str_replace( "\xc2\xa0", ' ', $content );

		// Normalise line endings and collapse blank lines to single breaks.
		$content = str_replace( "\r\n", "\n", $content );
		$content = preg_replace( '/\n{3,}/', "\n\n", $content );

		return trim( $content );
	}

	private function truncation_notice( int $total ): string {
		return sprintf(
			"\n---\n\n_File truncated: content length cap reached (%s chars). %d entries omitted. Increase the limit in Settings → LLM File._\n",
			number_format( (int) ( $this->settings['full_max_length'] ?? self::DEFAULT_MAX_LENGTH ) ),
			$total
		);
	}
}
