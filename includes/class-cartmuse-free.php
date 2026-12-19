<?php
/**
 * Free product search. No AI, licensing, tracking or external requests.
 *
 * @package CartMuseFree
 */
defined( 'ABSPATH' ) || exit;

final class CartMuse_Free {
	const SLUG = 'leosearch-ai-search-shopping-assistant-for-woocommerce';
	const OPTION = 'cartmuse_free_settings';
	private static string $screen = '';
	private static int $instance = 0;

	public static function boot(): void {
		if ( class_exists( 'LeoSearch_Plugin', false ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'pro_notice' ) );
			return;
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
			return;
		}
		add_action( 'init', array( __CLASS__, 'migrate' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'get_search_form', array( __CLASS__, 'replace_native' ), 20 );
		add_action( 'init', array( __CLASS__, 'block' ) );
		foreach ( array( 'cartmuse', 'leosearch', self::SLUG ) as $shortcode ) {
			add_shortcode( $shortcode, array( __CLASS__, 'render' ) );
		}
	}

	public static function compatibility(): void {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CARTMUSE_FREE_FILE, true );
		}
	}

	public static function stop_legacy_jobs(): void {
		foreach ( array( 'leosearch_daily_cleanup', 'cartmuse_intelligence_daily', 'cartmuse_assessment_batch', 'cartmuse_licence_refresh' ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'cartmuse_assessment_batch', null, 'cartmuse-intelligence' );
		}
	}

	public static function migrate(): void {
		if ( CARTMUSE_FREE_VERSION !== get_option( 'cartmuse_free_version' ) ) {
			self::stop_legacy_jobs();
			update_option( 'cartmuse_free_version', CARTMUSE_FREE_VERSION, false );
		}
	}

	public static function dependency_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'CartMuse requires WooCommerce to be active.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</p></div>';
		}
	}

	public static function pro_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'CartMuse Pro is already active. Deactivate CartMuse Free to avoid duplicate installations. Your Pro configuration is unchanged.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</p></div>';
		}
	}

	public static function settings(): array {
		$old = (array) get_option( 'leosearch_settings', array() );
		$defaults = array(
			'enabled' => $old['enabled'] ?? 'yes', 'placeholder' => $old['placeholder'] ?? __( 'Search products...', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'limit' => 6, 'accent' => $old['search_button_bg'] ?? '#202124',
			'height' => $old['search_height'] ?? 48, 'font_size' => $old['search_font_size'] ?? 16,
			'replace_native' => $old['replace_native'] ?? 'no', 'native_width' => $old['search_width'] ?? 360,
		);
		$saved = (array) get_option( self::OPTION, array() );
		return self::sanitize( array_merge( $defaults, $saved ) );
	}

	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		return array(
			'enabled' => in_array( $input['enabled'] ?? '', array( 'yes', '1', 1 ), true ) ? 'yes' : 'no',
			'placeholder' => mb_substr( sanitize_text_field( $input['placeholder'] ?? '' ), 0, 100 ),
			'limit' => max( 1, min( 8, absint( $input['limit'] ?? 6 ) ) ),
			'accent' => sanitize_hex_color( $input['accent'] ?? '' ) ?: '#202124',
			'height' => max( 40, min( 72, absint( $input['height'] ?? 48 ) ) ),
			'font_size' => max( 12, min( 22, absint( $input['font_size'] ?? 16 ) ) ),
			'replace_native' => in_array( $input['replace_native'] ?? '', array( 'yes', '1', 1 ), true ) ? 'yes' : 'no',
			'native_width' => max( 220, min( 800, absint( $input['native_width'] ?? 360 ) ) ),
		);
	}

	public static function register_settings(): void {
		register_setting( 'cartmuse_free', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function menu(): void {
		self::$screen = add_menu_page( 'CartMuse', 'CartMuse', 'manage_options', self::SLUG, array( __CLASS__, 'admin' ), 'dashicons-search', 56 );
	}

	public static function admin_assets( string $hook ): void {
		if ( self::$screen === $hook ) {
			wp_enqueue_style( 'cartmuse-free-admin', CARTMUSE_FREE_URL . 'assets/admin.css', array(), CARTMUSE_FREE_VERSION );
		}
	}

	public static function footer( string $text ): string {
		$screen = get_current_screen();
		return $screen && self::$screen === $screen->id ? 'Made by <a href="https://iconotick.com" target="_blank" rel="noopener noreferrer">iconotick.com</a>' : $text;
	}

	public static function admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s = self::settings();
		?>
		<div class="wrap cartmuse-free-admin">
			<header><div><h1>CartMuse <small><?php esc_html_e( 'Free', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></h1><p><?php esc_html_e( 'Product search for WooCommerce. By Iconotick AI Solutions.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><a class="button" href="https://socially.iconotick.com/plugins.php" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Explore Pro', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></a></header>
			<?php settings_errors(); ?>
			<p><?php esc_html_e( 'Add the CartMuse Product Search block or the shortcode to your page:', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?> <code>[cartmuse]</code></p>
			<form action="options.php" method="post">
				<?php settings_fields( 'cartmuse_free' ); ?>
				<div class="cartmuse-free-fields">
					<label class="cartmuse-free-toggle"><span><?php esc_html_e( 'Enable search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="checkbox" name="cartmuse_free_settings[enabled]" value="yes" <?php checked( $s['enabled'], 'yes' ); ?>></label>
					<label class="cartmuse-free-toggle"><span><?php esc_html_e( 'Replace theme search form', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="checkbox" name="cartmuse_free_settings[replace_native]" value="yes" <?php checked( $s['replace_native'], 'yes' ); ?>></label>
					<label><span><?php esc_html_e( 'Placeholder', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" maxlength="100" name="cartmuse_free_settings[placeholder]" value="<?php echo esc_attr( $s['placeholder'] ); ?>"></label>
					<label><span><?php esc_html_e( 'Maximum results', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="1" max="8" name="cartmuse_free_settings[limit]" value="<?php echo esc_attr( $s['limit'] ); ?>"></label>
					<label><span><?php esc_html_e( 'Accent color', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="color" name="cartmuse_free_settings[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"></label>
					<label><span><?php esc_html_e( 'Search height (px)', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="40" max="72" name="cartmuse_free_settings[height]" value="<?php echo esc_attr( $s['height'] ); ?>"></label>
					<label><span><?php esc_html_e( 'Font size (px)', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="12" max="22" name="cartmuse_free_settings[font_size]" value="<?php echo esc_attr( $s['font_size'] ); ?>"></label>
					<label><span><?php esc_html_e( 'Theme search width (px)', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="220" max="800" name="cartmuse_free_settings[native_width]" value="<?php echo esc_attr( $s['native_width'] ); ?>"></label>
				</div>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function block(): void {
		wp_register_script( 'cartmuse-free-editor', CARTMUSE_FREE_URL . 'assets/editor.js', array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-server-side-render', 'wp-i18n' ), CARTMUSE_FREE_VERSION, true );
		register_block_type( 'leosearch/search', array( 'api_version' => 3, 'editor_script' => 'cartmuse-free-editor', 'render_callback' => array( __CLASS__, 'render' ) ) );
	}

	public static function replace_native( string $form ): string {
		$s = self::settings();
		return 'yes' === $s['enabled'] && 'yes' === $s['replace_native'] ? self::render( array( 'native' => true ) ) : $form;
	}

	public static function render( $attributes = array() ): string {
		$s = self::settings();
		if ( 'yes' !== $s['enabled'] ) { return ''; }
		wp_enqueue_style( 'cartmuse-free', CARTMUSE_FREE_URL . 'assets/search.css', array(), CARTMUSE_FREE_VERSION );
		wp_enqueue_script( 'cartmuse-free', CARTMUSE_FREE_URL . 'assets/search.js', array(), CARTMUSE_FREE_VERSION, true );
		wp_localize_script( 'cartmuse-free', 'cartMuseFree', array(
			'loading' => __( 'Searching...', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			/* translators: %d: number of product results. */
			'found' => __( 'Products found: %d', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'empty' => __( 'No matching products found.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'error' => __( 'Search is temporarily unavailable. Please try again.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'viewAll' => __( 'View all results', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
		) );
		$id = 'cartmuse-free-' . ++self::$instance;
		$native = is_array( $attributes ) && ! empty( $attributes['native'] );
		ob_start();
		?>
		<div class="cartmuse-search<?php echo $native ? ' cartmuse-search--native' : ''; ?>" style="--cm-accent:<?php echo esc_attr( $s['accent'] ); ?>;--cm-height:<?php echo esc_attr( $s['height'] ); ?>px;--cm-font:<?php echo esc_attr( $s['font_size'] ); ?>px;--cm-width:<?php echo esc_attr( $s['native_width'] ); ?>px" data-endpoint="<?php echo esc_url( rest_url( 'cartmuse-free/v1/search' ) ); ?>">
			<form class="cartmuse-search__form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Search products', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></label>
				<input id="<?php echo esc_attr( $id ); ?>" type="search" name="s" maxlength="100" placeholder="<?php echo esc_attr( $s['placeholder'] ); ?>" autocomplete="off" aria-controls="<?php echo esc_attr( $id ); ?>-results" aria-expanded="false">
				<input type="hidden" name="post_type" value="product">
				<button type="submit" aria-label="<?php esc_attr_e( 'Search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
			</form>
			<div class="cartmuse-search__panel" id="<?php echo esc_attr( $id ); ?>-results" hidden><p class="cartmuse-search__status" role="status" aria-live="polite"></p><div class="cartmuse-search__items"></div><a class="cartmuse-search__all" hidden></a></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	public static function routes(): void {
		$args = array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'search' ), 'permission_callback' => '__return_true',
			'args' => array( 'q' => array( 'required' => true, 'type' => 'string', 'minLength' => 2, 'maxLength' => 100, 'sanitize_callback' => 'sanitize_text_field' ) ) );
		register_rest_route( 'cartmuse-free/v1', '/search', $args );
		// Keep old search embeds working while cached pages refresh after the update.
		register_rest_route( 'leosearch/v1', '/ai-search', $args );
	}

	public static function search( WP_REST_Request $request ) {
		$s = self::settings();
		if ( 'yes' !== $s['enabled'] ) { return new WP_Error( 'cartmuse_disabled', __( 'Product search is disabled.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 403 ) ); }
		$q = trim( sanitize_text_field( (string) $request['q'] ) );
		if ( mb_strlen( $q ) < 2 || mb_strlen( $q ) > 100 ) { return new WP_Error( 'cartmuse_query', __( 'Enter between 2 and 100 characters.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 400 ) ); }
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$rate = 'cartmuse_free_rate_' . wp_hash( $ip . '|' . gmdate( 'YmdHi' ), 'nonce' );
		$count = (int) get_transient( $rate );
		if ( $count >= 60 ) { return new WP_Error( 'cartmuse_rate', __( 'Too many searches. Please wait a minute.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 429 ) ); }
		set_transient( $rate, $count + 1, MINUTE_IN_SECONDS );
		$visibility = wc_get_product_visibility_term_ids();
		$exclude = array_filter( array( $visibility['exclude-from-search'] ?? 0 ) );
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items', 'no' ) ) { $exclude[] = $visibility['outofstock'] ?? 0; }
		$base = array( 'post_type' => 'product', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => $s['limit'], 'no_found_rows' => true, 'fields' => 'ids',
			'tax_query' => array( array( 'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => array_filter( $exclude ), 'operator' => 'NOT IN' ) ) );
		$query = new WP_Query( array_merge( $base, array( 's' => $q, 'orderby' => 'relevance', 'order' => 'DESC' ) ) );
		$ids = $query->posts;
		$sku_id = wc_get_product_id_by_sku( $q );
		if ( $sku_id ) {
			$sku_product = wc_get_product( $sku_id );
			if ( $sku_product && $sku_product->is_type( 'variation' ) ) { $sku_id = $sku_product->get_parent_id(); }
			$eligible = new WP_Query( array_merge( $base, array( 'post__in' => array( $sku_id ) ) ) );
			$ids = array_merge( $eligible->posts, $ids );
		}
		$products = array();
		foreach ( array_slice( array_unique( array_map( 'absint', $ids ) ), 0, $s['limit'] ) as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || 'publish' !== $p->get_status() || 'hidden' === $p->get_catalog_visibility() ) { continue; }
			$products[] = array( 'id' => $id, 'name' => wp_strip_all_tags( $p->get_name() ), 'url' => esc_url_raw( $p->get_permalink() ),
				'image' => esc_url_raw( wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ) ),
				'price_html' => wp_kses_post( $p->get_price_html() ) );
		}
		$response = rest_ensure_response( array( 'mode' => 'keyword', 'products' => $products ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}
}
