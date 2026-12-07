<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Plugin {
	private static ?self $instance = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
		if ( get_option( 'leosearch_version' ) !== LEOSEARCH_VERSION ) {
			LeoSearch_Activator::activate();
			update_option( 'leosearch_version', LEOSEARCH_VERSION );
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_notice' ) );
			return;
		}

		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'review_notice' ) );
		add_action( 'admin_post_leosearch_review_action', array( $this, 'review_action' ) );
		add_action( 'current_screen', array( $this, 'hide_plugin_notices' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'admin_post_leosearch_export', array( $this, 'export_analytics' ) );
		add_action( 'admin_post_leosearch_rotate_api_key', array( $this, 'rotate_api_key' ) );
		add_action( 'leosearch_daily_cleanup', array( 'LeoSearch_Analytics', 'cleanup' ) );
		if ( ! wp_next_scheduled( 'leosearch_daily_cleanup' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'leosearch_daily_cleanup' ); }
		add_action( 'save_post_product', array( $this, 'sync_product' ), 20, 2 );
		add_action( 'save_post_product_variation', array( $this, 'sync_product' ), 20, 2 );
		add_action( 'before_delete_post', array( $this, 'delete_product' ) );
		LeoSearch_Frontend::boot();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$this->register_cli();
		}
	}

	public function declare_compatibility(): void {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LEOSEARCH_FILE, true );
		}
	}

	public function woocommerce_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'CartMuse requires WooCommerce to be installed and active.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</p></div>';
		}
	}

	public function review_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || get_option( 'leosearch_review_dismissed' ) || time() < (int) get_option( 'leosearch_review_remind_at', 0 ) || time() < (int) get_option( 'leosearch_installed_at', time() ) + 3 * DAY_IN_SECONDS ) { return; }
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=leosearch_review_action&choice=dismiss' ), 'leosearch_review' );
		$later = wp_nonce_url( admin_url( 'admin-post.php?action=leosearch_review_action&choice=later' ), 'leosearch_review' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Enjoying CartMuse?', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</strong> ' . esc_html__( 'A quick review helps Iconotick improve AI shopping for WooCommerce.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</p><p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="https://wordpress.org/support/plugin/leosearch-ai-search-shopping-assistant-for-woocommerce/reviews/#new-post">' . esc_html__( 'Leave a review', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</a> <a class="button" href="' . esc_url( $later ) . '">' . esc_html__( 'Maybe later', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</a> <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Don’t ask again', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . '</a></p></div>';
	}

	public function review_action(): void {
		check_admin_referer( 'leosearch_review' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You are not allowed to do that.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); }
		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		if ( 'later' === $choice ) { update_option( 'leosearch_review_remind_at', time() + 7 * DAY_IN_SECONDS, false ); } else { update_option( 'leosearch_review_dismissed', 1, false ); }
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	public function admin_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'CartMuse', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			__( 'CartMuse', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'manage_woocommerce',
			'leosearch-ai-search-shopping-assistant-for-woocommerce',
			array( $this, 'render_settings' )
		);
	}

	public function register_settings(): void {
		register_setting( 'leosearch-ai-search-shopping-assistant-for-woocommerce', 'leosearch_settings', array(
			'type'              => 'object',
			'sanitize_callback' => array( $this, 'sanitize_settings' ),
			'default'           => array(),
		) );
		foreach ( array( 'openai', 'anthropic', 'deepseek', 'custom' ) as $provider ) {
			$option = 'leosearch_' . $provider . '_api_key';
			register_setting( 'leosearch-ai-search-shopping-assistant-for-woocommerce', $option, array(
				'type' => 'string',
				'sanitize_callback' => function( $value ) use ( $option ) { return $this->sanitize_secret( (string) $value, $option ); },
				'default' => '',
			) );
		}
	}

	public function sanitize_secret( string $value, string $option ): string {
		$value = trim( sanitize_text_field( $value ) );
		return '' === $value ? (string) get_option( $option, '' ) : $value;
	}

	public function sanitize_settings( array $input ): array {
		$provider = sanitize_key( $input['provider'] ?? 'openai' );
		if ( isset( $input['api_enabled'] ) && ! get_option( 'leosearch_external_api_key' ) ) { update_option( 'leosearch_external_api_key', 'leo_' . wp_generate_password( 40, false, false ), false ); }
		return array(
			'enabled'       => isset( $input['enabled'] ) ? 'yes' : 'no',
			'provider'      => in_array( $provider, array( 'openai', 'anthropic', 'deepseek', 'custom' ), true ) ? $provider : 'openai',
			'logging'       => isset( $input['logging'] ) ? 'yes' : 'no',
			'monthly_limit' => max( 1, absint( $input['monthly_limit'] ?? 100 ) ),
			'ai_model'      => sanitize_text_field( $input['ai_model'] ?? 'gpt-4o-mini' ),
			'custom_endpoint' => esc_url_raw( $input['custom_endpoint'] ?? '' ),
			'replace_native' => isset( $input['replace_native'] ) ? 'yes' : 'no',
			'search_width' => max( 220, min( 800, absint( $input['search_width'] ?? 360 ) ) ),
			'search_height' => max( 40, min( 100, absint( $input['search_height'] ?? 54 ) ) ),
			'search_font_size' => max( 12, min( 28, absint( $input['search_font_size'] ?? 16 ) ) ),
			'placeholder' => sanitize_text_field( $input['placeholder'] ?? __( 'What are you looking for?', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ),
			'accent_color' => sanitize_hex_color( $input['accent_color'] ?? '#2563eb' ) ?: '#2563eb',
			'results_layout' => in_array( $input['results_layout'] ?? '', array( 'grid', 'list' ), true ) ? $input['results_layout'] : 'grid',
			'assistant_enabled' => isset( $input['assistant_enabled'] ) ? 'yes' : 'no',
			'assistant_name' => sanitize_text_field( $input['assistant_name'] ?? 'CartMuse' ),
			'assistant_subtitle' => sanitize_text_field( $input['assistant_subtitle'] ?? __( 'AI shopping assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ),
			'assistant_instructions' => sanitize_textarea_field( $input['assistant_instructions'] ?? '' ),
			'show_branding' => isset( $input['show_branding'] ) ? 'yes' : 'no',
			'welcome_message' => sanitize_text_field( $input['welcome_message'] ?? '' ),
			'assistant_position' => 'left' === ( $input['assistant_position'] ?? 'right' ) ? 'left' : 'right',
			'quick_question_1' => sanitize_text_field( $input['quick_question_1'] ?? '' ),
			'quick_question_2' => sanitize_text_field( $input['quick_question_2'] ?? '' ),
			'quick_question_3' => sanitize_text_field( $input['quick_question_3'] ?? '' ),
			'api_enabled' => isset( $input['api_enabled'] ) ? 'yes' : 'no',
			'pinned_product_ids' => implode( ',', array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) ( $input['pinned_product_ids'] ?? '' ) ) ) ) ),
			'excluded_product_ids' => implode( ',', array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) ( $input['excluded_product_ids'] ?? '' ) ) ) ) ),
			'search_button_bg' => sanitize_hex_color( $input['search_button_bg'] ?? '#172554' ) ?: '#172554',
			'search_button_text' => sanitize_hex_color( $input['search_button_text'] ?? '#ffffff' ) ?: '#ffffff',
			'search_input_bg' => sanitize_hex_color( $input['search_input_bg'] ?? '#ffffff' ) ?: '#ffffff',
			'search_input_text' => sanitize_hex_color( $input['search_input_text'] ?? '#0f172a' ) ?: '#0f172a',
			'search_border' => sanitize_hex_color( $input['search_border'] ?? '#d8dee8' ) ?: '#d8dee8',
			'search_results_bg' => sanitize_hex_color( $input['search_results_bg'] ?? '#ffffff' ) ?: '#ffffff',
			'search_title_color' => sanitize_hex_color( $input['search_title_color'] ?? '#0f172a' ) ?: '#0f172a',
			'search_price_color' => sanitize_hex_color( $input['search_price_color'] ?? '#1d4ed8' ) ?: '#1d4ed8',
			'search_icon_color' => sanitize_hex_color( $input['search_icon_color'] ?? '#64748b' ) ?: '#64748b',
			'search_status_color' => sanitize_hex_color( $input['search_status_color'] ?? '#64748b' ) ?: '#64748b',
			'search_card_border' => sanitize_hex_color( $input['search_card_border'] ?? '#eef2f7' ) ?: '#eef2f7',
			'assistant_primary' => sanitize_hex_color( $input['assistant_primary'] ?? '#172554' ) ?: '#172554',
			'assistant_primary_text' => sanitize_hex_color( $input['assistant_primary_text'] ?? '#ffffff' ) ?: '#ffffff',
			'assistant_window_bg' => sanitize_hex_color( $input['assistant_window_bg'] ?? '#f7f9fc' ) ?: '#f7f9fc',
			'assistant_message_bg' => sanitize_hex_color( $input['assistant_message_bg'] ?? '#ffffff' ) ?: '#ffffff',
			'assistant_message_text' => sanitize_hex_color( $input['assistant_message_text'] ?? '#243047' ) ?: '#243047',
			'assistant_user_bg' => sanitize_hex_color( $input['assistant_user_bg'] ?? '#2563eb' ) ?: '#2563eb',
			'assistant_user_text' => sanitize_hex_color( $input['assistant_user_text'] ?? '#ffffff' ) ?: '#ffffff',
			'assistant_input_bg' => sanitize_hex_color( $input['assistant_input_bg'] ?? '#ffffff' ) ?: '#ffffff',
			'assistant_input_text' => sanitize_hex_color( $input['assistant_input_text'] ?? '#334155' ) ?: '#334155',
			'assistant_chip_bg' => sanitize_hex_color( $input['assistant_chip_bg'] ?? '#ffffff' ) ?: '#ffffff',
			'assistant_chip_text' => sanitize_hex_color( $input['assistant_chip_text'] ?? '#334155' ) ?: '#334155',
			'assistant_close_bg' => sanitize_hex_color( $input['assistant_close_bg'] ?? '#ffffff' ) ?: '#ffffff',
			'assistant_close_text' => sanitize_hex_color( $input['assistant_close_text'] ?? '#172554' ) ?: '#172554',
			'assistant_close_border' => sanitize_hex_color( $input['assistant_close_border'] ?? '#ffffff' ) ?: '#ffffff',
			'analytics_retention' => max( 7, min( 365, absint( $input['analytics_retention'] ?? 90 ) ) ),
		);
	}

	public function hide_plugin_notices( WP_Screen $screen ): void {
		if ( 'woocommerce_page_leosearch-ai-search-shopping-assistant-for-woocommerce' === $screen->id ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	public function admin_assets( string $hook ): void {
		if ( 'woocommerce_page_leosearch-ai-search-shopping-assistant-for-woocommerce' !== $hook ) { return; }
		wp_enqueue_style( 'leosearch-admin', LEOSEARCH_URL . 'assets/admin.css', array(), (string) filemtime( LEOSEARCH_PATH . 'assets/admin.css' ) );
		wp_enqueue_style( 'cartmuse-admin-refined', LEOSEARCH_URL . 'assets/admin-refined.css', array( 'leosearch-admin' ), (string) filemtime( LEOSEARCH_PATH . 'assets/admin-refined.css' ) );
		wp_add_inline_style( 'leosearch-admin', '.leo-panel[data-panel="index"],.leo-panel[data-panel="appearance"],.leo-panel[data-panel="assistant"],.leo-panel[data-panel="analytics"],.leo-panel[data-panel="assistant-prompts"],.leo-panel[data-panel="api"],.leo-panel[data-panel="colors"]{min-height:0;border-top:0;padding-top:20px}.leo-stats--four{grid-template-columns:repeat(4,1fr)}.leo-data-list>div{display:flex;justify-content:space-between;gap:20px;padding:10px 0;border-top:1px solid #edf0f4}.leo-data-list>div:first-child{border-top:0}.leo-data-list span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.leo-privacy{margin-top:18px}.leo-privacy .leo-field{max-width:260px}.leo-color-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 18px}.leo-color{display:grid;grid-template-columns:1fr 42px 72px;align-items:center;gap:8px;padding:9px 0;border-top:1px solid #edf0f4}.leo-color input{width:42px;height:34px;padding:2px;border:1px solid #d8dee8;border-radius:7px}.leo-color code{font-size:10px}@media(max-width:900px){.leo-stats--four{grid-template-columns:1fr 1fr}.leo-color-grid{grid-template-columns:1fr}}' );
		wp_add_inline_style( 'leosearch-admin', '.leo-panel[data-panel="assistant-branding"],.leo-panel[data-panel="merchandising"],.leo-panel[data-panel="diagnostics"]{min-height:0;border-top:0;padding-top:20px}' );
		wp_add_inline_style( 'leosearch-admin', '.leo-provider-connect{margin-left:auto!important;position:relative;z-index:2}.leo-provider:has(.leo-provider-connect) b{display:none!important}' );
		wp_add_inline_style( 'leosearch-admin', '.leo-pro-analytics-grid{margin-top:18px}.leo-pro-locked{position:relative;min-height:170px;overflow:hidden}.leo-pro-locked>*:not(.leo-pro-overlay){filter:blur(1px);opacity:.45}.leo-pro-overlay{position:absolute;inset:0;display:grid;place-content:center;text-align:center;background:rgba(241,245,249,.78);color:#172554}.leo-pro-overlay .dashicons{width:auto;height:auto;font-size:34px;margin:0 auto 8px}.leo-pro-overlay strong{font-size:18px}.leo-pro-overlay small{margin-top:3px;color:#475569;font-weight:700}' );
		wp_enqueue_script( 'leosearch-admin', LEOSEARCH_URL . 'assets/admin.js', array(), (string) filemtime( LEOSEARCH_PATH . 'assets/admin.js' ), true );
		wp_localize_script( 'leosearch-admin', 'leoSearchAdmin', array(
			'indexEndpoint' => rest_url( 'leosearch/v1/index' ),
			'testEndpoint' => rest_url( 'leosearch/v1/test-ai' ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'confirmReindex' => __( 'Rebuild the complete product index?', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'providerLinks' => array( 'openai' => 'https://platform.openai.com/api-keys', 'anthropic' => 'https://console.anthropic.com/settings/keys', 'deepseek' => 'https://platform.deepseek.com/api_keys' ),
			'searchWidth' => max( 220, min( 800, absint( get_option( 'leosearch_settings', array() )['search_width'] ?? 360 ) ) ),
		) );
	}

	public function render_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings = wp_parse_args( get_option( 'leosearch_settings', array() ), array( 'enabled' => 'yes', 'provider' => 'openai', 'logging' => 'yes', 'monthly_limit' => 100, 'ai_model' => 'gpt-4o-mini', 'custom_endpoint' => '', 'replace_native' => 'no', 'placeholder' => __( 'What are you looking for?', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'accent_color' => '#2563eb', 'results_layout' => 'grid', 'assistant_enabled' => 'yes', 'assistant_name' => 'CartMuse', 'welcome_message' => __( 'Hi! Tell me what you need and I’ll help you find the right product.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_position' => 'right', 'analytics_retention' => 90 ) );
		$settings = wp_parse_args( $settings, array( 'quick_question_1' => 'Show products under $50', 'quick_question_2' => 'Only in-stock options', 'quick_question_3' => 'Help me compare', 'api_enabled' => 'no', 'search_button_bg' => '#172554', 'search_button_text' => '#ffffff', 'search_input_bg' => '#ffffff', 'search_input_text' => '#0f172a', 'search_border' => '#d8dee8', 'search_results_bg' => '#ffffff', 'search_title_color' => '#0f172a', 'search_price_color' => '#1d4ed8', 'search_icon_color' => '#64748b', 'search_status_color' => '#64748b', 'search_card_border' => '#eef2f7', 'assistant_primary' => '#172554', 'assistant_primary_text' => '#ffffff', 'assistant_window_bg' => '#f7f9fc', 'assistant_message_bg' => '#ffffff', 'assistant_message_text' => '#243047', 'assistant_user_bg' => '#2563eb', 'assistant_user_text' => '#ffffff', 'assistant_input_bg' => '#ffffff', 'assistant_input_text' => '#334155', 'assistant_chip_bg' => '#ffffff', 'assistant_chip_text' => '#334155' ) );
		$settings = wp_parse_args( $settings, array( 'pinned_product_ids' => '', 'excluded_product_ids' => '', 'assistant_subtitle' => __( 'AI shopping assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_instructions' => '', 'show_branding' => 'no', 'search_width' => 360, 'search_height' => 54, 'search_font_size' => 16, 'assistant_close_bg' => '#ffffff', 'assistant_close_text' => '#172554', 'assistant_close_border' => '#ffffff' ) );
		$usage = LeoSearch_AI::usage();
		$indexed = LeoSearch_Indexer::count();
		$analytics = LeoSearch_Analytics::summary();
		$providers = array( 'openai' => array( 'OpenAI', 'O' ), 'anthropic' => array( 'Claude', 'C' ), 'deepseek' => array( 'DeepSeek', 'D' ), 'custom' => array( __( 'Custom API', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), '+' ) );
		$search_colors = array( 'search_button_bg' => __( 'Button background', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_button_text' => __( 'Button text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_input_bg' => __( 'Input background', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_input_text' => __( 'Input text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_border' => __( 'Search border', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_results_bg' => __( 'Results background', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_title_color' => __( 'Product title', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_price_color' => __( 'Price', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_icon_color' => __( 'Search icon', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_status_color' => __( 'Result status', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'search_card_border' => __( 'Product card border', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
		$assistant_colors = array( 'assistant_primary' => __( 'Header and launcher', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_primary_text' => __( 'Header text and icon', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_window_bg' => __( 'Conversation background', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_message_bg' => __( 'Assistant message', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_message_text' => __( 'Assistant text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_user_bg' => __( 'Customer message', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_user_text' => __( 'Customer text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_input_bg' => __( 'Message input', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_input_text' => __( 'Input text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_chip_bg' => __( 'Quick question background', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_chip_text' => __( 'Quick question text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_close_bg' => __( 'Close button background', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_close_text' => __( 'Close icon', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'assistant_close_border' => __( 'Close button border', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) );
		$external_api_key = (string) get_option( 'leosearch_external_api_key', '' );
		?>
		<div class="wrap leosearch-admin">
			<header class="leo-header"><div><div class="leo-brand"><span class="leo-logo">C</span><span>CartMuse</span><span class="leo-version">v<?php echo esc_html( LEOSEARCH_VERSION ); ?></span></div><p><?php esc_html_e( 'AI Search & Shopping Assistant for WooCommerce', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?> · <?php esc_html_e( 'Made by iconotick.com', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><label class="leo-master"><span><?php esc_html_e( 'Plugin status', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input form="leosearch-settings" type="checkbox" name="leosearch_settings[enabled]" value="yes" <?php checked( $settings['enabled'], 'yes' ); ?>><i></i></label></header>
			<nav class="leo-tabs" aria-label="<?php esc_attr_e( 'CartMuse settings', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>"><button type="button" class="is-active" data-tab="search"><?php esc_html_e( 'Search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button><button type="button" data-tab="assistant"><?php esc_html_e( 'Shopping Assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button><button type="button" data-tab="analytics"><?php esc_html_e( 'Analytics', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button><button type="button" data-tab="integrations"><?php esc_html_e( 'Integrations', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button><button type="button" data-tab="styling"><?php esc_html_e( 'Styling', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button></nav>
			<form id="leosearch-settings" method="post" action="options.php">
				<?php settings_fields( 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>
				<section class="leo-panel is-active" data-panel="overview"><div class="leo-welcome"><div><span class="leo-eyebrow"><?php esc_html_e( 'Store search health', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><h1><?php esc_html_e( 'Your AI shopping search at a glance', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Connect a provider, index your catalog, then place the CartMuse block or shortcode anywhere.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><span class="leo-health <?php echo LeoSearch_Providers::configured( $settings['provider'] ) && $indexed ? 'is-good' : ''; ?>"><?php echo LeoSearch_Providers::configured( $settings['provider'] ) && $indexed ? esc_html__( 'Ready', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) : esc_html__( 'Setup needed', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div><div class="leo-stats"><article><span><?php esc_html_e( 'Indexed items', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( number_format_i18n( $indexed ) ); ?></strong><small><?php esc_html_e( 'Products and variations', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span><?php esc_html_e( 'AI usage', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( $usage['used'] . ' / ' . $usage['limit'] ); ?></strong><small><?php esc_html_e( 'Requests this month', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span><?php esc_html_e( 'Active provider', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( $providers[ $settings['provider'] ][0] ?? 'OpenAI' ); ?></strong><small><?php echo LeoSearch_Providers::configured( $settings['provider'] ) ? esc_html__( 'Connected', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) : esc_html__( 'API key required', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'Quick setup', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><ol class="leo-steps"><li class="<?php echo LeoSearch_Providers::configured( $settings['provider'] ) ? 'is-done' : ''; ?>"><i>1</i><div><strong><?php esc_html_e( 'Connect an AI provider', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Choose OpenAI, Claude, DeepSeek or a custom API.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li><li class="<?php echo $indexed ? 'is-done' : ''; ?>"><i>2</i><div><strong><?php esc_html_e( 'Index your catalog', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Build the searchable product index.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li><li><i>3</i><div><strong><?php esc_html_e( 'Add CartMuse', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Use the block or shortcode [leosearch].', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li></ol></article><article class="leo-card"><h2><?php esc_html_e( 'Search controls', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-setting"><span><strong><?php esc_html_e( 'Search analytics', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Record queries and result counts.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></span><input type="checkbox" name="leosearch_settings[logging]" value="yes" <?php checked( $settings['logging'], 'yes' ); ?>></label><label class="leo-field"><span><?php esc_html_e( 'Monthly AI request limit', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="1" name="leosearch_settings[monthly_limit]" value="<?php echo esc_attr( $settings['monthly_limit'] ); ?>"></label></article></div></section>
				<section class="leo-panel" data-panel="providers"><div class="leo-section-head"><div><h1><?php esc_html_e( 'AI Providers', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Select one provider. API keys are stored server-side and never sent to shoppers.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><button type="button" class="button leo-test-ai"><?php esc_html_e( 'Test saved connection', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button></div><div class="leo-provider-grid"><?php foreach ( $providers as $key => $provider ) : ?><label class="leo-provider <?php echo $settings['provider'] === $key ? 'is-selected' : ''; ?>"><input type="radio" name="leosearch_settings[provider]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $settings['provider'], $key ); ?>><i><?php echo esc_html( $provider[1] ); ?></i><span><strong><?php echo esc_html( $provider[0] ); ?></strong><small><?php echo 'custom' === $key ? esc_html__( 'OpenAI-compatible endpoint', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) : esc_html__( 'Direct integration', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></span><b>✓</b></label><?php endforeach; ?></div><div class="leo-card leo-credentials"><h2><?php esc_html_e( 'Credentials and model', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><div class="leo-form-grid"><?php foreach ( $providers as $key => $provider ) : ?><label class="leo-field"><span><?php echo esc_html( $provider[0] . ' API key' ); ?></span><div class="leo-secret"><input type="password" autocomplete="new-password" name="leosearch_<?php echo esc_attr( $key ); ?>_api_key" value="" placeholder="<?php echo esc_attr( get_option( 'leosearch_' . $key . '_api_key' ) ? 'Saved ••••••••' : __( 'Enter API key', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); ?>"><button type="button" aria-label="<?php esc_attr_e( 'Show or hide key', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>">◉</button></div></label><?php endforeach; ?><label class="leo-field"><span><?php esc_html_e( 'Model ID', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[ai_model]" value="<?php echo esc_attr( $settings['ai_model'] ); ?>"><small><?php esc_html_e( 'Use a model supported by your selected provider.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></label><label class="leo-field"><span><?php esc_html_e( 'Custom HTTPS endpoint', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="url" name="leosearch_settings[custom_endpoint]" value="<?php echo esc_attr( $settings['custom_endpoint'] ); ?>" placeholder="https://provider.example/v1/chat/completions"></label></div><div class="leo-test-result" role="status" aria-live="polite"></div></div></section>
				<section class="leo-panel" data-panel="index"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Search Index', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Keep searchable product data synchronized with WooCommerce.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-grid"><article class="leo-card leo-index-card"><span class="leo-index-icon">⌕</span><div><span><?php esc_html_e( 'Indexed catalog', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong id="leosearch-count"><?php echo esc_html( number_format_i18n( $indexed ) ); ?></strong><small><?php esc_html_e( 'Products and variations currently searchable', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></div></article><article class="leo-card"><h2><?php esc_html_e( 'Rebuild index', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><p><?php esc_html_e( 'Run this after importing many products or changing catalog data in bulk.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p><button type="button" class="button button-primary" id="leosearch-reindex"><?php esc_html_e( 'Rebuild product index', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button><div class="leo-progress" hidden><i></i></div><span id="leosearch-progress" role="status" aria-live="polite"></span></article></div></section>
				<section class="leo-panel" data-panel="analytics"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Search Analytics', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Understand demand and shopping actions from the last 30 days.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=leosearch_export' ), 'leosearch_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></a></div><div class="leo-stats leo-stats--four"><article><span><?php esc_html_e( 'Searches', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( number_format_i18n( $analytics['total'] ) ); ?></strong><small><?php esc_html_e( 'Recorded queries', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span><?php esc_html_e( 'Zero results', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( number_format_i18n( $analytics['zero'] ) ); ?></strong><small><?php esc_html_e( 'Missed demand', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span><?php esc_html_e( 'Product clicks', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( number_format_i18n( $analytics['clicks'] ) ); ?></strong><small><?php esc_html_e( 'Search-attributed', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span><?php esc_html_e( 'Add to carts', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><strong><?php echo esc_html( number_format_i18n( $analytics['carts'] ) ); ?></strong><small><?php esc_html_e( 'Assistant-attributed', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'Top queries', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><div class="leo-data-list"><?php if ( empty( $analytics['top'] ) ) : ?><p><?php esc_html_e( 'No search data yet.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p><?php else : foreach ( $analytics['top'] as $row ) : ?><div><span><?php echo esc_html( $row['query_text'] ); ?></span><strong><?php echo esc_html( number_format_i18n( $row['searches'] ) ); ?></strong></div><?php endforeach; endif; ?></div></article><article class="leo-card"><h2><?php esc_html_e( 'Missed demand', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><div class="leo-data-list"><?php if ( empty( $analytics['missed'] ) ) : ?><p><?php esc_html_e( 'No zero-result searches yet.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p><?php else : foreach ( $analytics['missed'] as $row ) : ?><div><span><?php echo esc_html( $row['query_text'] ); ?></span><strong><?php echo esc_html( number_format_i18n( $row['searches'] ) ); ?></strong></div><?php endforeach; endif; ?></div></article></div><div class="leo-card leo-privacy"><h2><?php esc_html_e( 'Privacy and retention', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><p><?php esc_html_e( 'CartMuse does not store IP addresses or customer identities. Query and event data is automatically deleted after the selected period.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p><label class="leo-field"><span><?php esc_html_e( 'Retain analytics for days', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="7" max="365" name="leosearch_settings[analytics_retention]" value="<?php echo esc_attr( $settings['analytics_retention'] ); ?>"></label></div></section>
				<section class="leo-panel" data-panel="appearance"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Appearance', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Control how CartMuse appears on your storefront.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'Search bar', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-field"><span><?php esc_html_e( 'Placeholder text', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[placeholder]" value="<?php echo esc_attr( $settings['placeholder'] ); ?>"></label><label class="leo-field"><span><?php esc_html_e( 'Search height', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="40" max="100" name="leosearch_settings[search_height]" value="<?php echo esc_attr( $settings['search_height'] ); ?>"></label><label class="leo-field"><span><?php esc_html_e( 'Search font size', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="number" min="12" max="28" name="leosearch_settings[search_font_size]" value="<?php echo esc_attr( $settings['search_font_size'] ); ?>"></label><label class="leo-field"><span><?php esc_html_e( 'Accent color', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="color" name="leosearch_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>"></label><label class="leo-setting"><span><strong><?php esc_html_e( 'Replace native search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Use CartMuse wherever the theme displays its search form.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></span><input type="checkbox" name="leosearch_settings[replace_native]" value="yes" <?php checked( $settings['replace_native'], 'yes' ); ?>></label></article><article class="leo-card"><h2><?php esc_html_e( 'Results layout', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><div class="leo-layouts"><label><input type="radio" name="leosearch_settings[results_layout]" value="grid" <?php checked( $settings['results_layout'], 'grid' ); ?>><i>▦</i><span><?php esc_html_e( 'Grid', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></label><label><input type="radio" name="leosearch_settings[results_layout]" value="list" <?php checked( $settings['results_layout'], 'list' ); ?>><i>☷</i><span><?php esc_html_e( 'List', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></label></div><div class="leo-preview"><span>⌕</span><p><?php echo esc_html( $settings['placeholder'] ); ?></p><b><?php esc_html_e( 'Search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></b></div></article></div></section>
				<section class="leo-panel" data-panel="assistant"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Shopping Assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Configure the conversational assistant shown on your storefront.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'Assistant widget', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-setting"><span><strong><?php esc_html_e( 'Show assistant widget', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Turn the floating shopping assistant on or off.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></span><input type="checkbox" name="leosearch_settings[assistant_enabled]" value="yes" <?php checked( $settings['assistant_enabled'], 'yes' ); ?>></label><label class="leo-field"><span><?php esc_html_e( 'Widget placement', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><div class="leo-layouts"><label><input type="radio" name="leosearch_settings[assistant_position]" value="left" <?php checked( $settings['assistant_position'], 'left' ); ?>><i>◧</i><span><?php esc_html_e( 'Left', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></label><label><input type="radio" name="leosearch_settings[assistant_position]" value="right" <?php checked( $settings['assistant_position'], 'right' ); ?>><i>◨</i><span><?php esc_html_e( 'Right', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></label></div></label><label class="leo-field"><span><?php esc_html_e( 'Assistant name', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[assistant_name]" value="<?php echo esc_attr( $settings['assistant_name'] ); ?>"></label><label class="leo-field"><span><?php esc_html_e( 'Welcome message', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[welcome_message]" value="<?php echo esc_attr( $settings['welcome_message'] ); ?>"></label></article><article class="leo-card"><h2><?php esc_html_e( 'Assistant capabilities', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><ol class="leo-steps"><li class="is-done"><i>✓</i><div><strong><?php esc_html_e( 'Product recommendations', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Grounded only in the indexed catalog.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li><li class="is-done"><i>✓</i><div><strong><?php esc_html_e( 'Product comparisons', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Concise differences using real product information.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li><li class="is-done"><i>✓</i><div><strong><?php esc_html_e( 'Direct add to cart', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Available for purchasable simple products.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li><li class="is-done"><i>✓</i><div><strong><?php esc_html_e( 'Session context', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Remembers the current shopper conversation.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span></div></li></ol></article></div></section>
				<section class="leo-panel" data-panel="assistant-prompts"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Quick Questions', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Write the three suggestions shoppers see above the message box.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-card"><div class="leo-form-grid"><?php for ( $i = 1; $i <= 3; $i++ ) : $key = 'quick_question_' . $i; ?><label class="leo-field"><span><?php echo esc_html__( 'Quick question', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) . ' ' . esc_html( (string) $i ); ?></span><input type="text" maxlength="100" name="leosearch_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>"></label><?php endfor; ?></div></div></section>
				<section class="leo-panel" data-panel="api"><div class="leo-section-head"><div><h1><?php esc_html_e( 'External App API', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Allow a mobile app or another service to use CartMuse securely.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'API access', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-setting"><span><strong><?php esc_html_e( 'Enable external API', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Disabled by default. Save once to generate a key.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></span><input type="checkbox" name="leosearch_settings[api_enabled]" value="yes" <?php checked( $settings['api_enabled'], 'yes' ); ?>></label><label class="leo-field"><span><?php esc_html_e( 'API key', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" readonly value="<?php echo esc_attr( $external_api_key ?: __( 'Enable and save to generate', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); ?>"></label><?php if ( $external_api_key ) : ?><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=leosearch_rotate_api_key' ), 'leosearch_rotate_api_key' ) ); ?>"><?php esc_html_e( 'Rotate API key', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></a><?php endif; ?></article><article class="leo-card"><h2><?php esc_html_e( 'Endpoints', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-field"><span>Search</span><input type="text" readonly value="<?php echo esc_attr( rest_url( 'leosearch/v1/external/search' ) ); ?>"></label><label class="leo-field"><span>Assistant</span><input type="text" readonly value="<?php echo esc_attr( rest_url( 'leosearch/v1/external/assistant' ) ); ?>"></label><small><?php esc_html_e( 'Send the key in the X-LeoSearch-Key header. JSON responses use real WooCommerce catalog data.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article></div></section>
				<section class="leo-panel" data-panel="colors"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Color Controls', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Match both experiences to the store brand.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'Search colors', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><div class="leo-color-grid"><?php foreach ( $search_colors as $key => $label ) : ?><label class="leo-color"><span><?php echo esc_html( $label ); ?></span><input type="color" name="leosearch_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>"><code><?php echo esc_html( $settings[ $key ] ); ?></code></label><?php endforeach; ?></div></article><article class="leo-card"><h2><?php esc_html_e( 'Assistant colors', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><div class="leo-color-grid"><?php foreach ( $assistant_colors as $key => $label ) : ?><label class="leo-color"><span><?php echo esc_html( $label ); ?></span><input type="color" name="leosearch_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>"><code><?php echo esc_html( $settings[ $key ] ); ?></code></label><?php endforeach; ?></div></article></div></section>
				<section class="leo-panel" data-panel="merchandising"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Merchandising Rules', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Control which products are promoted or removed from AI search.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><span class="leo-health is-good">Pro</span></div><div class="leo-grid"><article class="leo-card"><h2><?php esc_html_e( 'Pinned products', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-field"><span><?php esc_html_e( 'Product IDs in priority order', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[pinned_product_ids]" value="<?php echo esc_attr( $settings['pinned_product_ids'] ); ?>" placeholder="120, 85, 44"><small><?php esc_html_e( 'Matching pinned products appear first.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></label></article><article class="leo-card"><h2><?php esc_html_e( 'Excluded products', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h2><label class="leo-field"><span><?php esc_html_e( 'Product IDs to hide', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[excluded_product_ids]" value="<?php echo esc_attr( $settings['excluded_product_ids'] ); ?>" placeholder="31, 52"><small><?php esc_html_e( 'These products never appear in CartMuse.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></label></article></div></section>
				<section class="leo-panel" data-panel="diagnostics"><div class="leo-section-head"><div><h1><?php esc_html_e( 'System Diagnostics', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Release-readiness checks for this store.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div></div><div class="leo-stats"><article><span>WordPress</span><strong><?php echo esc_html( get_bloginfo( 'version' ) ); ?></strong><small><?php esc_html_e( 'Supported', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span>WooCommerce</span><strong><?php echo esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : '—' ); ?></strong><small><?php esc_html_e( 'HPOS compatible', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article><article><span>PHP</span><strong><?php echo esc_html( PHP_VERSION ); ?></strong><small><?php echo version_compare( PHP_VERSION, '8.0', '>=' ) ? esc_html__( 'Supported', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) : esc_html__( 'Upgrade required', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></article></div></section>
				<section class="leo-panel" data-panel="assistant-branding"><div class="leo-section-head"><div><h1><?php esc_html_e( 'Assistant Behavior & Branding', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></h1><p><?php esc_html_e( 'Customize how the assistant speaks and appears.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></p></div><span class="leo-health is-good">Agency</span></div><div class="leo-card"><label class="leo-field"><span><?php esc_html_e( 'Merchant instructions', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><textarea rows="4" name="leosearch_settings[assistant_instructions]" placeholder="<?php esc_attr_e( 'Example: Prefer sustainable products and keep answers concise.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>"><?php echo esc_textarea( $settings['assistant_instructions'] ); ?></textarea></label><label class="leo-field"><span><?php esc_html_e( 'Assistant subtitle', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><input type="text" name="leosearch_settings[assistant_subtitle]" value="<?php echo esc_attr( $settings['assistant_subtitle'] ); ?>"></label><label class="leo-setting"><span><strong><?php esc_html_e( 'Opt in to show “Made by iconotick.com”', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'When enabled, a small storefront credit appears below the assistant.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small></span><input type="checkbox" name="leosearch_settings[show_branding]" value="yes" <?php checked( $settings['show_branding'], 'yes' ); ?>></label></div></section>
				<footer class="leo-save"><span class="leo-save-status"><?php esc_html_e( 'Configure CartMuse, then save your changes.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></span><?php submit_button( __( 'Save changes', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'primary', 'submit', false ); ?></footer>
			</form>
		</div>
		<?php
	}

	public function register_rest_routes(): void {
		register_rest_route( 'leosearch/v1', '/status', array(
			'methods'             => 'GET',
			'callback'            => fn() => rest_ensure_response( array( 'ready' => true, 'version' => LEOSEARCH_VERSION ) ),
			'permission_callback' => fn() => current_user_can( 'manage_woocommerce' ),
		) );
		register_rest_route( 'leosearch/v1', '/index', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'index_batch' ),
			'permission_callback' => fn() => current_user_can( 'manage_woocommerce' ),
			'args'                => array( 'page' => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ) ),
		) );
		register_rest_route( 'leosearch/v1', '/search', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'public_search' ),
			'permission_callback' => '__return_true',
			'args'                => array( 'q' => array( 'required' => true, 'type' => 'string', 'minLength' => 2 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ) ),
		) );
		register_rest_route( 'leosearch/v1', '/ai-search', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'ai_search' ),
			'permission_callback' => '__return_true',
			'args'                => array( 'q' => array( 'required' => true, 'type' => 'string', 'minLength' => 2 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ) ),
		) );
		register_rest_route( 'leosearch/v1', '/test-ai', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'test_ai' ),
			'permission_callback' => fn() => current_user_can( 'manage_woocommerce' ),
		) );
		register_rest_route( 'leosearch/v1', '/assistant', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'assistant' ),
			'permission_callback' => '__return_true',
			'args' => array( 'message' => array( 'required' => true, 'type' => 'string', 'minLength' => 2, 'maxLength' => 500 ), 'history' => array( 'type' => 'array', 'default' => array() ) ),
		) );
		register_rest_route( 'leosearch/v1', '/event', array(
			'methods' => 'POST', 'callback' => array( $this, 'track_event' ), 'permission_callback' => '__return_true',
			'args' => array( 'type' => array( 'required' => true, 'type' => 'string', 'enum' => array( 'product_click', 'add_to_cart' ) ), 'product_id' => array( 'required' => true, 'type' => 'integer', 'minimum' => 1 ), 'query' => array( 'type' => 'string', 'maxLength' => 250, 'default' => '' ), 'source' => array( 'type' => 'string', 'enum' => array( 'search', 'assistant' ), 'default' => 'search' ) ),
		) );
		register_rest_route( 'leosearch/v1', '/external/search', array( 'methods' => 'GET', 'callback' => array( $this, 'external_search' ), 'permission_callback' => array( $this, 'external_api_permission' ), 'args' => array( 'q' => array( 'required' => true, 'type' => 'string', 'minLength' => 2 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 12 ) ) ) );
		register_rest_route( 'leosearch/v1', '/external/assistant', array( 'methods' => 'POST', 'callback' => array( $this, 'external_assistant' ), 'permission_callback' => array( $this, 'external_api_permission' ), 'args' => array( 'message' => array( 'required' => true, 'type' => 'string', 'minLength' => 2, 'maxLength' => 500 ), 'history' => array( 'type' => 'array', 'default' => array() ) ) ) );
	}

	public function external_api_permission( WP_REST_Request $request ) {
		$settings = get_option( 'leosearch_settings', array() );
		$stored = (string) get_option( 'leosearch_external_api_key', '' );
		$provided = trim( (string) $request->get_header( 'X-LeoSearch-Key' ) );
		if ( ! $provided && preg_match( '/^Bearer\s+(.+)$/i', (string) $request->get_header( 'Authorization' ), $match ) ) { $provided = trim( $match[1] ); }
		return 'yes' === ( $settings['enabled'] ?? 'yes' ) && 'yes' === ( $settings['api_enabled'] ?? 'no' ) && $stored && hash_equals( $stored, $provided ) ? true : new WP_Error( 'leosearch_api_unauthorized', __( 'Invalid or disabled CartMuse API key.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 401 ) );
	}

	public function external_search( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->allow_request( 'external', 60 ) ) { return new WP_REST_Response( array( 'code' => 'leosearch_rate_limit', 'message' => __( 'API rate limit exceeded.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ), 429 ); }
		$result = LeoSearch_AI::search( (string) $request['q'], (int) $request['limit'] );
		$result['products'] = LeoSearch_Search::decorate( $result['products'] ?? array() );
		return rest_ensure_response( $result );
	}

	public function external_assistant( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->allow_request( 'external', 60 ) ) { return new WP_REST_Response( array( 'code' => 'leosearch_rate_limit', 'message' => __( 'API rate limit exceeded.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ), 429 ); }
		return rest_ensure_response( LeoSearch_Assistant::respond( (string) $request['message'], (array) $request['history'] ) );
	}

	public function public_search( WP_REST_Request $request ) {
		if ( ! $this->allow_request( 'keyword', 60 ) ) { return new WP_Error( 'leosearch_rate_limit', __( 'Too many search requests. Please try again shortly.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 429 ) ); }
		return rest_ensure_response( LeoSearch_Search::decorate( LeoSearch_Search::query( (string) $request['q'], (int) ( $request['limit'] ?: 12 ) ) ) );
	}

	private function allow_request( string $scope, int $limit ): bool {
		$key = 'leosearch_' . sanitize_key( $scope ) . '_rate_' . md5( $this->client_ip() );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) { return false; }
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	private function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return '' === $ip ? 'unknown' : $ip;
	}

	public function rotate_api_key(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'leosearch_rotate_api_key' ) ) { wp_die( esc_html__( 'You cannot rotate this key.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); }
		update_option( 'leosearch_external_api_key', 'leo_' . wp_generate_password( 40, false, false ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=leosearch#integrations' ) ); exit;
	}

	public function track_event( WP_REST_Request $request ): WP_REST_Response {
		$rate_key = 'leosearch_event_rate_' . md5( $this->client_ip() );
		$events = (int) get_transient( $rate_key );
		if ( $events >= 120 ) { return new WP_REST_Response( array( 'recorded' => false ), 429 ); }
		set_transient( $rate_key, $events + 1, MINUTE_IN_SECONDS );
		LeoSearch_Analytics::record( sanitize_key( $request['type'] ), absint( $request['product_id'] ), (string) $request['query'], sanitize_key( $request['source'] ) );
		return rest_ensure_response( array( 'recorded' => true ) );
	}

	public function export_analytics(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'leosearch_export' ) ) { wp_die( esc_html__( 'You cannot export this data.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); }
		global $wpdb;
		nocache_headers(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename=leosearch-analytics-' . gmdate( 'Y-m-d' ) . '.csv' );
		$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $output, array( 'record', 'query', 'results', 'event', 'product_id', 'source', 'date_utc' ) );
		$logs_table = LeoSearch_Analytics::logs_table();
		$logs = $wpdb->get_results( $wpdb->prepare( 'SELECT query_text, result_count, created_at FROM %i ORDER BY created_at DESC', $logs_table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $logs as $row ) { fputcsv( $output, array( 'query', $row['query_text'], $row['result_count'], '', '', 'search', $row['created_at'] ) ); }
		$events = $wpdb->get_results( $wpdb->prepare( 'SELECT event_type, product_id, query_text, source, created_at FROM %i ORDER BY created_at DESC', LeoSearch_Analytics::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $events as $row ) { fputcsv( $output, array( 'event', $row['query_text'], '', $row['event_type'], $row['product_id'], $row['source'], $row['created_at'] ) ); }
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function assistant( WP_REST_Request $request ) {
		$settings = get_option( 'leosearch_settings', array() );
		if ( 'yes' !== ( $settings['enabled'] ?? 'yes' ) || 'yes' !== ( $settings['assistant_enabled'] ?? 'yes' ) ) {
			return new WP_Error( 'leosearch_assistant_disabled', __( 'The shopping assistant is disabled.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 503 ) );
		}
		$rate_key = 'leosearch_assistant_rate_' . md5( $this->client_ip() );
		$requests = (int) get_transient( $rate_key );
		if ( $requests >= 15 ) { return new WP_Error( 'leosearch_rate_limit', __( 'Too many messages. Please try again shortly.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 429 ) ); }
		set_transient( $rate_key, $requests + 1, MINUTE_IN_SECONDS );
		return rest_ensure_response( LeoSearch_Assistant::respond( (string) $request['message'], (array) $request['history'] ) );
	}

	public function test_ai() {
		$result = LeoSearch_AI::search( 'red shoes under 100', 1, true );
		if ( 'ai' !== ( $result['mode'] ?? '' ) ) {
			return new WP_Error( 'leosearch_connection_failed', __( 'Connection failed. Save valid provider settings and try again.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'success' => true, 'message' => __( 'Connection successful.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ) );
	}

	public function ai_search( WP_REST_Request $request ) {
		$settings = get_option( 'leosearch_settings', array() );
		if ( 'yes' !== ( $settings['enabled'] ?? 'yes' ) ) {
			return new WP_Error( 'leosearch_disabled', __( 'CartMuse is disabled.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 503 ) );
		}
		$rate_key = 'leosearch_rate_' . md5( $this->client_ip() );
		$requests = (int) get_transient( $rate_key );
		if ( $requests >= 30 ) {
			return new WP_Error( 'leosearch_rate_limit', __( 'Too many search requests. Please try again shortly.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), array( 'status' => 429 ) );
		}
		set_transient( $rate_key, $requests + 1, MINUTE_IN_SECONDS );
		$result = LeoSearch_AI::search( (string) $request['q'], (int) ( $request['limit'] ?: 12 ) );
		$result['products'] = LeoSearch_Search::decorate( $result['products'] ?? array() );
		return rest_ensure_response( $result );
	}

	public function index_batch( WP_REST_Request $request ): WP_REST_Response {
		$ids = LeoSearch_Indexer::product_ids( (int) $request['page'], 50 );
		$indexed = 0;
		foreach ( $ids as $id ) {
			$indexed += LeoSearch_Indexer::index_product( (int) $id ) ? 1 : 0;
		}
		return rest_ensure_response( array( 'indexed' => $indexed, 'total' => LeoSearch_Indexer::count(), 'done' => count( $ids ) < 50 ) );
	}

	public function sync_product( int $post_id, WP_Post $post ): void {
		if ( ! wp_is_post_revision( $post_id ) ) {
			LeoSearch_Indexer::index_product( $post_id );
		}
	}

	public function delete_product( int $post_id ): void {
		if ( in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true ) ) {
			LeoSearch_Indexer::delete_product( $post_id );
		}
	}

	private function register_cli(): void {
		WP_CLI::add_command( 'leosearch index', function() {
			$page = 1;
			$total = 0;
			do {
				$ids = LeoSearch_Indexer::product_ids( $page++, 100 );
				foreach ( $ids as $id ) {
					$total += LeoSearch_Indexer::index_product( (int) $id ) ? 1 : 0;
				}
			} while ( count( $ids ) === 100 );
			WP_CLI::success( sprintf( 'Indexed %d products and variations.', $total ) );
		} );
	}
}
