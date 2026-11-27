<?php
/**
 * Admin UI for ForgeHub LLMs.txt & AI Crawler Manager.
 *
 * @package ForgeHub_LLMs_Txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and live /llms.txt preview screen.
 */
final class WPFH_LLM_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_LLM_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_LLM_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wpfh_llm_flush_cache', array( $this, 'handle_flush_cache' ) );
	}

	/**
	 * Register Settings > LLMs.txt submenu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'LLMs.txt & AI Crawlers', 'forgehub-llms-txt' ),
			__( 'LLMs.txt', 'forgehub-llms-txt' ),
			'manage_options',
			'forgehub-llms-txt',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_llm_settings_group',
			WPFH_LLM_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_LLM_Settings', 'sanitize' ),
				'default'           => WPFH_LLM_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS with filemtime cache-busting.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-llms-txt' !== $hook ) {
			return;
		}

		$css_file = WPFH_LLM_PATH . 'assets/css/admin.css';
		$js_file  = WPFH_LLM_PATH . 'assets/js/admin.js';

		wp_enqueue_style(
			'wpfh-llm-admin',
			WPFH_LLM_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css_file ) ? (string) filemtime( $css_file ) : WPFH_LLM_VERSION
		);

		wp_enqueue_script(
			'wpfh-llm-admin',
			WPFH_LLM_URL . 'assets/js/admin.js',
			array(),
			file_exists( $js_file ) ? (string) filemtime( $js_file ) : WPFH_LLM_VERSION,
			true
		);
	}

	/**
	 * Handle Flush Cache & Rewrite Rules action.
	 *
	 * @return void
	 */
	public function handle_flush_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'forgehub-llms-txt' ) );
		}
		check_admin_referer( 'wpfh_llm_flush_cache_action', 'wpfh_llm_flush_nonce' );

		WPFH_LLM_Endpoint::flush_cache();
		WPFH_LLM_Endpoint::register_rewrite_rules();
		flush_rewrite_rules();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'forgehub-llms-txt',
					'flushed' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render the admin settings and live preview page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = WPFH_LLM_Settings::get();
		$is_pro     = wpfh_llm_is_pro();
		$max_lim    = $is_pro ? 100 : WPFH_LLM_FREE_POST_LIMIT;
		$llms_url   = home_url( '/llms.txt' );
		$full_url   = home_url( '/llms-full.txt' );
		$preview    = WPFH_LLM_Endpoint::get_llms_txt();
		$post_count = wp_count_posts( 'post' );
		$published  = isset( $post_count->publish ) ? (int) $post_count->publish : 0;
		$indexed    = min( $published, max( 1, min( $max_lim, (int) $settings['post_limit'] ) ) );

		// Read-only status query flags.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$flushed = isset( $_GET['flushed'] ) ? absint( wp_unslash( $_GET['flushed'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$hits_reset = isset( $_GET['hits_reset'] ) ? absint( wp_unslash( $_GET['hits_reset'] ) ) : 0;

		$bot_hits   = get_option( 'wpfh_llm_bot_hits', array() );
		$bot_hits   = is_array( $bot_hits ) ? $bot_hits : array();
		$total_hits = 0;
		foreach ( $bot_hits as $bot_data ) {
			if ( is_array( $bot_data ) && isset( $bot_data['hits'] ) ) {
				$total_hits += (int) $bot_data['hits'];
			}
		}

		$categories = $is_pro ? get_categories( array( 'hide_empty' => false ) ) : array();
		$managed    = WPFH_LLM_Settings::get_managed_bots();
		?>
		<div class="wrap wpfh-llm-wrap">
			<div class="wpfh-llm-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub LLMs.txt & AI Crawler Manager', 'forgehub-llms-txt' ); ?></h1>
					<p class="wpfh-llm-subtitle">
						<?php esc_html_e( 'Serve a clean virtual /llms.txt Markdown index for AI assistants and manage crawler visibility without file-system hacks.', 'forgehub-llms-txt' ); ?>
					</p>
				</div>
				<span class="wpfh-llm-badge <?php echo $is_pro ? 'wpfh-llm-badge-pro' : 'wpfh-llm-badge-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-llms-txt' ) : esc_html__( 'Free Edition (Latest 20 Posts)', 'forgehub-llms-txt' ); ?>
				</span>
			</div>

			<?php if ( 1 === $flushed ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'LLMs.txt cache cleared and rewrite rules flushed.', 'forgehub-llms-txt' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( 1 === $hits_reset ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'AI bot hit counter has been reset.', 'forgehub-llms-txt' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="wpfh-llm-kpis">
				<div class="wpfh-llm-kpi">
					<span class="wpfh-llm-kpi-label"><?php esc_html_e( 'Endpoint Status', 'forgehub-llms-txt' ); ?></span>
					<strong class="wpfh-llm-kpi-value" id="wpfh-llm-kpi-status">
						<?php echo ! empty( $settings['enabled'] ) ? esc_html__( 'Active', 'forgehub-llms-txt' ) : esc_html__( 'Paused', 'forgehub-llms-txt' ); ?>
					</strong>
				</div>
				<div class="wpfh-llm-kpi">
					<span class="wpfh-llm-kpi-label"><?php esc_html_e( 'Posts Indexed', 'forgehub-llms-txt' ); ?></span>
					<strong class="wpfh-llm-kpi-value" id="wpfh-llm-kpi-posts"><?php echo esc_html( (string) $indexed ); ?></strong>
				</div>
				<div class="wpfh-llm-kpi">
					<span class="wpfh-llm-kpi-label"><?php esc_html_e( 'Primary Endpoint', 'forgehub-llms-txt' ); ?></span>
					<strong class="wpfh-llm-kpi-value wpfh-llm-kpi-sm">/llms.txt</strong>
				</div>
				<div class="wpfh-llm-kpi">
					<span class="wpfh-llm-kpi-label">
						<?php echo $is_pro ? esc_html__( 'AI Bot Hits (Pro)', 'forgehub-llms-txt' ) : esc_html__( 'Post Cap (Free)', 'forgehub-llms-txt' ); ?>
					</span>
					<strong class="wpfh-llm-kpi-value" id="wpfh-llm-kpi-extra">
						<?php echo $is_pro ? esc_html( (string) $total_hits ) : esc_html( (string) WPFH_LLM_FREE_POST_LIMIT ); ?>
					</strong>
				</div>
			</div>

			<div class="wpfh-llm-card">
				<div class="wpfh-llm-card-head">
					<h2><?php esc_html_e( 'Live /llms.txt Preview', 'forgehub-llms-txt' ); ?></h2>
					<div class="wpfh-llm-card-actions">
						<a href="<?php echo esc_url( $llms_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary" id="wpfh-llm-open-endpoint">
							<?php esc_html_e( 'Open /llms.txt', 'forgehub-llms-txt' ); ?>
						</a>
						<?php if ( $is_pro && ! empty( $settings['enable_llms_full'] ) ) : ?>
							<a href="<?php echo esc_url( $full_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary" id="wpfh-llm-open-full-endpoint">
								<?php esc_html_e( 'Open /llms-full.txt', 'forgehub-llms-txt' ); ?>
							</a>
						<?php endif; ?>
						<button type="button" class="button button-secondary" id="wpfh-llm-copy-preview">
							<?php esc_html_e( 'Copy Markdown', 'forgehub-llms-txt' ); ?>
						</button>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfh-llm-inline-form">
							<input type="hidden" name="action" value="wpfh_llm_flush_cache" />
							<?php wp_nonce_field( 'wpfh_llm_flush_cache_action', 'wpfh_llm_flush_nonce' ); ?>
							<button type="submit" class="button button-secondary" id="wpfh-llm-flush-btn">
								<?php esc_html_e( 'Rebuild & Flush Rewrite', 'forgehub-llms-txt' ); ?>
							</button>
						</form>
					</div>
				</div>
				<pre class="wpfh-llm-preview" id="wpfh-llm-preview-box"><?php echo esc_html( $preview ); ?></pre>
			</div>

			<div class="wpfh-llm-card">
				<h2><?php esc_html_e( 'LLMs.txt Settings', 'forgehub-llms-txt' ); ?></h2>
				<form method="post" action="options.php" id="wpfh-llm-settings-form">
					<?php settings_fields( 'wpfh_llm_settings_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable Virtual /llms.txt', 'forgehub-llms-txt' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
									<?php esc_html_e( 'Serve /llms.txt dynamically at the site root via virtual rewrite rule', 'forgehub-llms-txt' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="wpfh-llm-custom-desc"><?php esc_html_e( 'Site Summary (Markdown Blockquote)', 'forgehub-llms-txt' ); ?></label>
							</th>
							<td>
								<textarea id="wpfh-llm-custom-desc" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[custom_description]" rows="3" class="large-text" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>"><?php echo esc_textarea( (string) $settings['custom_description'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Leave blank to use your WordPress site tagline automatically.', 'forgehub-llms-txt' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="wpfh-llm-post-limit"><?php esc_html_e( 'Latest Posts Count', 'forgehub-llms-txt' ); ?></label>
							</th>
							<td>
								<input type="number" id="wpfh-llm-post-limit" min="1" max="<?php echo esc_attr( (string) $max_lim ); ?>" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[post_limit]" value="<?php echo esc_attr( (string) $settings['post_limit'] ); ?>" class="small-text" />
								<p class="description">
									<?php
									/* translators: %d: maximum number of posts allowed in /llms.txt. */
									echo esc_html( sprintf( __( 'Number of recent published posts to include in /llms.txt (max %d).', 'forgehub-llms-txt' ), $max_lim ) );
									?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Content Options', 'forgehub-llms-txt' ); ?></th>
							<td>
								<fieldset class="wpfh-llm-checks">
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[include_excerpts]" value="1" <?php checked( 1, (int) $settings['include_excerpts'] ); ?> />
										<?php esc_html_e( 'Include clean Markdown summaries/excerpts beside each link', 'forgehub-llms-txt' ); ?>
									</label><br />
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[include_pages]" value="1" <?php checked( 1, (int) $settings['include_pages'] ); ?> />
										<?php esc_html_e( 'Include top-level published pages section', 'forgehub-llms-txt' ); ?>
									</label>
								</fieldset>
							</td>
						</tr>

						<?php if ( $is_pro ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'AI Crawler robots.txt Rules (Pro)', 'forgehub-llms-txt' ); ?></th>
								<td>
									<table class="wpfh-llm-bot-table">
										<thead>
											<tr>
												<th><?php esc_html_e( 'AI Crawler', 'forgehub-llms-txt' ); ?></th>
												<th><?php esc_html_e( 'robots.txt Directive', 'forgehub-llms-txt' ); ?></th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ( $managed as $bot_key => $bot_label ) : ?>
												<?php $current_rule = isset( $settings['bot_rules'][ $bot_key ] ) ? (string) $settings['bot_rules'][ $bot_key ] : 'allow'; ?>
												<tr>
													<td><strong><?php echo esc_html( $bot_label ); ?></strong></td>
													<td>
														<select name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[bot_rules][<?php echo esc_attr( $bot_key ); ?>]">
															<option value="allow" <?php selected( $current_rule, 'allow' ); ?>><?php esc_html_e( 'Allow (Allow: /)', 'forgehub-llms-txt' ); ?></option>
															<option value="disallow" <?php selected( $current_rule, 'disallow' ); ?>><?php esc_html_e( 'Block (Disallow: /)', 'forgehub-llms-txt' ); ?></option>
															<option value="default" <?php selected( $current_rule, 'default' ); ?>><?php esc_html_e( 'Inherit Default', 'forgehub-llms-txt' ); ?></option>
														</select>
													</td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
									<p class="description"><?php esc_html_e( 'Appends dedicated User-agent blocks to WordPress virtual robots.txt for each AI crawler.', 'forgehub-llms-txt' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Full-Text /llms-full.txt Export (Pro)', 'forgehub-llms-txt' ); ?></th>
								<td>
									<label>
										<input type="checkbox" id="wpfh-llm-enable-full" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[enable_llms_full]" value="1" <?php checked( 1, (int) $settings['enable_llms_full'] ); ?> />
										<?php esc_html_e( 'Serve /llms-full.txt with full-text Markdown content', 'forgehub-llms-txt' ); ?>
									</label><br /><br />
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[full_include_woo]" value="1" <?php checked( 1, (int) $settings['full_include_woo'] ); ?> />
										<?php esc_html_e( 'Include published WooCommerce products (title, price, SKU, description) when WooCommerce is active', 'forgehub-llms-txt' ); ?>
									</label><br /><br />
									<label for="wpfh-llm-full-max"><?php esc_html_e( 'Max Items in /llms-full.txt:', 'forgehub-llms-txt' ); ?></label>
									<input type="number" id="wpfh-llm-full-max" min="5" max="200" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[full_max_items]" value="<?php echo esc_attr( (string) $settings['full_max_items'] ); ?>" class="small-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Categories for /llms-full.txt (Pro)', 'forgehub-llms-txt' ); ?></th>
								<td>
									<?php if ( empty( $categories ) ) : ?>
										<p class="description"><?php esc_html_e( 'No categories found.', 'forgehub-llms-txt' ); ?></p>
									<?php else : ?>
										<fieldset class="wpfh-llm-cat-grid">
											<?php foreach ( $categories as $cat ) : ?>
												<label>
													<input type="checkbox" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[full_categories][]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $settings['full_categories'] ), true ) ); ?> />
													<?php echo esc_html( $cat->name ); ?>
												</label>
											<?php endforeach; ?>
										</fieldset>
										<p class="description"><?php esc_html_e( 'Leave all unchecked to export posts from all categories.', 'forgehub-llms-txt' ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'AI Bot Hit Counter (Pro)', 'forgehub-llms-txt' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_LLM_Settings::OPTION_NAME ); ?>[track_bot_hits]" value="1" <?php checked( 1, (int) $settings['track_bot_hits'] ); ?> />
										<?php esc_html_e( 'Count verified AI crawler visits (GPTBot, ClaudeBot, PerplexityBot, Google-Extended, etc.)', 'forgehub-llms-txt' ); ?>
									</label>
								</td>
							</tr>
						<?php endif; ?>
					</table>
					<?php submit_button( __( 'Save Settings', 'forgehub-llms-txt' ) ); ?>
				</form>
			</div>

			<?php if ( $is_pro ) : ?>
				<div class="wpfh-llm-card" id="wpfh-llm-bot-hits-card">
					<div class="wpfh-llm-card-head">
						<h2><?php esc_html_e( 'AI Crawler Hit Counter (Pro)', 'forgehub-llms-txt' ); ?></h2>
						<div class="wpfh-llm-card-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfh-llm-inline-form" id="wpfh-llm-reset-hits-form">
								<input type="hidden" name="action" value="wpfh_llm_reset_bot_hits" />
								<?php wp_nonce_field( 'wpfh_llm_reset_hits_action', 'wpfh_llm_reset_hits_nonce' ); ?>
								<button type="submit" class="button button-secondary" id="wpfh-llm-reset-hits-btn">
									<?php esc_html_e( 'Reset Hit Counter', 'forgehub-llms-txt' ); ?>
								</button>
							</form>
						</div>
					</div>
					<div class="wpfh-llm-table-wrap">
						<table class="wpfh-llm-table" id="wpfh-llm-bot-hits-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'AI Crawler', 'forgehub-llms-txt' ); ?></th>
									<th><?php esc_html_e( 'Total Hits', 'forgehub-llms-txt' ); ?></th>
									<th><?php esc_html_e( 'Last Path', 'forgehub-llms-txt' ); ?></th>
									<th><?php esc_html_e( 'Last Seen (UTC)', 'forgehub-llms-txt' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $bot_hits ) ) : ?>
									<tr>
										<td colspan="4" class="wpfh-llm-empty">
											<?php esc_html_e( 'No AI crawler hits recorded yet. Hits appear automatically when AI bots request /llms.txt, /llms-full.txt, or pages.', 'forgehub-llms-txt' ); ?>
										</td>
									</tr>
								<?php else : ?>
									<?php foreach ( $bot_hits as $bot_name => $info ) : ?>
										<tr>
											<td><strong><?php echo esc_html( (string) $bot_name ); ?></strong></td>
											<td class="wpfh-llm-mono"><?php echo esc_html( (string) ( isset( $info['hits'] ) ? (int) $info['hits'] : 0 ) ); ?></td>
											<td class="wpfh-llm-mono"><?php echo esc_html( isset( $info['last_path'] ) ? (string) $info['last_path'] : '/' ); ?></td>
											<td class="wpfh-llm-mono"><?php echo esc_html( isset( $info['last_seen'] ) ? (string) $info['last_seen'] : '—' ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! $is_pro ) : ?>
				<div class="wpfh-llm-footer-note">
					<span>
						<?php esc_html_e( 'Need per-bot robots.txt controls (GPTBot, ClaudeBot, PerplexityBot, Google-Extended), full-text /llms-full.txt export, and an AI bot hit counter?', 'forgehub-llms-txt' ); ?>
					</span>
					<a href="<?php echo esc_url( wpfh_llm_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Priority Support & Pro', 'forgehub-llms-txt' ); ?> &rarr;
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
