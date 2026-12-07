<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Search {
	public static function query( string $query, int $limit = 12 ): array {
		return self::query_with_filters( $query, $limit, array() );
	}

	public static function query_with_filters( string $query, int $limit = 12, array $filters = array() ): array {
		global $wpdb;
		$query = trim( sanitize_text_field( $query ) );
		if ( strlen( $query ) < 2 ) {
			return array();
		}
		if ( 0 === LeoSearch_Indexer::count() ) {
			return self::catalog_fallback( $query, $limit, $filters );
		}

		$started = microtime( true );
		$terms   = array_values( array_filter( preg_split( '/\s+/u', remove_accents( strtolower( $query ) ) ) ) );
		$where   = array();
		$where_params = array();
		$score_params = array();
		$score   = array();
		foreach ( array_slice( $terms, 0, 10 ) as $term ) {
			$like     = '%' . $wpdb->esc_like( $term ) . '%';
			$where[]  = 'search_text LIKE %s';
			$where_params[] = $like;
			$score[]  = '(CASE WHEN title LIKE %s THEN 5 ELSE 0 END + CASE WHEN sku = %s THEN 10 ELSE 0 END + CASE WHEN search_text LIKE %s THEN 1 ELSE 0 END)';
			array_push( $score_params, $like, $term, $like );
		}

		$filter_sql = '';
		$filter_params = array();
		if ( isset( $filters['min_price'] ) && null !== $filters['min_price'] ) {
			$filter_sql .= ' AND price >= %f';
			$filter_params[] = (float) $filters['min_price'];
		}
		if ( isset( $filters['max_price'] ) && null !== $filters['max_price'] ) {
			$filter_sql .= ' AND price <= %f';
			$filter_params[] = (float) $filters['max_price'];
		}
		if ( ! empty( $filters['in_stock_only'] ) ) {
			$filter_sql .= " AND stock_status = 'instock'";
		}
		$settings = get_option( 'leosearch_settings', array() );
		$excluded = self::id_list( (string) ( $settings['excluded_product_ids'] ?? '' ) );
		if ( $excluded ) { $filter_sql .= ' AND product_id NOT IN (' . implode( ',', $excluded ) . ')'; }
		$language = self::current_language();
		if ( $language ) { $filter_sql .= ' AND (language = %s OR language = \'\')'; $filter_params[] = $language; }
		$order = 'relevance DESC, title ASC';
		if ( 'price_asc' === ( $filters['sort'] ?? '' ) ) { $order = 'price ASC, relevance DESC'; }
		if ( 'price_desc' === ( $filters['sort'] ?? '' ) ) { $order = 'price DESC, relevance DESC'; }
		$limit = min( 50, max( 1, $limit ) );
		$params = array_merge( $score_params, $where_params, $filter_params, array( min( 200, $limit * 4 ) ) );
		$sql = 'SELECT product_id, title, sku, price, stock_status, (' . implode( ' + ', $score ) . ') AS relevance FROM ' . LeoSearch_Indexer::table() . ' WHERE visibility <> \'hidden\' AND (' . implode( ' OR ', $where ) . ')' . $filter_sql . ' ORDER BY ' . $order . ' LIMIT %d';
		$cache_key = 'leosearch_query_' . md5( wp_json_encode( array( $query, $limit, $filters, self::current_language() ) ) );
		$rows = wp_cache_get( $cache_key, 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
		if ( false === $rows ) {
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			wp_cache_set( $cache_key, $rows, 'leosearch-ai-search-shopping-assistant-for-woocommerce', 5 * MINUTE_IN_SECONDS );
		}
		$unique = array();
		foreach ( $rows as $row ) {
			$product = wc_get_product( (int) $row['product_id'] );
			if ( ! $product ) { continue; }
			if ( $product->is_type( 'variation' ) ) { $product = wc_get_product( $product->get_parent_id() ); }
			if ( ! $product || isset( $unique[ $product->get_id() ] ) ) { continue; }
			$price = $product->get_price();
			if ( isset( $filters['max_price'] ) && null !== $filters['max_price'] && ( '' === $price || (float) $price > (float) $filters['max_price'] ) ) { continue; }
			if ( isset( $filters['min_price'] ) && null !== $filters['min_price'] && ( '' === $price || (float) $price < (float) $filters['min_price'] ) ) { continue; }
			$row['product_id'] = $product->get_id();
			$row['price'] = $price;
			$unique[ $product->get_id() ] = $row;
			if ( count( $unique ) >= $limit ) { break; }
		}
		$rows = array_values( $unique );
		$pinned = self::id_list( (string) ( $settings['pinned_product_ids'] ?? '' ) );
		if ( $pinned ) { usort( $rows, fn( $a, $b ) => ( array_search( (int) $a['product_id'], $pinned, true ) === false ? PHP_INT_MAX : array_search( (int) $a['product_id'], $pinned, true ) ) <=> ( array_search( (int) $b['product_id'], $pinned, true ) === false ? PHP_INT_MAX : array_search( (int) $b['product_id'], $pinned, true ) ) ); }

		self::log( $query, count( $rows ), (int) round( ( microtime( true ) - $started ) * 1000 ) );
		return $rows ?: self::catalog_fallback( $query, $limit, $filters );
	}

	private static function catalog_fallback( string $query, int $limit, array $filters ): array {
		$settings = get_option( 'leosearch_settings', array() );
		$excluded = self::id_list( (string) ( $settings['excluded_product_ids'] ?? '' ) );
		$terms = preg_split( '/[^\p{L}\p{N}]+/u', strtolower( remove_accents( $query ) ) );
		$stop = array( 'show', 'products', 'product', 'for', 'the', 'me', 'send', 'ideas', 'please', 'under', 'below', 'only', 'options', 'in', 'stock', 'user', 'assistant' );
		$terms = array_values( array_filter( $terms, fn( $term ) => strlen( $term ) > 2 && ! in_array( $term, $stop, true ) && ! is_numeric( $term ) ) );
		if ( preg_match( '/christmas|gifts?|holiday|noel/i', $query ) ) {
			$terms = array( 'gift', 'christmas', 'coffret' );
		}
		$ids = array();
		foreach ( array_slice( array_unique( $terms ), 0, 8 ) as $term ) {
			$matches = new WP_Query( array(
				'post_type' => 'product',
				'post_status' => 'publish',
				's' => $term,
				'posts_per_page' => 50,
				'fields' => 'ids',
				'no_found_rows' => true,
				'suppress_filters' => false,
			) );
			$ids = array_merge( $ids, $matches->posts );
		}
		if ( ! $terms && $filters ) {
			$ids = wc_get_products( array( 'status' => 'publish', 'limit' => 100, 'return' => 'ids' ) );
		}
		$rows = array();
		foreach ( array_unique( $ids ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! $product->is_visible() || in_array( (int) $id, $excluded, true ) ) { continue; }
			$price = $product->get_price();
			if ( isset( $filters['max_price'] ) && ( '' === $price || (float) $price > (float) $filters['max_price'] ) ) { continue; }
			if ( isset( $filters['min_price'] ) && ( '' === $price || (float) $price < (float) $filters['min_price'] ) ) { continue; }
			if ( ! empty( $filters['in_stock_only'] ) && ! $product->is_in_stock() ) { continue; }
			$rows[] = array( 'product_id' => (int) $id, 'price' => $price, 'title' => $product->get_name() );
		}
		if ( in_array( $filters['sort'] ?? '', array( 'price_asc', 'price_desc' ), true ) ) {
			$direction = 'price_desc' === $filters['sort'] ? -1 : 1;
			usort( $rows, fn( $a, $b ) => $direction * ( (float) $a['price'] <=> (float) $b['price'] ) );
		}
		return array_slice( $rows, 0, min( 50, max( 1, $limit ) ) );
	}

	public static function decorate( array $rows ): array {
		$products = array();
		foreach ( $rows as $row ) {
			$product = wc_get_product( (int) $row['product_id'] );
			if ( ! $product || ! $product->is_visible() ) { continue; }
			$products[] = array(
				'id' => $product->get_id(),
				'title' => $product->get_name(),
				'url' => $product->get_permalink(),
				'image' => wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ),
				'price' => self::plain_price( $product ),
				'stock_status' => $product->get_stock_status(),
				'sku' => $product->get_sku(),
				'can_add_to_cart' => $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock(),
				'add_to_cart_endpoint' => WC_AJAX::get_endpoint( 'add_to_cart' ),
			);
		}
		return $products;
	}

	private static function plain_price( WC_Product $product ): string {
		$price = wp_strip_all_tags( $product->get_price_html() );
		for ( $i = 0; $i < 2; $i++ ) { $price = html_entity_decode( $price, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ?: 'UTF-8' ); }
		return trim( preg_replace( '/\x{00A0}+/u', ' ', $price ) );
	}

	private static function log( string $query, int $count, int $milliseconds ): void {
		$settings = get_option( 'leosearch_settings', array() );
		if ( 'yes' !== ( $settings['logging'] ?? 'yes' ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert( LeoSearch_Analytics::logs_table(), array(
			'query_text'       => $query,
			'result_count'     => $count,
			'response_time_ms' => $milliseconds,
			'created_at'       => current_time( 'mysql', true ),
		), array( '%s', '%d', '%d', '%s' ) );
		wp_cache_delete( 'leosearch_analytics_summary_30', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
	}

	private static function id_list( string $value ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $value ) ) ) ) );
	}

	private static function current_language(): string {
		if ( function_exists( 'pll_current_language' ) ) { return sanitize_key( (string) pll_current_language( 'slug' ) ); }
		return sanitize_key( (string) apply_filters( 'wpml_current_language', '' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}
}
