<?php
/**
 * Virtual /llms.txt endpoint and Markdown builder for ForgeHub LLMs.txt & AI Crawler Manager.
 *
 * @package ForgeHub_LLMs_Txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles virtual /llms.txt rewrite rules, Markdown generation, and caching.
 */
final class WPFH_LLM_Endpoint {

	/**
	 * Transient key for /llms.txt output.
	 */
	const CACHE_KEY = 'wpfh_llm_cache_llms_txt';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_LLM_Endpoint|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_LLM_Endpoint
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
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_endpoint' ), 1 );

		// Invalidate cached Markdown when content changes.
		add_action( 'save_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Register virtual rewrite rules for /llms.txt (and /llms-full.txt when Pro handles it).
	 *
	 * @return void
	 */
	public static function register_rewrite_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?wpfh_llm_endpoint=llms', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?wpfh_llm_endpoint=llms_full', 'top' );
	}

	/**
	 * Whitelist custom query variable.
	 *
	 * @param array $vars Existing query vars.
	 * @return array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'wpfh_llm_endpoint';
		return $vars;
	}

	/**
	 * Clear cached Markdown transients.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		delete_transient( self::CACHE_KEY );
		delete_transient( 'wpfh_llm_cache_llms_full_txt' );
	}

	/**
	 * Detect requested endpoint via query var or fallback request URI path.
	 *
	 * @return string Empty string, 'llms', or 'llms_full'.
	 */
	private function detect_endpoint() {
		$endpoint = get_query_var( 'wpfh_llm_endpoint', '' );
		if ( is_string( $endpoint ) && '' !== $endpoint ) {
			return sanitize_key( $endpoint );
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $request_uri ) {
			return '';
		}

		$path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return '';
		}

		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = is_string( $home_path ) ? trailingslashit( $home_path ) : '/';

		if ( $home_path . 'llms.txt' === $path ) {
			return 'llms';
		}

		if ( $home_path . 'llms-full.txt' === $path ) {
			return 'llms_full';
		}

		return '';
	}

	/**
	 * Serve /llms.txt (or delegate /llms-full.txt to Pro) if requested.
	 *
	 * @return void
	 */
	public function maybe_serve_endpoint() {
		$endpoint = $this->detect_endpoint();
		if ( '' === $endpoint ) {
			return;
		}

		$settings = WPFH_LLM_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		if ( 'llms' === $endpoint ) {
			do_action( 'wpfh_llm_before_serve', 'llms' );
			$content = self::get_llms_txt();
			self::send_markdown_response( $content );
		}

		if ( 'llms_full' === $endpoint ) {
			/**
			 * Allow Pro module to serve /llms-full.txt.
			 */
			do_action( 'wpfh_llm_serve_llms_full' );
		}
	}

	/**
	 * Send plain-text Markdown response with clean headers and exit.
	 *
	 * @param string $content Markdown payload.
	 * @return void
	 */
	public static function send_markdown_response( $content ) {
		status_header( 200 );
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Cache-Control: public, max-age=3600' );
		}
		// Plain-text Markdown endpoint output (not HTML).
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $content;
		exit;
	}

	/**
	 * Build or fetch cached /llms.txt Markdown output.
	 *
	 * @param bool $bypass_cache Whether to regenerate fresh output.
	 * @return string
	 */
	public static function get_llms_txt( $bypass_cache = false ) {
		if ( ! $bypass_cache ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$settings = WPFH_LLM_Settings::get();
		$is_pro   = wpfh_llm_is_pro();
		$max_lim  = $is_pro ? 100 : WPFH_LLM_FREE_POST_LIMIT;
		$limit    = max( 1, min( $max_lim, absint( $settings['post_limit'] ) ) );

		$site_name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$site_desc = '' !== trim( (string) $settings['custom_description'] )
			? trim( (string) $settings['custom_description'] )
			: html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' );

		$lines   = array();
		$lines[] = '# ' . ( '' !== $site_name ? $site_name : wp_parse_url( home_url(), PHP_URL_HOST ) );
		$lines[] = '';

		if ( '' !== $site_desc ) {
			$lines[] = '> ' . self::clean_inline_text( $site_desc );
			$lines[] = '';
		}

		$lines[] = 'Site URL: ' . home_url( '/' );
		if ( $is_pro && ! empty( $settings['enable_llms_full'] ) ) {
			$lines[] = 'Full-Text Index: ' . home_url( '/llms-full.txt' );
		}
		$lines[] = '';

		if ( ! empty( $settings['include_pages'] ) ) {
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 20,
					'orderby'        => 'menu_order title',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);

			if ( ! empty( $pages ) ) {
				$lines[] = '## Pages';
				$lines[] = '';
				foreach ( $pages as $page ) {
					$title = self::clean_inline_text( get_the_title( $page ) );
					$url   = get_permalink( $page );
					if ( ! $url ) {
						continue;
					}
					$entry = '- [' . ( '' !== $title ? $title : $url ) . '](' . $url . ')';
					if ( ! empty( $settings['include_excerpts'] ) ) {
						$summary = self::extract_summary( $page, 24 );
						if ( '' !== $summary ) {
							$entry .= ': ' . $summary;
						}
					}
					$lines[] = $entry;
				}
				$lines[] = '';
			}
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$lines[] = '## Latest Posts';
		$lines[] = '';

		if ( empty( $posts ) ) {
			$lines[] = '- No published posts available yet.';
		} else {
			foreach ( $posts as $post ) {
				$title = self::clean_inline_text( get_the_title( $post ) );
				$url   = get_permalink( $post );
				if ( ! $url ) {
					continue;
				}
				$entry = '- [' . ( '' !== $title ? $title : $url ) . '](' . $url . ')';
				if ( ! empty( $settings['include_excerpts'] ) ) {
					$summary = self::extract_summary( $post, 28 );
					if ( '' !== $summary ) {
						$entry .= ': ' . $summary;
					}
				}
				$lines[] = $entry;
			}
		}

		$lines[] = '';

		$output = implode( "\n", $lines );
		$output = (string) apply_filters( 'wpfh_llm_llms_txt_output', $output, $settings );

		set_transient( self::CACHE_KEY, $output, HOUR_IN_SECONDS );
		return $output;
	}

	/**
	 * Extract a clean single-line summary from a post excerpt or content.
	 *
	 * @param WP_Post $post      Post object.
	 * @param int     $max_words Maximum word count.
	 * @return string
	 */
	public static function extract_summary( $post, $max_words = 28 ) {
		$raw = '';
		if ( ! empty( $post->post_excerpt ) ) {
			$raw = (string) $post->post_excerpt;
		} elseif ( ! empty( $post->post_content ) ) {
			$raw = strip_shortcodes( (string) $post->post_content );
		}

		$plain = self::clean_inline_text( $raw );
		if ( '' === $plain ) {
			return '';
		}

		return wp_trim_words( $plain, $max_words, '...' );
	}

	/**
	 * Convert HTML/multiline text into a clean single-line Markdown-safe string.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function clean_inline_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Convert HTML post content into clean readable Markdown paragraphs.
	 *
	 * @param string $html Raw post HTML.
	 * @return string
	 */
	public static function html_to_markdown( $html ) {
		$html = strip_shortcodes( (string) $html );
		// Convert headings and list items before stripping tags.
		$html = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/is', "\n\n### $1\n\n", $html );
		$html = preg_replace( '/<h3[^>]*>(.*?)<\/h3>/is', "\n\n#### $1\n\n", $html );
		$html = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "\n- $1", $html );
		$html = preg_replace( '/<\/p>/i', "\n\n", $html );
		$html = preg_replace( '/<br\s*\/?>/i', "\n", $html );

		$text = wp_strip_all_tags( (string) $html );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/\r\n|\r/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( (string) $text );
	}
}
