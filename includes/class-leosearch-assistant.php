<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Assistant {
	public static function respond( string $message, array $history = array() ): array {
		$message = trim( sanitize_text_field( $message ) );
		$history = self::sanitize_history( $history );
		$transcript = implode( "\n", array_map( fn( $item ) => strtoupper( $item['role'] ) . ': ' . $item['content'], $history ) );
		$search_prompt = trim( $transcript . "\nUSER: " . $message );

		if ( ! LeoSearch_AI::available() || ! LeoSearch_AI::has_capacity( 2 ) ) {
			return self::fallback( $message );
		}
		$search = LeoSearch_AI::search( $search_prompt, 8, true );
		$candidates = $search['products'] ?? array();
		if ( ! $candidates ) { return self::fallback( $message ); }

		$catalog = array();
		$allowed = array();
		foreach ( $candidates as $row ) {
			$product = wc_get_product( (int) $row['product_id'] );
			if ( ! $product || ! $product->is_visible() ) { continue; }
			$allowed[] = $product->get_id();
			$catalog[] = array( 'id' => $product->get_id(), 'name' => $product->get_name(), 'price' => $product->get_price(), 'stock' => $product->get_stock_status(), 'summary' => wp_trim_words( wp_strip_all_tags( $product->get_short_description() . ' ' . $product->get_description() ), 100 ) );
		}
		if ( ! $catalog ) { return self::fallback( $message ); }

		$schema = array(
			'type' => 'object',
			'properties' => array(
				'message' => array( 'type' => 'string' ),
				'recommended_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
				'comparisons' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'product_id' => array( 'type' => 'integer' ), 'highlight' => array( 'type' => 'string' ) ), 'required' => array( 'product_id', 'highlight' ), 'additionalProperties' => false ) ),
			),
			'required' => array( 'message', 'recommended_ids', 'comparisons' ),
			'additionalProperties' => false,
		);
		$settings = get_option( 'leosearch_settings', array() );
		$instructions = 'You are a concise shopping assistant for this store. Use only the supplied catalog. Recommend only listed numeric IDs. Never invent products, prices, features, discounts, stock, guarantees, or medical claims. Ask one useful clarification when the request is unclear. Keep the message under 70 words. Add comparison highlights only when comparison is requested.';
		$instructions .= ' Write plain text only, with short numbered steps when useful. Never show database IDs, ID labels, Markdown asterisks or internal metadata in the message. For a routine request, recommend up to four complementary individual catalog products in application order, explicitly naming each product and its supported role. Avoid offering multiple complete routine kits as if they were steps to buy together. Use a kit only as an alternative and explain that it is an alternative. Do not invent usage instructions or product suitability. If the catalog lacks enough information, explain the gap and ask one relevant question. Put recommended_ids in exactly the order mentioned in the message.';
		if ( ! empty( $settings['assistant_instructions'] ) ) { $instructions .= ' Merchant preferences: ' . sanitize_textarea_field( $settings['assistant_instructions'] ); }
		$instructions .= ' Presentation: use a polished, professional and courteous tone, without exclamation marks or casual filler. Start with one short introductory sentence, then a blank line. Put every recommendation on a separate line prefixed with "- ", naming the product followed by a concise catalog-supported reason. For a routine use numbered steps, each on its own line. Separate any closing clarification from the list with a blank line. Never put a whole list in a single paragraph. Do not include IDs.';
		$prompt = "CONVERSATION:\n" . $search_prompt . "\n\nALLOWED CATALOG:\n" . wp_json_encode( $catalog );
		$instructions .= ' Be brief: maximum 55 words total, one introductory line of at most 6 words, then 3 or 4 short bullets when enough suitable products exist. Each bullet: product name and at most 5 words explaining its role. No closing sales paragraph, repeated benefits or generic skincare advice.';
		$response = LeoSearch_Providers::request( sanitize_key( $settings['provider'] ?? 'openai' ), sanitize_text_field( $settings['ai_model'] ?? 'gpt-4o-mini' ), $prompt, $schema, $instructions );
		if ( is_wp_error( $response ) ) { return self::from_candidates( $candidates ); }
		LeoSearch_AI::record_usage();

		$ids = array_values( array_intersect( $allowed, array_map( 'absint', (array) ( $response['recommended_ids'] ?? array() ) ) ) );
		if ( ! $ids ) { $ids = array_slice( $allowed, 0, 4 ); }
		$ids = array_slice( array_values( array_unique( $ids ) ), 0, 4 );
		$selected = array();
		foreach ( array_unique( $ids ) as $id ) {
			foreach ( $candidates as $row ) {
				if ( (int) $row['product_id'] === $id ) { $selected[] = $row; break; }
			}
		}
		$comparisons = array();
		foreach ( (array) ( $response['comparisons'] ?? array() ) as $comparison ) {
			$id = absint( $comparison['product_id'] ?? 0 );
			if ( in_array( $id, $ids, true ) ) { $comparisons[ $id ] = sanitize_text_field( $comparison['highlight'] ?? '' ); }
		}
		return array( 'mode' => 'ai', 'message' => sanitize_textarea_field( $response['message'] ?? '' ), 'products' => LeoSearch_Search::decorate( $selected ), 'comparisons' => $comparisons );
	}

	private static function sanitize_history( array $history ): array {
		$clean = array();
		foreach ( array_slice( $history, -6 ) as $item ) {
			$role = in_array( $item['role'] ?? '', array( 'user', 'assistant' ), true ) ? $item['role'] : '';
			$content = substr( sanitize_text_field( $item['content'] ?? '' ), 0, 500 );
			if ( $role && $content ) { $clean[] = compact( 'role', 'content' ); }
		}
		return $clean;
	}

	private static function fallback( string $message ): array {
		return self::from_candidates( LeoSearch_Search::query_with_filters( $message, 6, LeoSearch_AI::extract_hard_filters( $message ) ) );
	}
	private static function from_candidates( array $rows ): array {
		$rows = array_slice( $rows, 0, 4 );
		return array( 'mode' => 'fallback', 'message' => $rows ? __( 'Here are the closest products I found. Tell me your budget or preferences to narrow them down.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) : __( 'I could not find a close match. Try describing the product, budget, brand, or intended use.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'products' => LeoSearch_Search::decorate( $rows ), 'comparisons' => array() );
	}
}
