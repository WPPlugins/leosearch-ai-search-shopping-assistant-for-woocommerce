<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Data is preserved by default. Set this constant in wp-config.php for complete removal.
if ( ! defined( 'LEOSEARCH_REMOVE_DATA' ) || true !== LEOSEARCH_REMOVE_DATA ) {
	return;
}

global $wpdb;
wp_clear_scheduled_hook( 'leosearch_daily_cleanup' );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}leosearch_index" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}leosearch_query_logs" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}leosearch_events" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'leosearch_version' );
delete_option( 'leosearch_settings' );
delete_option( 'leosearch_openai_api_key' );
delete_option( 'leosearch_anthropic_api_key' );
delete_option( 'leosearch_deepseek_api_key' );
delete_option( 'leosearch_custom_api_key' );
delete_option( 'leosearch_external_api_key' );
delete_option( 'leosearch_installed_at' );
delete_option( 'leosearch_review_remind_at' );
delete_option( 'leosearch_review_dismissed' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'leosearch_usage_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
