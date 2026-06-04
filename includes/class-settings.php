<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

class WM_LLMS_Settings {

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
		add_action( 'wp_ajax_wm_llms_generate_now', [ $this, 'ajax_generate_now' ] );
	}

	public function get(): array {
		$saved    = get_option( 'wm_llms_settings', [] );
		$defaults = WM_LLMS_Plugin::default_settings();
		return wp_parse_args( $saved, $defaults );
	}

	public function add_menu(): void {
		add_options_page(
			__( 'LLMs File Generator', 'wm-llms' ),
			__( 'LLMs File', 'wm-llms' ),
			'manage_options',
			'wm-llms-settings',
			[ $this, 'render_page' ]
		);
	}

	public function register_settings(): void {
		register_setting(
			'wm_llms_settings_group',
			'wm_llms_settings',
			[ $this, 'sanitize_settings' ]
		);
	}

	public function sanitize_settings( mixed $input ): array {
		if ( ! is_array( $input ) ) {
			return WM_LLMS_Plugin::default_settings();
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

		$allowed_taxs = array_keys( WM_LLMS_Taxonomy_Collector::get_available_taxonomies() );
		$selected_tax = (array) ( $input['taxonomies'] ?? [] );
		$clean['taxonomies'] = array_values( array_intersect( $selected_tax, $allowed_taxs ) );

		// Clear the transient cache whenever settings are saved.
		WM_LLMS_File_Writer::clear_cache();

		return $clean;
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_wm-llms-settings' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'wm-llms-admin',
			WM_LLMS_PLUGIN_URL . 'assets/css/admin.css',
			[],
			WM_LLMS_VERSION
		);
		wp_enqueue_script(
			'wm-llms-admin',
			WM_LLMS_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			WM_LLMS_VERSION,
			true
		);
		wp_localize_script( 'wm-llms-admin', 'wmLlms', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wm_llms_generate_now' ),
			'strings' => [
				'generate'   => __( 'Generate Now', 'wm-llms' ),
				'generating' => __( 'Generating…', 'wm-llms' ),
				'success'    => __( 'Files generated successfully.', 'wm-llms' ),
				'error'      => __( 'Generation failed. Please try again.', 'wm-llms' ),
			],
		] );
	}

	public function ajax_generate_now(): void {
		check_ajax_referer( 'wm_llms_generate_now', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'wm-llms' ) ] );
		}

		WM_LLMS_File_Writer::get_instance()->regenerate();

		wp_send_json_success( [
			'message'   => __( 'Files generated successfully.', 'wm-llms' ),
			'generated' => current_time( 'mysql' ),
		] );
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings       = $this->get();
		$post_types     = $this->get_available_post_types();
		$all_taxonomies = WM_LLMS_Taxonomy_Collector::get_available_taxonomies();
		$last_generated = WM_LLMS_File_Writer::get_last_generated();
		$file_url       = home_url( '/llms.txt' );
		$full_file_url  = home_url( '/llms-full.txt' );
		?>
		<div class="wrap wm-llms-settings">
			<h1><?php esc_html_e( 'LLMs File Generator', 'wm-llms' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Generates and maintains /llms.txt and /llms-full.txt files that help AI models understand your site\'s content.', 'wm-llms' ); ?>
				<a href="https://llmstxt.org/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about the llms.txt spec →', 'wm-llms' ); ?></a>
			</p>

			<?php if ( $last_generated ) : ?>
			<div class="wm-llms-status notice notice-info inline">
				<p>
					<?php
					$display_date = wp_date(
						get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
						strtotime( $last_generated )
					);
					printf(
						/* translators: 1: date/time, 2: view link */
						esc_html__( 'Last generated: %1$s — %2$s', 'wm-llms' ),
						esc_html( $display_date ),
						'<a href="' . esc_url( $file_url ) . '" target="_blank">' . esc_html__( 'View llms.txt', 'wm-llms' ) . '</a>'
					);
					?>
				</p>
			</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'wm_llms_settings_group' ); ?>

				<table class="form-table" role="presentation">

					<tr>
						<th scope="row"><?php esc_html_e( 'Enable', 'wm-llms' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llms_settings[enabled]" value="1" <?php checked( $settings['enabled'] ); ?> />
								<?php esc_html_e( 'Enable LLMs file generation', 'wm-llms' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="wm_llms_site_description"><?php esc_html_e( 'Site Description', 'wm-llms' ); ?></label>
						</th>
						<td>
							<textarea
								id="wm_llms_site_description"
								name="wm_llms_settings[site_description]"
								rows="4"
								cols="60"
								class="large-text"
							><?php echo esc_textarea( $settings['site_description'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'A paragraph describing your site — included at the top of the llms.txt file. Leave blank to use the WP site tagline.', 'wm-llms' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Include Post Types', 'wm-llms' ); ?></th>
						<td>
							<?php foreach ( $post_types as $slug => $label ) : ?>
							<label style="display:block;margin-bottom:4px;">
								<input
									type="checkbox"
									name="wm_llms_settings[post_types][]"
									value="<?php echo esc_attr( $slug ); ?>"
									<?php checked( in_array( $slug, $settings['post_types'], true ) ); ?>
								/>
								<?php echo esc_html( $label ); ?>
								<code style="color:#999;"><?php echo esc_html( $slug ); ?></code>
							</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Which post types to include in the file.', 'wm-llms' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Include Taxonomy Archives', 'wm-llms' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llms_settings[include_taxonomies]" value="1" <?php checked( $settings['include_taxonomies'] ); ?> id="wm-llms-include-taxonomies" />
								<?php esc_html_e( 'Include category/tag and custom taxonomy archive pages', 'wm-llms' ); ?>
							</label>
							<div id="wm-llms-taxonomy-list" style="margin-top:10px;<?php echo $settings['include_taxonomies'] ? '' : 'display:none;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- boolean toggle, no user data ?>">
								<?php foreach ( $all_taxonomies as $slug => $label ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input
										type="checkbox"
										name="wm_llms_settings[taxonomies][]"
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
							<label for="wm_llms_exclude_ids"><?php esc_html_e( 'Exclude Posts / Pages', 'wm-llms' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="wm_llms_exclude_ids"
								name="wm_llms_settings[exclude_ids]"
								value="<?php echo esc_attr( $settings['exclude_ids'] ); ?>"
								class="regular-text"
								placeholder="42, 107, 203"
							/>
							<p class="description"><?php esc_html_e( 'Comma-separated post IDs to exclude from the file.', 'wm-llms' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Auto-Regenerate', 'wm-llms' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llms_settings[auto_regenerate]" value="1" <?php checked( $settings['auto_regenerate'] ); ?> />
								<?php esc_html_e( 'Regenerate automatically when content is published, updated, or deleted', 'wm-llms' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Generate llms-full.txt', 'wm-llms' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wm_llms_settings[generate_full]" value="1" <?php checked( $settings['generate_full'] ); ?> id="wm-llms-generate-full" />
								<?php esc_html_e( 'Also generate /llms-full.txt with full page content', 'wm-llms' ); ?>
							</label>
							<p class="description">
								<?php
								printf(
									/* translators: file URL */
									esc_html__( 'Extended file with complete page body text. View at: %s', 'wm-llms' ),
									'<a href="' . esc_url( $full_file_url ) . '" target="_blank">' . esc_html( $full_file_url ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>

					<tr id="wm-llms-full-max-length-row" style="<?php echo $settings['generate_full'] ? '' : 'display:none;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- boolean toggle, no user data ?>">
						<th scope="row">
							<label for="wm_llms_full_max_length"><?php esc_html_e( 'Max File Length', 'wm-llms' ); ?></label>
						</th>
						<td>
							<input
								type="number"
								id="wm_llms_full_max_length"
								name="wm_llms_settings[full_max_length]"
								value="<?php echo esc_attr( $settings['full_max_length'] ?? 100000 ); ?>"
								min="1000"
								step="1000"
								class="small-text"
							/> <?php esc_html_e( 'characters', 'wm-llms' ); ?>
							<p class="description"><?php esc_html_e( 'Maximum character length for llms-full.txt. Content is truncated with a notice once this limit is reached. Default: 100,000.', 'wm-llms' ); ?></p>
						</td>
					</tr>

				</table>

				<?php submit_button( __( 'Save Settings', 'wm-llms' ) ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Generate Now', 'wm-llms' ); ?></h2>
			<p><?php esc_html_e( 'Manually trigger file generation with the current settings.', 'wm-llms' ); ?></p>
			<button id="wm-llms-generate-btn" class="button button-secondary">
				<?php esc_html_e( 'Generate Now', 'wm-llms' ); ?>
			</button>
			<span id="wm-llms-generate-status" style="margin-left:12px;"></span>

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
