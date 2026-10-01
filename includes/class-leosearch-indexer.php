<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Indexer {
	public static function table(): string {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'leosearch_index' );
	}

	public static function product_ids( int $page = 1, int $limit = 50 ): array {
		return get_posts( array(
			'post_type'              => array( 'product', 'product_variation' ),
			'post_status'            => array( 'publish', 'private' ),
			'fields'                 => 'ids',
			'posts_per_page'         => min( 200, max( 1, $limit ) ),
			'paged'                  => max( 1, $page ),
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		) );
	}

	public static function index_product( int $product_id ): bool {
		global $wpdb;
		$product = wc_get_product( $product_id );
		if ( ! $product || ! in_array( $product->get_status(), array( 'publish', 'private' ), true ) ) {
			self::delete_product( $product_id );
			return false;
		}

		$terms = array();
		foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
			$names = wp_get_post_terms( $product_id, $taxonomy, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $names ) ) {
				$terms = array_merge( $terms, $names );
			}
		}

		$attributes = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( is_object( $attribute ) && method_exists( $attribute, 'is_taxonomy' ) && $attribute->is_taxonomy() ) {
				$names = wc_get_product_terms( $product_id, $attribute->get_name(), array( 'fields' => 'names' ) );
				$attributes = array_merge( $attributes, is_wp_error( $names ) ? array() : $names );
			} elseif ( is_object( $attribute ) && method_exists( $attribute, 'get_options' ) ) {
				$attributes = array_merge( $attributes, $attribute->get_options() );
			} elseif ( is_scalar( $attribute ) ) {
				$attributes[] = (string) $attribute;
			}
		}

		$title       = $product->get_name();
		$description = wp_strip_all_tags( $product->get_short_description() . ' ' . $product->get_description() );
		$search_text = implode( ' ', array_filter( array( $title, $product->get_sku(), $description, implode( ' ', $terms ), implode( ' ', $attributes ) ) ) );
		$data = array(
			'product_id'   => $product_id,
			'product_type' => $product->get_type(),
			'title'        => $title,
			'sku'          => $product->get_sku(),
			'description'  => $description,
			'search_text'  => self::normalize( $search_text ),
			'price'        => '' === $product->get_price() ? null : $product->get_price(),
			'stock_status' => $product->get_stock_status(),
			'visibility'   => $product->get_catalog_visibility(),
			'language'     => self::product_language( $product_id ),
			'product_hash' => hash( 'sha256', $search_text . '|' . $product->get_price() . '|' . $product->get_stock_status() ),
			'indexed_at'   => current_time( 'mysql', true ),
		);

		$result = false !== $wpdb->replace( self::table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		wp_cache_delete( 'leosearch_index_count', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
		return $result;
	}

	public static function delete_product( int $product_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'product_id' => $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		wp_cache_delete( 'leosearch_index_count', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
	}

	public static function count(): int {
		global $wpdb;
		$count = wp_cache_get( 'leosearch_index_count', 'leosearch-ai-search-shopping-assistant-for-woocommerce' );
		if ( false === $count ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( 'leosearch_index_count', $count, 'leosearch-ai-search-shopping-assistant-for-woocommerce', 5 * MINUTE_IN_SECONDS );
		}
		return (int) $count;
	}

	private static function normalize( string $text ): string {
		$text = remove_accents( wp_strip_all_tags( $text ) );
		$text = strtolower( preg_replace( '/[^\p{L}\p{N}\s\-]/u', ' ', $text ) );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function product_language( int $product_id ): string {
		if ( function_exists( 'pll_get_post_language' ) ) { return sanitize_key( (string) pll_get_post_language( $product_id, 'slug' ) ); }
		$details = apply_filters( 'wpml_post_language_details', null, $product_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return sanitize_key( is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '' );
	}
}
