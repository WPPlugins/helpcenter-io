<?php
/**
 * Puts the widget script on the site's pages.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * One script, `init.js`, draws both the widget and every FAQ section on a
 * page. It is printed on pages that show the widget, and on any page with a
 * FAQ section even when the widget is off there (`widgetEnabled: false`).
 */
final class HelpCenter_IO_Frontend {

	const HANDLE = 'helpcenter-io-loader';

	/**
	 * Whether the loader is already queued for this page.
	 *
	 * @var bool
	 */
	private static $queued = false;

	/**
	 * Whether this page shows the widget, decided once per request.
	 *
	 * @var bool|null
	 */
	private static $shows_widget = null;

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'the_content', array( __CLASS__, 'detect_pasted_sections' ), 99 );
		add_filter( 'widget_block_content', array( __CLASS__, 'detect_pasted_sections' ), 99 );
		add_filter( 'wp_consent_api_registered_' . plugin_basename( HELPCENTER_IO_FILE ), '__return_true' );
	}

	public static function enqueue(): void {
		if ( self::shows_widget() ) {
			self::require_loader();
		}
	}

	/**
	 * Queue the loader for this page. Called by the FAQ block and shortcode as
	 * they render, which may be after the head was printed: the loader goes
	 * in the footer, so it still makes it onto the page.
	 */
	public static function require_loader(): void {
		if ( self::$queued || ! HelpCenter_IO_Connection::has_widget_id() ) {
			return;
		}

		self::$queued = true;

		wp_enqueue_script(
			self::HANDLE,
			HelpCenter_IO_Environment::script_url(),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- HelpCenter.io serves the current widget at a fixed address; a version would only defeat its cache.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);

		wp_add_inline_script( self::HANDLE, self::inline_script(), 'before' );
	}

	/**
	 * A FAQ section pasted as HTML (a Custom HTML block, a page builder's
	 * code widget) needs the loader as much as the block does.
	 *
	 * @param string $content Rendered content.
	 */
	public static function detect_pasted_sections( $content ) {
		if ( is_string( $content ) && false !== strpos( $content, 'hc-faq-section' ) ) {
			self::require_loader();
		}

		return $content;
	}

	/**
	 * Whether the widget appears on the page being served.
	 */
	public static function shows_widget(): bool {
		if ( null !== self::$shows_widget ) {
			return self::$shows_widget;
		}

		$settings = HelpCenter_IO_Settings::all();
		$shows    = HelpCenter_IO_Connection::has_widget_id()
			&& $settings['widget_enabled']
			&& ! is_admin()
			&& ! is_feed()
			&& ! is_embed()
			&& ! wp_doing_ajax()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& self::path_is_included( self::request_path(), (string) $settings['pages_mode'], (string) $settings['pages'] );

		/**
		 * Filters whether the widget appears on the page being served.
		 *
		 * @param bool $shows Whether the widget appears.
		 */
		self::$shows_widget = (bool) apply_filters( 'helpcenter_io_show_widget', $shows );

		return self::$shows_widget;
	}

	/**
	 * Whether the page rules include a path.
	 *
	 * @param string $path     The page's path, relative to the site's home.
	 * @param string $mode     `all`, `only` or `except`.
	 * @param string $patterns One pattern per line; `*` matches anything.
	 */
	public static function path_is_included( string $path, string $mode, string $patterns ): bool {
		if ( 'all' === $mode ) {
			return true;
		}

		$matches = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $patterns ) as $pattern ) {
			$pattern = trim( $pattern );
			if ( '' !== $pattern && self::path_matches( $path, $pattern ) ) {
				$matches = true;
				break;
			}
		}

		return 'only' === $mode ? $matches : ! $matches;
	}

	/**
	 * Whether a path matches one pattern. Trailing slashes are ignored, and
	 * `*` stands for any run of characters, `/` included.
	 */
	public static function path_matches( string $path, string $pattern ): bool {
		$normalize = static function ( string $value ): string {
			$value = '/' . trim( strtolower( $value ), '/' );

			return '/' === $value ? '/' : $value;
		};

		$regex = '#^' . str_replace( '\*', '.*', preg_quote( $normalize( $pattern ), '#' ) ) . '/?$#';

		return 1 === preg_match( $regex, $normalize( $path ) );
	}

	/**
	 * The requested path, relative to the site's home (a site installed under
	 * `/blog` sees `/blog/pricing` as `/pricing`).
	 */
	private static function request_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		if ( '' !== $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}

		return '' === $path ? '/' : $path;
	}

	/**
	 * The options the loader reads (`window.hcOptions`) for this page.
	 *
	 * @return array<string, mixed>
	 */
	public static function options(): array {
		$settings = HelpCenter_IO_Settings::all();

		$options = array( 'app_id' => (string) $settings['app_id'] );

		if ( ! HelpCenter_IO_Environment::is_production() ) {
			$options['env'] = HelpCenter_IO_Environment::name();
		}

		if ( ! self::shows_widget() ) {
			$options['widgetEnabled'] = false;
		}

		$language = self::language();
		if ( null !== $language ) {
			$options['lang'] = $language;
		}

		if ( 'bottom-left' === $settings['position'] ) {
			$options['position'] = 'bottom-left';
		}

		if ( ! $settings['show_launcher'] ) {
			$options['showButton'] = false;
		}

		if ( ! $settings['proactive_messages'] ) {
			$options['nudgesEnabled'] = false;
		}

		$token = HelpCenter_IO_Sso::token_for_current_user();
		if ( null !== $token ) {
			$options['jwt'] = $token;
		}

		/**
		 * Filters the widget options (`window.hcOptions`) for the page being
		 * served. Functions cannot be passed here; set them in your own script
		 * on `window.hcOptions` before the loader runs.
		 *
		 * @param array<string, mixed> $options Options, as JSON.
		 */
		return (array) apply_filters( 'helpcenter_io_widget_options', $options );
	}

	/**
	 * The help center language for this page, or null for the help center's
	 * own default.
	 */
	public static function language(): ?string {
		$setting = (string) HelpCenter_IO_Settings::get( 'language' );

		if ( 'default' === $setting ) {
			return null;
		}

		if ( 'auto' !== $setting ) {
			return $setting;
		}

		$languages = HelpCenter_IO_Connection::languages();

		return array() === $languages ? null : HelpCenter_IO_Locale::language_for( determine_locale(), $languages );
	}

	/**
	 * `window.hcOptions`, and the small amount of behaviour JSON cannot carry:
	 * fresh sign-in tokens, cookie consent, and links that open the widget.
	 */
	private static function inline_script(): string {
		$options   = self::options();
		$behaviour = array(
			'consent' => (bool) HelpCenter_IO_Settings::get( 'respect_consent' ),
		);

		if ( isset( $options['jwt'] ) ) {
			$behaviour['tokenUrl']   = esc_url_raw( rest_url( HelpCenter_IO_Rest::NAMESPACE . '/token' ) );
			$behaviour['tokenNonce'] = wp_create_nonce( 'wp_rest' );
		}

		$script = <<<'JS'
(function (options, behaviour) {
	var o = window.hcOptions = Object.assign(window.hcOptions || {}, options);
	if (behaviour.consent && typeof o.analyticsAllowed !== 'function') {
		o.analyticsAllowed = function () {
			return typeof window.wp_has_consent !== 'function' || window.wp_has_consent('statistics');
		};
	}
	if (behaviour.tokenUrl && typeof o.onAuthExpired !== 'function') {
		o.onAuthExpired = function () {
			return fetch(behaviour.tokenUrl, { credentials: 'same-origin', headers: { 'X-WP-Nonce': behaviour.tokenNonce } })
				.then(function (response) { return response.ok ? response.json() : null; })
				.then(function (body) { return body && body.token ? body.token : null; })
				.catch(function () { return null; });
		};
	}
	var openPending = false;
	var readyBefore = o.onWidgetReady;
	o.onWidgetReady = function () {
		if (typeof readyBefore === 'function') { readyBefore.apply(this, arguments); }
		if (openPending && window.hcWidget) { openPending = false; window.hcWidget.show(); }
	};
	document.addEventListener('click', function (event) {
		var trigger = event.target && event.target.closest ? event.target.closest('a[href$="#helpcenter"], .hcio-open-widget') : null;
		if (!trigger || o.widgetEnabled === false) { return; }
		event.preventDefault();
		if (window.hcWidget && typeof window.hcWidget.show === 'function') { window.hcWidget.show(); } else { openPending = true; }
	});
})(%s, %s);
JS;

		return sprintf( $script, wp_json_encode( $options ), wp_json_encode( $behaviour ) );
	}

	/**
	 * For tests: forget what was decided for the previous request.
	 */
	public static function reset(): void {
		self::$queued       = false;
		self::$shows_widget = null;
	}
}
