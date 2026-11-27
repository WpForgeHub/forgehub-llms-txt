<?php
/**
 * Uninstall cleanup for ForgeHub LLMs.txt & AI Crawler Manager.
 *
 * @package ForgeHub_LLMs_Txt
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_llm_settings' );
delete_option( 'wpfh_llm_bot_hits' );
delete_option( 'wpfh_llm_review_nudge' );
delete_transient( 'wpfh_llm_cache_llms_txt' );
delete_transient( 'wpfh_llm_cache_llms_full_txt' );
