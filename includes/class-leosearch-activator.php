<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Activator {
	public static function activate(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$index_table = $wpdb->prefix . 'leosearch_index';
		$logs_table  = $wpdb->prefix . 'leosearch_query_logs';
		$events_table = $wpdb->prefix . 'leosearch_events';

			dbDelta( "CREATE TABLE {$index_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			product_type varchar(30) NOT NULL DEFAULT 'product',
			title text NOT NULL,
			sku varchar(100) NOT NULL DEFAULT '',
			description longtext NOT NULL,
			search_text longtext NOT NULL,
			price decimal(20,6) NULL,
			stock_status varchar(20) NOT NULL DEFAULT '',
			visibility varchar(20) NOT NULL DEFAULT '',
			language varchar(12) NOT NULL DEFAULT '',
			product_hash varchar(64) NOT NULL DEFAULT '',
			indexed_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY product_id (product_id),
			KEY sku (sku),
			KEY stock_status (stock_status),
			KEY language (language)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			query_text text NOT NULL,
			result_count int(11) unsigned NOT NULL DEFAULT 0,
			response_time_ms int(11) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY created_at (created_at)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$events_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_type varchar(30) NOT NULL,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			query_text text NOT NULL,
			source varchar(30) NOT NULL DEFAULT 'search',
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY event_type (event_type),
			KEY product_id (product_id),
			KEY created_at (created_at)
		) {$charset};" );

		add_option( 'leosearch_version', LEOSEARCH_VERSION );
		add_option( 'leosearch_installed_at', time(), '', false );
		add_option( 'leosearch_settings', array(
			'enabled'       => 'yes',
			'provider'      => 'openai',
			'logging'       => 'yes',
			'monthly_limit' => 100,
			'ai_model'      => 'gpt-4o-mini',
			'assistant_enabled' => 'yes',
			'assistant_name' => 'CartMuse',
			'welcome_message' => 'Hi! Tell me what you need and I’ll help you find the right product.',
			'assistant_position' => 'right',
			'search_width' => 360,
			'quick_question_1' => 'Show products under $50',
			'quick_question_2' => 'Only in-stock options',
			'quick_question_3' => 'Help me compare',
			'api_enabled' => 'no',
			'analytics_retention' => 90,
		) );
		add_option( 'leosearch_openai_api_key', '', '', false );
		add_option( 'leosearch_anthropic_api_key', '', '', false );
		add_option( 'leosearch_deepseek_api_key', '', '', false );
		add_option( 'leosearch_custom_api_key', '', '', false );
		add_option( 'leosearch_external_api_key', '', '', false );
	}
}
