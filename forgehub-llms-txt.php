<?php
/**
 * Plugin Name:       ForgeHub LLMs.txt & AI Crawler Manager
 * Plugin URI:        https://wpforgehub.com/product/llms-txt/
 * Description:       Serve a virtual /llms.txt Markdown index of your site and latest 20 posts, plus Pro per-bot robots.txt rules (GPTBot, ClaudeBot, PerplexityBot, Google-Extended), /llms-full.txt full-text export, and AI bot hit counter.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-llms-txt
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_LLM_VERSION', '1.0.0' );
define( 'WPFH_LLM_FILE', __FILE__ );
define( 'WPFH_LLM_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_LLM_URL', plugin_dir_url( __FILE__ ) );
define( 'WPFH_LLM_FREE_POST_LIMIT', 20 );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_llm_fs' ) ) {
	function wpfh_llm_fs() {
		global $wpfh_llm_fs;

		if ( ! isset( $wpfh_llm_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_llm_fs_config',
				array(
					'id'         => get_option( 'wpfh_llm_fs_id', '' ),
					'public_key' => get_option( 'wpfh_llm_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_LLM_FORCE_PRO' ) && WPFH_LLM_FORCE_PRO;
			$fs_path   = WPFH_LLM_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_llm_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-llms-txt',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-llms-txt',
							'first-path' => 'options-general.php?page=forgehub-llms-txt',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_llm_fs->add_action( 'after_uninstall', 'wpfh_llm_uninstall_cleanup' );
			} else {
				$wpfh_llm_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-llms-txt', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-llms-txt', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/llms-txt/#pricing';
					}
				};
			}
		}

		return $wpfh_llm_fs;
	}

	wpfh_llm_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_llm_uninstall_cleanup() {
	delete_option( 'wpfh_llm_settings' );
	delete_option( 'wpfh_llm_bot_hits' );
	delete_option( 'wpfh_llm_review_nudge' );
	delete_transient( 'wpfh_llm_cache_llms_txt' );
	delete_transient( 'wpfh_llm_cache_llms_full_txt' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_llm_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/llms-txt/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_llm_fs' ) ) {
		$url = wpfh_llm_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_llm_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_LLM_PATH . 'includes/pro/class-wpfh-llm-pro.php' )
		&& function_exists( 'wpfh_llm_fs' )
		&& wpfh_llm_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Declare WooCommerce HPOS compatibility (for Pro product export).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPFH_LLM_FILE, true );
		}
	}
);

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_LLM_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_LLM_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_LLM_Plugin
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
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_LLM_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_LLM_FILE, array( $this, 'on_activate' ) );
		register_deactivation_hook( WPFH_LLM_FILE, array( $this, 'on_deactivate' ) );
	}

	/**
	 * Initialize default options and flush rewrite rules on activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_LLM_PATH . 'includes/class-wpfh-llm-settings.php';
		require_once WPFH_LLM_PATH . 'includes/class-wpfh-llm-endpoint.php';

		if ( false === get_option( WPFH_LLM_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_LLM_Settings::OPTION_NAME, WPFH_LLM_Settings::get_defaults() );
		}

		WPFH_LLM_Endpoint::register_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Flush rewrite rules on deactivation.
	 *
	 * @return void
	 */
	public function on_deactivate() {
		delete_transient( 'wpfh_llm_cache_llms_txt' );
		delete_transient( 'wpfh_llm_cache_llms_full_txt' );
		flush_rewrite_rules();
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_LLM_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_LLM_PATH . 'includes/class-wpfh-llm-settings.php';
		require_once WPFH_LLM_PATH . 'includes/class-wpfh-llm-endpoint.php';
		require_once WPFH_LLM_PATH . 'includes/class-wpfh-llm-admin.php';

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-llms-txt',
				'plugin_name'   => 'ForgeHub LLMs.txt & AI Crawler Manager',
				'option_prefix' => 'wpfh_llm',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-llms-txt',
				'min_actions'   => 3,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-llms-txt' ),
			)
		);
		$this->review_nudge->register();

		WPFH_LLM_Endpoint::get_instance();
		WPFH_LLM_Admin::get_instance();

		// <wpfh-pro-only>
		if ( wpfh_llm_is_pro() ) {
			$pro_file = WPFH_LLM_PATH . 'includes/pro/class-wpfh-llm-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_LLM_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Add Settings and calm Pro/Support links on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-llms-txt' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-llms-txt' ) . '</a>',
		);

		if ( ! wpfh_llm_is_pro() ) {
			$custom_links[] = '<a href="' . esc_url( wpfh_llm_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-llms-txt' ) . '</a>';
		}

		return array_merge( $custom_links, $links );
	}
}

WPFH_LLM_Plugin::get_instance();
