<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLM_Formatter {

	private array $settings;
	private array $content;
	private array $taxonomies;

	public function __construct( array $settings, array $content, array $taxonomies = [] ) {
		$this->settings   = $settings;
		$this->content    = $content;
		$this->taxonomies = $taxonomies;
	}

	public function render(): string {
		$lines = [];

		// Header block.
		$lines[] = '# ' . get_bloginfo( 'name' );
		$lines[] = '';
		$lines[] = '> ' . get_bloginfo( 'description' );
		$lines[] = '';

		$description = trim( $this->settings['site_description'] ?? '' );
		if ( $description ) {
			$lines[] = $description;
			$lines[] = '';
		}

		// Sections per post type.
		foreach ( $this->content as $post_type => $items ) {
			if ( empty( $items ) ) {
				continue;
			}

			$type_obj = get_post_type_object( $post_type );
			$label    = $type_obj ? $type_obj->labels->name : ucfirst( $post_type );

			$lines[] = '## ' . $label;
			$lines[] = '';

			foreach ( $items as $item ) {
				$lines[] = $this->format_item( $item );
			}

			$lines[] = '';
		}

		// Sections per taxonomy.
		foreach ( $this->taxonomies as $taxonomy => $terms ) {
			if ( empty( $terms ) ) {
				continue;
			}

			$tax_obj = get_taxonomy( $taxonomy );
			$label   = $tax_obj ? $tax_obj->labels->name : ucfirst( $taxonomy );

			$lines[] = '## ' . $label;
			$lines[] = '';

			foreach ( $terms as $item ) {
				$lines[] = $this->format_item( $item );
			}

			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	private function format_item( array $item ): string {
		$line = '- [' . $this->escape_md( $item['title'] ) . '](' . $item['url'] . ')';
		if ( ! empty( $item['excerpt'] ) ) {
			$line .= ': ' . $this->escape_md_inline( $item['excerpt'] );
		}
		return $line;
	}

	private function escape_md( string $text ): string {
		return str_replace( [ '[', ']' ], [ '\[', '\]' ], $text );
	}

	private function escape_md_inline( string $text ): string {
		// Collapse newlines so the excerpt stays on one line.
		return str_replace( [ "\r\n", "\r", "\n" ], ' ', $text );
	}
}
