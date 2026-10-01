<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Providers {
	public static function request( string $provider, string $model, string $prompt, array $schema, string $instructions = '' ) {
		$key = self::key( $provider );
		if ( '' === $key ) {
			return new WP_Error( 'leosearch_missing_key', __( 'The selected AI provider is not configured.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
		}
		if ( 'anthropic' === $provider ) {
			return self::anthropic( $key, $model, $prompt, $schema, $instructions );
		}
		if ( 'openai' === $provider ) {
			return self::openai( $key, $model, $prompt, $schema, $instructions );
		}
		return self::compatible( $provider, $key, $model, $prompt, $schema, $instructions );
	}

	public static function configured( string $provider ): bool { return '' !== self::key( $provider ); }

	private static function instructions(): string {
		return 'Return JSON only. Extract shopping intent. Never invent products, prices, brands, attributes, medical claims, or store facts. Use null prices unless explicitly requested. Required keys: search_query string, keywords string array, min_price number or null, max_price number or null, in_stock_only boolean, sort relevance|price_asc|price_desc, is_product_search boolean.';
	}

	private static function openai( string $key, string $model, string $prompt, array $schema, string $instructions ) {
		$response = self::post( self::endpoint( 'openai' ), array(
			'Authorization' => 'Bearer ' . $key,
		), array(
			'model' => $model,
			'instructions' => $instructions ?: self::instructions(),
			'input' => $prompt,
			'text' => array( 'format' => array( 'type' => 'json_schema', 'name' => 'shopping_intent', 'strict' => true, 'schema' => $schema ) ),
			'max_output_tokens' => 300,
		) );
		if ( is_wp_error( $response ) ) { return $response; }
		$text = '';
		foreach ( $response['output'] ?? array() as $item ) {
			foreach ( $item['content'] ?? array() as $content ) {
				if ( 'output_text' === ( $content['type'] ?? '' ) ) { $text .= $content['text'] ?? ''; }
			}
		}
		return self::decode( $text );
	}

	private static function anthropic( string $key, string $model, string $prompt, array $schema, string $instructions ) {
		$response = self::post( self::endpoint( 'anthropic' ), array(
			'x-api-key' => $key,
			'anthropic-version' => '2023-06-01',
		), array(
			'model' => $model,
			'max_tokens' => 300,
			'system' => $instructions ?: self::instructions(),
			'messages' => array( array( 'role' => 'user', 'content' => $prompt ) ),
			'tools' => array( array( 'name' => 'shopping_intent', 'description' => 'Extract the shopper search intent.', 'input_schema' => $schema ) ),
			'tool_choice' => array( 'type' => 'tool', 'name' => 'shopping_intent' ),
		) );
		if ( is_wp_error( $response ) ) { return $response; }
		foreach ( $response['content'] ?? array() as $content ) {
			if ( 'tool_use' === ( $content['type'] ?? '' ) && 'shopping_intent' === ( $content['name'] ?? '' ) ) {
				return is_array( $content['input'] ?? null ) ? $content['input'] : new WP_Error( 'leosearch_invalid_ai', __( 'Invalid AI response.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
			}
		}
		return new WP_Error( 'leosearch_invalid_ai', __( 'Invalid AI response.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
	}

	private static function compatible( string $provider, string $key, string $model, string $prompt, array $schema, string $instructions ) {
		$settings = get_option( 'leosearch_settings', array() );
		$url = 'deepseek' === $provider ? self::endpoint( 'deepseek' ) : esc_url_raw( $settings['custom_endpoint'] ?? '' );
		if ( ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new WP_Error( 'leosearch_invalid_endpoint', __( 'The custom AI endpoint must be a valid HTTPS URL.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
		}
		$response = self::post( $url, array( 'Authorization' => 'Bearer ' . $key ), array(
			'model' => $model,
			'messages' => array(
				array( 'role' => 'system', 'content' => ( $instructions ?: self::instructions() ) . "\nReturn JSON matching this schema: " . wp_json_encode( $schema ) ),
				array( 'role' => 'user', 'content' => $prompt ),
			),
			'response_format' => array( 'type' => 'json_object' ),
			'max_tokens' => 300,
			'temperature' => 0,
		) );
		if ( is_wp_error( $response ) ) { return $response; }
		return self::decode( $response['choices'][0]['message']['content'] ?? '' );
	}

	private static function post( string $url, array $headers, array $body ) {
		$response = wp_safe_remote_post( $url, array(
			'timeout' => 20,
			'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
			'body' => wp_json_encode( $body ),
		) );
		if ( is_wp_error( $response ) ) { return new WP_Error( 'leosearch_ai_connection', __( 'AI service is temporarily unavailable.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); }
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( wp_remote_retrieve_response_code( $response ) >= 300 || ! is_array( $data ) ) {
			return new WP_Error( 'leosearch_ai_api', __( 'AI request failed.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
		}
		return $data;
	}

	private static function endpoint( string $provider ): string {
		$hosts = array(
			'openai'    => array( 'api', 'openai', 'com', '/v1/responses' ),
			'anthropic' => array( 'api', 'anthropic', 'com', '/v1/messages' ),
			'deepseek'  => array( 'api', 'deepseek', 'com', '/chat/completions' ),
		);
		$parts = $hosts[ $provider ] ?? $hosts['openai'];
		return 'https://' . $parts[0] . '.' . $parts[1] . '.' . $parts[2] . $parts[3];
	}

	private static function decode( string $text ) {
		$data = json_decode( trim( $text ), true );
		return is_array( $data ) ? $data : new WP_Error( 'leosearch_invalid_ai', __( 'Invalid AI response.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
	}

	private static function key( string $provider ): string {
		$constants = array( 'openai' => 'LEOSEARCH_OPENAI_API_KEY', 'anthropic' => 'LEOSEARCH_ANTHROPIC_API_KEY', 'deepseek' => 'LEOSEARCH_DEEPSEEK_API_KEY', 'custom' => 'LEOSEARCH_CUSTOM_API_KEY' );
		if ( isset( $constants[ $provider ] ) && defined( $constants[ $provider ] ) ) { return trim( (string) constant( $constants[ $provider ] ) ); }
		return trim( (string) get_option( 'leosearch_' . $provider . '_api_key', '' ) );
	}
}
