<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Analytics {
	public static function table(): string {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'leosearch_events' );
	}

	public static function logs_table(): string {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'leosearch_query_logs' );
	}

	public static function record( string $type, int $product_id, string $query, string $source = 'search' ): bool {
		$settings = get_option( 'leosearch_settings', array() );
		if ( 'yes' !== ( $settings['logging'] ?? 'yes' ) || ! in_array( $type, array( 'product_click', 'add_to_cart' ), true ) ) { return false; }
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = false !== $wpdb->insert( self::table(), array(
			'event_type' => $type,
			'product_id' => max( 0, $product_id ),
			'query_text' => substr( sanitize_text_field( $query ), 0, 250 ),
			'source' => in_array( $source, array( 'search', 'assistant' ), true ) ? $source : 'search',
			'created_at' => current_time( 'mysql', true ),
		), array( '%s', '%d', '%s', '%s', '%s' ) );
		wp_cache_delete( 'leosearch_analytics_summary_30', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
		return $result;
	}

	public static function cleanup(): void {
		global $wpdb;
		$retention = max( 7, min( 365, absint( get_option( 'leosearch_settings', array() )['analytics_retention'] ?? 90 ) ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * $retention );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::logs_table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		wp_cache_delete( 'leosearch_analytics_summary_30', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
	}

	public static function summary( int $days = 30 ): array {
		global $wpdb;
		$cache_key = 'leosearch_analytics_summary_' . max( 1, $days );
		$cached = wp_cache_get( $cache_key, 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
		if ( false !== $cached ) {
			return $cached;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * max( 1, $days ) );
		$logs = self::logs_table();
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', $logs, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$zero = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE result_count = 0 AND created_at >= %s', $logs, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$clicks = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE event_type = 'product_click' AND created_at >= %s", self::table(), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$carts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE event_type = 'add_to_cart' AND created_at >= %s", self::table(), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$top = $wpdb->get_results( $wpdb->prepare( 'SELECT query_text, COUNT(*) searches, MAX(result_count) result_count FROM %i WHERE created_at >= %s GROUP BY query_text ORDER BY searches DESC LIMIT 8', $logs, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$missed = $wpdb->get_results( $wpdb->prepare( 'SELECT query_text, COUNT(*) searches FROM %i WHERE result_count = 0 AND created_at >= %s GROUP BY query_text ORDER BY searches DESC LIMIT 8', $logs, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$summary = compact( 'total', 'zero', 'clicks', 'carts', 'top', 'missed' );
		wp_cache_set( $cache_key, $summary, 'leosearch-ai-search-shopping-assistant-for-woocommerce', 5 * MINUTE_IN_SECONDS );
		return $summary;
	}
}
