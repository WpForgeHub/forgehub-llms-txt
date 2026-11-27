<?php
/**
 * Settings helper for ForgeHub LLMs.txt & AI Crawler Manager.
 *
 * @package ForgeHub_LLMs_Txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings manager.
 */
final class WPFH_LLM_Settings {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'wpfh_llm_settings';

	/**
	 * Managed AI crawlers for Pro robots.txt rules.
	 *
	 * @return array
	 */
	public static function get_managed_bots() {
		return array(
			'GPTBot'          => __( 'GPTBot (OpenAI)', 'forgehub-llms-txt' ),
			'ClaudeBot'       => __( 'ClaudeBot (Anthropic)', 'forgehub-llms-txt' ),
			'PerplexityBot'   => __( 'PerplexityBot (Perplexity AI)', 'forgehub-llms-txt' ),
			'Google-Extended' => __( 'Google-Extended (Google Gemini / Vertex AI)', 'forgehub-llms-txt' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'enabled'            => 1,
			'custom_description' => '',
			'post_limit'         => 20,
			'include_excerpts'   => 1,
			'include_pages'      => 0,
			// Pro settings.
			'bot_rules'          => array(
				'GPTBot'          => 'allow',
				'ClaudeBot'       => 'allow',
				'PerplexityBot'   => 'allow',
				'Google-Extended' => 'allow',
			),
			'enable_llms_full'   => 1,
			'full_categories'    => array(),
			'full_include_woo'   => 1,
			'full_max_items'     => 50,
			'track_bot_hits'     => 1,
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$defaults = self::get_defaults();
		$merged   = wp_parse_args( $saved, $defaults );

		if ( ! isset( $merged['bot_rules'] ) || ! is_array( $merged['bot_rules'] ) ) {
			$merged['bot_rules'] = $defaults['bot_rules'];
		} else {
			$merged['bot_rules'] = wp_parse_args( $merged['bot_rules'], $defaults['bot_rules'] );
		}

		if ( ! isset( $merged['full_categories'] ) || ! is_array( $merged['full_categories'] ) ) {
			$merged['full_categories'] = array();
		}

		return $merged;
	}

	/**
	 * Sanitize incoming settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get();
		$is_pro  = wpfh_llm_is_pro();
		$max_lim = $is_pro ? 100 : WPFH_LLM_FREE_POST_LIMIT;

		$clean = array(
			'enabled'            => ! empty( $input['enabled'] ) ? 1 : 0,
			'custom_description' => isset( $input['custom_description'] ) ? sanitize_textarea_field( (string) $input['custom_description'] ) : '',
			'post_limit'         => isset( $input['post_limit'] ) ? max( 1, min( $max_lim, absint( $input['post_limit'] ) ) ) : 20,
			'include_excerpts'   => ! empty( $input['include_excerpts'] ) ? 1 : 0,
			'include_pages'      => ! empty( $input['include_pages'] ) ? 1 : 0,
			'bot_rules'          => $current['bot_rules'],
			'enable_llms_full'   => (int) $current['enable_llms_full'],
			'full_categories'    => $current['full_categories'],
			'full_include_woo'   => (int) $current['full_include_woo'],
			'full_max_items'     => (int) $current['full_max_items'],
			'track_bot_hits'     => (int) $current['track_bot_hits'],
		);

		if ( $is_pro ) {
			$allowed_actions = array( 'default', 'allow', 'disallow' );
			$raw_rules       = isset( $input['bot_rules'] ) && is_array( $input['bot_rules'] ) ? $input['bot_rules'] : array();
			$bot_rules       = array();
			foreach ( array_keys( self::get_managed_bots() ) as $bot ) {
				$val               = isset( $raw_rules[ $bot ] ) ? sanitize_key( (string) $raw_rules[ $bot ] ) : 'default';
				$bot_rules[ $bot ] = in_array( $val, $allowed_actions, true ) ? $val : 'default';
			}
			$clean['bot_rules']        = $bot_rules;
			$clean['enable_llms_full'] = ! empty( $input['enable_llms_full'] ) ? 1 : 0;
			$clean['full_include_woo'] = ! empty( $input['full_include_woo'] ) ? 1 : 0;
			$clean['full_max_items']   = isset( $input['full_max_items'] ) ? max( 5, min( 200, absint( $input['full_max_items'] ) ) ) : 50;
			$clean['track_bot_hits']   = ! empty( $input['track_bot_hits'] ) ? 1 : 0;

			$raw_cats = isset( $input['full_categories'] ) && is_array( $input['full_categories'] ) ? $input['full_categories'] : array();
			$clean['full_categories'] = array_values( array_unique( array_filter( array_map( 'absint', $raw_cats ) ) ) );
		}

		delete_transient( 'wpfh_llm_cache_llms_txt' );
		delete_transient( 'wpfh_llm_cache_llms_full_txt' );

		if ( class_exists( 'WPFH_Review_Nudge' ) ) {
			WPFH_Review_Nudge::track_success( 'wpfh_llm' );
		}

		return $clean;
	}
}
