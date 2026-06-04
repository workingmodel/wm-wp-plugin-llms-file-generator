<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLM_Settings {

	private static ?self $instance = null;
	private array $settings;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->settings = $this->get();

		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_wm_llm_generate_now', [ $this, 'ajax_generate_now' ] );
	}

	public function get(): array {
		$saved    = get_option( 'wm_llm_settings', [] );
		$defaults = WM_LLM_Plugin::default_settings();
		return wp_parse_args( $saved, $defaults );
	}

	public function add_menu(): void {
		add_options_page(
			__( 'LLM File Generator', 'wm-llm' ),
			__( 'LLM File', 'wm-llm' ),
			'manage_options',
			'wm-llm-settings',
			[ $this, 'render_page' ]
		);
	}

	public function register_settings(): void {
		register_setting(
			'wm_llm_settings_group',
			'wm_llm_settings',
			[ $this, 'sanitize_settings' ]
		);
	}

	public function sanitize_settings( mixed $input ): array {
		if ( ! is_array( $input ) ) {
			return WM_LLM_Plugin::default_settings();
		}

		$clean = [];

		$clean['enabled']            = ! empty( $input['enabled'] );
		$clean['site_description']   = sanitize_textarea_field( $input['site_description'] ?? '' );
		$clean['generate_full']      = ! empty( $input['generate_full'] );
		$clean['full_max_length']    = max( 1000, (int) ( $input['full_max_length'] ?? 100000 ) );
		$clean['auto_regenerate']    = ! empty( $input['auto_regenerate'] );
		$clean['exclude_ids']        = sanitize_text_field( $input['exclude_ids'] ?? '' );
		$clean['include_taxonomies'] = ! empty( $input['include_taxonomies'] );

		$allowed_types = array_keys( $this->get_available_post_types() );
		$selected      = (array) ( $input['post_types'] ?? [] );
		$clean['post_types'] = array_values( array_intersect( $selected, $allowed_types ) );

		$allowed_taxs = array_keys( WM_LLM_Taxonomy_Collector::get_available_taxonomies() );
		$selected_tax = (array) ( $input['taxonomies'] ?? [] );
		$clean['taxonomies'] = array_values( array_intersect( $selected_tax, $allowed_taxs ) );

		return $clean;
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_wm-llm-settings' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'wm-llm-admin',
			WM_LLM_PLUGIN_URL . 'assets/css/admin.css',
			[],
			WM_LLM_VERSION
		);
		wp_enqueue_script(
			'wm-llm-admin',
			WM_LLM_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			WM_LLM_VERSION,
			true
		);
		wp_localize_script( 'wm-llm-admin', 'wmLlm', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wm_llm_generate_now' ),
			'strings' => [
				'generate'   => __( 'Generate Now', 'wm-llm' ),
				'generating' => __( 'Generating…', 'wm-llm' ),
				'success'    => __( 'File generated successfully.', 'wm-llm' ),
				'error'      => __( 'Generation failed. Check file permissions.', 'wm-llm' ),
			],
		] );
	}

	public function ajax_generate_now(): void {
		check_ajax_referer( 'wm_llm_generate_now', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'wm-llm' ) ] );
		}

		$settings   = $this->get();
		$content    = ( new WM_LLM_Content_Collector( $settings ) )->collect();
		$taxonomies = ( new WM_LLM_Taxonomy_Collector( $settings ) )->collect();
		$formatter  = new WM_LLM_Formatter( $settings, $content, $taxonomies );
		$writer     = WM_LLM_File_Writer::get_instance();
		$result     = $writer->write( $formatter->render() );

		if ( $result ) {
			wp_send_json_success( [
				'message'   => __( 'File generated successfully.', 'wm-llm' ),
				'generated' => current_time( 'mysql' ),
			] );
		} else {
			wp_send_json_error( [ 'message' => __( 'Could not write file. Check filesystem permissions.', 'wm-llm' ) ] );
		}
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings        = $this->get();
		$post_types      = $this->get_available_post_types();
		$all_taxonomies  = WM_LLM_Taxonomy_Collector::get_available_taxonomies();
		$last_generated  = WM_LLM_File_Writer::get_last_generated();
		$access_warning       = get_option( 'wm_llm_access_warning_llms_txt', '' );
		$access_warning_full  = get_option( 'wm_llm_access_warning_llms_full_txt', '' );
		$file_present    = WM_LLM_File_Writer::is_physical_file_present();
		$file_url        = home_url( '/llms.txt' );
		$full_file_url   = home_url( '/llms-full.txt' );
		?>
		<div class="wrap wm-llm-settings">
			<h1><?php esc_html_e( 'LLM File Generator', 'wm-llm' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Generates and maintains an /llms.txt file that helps AI models understand your site\'s content.', 'wm-llm' ); ?>
				<a href="https://llmstxt.org/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about the llms.txt spec →', 'wm-llm' ); ?></a>
			</p>

			<?php if ( $last_generated ) : ?>
			<div class="wm-llm-status notice notice-info inline">
				<p>
					<?php
					$display_date = wp_date(
						get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
						strtotime( $last_generated )
					);
					$source_label = $file_present
						? __( 'physical file', 'wm-llm' )
						: __( 'virtual (filesystem write failed — served via PHP)', 'wm-llm' );
					printf(
						/* translators: 1: date/time, 2: source label, 3: view link */
						esc_html__( 'Last generated: %1$s (%2$s) — %3$s', 'wm-llm' ),
						esc_html( $display_date ),
						esc_html( $source_label ),
						'<a href="' . esc_url( $file_url ) . '" target="_blank">' . esc_html__( 'View llms.txt', 'wm-llm' ) . '</a>'
					);
					?>
				</p>
			</div>
			<?php endif; ?>

			<?php if ( $access_warning ) : ?>
			<div class="notice notice-warning inline" style="max-width:700px;">
				<p><strong><?php esc_html_e( 'Access warning (llms.txt):', 'wm-llm' ); ?></strong> <?php echo esc_html( $access_warning ); ?></p>
			</div>
			<?php endif; ?>

			<?php if ( $access_warning_full ) : ?>
			<div class="notice notice-warning inline" style="max-width:700px;">
				<p><strong><?php esc_html_e( 'Access warning (llms-full.txt):', 'wm-llm' ); ?></strong> <?php echo esc_html( $access_warning_full ); ?></p>
			</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'wm_llm_settings_group' ); ?>

				<table class="form-table" role="presentation">

					<tr>
						<th scope="row"><?php esc_html_e( 'Enable', 'wm-llm' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llm_settings[enabled]" value="1" <?php checked( $settings['enabled'] ); ?> />
								<?php esc_html_e( 'Enable LLM file generation', 'wm-llm' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="wm_llm_site_description"><?php esc_html_e( 'Site Description', 'wm-llm' ); ?></label>
						</th>
						<td>
							<textarea
								id="wm_llm_site_description"
								name="wm_llm_settings[site_description]"
								rows="4"
								cols="60"
								class="large-text"
							><?php echo esc_textarea( $settings['site_description'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'A paragraph describing your site — included at the top of the llms.txt file. Leave blank to use the WP site tagline.', 'wm-llm' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Include Post Types', 'wm-llm' ); ?></th>
						<td>
							<?php foreach ( $post_types as $slug => $label ) : ?>
							<label style="display:block;margin-bottom:4px;">
								<input
									type="checkbox"
									name="wm_llm_settings[post_types][]"
									value="<?php echo esc_attr( $slug ); ?>"
									<?php checked( in_array( $slug, $settings['post_types'], true ) ); ?>
								/>
								<?php echo esc_html( $label ); ?>
								<code style="color:#999;"><?php echo esc_html( $slug ); ?></code>
							</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Which post types to include in the file.', 'wm-llm' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Include Taxonomy Archives', 'wm-llm' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llm_settings[include_taxonomies]" value="1" <?php checked( $settings['include_taxonomies'] ); ?> id="wm-llm-include-taxonomies" />
								<?php esc_html_e( 'Include category/tag and custom taxonomy archive pages', 'wm-llm' ); ?>
							</label>
							<div id="wm-llm-taxonomy-list" style="margin-top:10px;<?php echo $settings['include_taxonomies'] ? '' : 'display:none;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- boolean toggle, no user data ?>">
								<?php foreach ( $all_taxonomies as $slug => $label ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input
										type="checkbox"
										name="wm_llm_settings[taxonomies][]"
										value="<?php echo esc_attr( $slug ); ?>"
										<?php checked( in_array( $slug, $settings['taxonomies'], true ) ); ?>
									/>
									<?php echo esc_html( $label ); ?>
									<code style="color:#999;"><?php echo esc_html( $slug ); ?></code>
								</label>
								<?php endforeach; ?>
							</div>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="wm_llm_exclude_ids"><?php esc_html_e( 'Exclude Posts / Pages', 'wm-llm' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="wm_llm_exclude_ids"
								name="wm_llm_settings[exclude_ids]"
								value="<?php echo esc_attr( $settings['exclude_ids'] ); ?>"
								class="regular-text"
								placeholder="42, 107, 203"
							/>
							<p class="description"><?php esc_html_e( 'Comma-separated post IDs to exclude from the file.', 'wm-llm' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Auto-Regenerate', 'wm-llm' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llm_settings[auto_regenerate]" value="1" <?php checked( $settings['auto_regenerate'] ); ?> />
								<?php esc_html_e( 'Regenerate the file automatically when content is published, updated, or deleted', 'wm-llm' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Generate llms-full.txt', 'wm-llm' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llm_settings[generate_full]" value="1" <?php checked( $settings['generate_full'] ); ?> id="wm-llm-generate-full" />
								<?php esc_html_e( 'Also generate /llms-full.txt with full page content', 'wm-llm' ); ?>
							</label>
							<p class="description">
								<?php
								printf(
									/* translators: file URL */
									esc_html__( 'Extended file with complete page body text. View at: %s', 'wm-llm' ),
									'<a href="' . esc_url( $full_file_url ) . '" target="_blank">' . esc_html( $full_file_url ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>

					<tr id="wm-llm-full-max-length-row" style="<?php echo $settings['generate_full'] ? '' : 'display:none;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- boolean toggle, no user data ?>">
						<th scope="row">
							<label for="wm_llm_full_max_length"><?php esc_html_e( 'Max File Length', 'wm-llm' ); ?></label>
						</th>
						<td>
							<input
								type="number"
								id="wm_llm_full_max_length"
								name="wm_llm_settings[full_max_length]"
								value="<?php echo esc_attr( $settings['full_max_length'] ?? 100000 ); ?>"
								min="1000"
								step="1000"
								class="small-text"
							/> <?php esc_html_e( 'characters', 'wm-llm' ); ?>
							<p class="description"><?php esc_html_e( 'Maximum character length for llms-full.txt. Content is truncated with a notice once this limit is reached. Default: 100,000.', 'wm-llm' ); ?></p>
						</td>
					</tr>

				</table>

				<?php submit_button( __( 'Save Settings', 'wm-llm' ) ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Generate Now', 'wm-llm' ); ?></h2>
			<p><?php esc_html_e( 'Manually trigger file generation with the current settings.', 'wm-llm' ); ?></p>
			<button id="wm-llm-generate-btn" class="button button-secondary">
				<?php esc_html_e( 'Generate Now', 'wm-llm' ); ?>
			</button>
			<span id="wm-llm-generate-status" style="margin-left:12px;"></span>

		</div>
		<?php
	}

	private function get_available_post_types(): array {
		$types  = get_post_types( [ 'public' => true ], 'objects' );
		$result = [];
		foreach ( $types as $type ) {
			$result[ $type->name ] = $type->labels->singular_name;
		}
		return $result;
	}

}
