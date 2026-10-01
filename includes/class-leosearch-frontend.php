<?php
defined( 'ABSPATH' ) || exit;

final class LeoSearch_Frontend {
	private static int $instances = 0;

	public static function boot(): void {
		add_shortcode( 'leosearch-ai-search-shopping-assistant-for-woocommerce', array( __CLASS__, 'render' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_filter( 'get_search_form', array( __CLASS__, 'replace_search_form' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assistant_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_assistant' ) );
	}

	public static function enqueue_assistant_assets(): void {
		$settings = get_option( 'leosearch_settings', array() );
		if ( 'yes' !== ( $settings['enabled'] ?? 'yes' ) ) { return; }
		wp_enqueue_style( 'leosearch-frontend', LEOSEARCH_URL . 'assets/frontend.css', array(), LEOSEARCH_VERSION );
		if ( 'yes' === ( $settings['assistant_enabled'] ?? 'yes' ) ) {
			wp_enqueue_style( 'leosearch-assistant', LEOSEARCH_URL . 'assets/assistant.css', array( 'leosearch-frontend' ), LEOSEARCH_VERSION );
			wp_enqueue_style( 'leosearch-assistant-controls', LEOSEARCH_URL . 'assets/assistant-controls.css', array( 'leosearch-assistant' ), LEOSEARCH_VERSION );
			wp_enqueue_style( 'leosearch-ui-restored', LEOSEARCH_URL . 'assets/ui-restored.css', array( 'leosearch-assistant-controls' ), LEOSEARCH_VERSION );
			wp_add_inline_style( 'leosearch-assistant-controls', '.leo-assistant__close{--leo-assistant-close-bg:' . ( sanitize_hex_color( $settings['assistant_close_bg'] ?? '' ) ?: '#ffffff' ) . ';--leo-assistant-close-text:' . ( sanitize_hex_color( $settings['assistant_close_text'] ?? '' ) ?: '#172554' ) . ';--leo-assistant-close-border:' . ( sanitize_hex_color( $settings['assistant_close_border'] ?? '' ) ?: '#ffffff' ) . '}' );
		} else {
			wp_enqueue_style( 'leosearch-ui-restored', LEOSEARCH_URL . 'assets/ui-restored.css', array( 'leosearch-frontend' ), LEOSEARCH_VERSION );
		}
		wp_enqueue_script( 'leosearch-frontend', LEOSEARCH_URL . 'assets/frontend.js', array(), LEOSEARCH_VERSION, true );
	}

	public static function register_block(): void {
		register_block_type( 'leosearch/search', array(
			'api_version' => 3,
			'title' => __( 'LeoSearch AI Search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ),
			'category' => 'widgets',
			'render_callback' => array( __CLASS__, 'render' ),
		) );
	}

	public static function replace_search_form( string $form ): string {
		$settings = get_option( 'leosearch_settings', array() );
		return 'yes' === ( $settings['replace_native'] ?? 'no' ) ? self::render( 'native' ) : $form;
	}

	public static function render( $context = null ): string {
		$settings = wp_parse_args( get_option( 'leosearch_settings', array() ), array( 'search_button_bg' => '#172554', 'search_button_text' => '#ffffff', 'search_input_bg' => '#ffffff', 'search_input_text' => '#0f172a', 'search_border' => '#d8dee8', 'search_results_bg' => '#ffffff', 'search_title_color' => '#0f172a', 'search_price_color' => '#1d4ed8', 'search_icon_color' => '#64748b', 'search_status_color' => '#64748b', 'search_card_border' => '#eef2f7', 'search_height' => 54, 'search_font_size' => 16 ) );
		if ( 'yes' !== ( $settings['enabled'] ?? 'yes' ) ) { return ''; }
		self::$instances++;
		wp_enqueue_style( 'leosearch-frontend', LEOSEARCH_URL . 'assets/frontend.css', array(), LEOSEARCH_VERSION );
		wp_enqueue_style( 'leosearch-ui-restored', LEOSEARCH_URL . 'assets/ui-restored.css', array( 'leosearch-frontend' ), LEOSEARCH_VERSION );
		$accent = sanitize_hex_color( $settings['accent_color'] ?? '#2563eb' ) ?: '#2563eb';
		$inline_css = '.leosearch .leosearch__form:focus-within{border-color:' . $accent . '!important}';
		if ( 'list' === ( $settings['results_layout'] ?? 'grid' ) ) { $inline_css .= '.leosearch--list .leosearch__results{grid-template-columns:1fr!important}.leosearch--list .leosearch__card img{width:76px!important;height:76px!important}'; } else { $inline_css .= '.leosearch--grid .leosearch__results{grid-template-columns:repeat(2,minmax(0,1fr))!important}@media(max-width:700px){.leosearch--grid .leosearch__results{grid-template-columns:1fr!important}}'; }
		wp_add_inline_style( 'leosearch-frontend', $inline_css );
		wp_enqueue_script( 'leosearch-frontend', LEOSEARCH_URL . 'assets/frontend.js', array(), LEOSEARCH_VERSION, true );
		$id = 'leosearch-' . self::$instances;
		ob_start();
		?>
		<div class="leosearch leosearch--<?php echo esc_attr( $settings['results_layout'] ?? 'grid' ); ?><?php echo 'native' === $context ? ' leosearch--native' : ''; ?>" style="--leo-search-width:<?php echo esc_attr( max( 220, min( 800, absint( $settings['search_width'] ?? 360 ) ) ) ); ?>px;--leo-search-height:<?php echo esc_attr( max( 40, min( 100, absint( $settings['search_height'] ?? 54 ) ) ) ); ?>px;--leo-search-font-size:<?php echo esc_attr( max( 12, min( 28, absint( $settings['search_font_size'] ?? 16 ) ) ) ); ?>px;--leo-search-button:<?php echo esc_attr( $settings['search_button_bg'] ); ?>;--leo-search-button-text:<?php echo esc_attr( $settings['search_button_text'] ); ?>;--leo-search-input:<?php echo esc_attr( $settings['search_input_bg'] ); ?>;--leo-search-input-text:<?php echo esc_attr( $settings['search_input_text'] ); ?>;--leo-search-border:<?php echo esc_attr( $settings['search_border'] ); ?>;--leo-search-results:<?php echo esc_attr( $settings['search_results_bg'] ); ?>;--leo-search-title:<?php echo esc_attr( $settings['search_title_color'] ); ?>;--leo-search-price:<?php echo esc_attr( $settings['search_price_color'] ); ?>;--leo-search-icon:<?php echo esc_attr( $settings['search_icon_color'] ); ?>;--leo-search-status:<?php echo esc_attr( $settings['search_status_color'] ); ?>;--leo-search-card-border:<?php echo esc_attr( $settings['search_card_border'] ); ?>" id="<?php echo esc_attr( $id ); ?>" data-endpoint="<?php echo esc_url( rest_url( 'leosearch/v1/ai-search' ) ); ?>" data-event-endpoint="<?php echo esc_url( rest_url( 'leosearch/v1/event' ) ); ?>">
			<form class="leosearch__form" role="search">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-input"><?php esc_html_e( 'Search products', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></label>
				<svg aria-hidden="true" viewBox="0 0 24 24"><path d="m21 21-4.3-4.3m2.3-5.2A7.5 7.5 0 1 1 4 11.5a7.5 7.5 0 0 1 15 0Z"/></svg>
				<input id="<?php echo esc_attr( $id ); ?>-input" type="search" autocomplete="off" placeholder="<?php echo esc_attr( $settings['placeholder'] ?? __( 'What are you looking for?', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); ?>">
				<button type="submit"><?php esc_html_e( 'Search', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button>
			</form>
			<div class="leosearch__panel" hidden>
				<div class="leosearch__status" role="status" aria-live="polite"></div>
				<div class="leosearch__results"></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	public static function render_assistant(): void {
		$settings = wp_parse_args( get_option( 'leosearch_settings', array() ), array( 'quick_question_1' => 'Show products under $50', 'quick_question_2' => 'Only in-stock options', 'quick_question_3' => 'Help me compare', 'assistant_subtitle' => __( 'AI shopping assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ), 'show_branding' => 'no', 'assistant_primary' => '#172554', 'assistant_primary_text' => '#ffffff', 'assistant_window_bg' => '#f7f9fc', 'assistant_message_bg' => '#ffffff', 'assistant_message_text' => '#243047', 'assistant_user_bg' => '#2563eb', 'assistant_user_text' => '#ffffff', 'assistant_input_bg' => '#ffffff', 'assistant_input_text' => '#334155', 'assistant_chip_bg' => '#ffffff', 'assistant_chip_text' => '#334155', 'assistant_close_bg' => '#ffffff', 'assistant_close_text' => '#172554', 'assistant_close_border' => '#ffffff' ) );
		if ( 'yes' !== ( $settings['enabled'] ?? 'yes' ) || 'yes' !== ( $settings['assistant_enabled'] ?? 'yes' ) ) { return; }
		wp_enqueue_style( 'leosearch-frontend', LEOSEARCH_URL . 'assets/frontend.css', array(), LEOSEARCH_VERSION );
		wp_enqueue_style( 'leosearch-assistant', LEOSEARCH_URL . 'assets/assistant.css', array( 'leosearch-frontend' ), LEOSEARCH_VERSION );
		wp_enqueue_style( 'leosearch-ui-restored', LEOSEARCH_URL . 'assets/ui-restored.css', array( 'leosearch-assistant' ), LEOSEARCH_VERSION );
		wp_add_inline_style( 'leosearch-assistant', '.leo-assistant__launcher,.leo-assistant__window>header,.leo-assistant__form button{background:var(--leo-assistant-primary)!important;color:var(--leo-assistant-primary-text)!important}.leo-assistant__messages{background:var(--leo-assistant-window)!important}.leo-message--assistant{background:var(--leo-assistant-message)!important;color:var(--leo-assistant-message-text)!important}.leo-message--user{background:var(--leo-assistant-user)!important;color:var(--leo-assistant-user-text)!important}.leo-assistant__form input{background:var(--leo-assistant-input)!important;color:var(--leo-assistant-input-text)!important}.leo-assistant__suggestions button{background:var(--leo-assistant-chip)!important;color:var(--leo-assistant-chip-text)!important}.leo-assistant__close{display:grid!important;place-items:center!important;width:38px!important;height:38px!important;min-width:38px!important;padding:0!important;border:1px solid var(--leo-assistant-close-border)!important;border-radius:10px!important;background:var(--leo-assistant-close-bg)!important;color:var(--leo-assistant-close-text)!important;font-size:22px!important;line-height:1!important;transition:transform .18s ease,opacity .18s ease!important}.leo-assistant__close:hover{transform:scale(1.06);opacity:.9}' );
		wp_add_inline_style( 'leosearch-assistant', '.leo-assistant__close{--leo-assistant-close-bg:' . ( sanitize_hex_color( $settings['assistant_close_bg'] ) ?: '#ffffff' ) . ';--leo-assistant-close-text:' . ( sanitize_hex_color( $settings['assistant_close_text'] ) ?: '#172554' ) . ';--leo-assistant-close-border:' . ( sanitize_hex_color( $settings['assistant_close_border'] ) ?: '#ffffff' ) . '}' );
		wp_enqueue_script( 'leosearch-frontend', LEOSEARCH_URL . 'assets/frontend.js', array(), LEOSEARCH_VERSION, true );
		?>
		<div class="leo-assistant leo-assistant--<?php echo esc_attr( 'left' === ( $settings['assistant_position'] ?? 'right' ) ? 'left' : 'right' ); ?>" style="--leo-assistant-primary:<?php echo esc_attr( $settings['assistant_primary'] ); ?>;--leo-assistant-primary-text:<?php echo esc_attr( $settings['assistant_primary_text'] ); ?>;--leo-assistant-window:<?php echo esc_attr( $settings['assistant_window_bg'] ); ?>;--leo-assistant-message:<?php echo esc_attr( $settings['assistant_message_bg'] ); ?>;--leo-assistant-message-text:<?php echo esc_attr( $settings['assistant_message_text'] ); ?>;--leo-assistant-user:<?php echo esc_attr( $settings['assistant_user_bg'] ); ?>;--leo-assistant-user-text:<?php echo esc_attr( $settings['assistant_user_text'] ); ?>;--leo-assistant-input:<?php echo esc_attr( $settings['assistant_input_bg'] ); ?>;--leo-assistant-input-text:<?php echo esc_attr( $settings['assistant_input_text'] ); ?>;--leo-assistant-chip:<?php echo esc_attr( $settings['assistant_chip_bg'] ); ?>;--leo-assistant-chip-text:<?php echo esc_attr( $settings['assistant_chip_text'] ); ?>" data-endpoint="<?php echo esc_url( rest_url( 'leosearch/v1/assistant' ) ); ?>" data-event-endpoint="<?php echo esc_url( rest_url( 'leosearch/v1/event' ) ); ?>">
			<button class="leo-assistant__launcher" type="button" aria-label="<?php esc_attr_e( 'Open shopping assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7.25 9.25h9.5l-.7 8.5h-8.1l-.7-8.5Z"/><path d="M9.25 9.25V7.8a2.75 2.75 0 0 1 5.5 0v1.45"/><path d="M18.5 4.5l.55 1.15 1.2.55-1.2.55-.55 1.15-.55-1.15-1.2-.55 1.2-.55.55-1.15Z"/><path d="M5.5 5.75l.35.75.8.35-.8.35-.35.75-.35-.75-.8-.35.8-.35.35-.75Z"/></svg></button>
			<section class="leo-assistant__window" hidden aria-label="<?php esc_attr_e( 'Shopping assistant', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>">
				<header><span class="leo-assistant__avatar"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7.25 9.25h9.5l-.7 8.5h-8.1l-.7-8.5Z"/><path d="M9.25 9.25V7.8a2.75 2.75 0 0 1 5.5 0v1.45"/><path d="M18.5 4.5l.55 1.15 1.2.55-1.2.55-.55 1.15-.55-1.15-1.2-.55 1.2-.55.55-1.15Z"/></svg></span><div><strong><?php echo esc_html( $settings['assistant_name'] ?? 'Leo' ); ?></strong><small><?php echo esc_html( $settings['assistant_subtitle'] ); ?></small></div><button type="button" class="leo-assistant__reset"><?php esc_html_e( 'Start over', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></button><button type="button" class="leo-assistant__close" aria-label="<?php esc_attr_e( 'Close', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>">×</button></header>
				<div class="leo-assistant__messages" aria-live="polite"><p class="leo-message leo-message--assistant"><?php echo esc_html( $settings['welcome_message'] ?? __( 'Hi! Tell me what you need and I’ll help you find the right product.', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ) ); ?></p></div>
				<div class="leo-assistant__suggestions"><?php for ( $i = 1; $i <= 3; $i++ ) : $question = trim( (string) $settings[ 'quick_question_' . $i ] ); if ( $question ) : ?><button type="button"><?php echo esc_html( $question ); ?></button><?php endif; endfor; ?></div>
				<form class="leo-assistant__form"><label class="screen-reader-text" for="leo-assistant-input"><?php esc_html_e( 'Message', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></label><input id="leo-assistant-input" type="text" maxlength="500" autocomplete="off" placeholder="<?php esc_attr_e( 'Ask about products…', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>"><button type="submit" aria-label="<?php esc_attr_e( 'Send', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h12"/><path d="m13 7 5 5-5 5"/></svg></button></form>
				<?php if ( 'yes' === $settings['show_branding'] ) : ?><small class="leo-assistant__branding" style="display:block;padding:4px 12px 9px;text-align:center;background:var(--leo-assistant-window,#fff);color:var(--leo-assistant-message-text,#667085);font-size:9px"><?php esc_html_e( 'Powered by TheLeoPress', 'leosearch-ai-search-shopping-assistant-for-woocommerce' ); ?></small><?php endif; ?>
			</section>
		</div>
		<?php
	}
}
