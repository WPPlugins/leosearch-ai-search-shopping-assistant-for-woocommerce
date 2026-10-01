<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_AI {

	public static function search( string $query, int $limit = 12, bool $bypass_cache = false ): array {
		$query = trim( sanitize_text_field( $query ) );
		if ( strlen( $query ) < 2 ) {
			return array( 'mode' => 'fallback', 'intent' => array(), 'products' => array() );
		}
		$settings = get_option( 'leosearch_settings', array() );
		$cache_key = 'leosearch_ai_' . md5( LEOSEARCH_VERSION . '|' . get_locale() . '|' . ( $settings['provider'] ?? 'openai' ) . '|' . ( $settings['ai_model'] ?? '' ) . '|' . $query . '|' . $limit );
		$cached = $bypass_cache ? false : get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			$cached['cached'] = true;
			return $cached;
		}
		$hard_filters = self::extract_hard_filters( $query );
		if ( ! self::available() || ! self::within_limit() ) {
			return self::fallback( $query, $limit, $hard_filters );
		}
		$intent = self::extract_intent( $query );
		if ( is_wp_error( $intent ) ) {
			$result = self::fallback( $query, $limit, $hard_filters );
			$result['error'] = __( 'AI search was unavailable, so standard search was used.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
			return $result;
		}
		self::increment_usage();
		foreach ( $hard_filters as $key => $value ) { $intent[ $key ] = $value; }
		$keywords = implode( ' ', array_filter( array_merge( array( $intent['search_query'] ), $intent['keywords'] ) ) );
		$result = array(
			'mode' => 'ai',
			'intent' => $intent,
			'products' => LeoSearch_Search::query_with_filters( $keywords ?: $query, $limit, $intent ),
			'cached' => false,
		);
		if ( ! $bypass_cache ) { set_transient( $cache_key, $result, HOUR_IN_SECONDS ); }
		return $result;
	}

	public static function available(): bool {
		$settings = get_option( 'leosearch_settings', array() );
		return LeoSearch_Providers::configured( sanitize_key( $settings['provider'] ?? 'openai' ) );
	}
	public static function usage(): array {
		$key = 'leosearch_usage_' . gmdate( 'Ym' );
		return array( 'used' => (int) get_option( $key, 0 ), 'limit' => self::limit() );
	}
	public static function has_capacity( int $requests = 1 ): bool { $usage = self::usage(); return $usage['used'] + max( 1, $requests ) <= $usage['limit']; }
	public static function record_usage(): void { self::increment_usage(); }

	private static function extract_intent( string $query ) {
		$settings = get_option( 'leosearch_settings', array() );
		$schema = array(
			'type' => 'object',
			'properties' => array(
				'search_query' => array( 'type' => 'string', 'description' => 'Concise product search terms only.' ),
				'keywords' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'min_price' => array( 'type' => array( 'number', 'null' ) ),
				'max_price' => array( 'type' => array( 'number', 'null' ) ),
				'in_stock_only' => array( 'type' => 'boolean' ),
				'sort' => array( 'type' => 'string', 'enum' => array( 'relevance', 'price_asc', 'price_desc' ) ),
				'is_product_search' => array( 'type' => 'boolean' ),
			),
			'required' => array( 'search_query', 'keywords', 'min_price', 'max_price', 'in_stock_only', 'sort', 'is_product_search' ),
			'additionalProperties' => false,
		);
		$provider = sanitize_key( $settings['provider'] ?? 'openai' );
		$model = sanitize_text_field( $settings['ai_model'] ?? 'gpt-4o-mini' );
		$intent = LeoSearch_Providers::request( $provider, $model, $query, $schema );
		if ( is_wp_error( $intent ) ) { return $intent; }
		if ( ! is_array( $intent ) || ! isset( $intent['is_product_search'] ) ) {
			return new WP_Error( 'leosearch_ai_invalid', __( 'AI returned an invalid response.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
		}
		if ( ! $intent['is_product_search'] ) { $intent['search_query'] = $query; $intent['keywords'] = array(); }
		return self::sanitize_intent( $intent );
	}

	private static function sanitize_intent( array $intent ): array {
		return array(
			'search_query' => sanitize_text_field( $intent['search_query'] ?? '' ),
			'keywords' => array_slice( array_map( 'sanitize_text_field', (array) ( $intent['keywords'] ?? array() ) ), 0, 10 ),
			'min_price' => is_numeric( $intent['min_price'] ?? null ) ? max( 0, (float) $intent['min_price'] ) : null,
			'max_price' => is_numeric( $intent['max_price'] ?? null ) ? max( 0, (float) $intent['max_price'] ) : null,
			'in_stock_only' => ! empty( $intent['in_stock_only'] ),
			'sort' => in_array( $intent['sort'] ?? '', array( 'price_asc', 'price_desc' ), true ) ? $intent['sort'] : 'relevance',
			'is_product_search' => ! empty( $intent['is_product_search'] ),
		);
	}

	private static function fallback( string $query, int $limit, array $filters = array() ): array {
		return array( 'mode' => 'fallback', 'intent' => $filters, 'products' => LeoSearch_Search::query_with_filters( $query, $limit, $filters ), 'cached' => false );
	}
	public static function extract_hard_filters( string $query ): array {
		$filters = array();
		if ( preg_match_all( '/(?:under|below|less\s+than|up\s+to|maximum|max)\s*(?:of\s*)?(?:USD|\$|€|£)?\s*([0-9]+(?:[.,][0-9]+)?)/iu', $query, $matches ) ) { $filters['max_price'] = (float) str_replace( ',', '.', end( $matches[1] ) ); }
		if ( preg_match_all( '/(?:over|above|more\s+than|minimum|min|from)\s*(?:of\s*)?(?:USD|\$|€|£)?\s*([0-9]+(?:[.,][0-9]+)?)/iu', $query, $matches ) ) { $filters['min_price'] = (float) str_replace( ',', '.', end( $matches[1] ) ); }
		if ( preg_match( '/(?:in[ -]?stock|available\s+now|only\s+available)/iu', $query ) ) { $filters['in_stock_only'] = true; }
		return $filters;
	}
	private static function limit(): int {
		$settings = get_option( 'leosearch_settings', array() );
		return max( 1, (int) ( $settings['monthly_limit'] ?? 100 ) );
	}
	private static function within_limit(): bool { $usage = self::usage(); return $usage['used'] < $usage['limit']; }
	private static function increment_usage(): void {
		$key = 'leosearch_usage_' . gmdate( 'Ym' );
		update_option( $key, (int) get_option( $key, 0 ) + 1, false );
	}
}
