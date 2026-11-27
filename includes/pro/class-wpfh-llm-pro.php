<?php
/**
 * Pro features for ForgeHub LLMs.txt & AI Crawler Manager.
 *
 * Includes:
 * - Per-bot robots.txt directives (GPTBot, ClaudeBot, PerplexityBot, Google-Extended)
 * - Virtual /llms-full.txt full-text Markdown export (selected categories + WooCommerce products)
 * - AI crawler hit counter
 *
 * @package ForgeHub_LLMs_Txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pro module controller.
 */
final class WPFH_LLM_Pro {

	/**
	 * Transient key for /llms-full.txt output.
	 */
	const FULL_CACHE_KEY = 'wpfh_llm_cache_llms_full_txt';

	/**
	 * Option name for bot hit counter.
	 */
	const HITS_OPTION = 'wpfh_llm_bot_hits';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_LLM_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_LLM_Pro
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
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 99, 2 );
		add_action( 'wpfh_llm_serve_llms_full', array( $this, 'serve_llms_full' ) );
		add_action( 'wpfh_llm_before_serve', array( $this, 'track_bot_hit' ) );
		add_action( 'template_redirect', array( $this, 'track_frontend_bot_hit' ), 20 );
		add_action( 'admin_post_wpfh_llm_reset_bot_hits', array( $this, 'handle_reset_hits' ) );
	}

	/**
	 * Known AI crawler User-Agent signatures.
	 *
	 * @return array
	 */
	public static function get_tracked_signatures() {
		return array(
			'GPTBot',
			'ClaudeBot',
			'PerplexityBot',
			'Google-Extended',
			'ChatGPT-User',
			'OAI-SearchBot',
			'Claude-Web',
			'Applebot-Extended',
			'Bytespider',
			'CCBot',
		);
	}

	/**
	 * Append per-bot AI crawler directives to virtual robots.txt.
	 *
	 * @param string $output Existing robots.txt content.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public function filter_robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}

		$settings  = WPFH_LLM_Settings::get();
		$bot_rules = isset( $settings['bot_rules'] ) && is_array( $settings['bot_rules'] ) ? $settings['bot_rules'] : array();

		$blocks = array();
		foreach ( array_keys( WPFH_LLM_Settings::get_managed_bots() ) as $bot ) {
			$rule = isset( $bot_rules[ $bot ] ) ? (string) $bot_rules[ $bot ] : 'default';
			if ( 'allow' === $rule ) {
				$blocks[] = "User-agent: {$bot}\nAllow: /";
			} elseif ( 'disallow' === $rule ) {
				$blocks[] = "User-agent: {$bot}\nDisallow: /";
			}
		}

		if ( ! empty( $blocks ) ) {
			$output = rtrim( (string) $output ) . "\n\n# ForgeHub AI Crawler Rules\n" . implode( "\n\n", $blocks ) . "\n";
		}

		if ( ! empty( $settings['enabled'] ) ) {
			$output = rtrim( (string) $output ) . "\n# LLMs.txt Discovery\n# " . home_url( '/llms.txt' ) . "\n";
		}

		return $output;
	}

	/**
	 * Serve /llms-full.txt virtual Markdown document.
	 *
	 * @return void
	 */
	public function serve_llms_full() {
		$settings = WPFH_LLM_Settings::get();
		if ( empty( $settings['enable_llms_full'] ) ) {
			return;
		}

		$this->track_bot_hit( 'llms_full' );
		$content = self::get_llms_full_txt();
		WPFH_LLM_Endpoint::send_markdown_response( $content );
	}

	/**
	 * Build or fetch cached /llms-full.txt full-text Markdown export.
	 *
	 * @param bool $bypass_cache Whether to force rebuild.
	 * @return string
	 */
	public static function get_llms_full_txt( $bypass_cache = false ) {
		if ( ! $bypass_cache ) {
			$cached = get_transient( self::FULL_CACHE_KEY );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$settings  = WPFH_LLM_Settings::get();
		$max_items = max( 5, min( 200, absint( $settings['full_max_items'] ) ) );
		$cats      = array_values( array_filter( array_map( 'absint', (array) $settings['full_categories'] ) ) );

		$site_name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$site_desc = '' !== trim( (string) $settings['custom_description'] )
			? trim( (string) $settings['custom_description'] )
			: html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' );

		$lines   = array();
		$lines[] = '# ' . ( '' !== $site_name ? $site_name : wp_parse_url( home_url(), PHP_URL_HOST ) ) . ' — Full Content Export';
		$lines[] = '';
		if ( '' !== $site_desc ) {
			$lines[] = '> ' . WPFH_LLM_Endpoint::clean_inline_text( $site_desc );
			$lines[] = '';
		}
		$lines[] = 'Index: ' . home_url( '/llms.txt' );
		$lines[] = '';

		$post_args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $max_items,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);
		if ( ! empty( $cats ) ) {
			$post_args['category__in'] = $cats;
		}

		$posts = get_posts( $post_args );
		if ( ! empty( $posts ) ) {
			$lines[] = '## Articles';
			$lines[] = '';
			foreach ( $posts as $post ) {
				$title = WPFH_LLM_Endpoint::clean_inline_text( get_the_title( $post ) );
				$url   = get_permalink( $post );
				$body  = WPFH_LLM_Endpoint::html_to_markdown( (string) $post->post_content );
				$lines[] = '### ' . $title;
				$lines[] = 'URL: ' . $url;
				$lines[] = 'Published: ' . get_the_date( 'Y-m-d', $post );
				$lines[] = '';
				if ( '' !== $body ) {
					$lines[] = $body;
					$lines[] = '';
				}
				$lines[] = '---';
				$lines[] = '';
			}
		}

		if ( ! empty( $settings['full_include_woo'] ) && post_type_exists( 'product' ) ) {
			$products = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => $max_items,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);

			if ( ! empty( $products ) ) {
				$lines[] = '## Products';
				$lines[] = '';
				foreach ( $products as $prod_post ) {
					$title = WPFH_LLM_Endpoint::clean_inline_text( get_the_title( $prod_post ) );
					$url   = get_permalink( $prod_post );
					$lines[] = '### ' . $title;
					$lines[] = 'URL: ' . $url;

					if ( function_exists( 'wc_get_product' ) ) {
						$product = wc_get_product( $prod_post->ID );
						if ( $product ) {
							$sku   = $product->get_sku();
							$price = $product->get_price();
							if ( '' !== $sku ) {
								$lines[] = 'SKU: ' . $sku;
							}
							if ( '' !== $price ) {
								$lines[] = 'Price: ' . $price . ' ' . get_woocommerce_currency();
							}
						}
					}

					$short = WPFH_LLM_Endpoint::html_to_markdown( (string) $prod_post->post_excerpt );
					$body  = WPFH_LLM_Endpoint::html_to_markdown( (string) $prod_post->post_content );
					$lines[] = '';
					if ( '' !== $short ) {
						$lines[] = $short;
						$lines[] = '';
					}
					if ( '' !== $body ) {
						$lines[] = $body;
						$lines[] = '';
					}
					$lines[] = '---';
					$lines[] = '';
				}
			}
		}

		$output = implode( "\n", $lines );
		$output = (string) apply_filters( 'wpfh_llm_llms_full_txt_output', $output, $settings );

		set_transient( self::FULL_CACHE_KEY, $output, HOUR_IN_SECONDS );
		return $output;
	}

	/**
	 * Track AI crawler hit on normal frontend requests.
	 *
	 * @return void
	 */
	public function track_frontend_bot_hit() {
		if ( is_admin() ) {
			return;
		}
		$this->track_bot_hit( 'frontend' );
	}

	/**
	 * Record an AI bot hit when User-Agent matches a known AI crawler.
	 *
	 * @param string $context Context label (llms, llms_full, frontend).
	 * @return void
	 */
	public function track_bot_hit( $context = 'frontend' ) {
		$settings = WPFH_LLM_Settings::get();
		if ( empty( $settings['track_bot_hits'] ) ) {
			return;
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua ) {
			return;
		}

		$matched = '';
		foreach ( self::get_tracked_signatures() as $sig ) {
			if ( false !== stripos( $ua, $sig ) ) {
				$matched = $sig;
				break;
			}
		}

		if ( '' === $matched ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = is_string( $path ) && '' !== $path ? $path : '/' . sanitize_key( (string) $context );

		$hits = get_option( self::HITS_OPTION, array() );
		if ( ! is_array( $hits ) ) {
			$hits = array();
		}

		$prev = isset( $hits[ $matched ] ) && is_array( $hits[ $matched ] ) ? $hits[ $matched ] : array();
		$hits[ $matched ] = array(
			'hits'      => isset( $prev['hits'] ) ? ( (int) $prev['hits'] + 1 ) : 1,
			'last_path' => substr( $path, 0, 120 ),
			'last_seen' => gmdate( 'Y-m-d H:i:s' ),
		);

		update_option( self::HITS_OPTION, $hits, false );
	}

	/**
	 * Handle admin reset of AI bot hit counter.
	 *
	 * @return void
	 */
	public function handle_reset_hits() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'forgehub-llms-txt' ) );
		}
		check_admin_referer( 'wpfh_llm_reset_hits_action', 'wpfh_llm_reset_hits_nonce' );

		delete_option( self::HITS_OPTION );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'forgehub-llms-txt',
					'hits_reset' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
