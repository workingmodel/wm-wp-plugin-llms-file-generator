<?php
defined( 'ABSPATH' ) || exit;

class WM_LLM_Formatter {

	private array $settings;
	private array $content;

	public function __construct( array $settings, array $content ) {
		$this->settings = $settings;
		$this->content  = $content;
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
				$line = '- [' . $this->escape_md( $item['title'] ) . '](' . $item['url'] . ')';
				if ( ! empty( $item['excerpt'] ) ) {
					$line .= ': ' . $this->escape_md_inline( $item['excerpt'] );
				}
				$lines[] = $line;
			}

			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	private function escape_md( string $text ): string {
		return str_replace( [ '[', ']' ], [ '\[', '\]' ], $text );
	}

	private function escape_md_inline( string $text ): string {
		// Collapse newlines so the excerpt stays on one line.
		return str_replace( [ "\r\n", "\r", "\n" ], ' ', $text );
	}
}
