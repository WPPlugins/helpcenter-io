<?php
/**
 * The HelpCenter.io screen in wp-admin.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * One screen: connect, see what is left to set up (and fix it in a click),
 * then choose where and how the widget shows, list the FAQ sections, and sign
 * WordPress users in.
 *
 * Every change is a POST to admin-post.php, checked against a nonce and the
 * `manage_options` capability, followed by a redirect back with a notice.
 */
final class HelpCenter_IO_Admin {

	const PAGE       = 'helpcenter-io';
	const CAPABILITY = 'manage_options';

	const ACTIONS = array(
		'connect',
		'use_widget_id',
		'disconnect',
		'refresh',
		'allow_site',
		'allow_faq',
		'save',
	);

	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HELPCENTER_IO_FILE ), array( __CLASS__, 'action_links' ) );

		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_helpcenter_io_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function menu(): void {
		add_menu_page(
			__( 'HelpCenter.io', 'helpcenter-io' ),
			__( 'HelpCenter.io', 'helpcenter-io' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' ),
			self::menu_icon(),
			81
		);
	}

	/**
	 * The HelpCenter.io mark, in one colour, so WordPress can tint it to match
	 * the admin colour scheme.
	 */
	private static function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 42 42"><path fill="black" d="' . self::MARK_PATH . '"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icons are data URIs.
	}

	const MARK_PATH = 'M21,0A21,21,0,1,0,42,21,21.062,21.062,0,0,0,21,0Zm8.82,26.88a11.13,11.13,0,0,0,0-11.76l4.41-4.41a16.615,16.615,0,0,1,0,20.58ZM14.7,21A6.188,6.188,0,0,1,21,14.7,6.188,6.188,0,0,1,27.3,21,6.188,6.188,0,0,1,21,27.3,6.188,6.188,0,0,1,14.7,21ZM31.29,7.77l-4.41,4.41a11.13,11.13,0,0,0-11.76,0L10.71,7.77a16.615,16.615,0,0,1,20.58,0ZM7.77,10.71l4.41,4.41a11.13,11.13,0,0,0,0,11.76L7.77,31.29a16.615,16.615,0,0,1,0-20.58Zm2.94,23.52,4.41-4.41a11.13,11.13,0,0,0,11.76,0l4.41,4.41a16.615,16.615,0,0,1-20.58,0Z';

	/**
	 * @param string $hook The admin page being loaded.
	 */
	public static function assets( string $hook ): void {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}

		wp_enqueue_style( 'helpcenter-io-admin', HELPCENTER_IO_URL . 'assets/admin.css', array(), HELPCENTER_IO_VERSION );
		wp_enqueue_script( 'helpcenter-io-admin', HELPCENTER_IO_URL . 'assets/admin.js', array( 'wp-i18n' ), HELPCENTER_IO_VERSION, true );
		wp_set_script_translations( 'helpcenter-io-admin', 'helpcenter-io', HELPCENTER_IO_DIR . 'languages' );
	}

	/**
	 * @param array<string, string> $links The plugin's links on the Plugins screen.
	 * @return array<string, string>
	 */
	public static function action_links( array $links ): array {
		$label = HelpCenter_IO_Connection::has_widget_id() ? __( 'Settings', 'helpcenter-io' ) : __( 'Connect', 'helpcenter-io' );

		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html( $label ) . '</a>' );

		return $links;
	}

	/**
	 * A nudge on the Plugins screen until a help center is connected.
	 */
	public static function setup_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( self::CAPABILITY ) || HelpCenter_IO_Connection::has_widget_id() ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p></div>',
			esc_html__( 'HelpCenter.io is almost ready.', 'helpcenter-io' ),
			esc_html__( 'Connect your help center to add the smart widget and FAQ sections to this site.', 'helpcenter-io' ),
			esc_url( self::url() ),
			esc_html__( 'Connect HelpCenter.io', 'helpcenter-io' )
		);
	}

	/**
	 * This screen's address.
	 *
	 * @param array<string, string> $args Query arguments to add.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/*
	 * Handlers.
	 */

	public static function handle_connect(): void {
		self::verify( 'connect' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$key = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		if ( '' === $key ) {
			self::back( 'error', __( 'Paste an API key to connect.', 'helpcenter-io' ) );
		}

		$api  = new HelpCenter_IO_Api( $key );
		$site = $api->site();
		if ( is_wp_error( $site ) ) {
			self::back( 'error', $site->get_error_message() );
		}

		$widget = $api->widget();
		if ( is_wp_error( $widget ) ) {
			self::back( 'error', $widget->get_error_message() );
		}

		HelpCenter_IO_Settings::set_api_key( $key );
		HelpCenter_IO_Settings::update( array( 'widget_enabled' => true ) );

		$refreshed = HelpCenter_IO_Connection::refresh();
		if ( is_wp_error( $refreshed ) ) {
			self::back( 'error', $refreshed->get_error_message() );
		}

		/* translators: %s: the help center's name. */
		$connected = sprintf( __( 'Connected to %s.', 'helpcenter-io' ), (string) ( $site['name'] ?? $site['subdomain'] ?? '' ) );

		// A failure here is not a failed connection: the Setup card keeps its Allow button.
		if ( true === HelpCenter_IO_Connection::allow_this_site_if_needed() ) {
			/* translators: %s: this website's host name. */
			$connected .= ' ' . sprintf( __( '%s can now show the widget.', 'helpcenter-io' ), HelpCenter_IO_Hosts::site_host() );
		}

		self::back( 'success', $connected );
	}

	public static function handle_use_widget_id(): void {
		self::verify( 'use_widget_id' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$app_id = isset( $_POST['app_id'] ) ? sanitize_text_field( wp_unslash( $_POST['app_id'] ) ) : '';
		$app_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $app_id );
		if ( '' === $app_id ) {
			self::back( 'error', __( 'Paste your widget ID. It is the app_id in the widget code on the Embeddables page.', 'helpcenter-io' ) );
		}

		HelpCenter_IO_Settings::update(
			array(
				'app_id'         => $app_id,
				'widget_enabled' => true,
			)
		);

		self::back( 'success', __( 'Widget ID saved. The widget now loads on your pages.', 'helpcenter-io' ) );
	}

	public static function handle_disconnect(): void {
		self::verify( 'disconnect' );

		HelpCenter_IO_Settings::set_api_key( '' );
		HelpCenter_IO_Settings::update( array( 'app_id' => '' ) );
		HelpCenter_IO_Connection::forget();

		self::back( 'success', __( 'Disconnected. The widget and FAQ sections no longer load on this site.', 'helpcenter-io' ) );
	}

	public static function handle_refresh(): void {
		self::verify( 'refresh' );

		$result = HelpCenter_IO_Connection::refresh();
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}

		self::back( 'success', __( 'Checked with HelpCenter.io.', 'helpcenter-io' ) );
	}

	public static function handle_allow_site(): void {
		self::verify( 'allow_site' );

		$result = HelpCenter_IO_Connection::allow_this_site();
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}

		self::back(
			'success',
			/* translators: %s: this website's host name. */
			sprintf( __( '%s can now show the widget. Help center pages pick up the change within a few minutes.', 'helpcenter-io' ), HelpCenter_IO_Hosts::site_host() )
		);
	}

	public static function handle_allow_faq(): void {
		self::verify( 'allow_faq' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$target = isset( $_POST['section'] ) ? sanitize_text_field( wp_unslash( $_POST['section'] ) ) : '';

		$sections = HelpCenter_IO_Connection::faq_sections( true );
		if ( is_wp_error( $sections ) ) {
			self::back( 'error', $sections->get_error_message() );
		}

		$allowed = 0;
		foreach ( $sections as $section ) {
			if ( $section['allowed_here'] || ( 'all' !== $target && (string) $section['id'] !== $target ) ) {
				continue;
			}

			$result = HelpCenter_IO_Connection::allow_faq_section_here( (int) $section['id'] );
			if ( is_wp_error( $result ) ) {
				self::back( 'error', $result->get_error_message() );
			}
			++$allowed;
		}

		self::back(
			'success',
			sprintf(
				/* translators: 1: number of FAQ sections, 2: this website's host name. */
				_n( '%1$d FAQ section can now show on %2$s.', '%1$d FAQ sections can now show on %2$s.', $allowed, 'helpcenter-io' ),
				$allowed,
				HelpCenter_IO_Hosts::site_host()
			)
		);
	}

	public static function handle_save(): void {
		self::verify( 'save' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$posted = isset( $_POST['helpcenter_io'] ) && is_array( $_POST['helpcenter_io'] ) ? wp_unslash( $_POST['helpcenter_io'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every key is sanitized by HelpCenter_IO_Settings::sanitize().
		// phpcs:enable

		$values = array();
		foreach ( array( 'position', 'language', 'pages_mode', 'pages', 'sso_issuer', 'sso_audience' ) as $field ) {
			if ( isset( $posted[ $field ] ) ) {
				$values[ $field ] = $posted[ $field ];
			}
		}
		foreach ( array( 'widget_enabled', 'show_launcher', 'proactive_messages', 'faq_schema', 'respect_consent', 'sso_enabled' ) as $toggle ) {
			$values[ $toggle ] = ! empty( $posted[ $toggle ] );
		}
		$values['sso_roles'] = isset( $posted['sso_roles'] ) ? (array) $posted['sso_roles'] : array();

		$secret = isset( $posted['sso_secret'] ) ? trim( (string) $posted['sso_secret'] ) : '';
		if ( '' !== $secret ) {
			HelpCenter_IO_Settings::set_sso_secret( $secret );
		}

		if ( $values['sso_enabled'] && '' === HelpCenter_IO_Settings::sso_secret() ) {
			$values['sso_enabled'] = false;
			HelpCenter_IO_Settings::update( $values );
			self::back( 'error', __( 'Settings saved, but sign-in stays off until you paste the shared secret.', 'helpcenter-io' ) );
		}

		HelpCenter_IO_Settings::update( $values );

		self::back( 'success', __( 'Settings saved.', 'helpcenter-io' ) );
	}

	private static function verify( string $action ): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change HelpCenter.io settings.', 'helpcenter-io' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'helpcenter_io_' . $action );
	}

	/**
	 * Back to the screen, with a notice for this user.
	 *
	 * @param string $type    `success` or `error`.
	 * @param string $message What to say.
	 */
	private static function back( string $type, string $message ): void {
		set_transient(
			'helpcenter_io_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( self::url() );
		exit;
	}

	/*
	 * The screen.
	 */

	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$connected = HelpCenter_IO_Connection::has_api_key();
		$manual    = ! $connected && HelpCenter_IO_Connection::has_widget_id();

		// The status must be current when someone comes to fix it. Once a
		// minute at most: the screen reloads after every save.
		if ( $connected && (int) ( HelpCenter_IO_Connection::snapshot()['checked_at'] ?? 0 ) < time() - MINUTE_IN_SECONDS ) {
			$refreshed = HelpCenter_IO_Connection::refresh();
			if ( is_wp_error( $refreshed ) ) {
				self::print_notice( 'error', $refreshed->get_error_message() );
			}
		}

		echo '<div class="wrap hcio">';
		self::header( $connected, $manual );
		self::flash();

		if ( ! $connected && ! $manual ) {
			self::connect_screen();
		} else {
			echo '<div class="hcio-layout"><div class="hcio-main">';
			self::status_card( $connected );
			self::settings_form( $connected );
			self::faq_card( $connected );
			echo '</div><aside class="hcio-aside">';
			self::connection_card( $connected );
			self::tips_card();
			echo '</aside></div>';
			self::action_forms();
		}

		echo '</div>';
	}

	private static function header( bool $connected, bool $manual ): void {
		$site = HelpCenter_IO_Connection::site();
		?>
		<header class="hcio-header">
			<svg class="hcio-header__mark" viewBox="0 0 42 42" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr( self::MARK_PATH ); ?>"/></svg>
			<div class="hcio-header__text">
				<h1><?php esc_html_e( 'HelpCenter.io', 'helpcenter-io' ); ?></h1>
				<p><?php esc_html_e( 'Smart widget and FAQ sections for this site.', 'helpcenter-io' ); ?></p>
			</div>
			<?php if ( $connected ) : ?>
				<span class="hcio-pill hcio-pill--ok"><span class="hcio-dot" aria-hidden="true"></span>
					<?php
					/* translators: %s: the help center's name. */
					echo esc_html( sprintf( __( 'Connected to %s', 'helpcenter-io' ), (string) ( $site['name'] ?? '' ) ) );
					?>
				</span>
			<?php elseif ( $manual ) : ?>
				<span class="hcio-pill"><span class="hcio-dot" aria-hidden="true"></span><?php esc_html_e( 'Widget ID only', 'helpcenter-io' ); ?></span>
			<?php endif; ?>
		</header>
		<hr class="wp-header-end">
		<?php
	}

	private static function flash(): void {
		$key    = 'helpcenter_io_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}

		delete_transient( $key );
		self::print_notice( (string) $notice['type'], (string) $notice['message'] );
	}

	private static function print_notice( string $type, string $message ): void {
		printf(
			'<div class="notice notice-%1$s is-dismissible hcio-notice"><p>%2$s</p></div>',
			'success' === $type ? 'success' : 'error',
			esc_html( $message )
		);
	}

	private static function connect_screen(): void {
		?>
		<section class="hcio-card hcio-connect" aria-labelledby="hcio-connect-title">
			<div class="hcio-connect__intro">
				<h2 id="hcio-connect-title"><?php esc_html_e( 'Connect your help center', 'helpcenter-io' ); ?></h2>
				<p><?php esc_html_e( 'Connect once and this plugin installs the widget, allows this site to show it, and lists your FAQ sections in the block editor.', 'helpcenter-io' ); ?></p>
			</div>

			<ol class="hcio-steps">
				<li>
					<strong><?php esc_html_e( 'Open your API keys', 'helpcenter-io' ); ?></strong>
					<span>
						<?php
						printf(
							/* translators: %s: link to the HelpCenter.io dashboard. */
							esc_html__( 'In %s, go to Settings → API keys.', 'helpcenter-io' ),
							'<a href="' . esc_url( HelpCenter_IO_Environment::dashboard_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'HelpCenter.io', 'helpcenter-io' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'helpcenter-io' ) . '</span></a>'
						);
						?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Create a key', 'helpcenter-io' ); ?></strong>
					<span><?php esc_html_e( 'Name it “WordPress” and choose Read & write, so the plugin can allow this site for you.', 'helpcenter-io' ); ?></span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Paste it below', 'helpcenter-io' ); ?></strong>
					<span><?php esc_html_e( 'The key stays on this server. Visitors never see it.', 'helpcenter-io' ); ?></span>
				</li>
			</ol>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hcio-connect__form">
				<input type="hidden" name="action" value="helpcenter_io_connect">
				<?php wp_nonce_field( 'helpcenter_io_connect' ); ?>
				<label for="hcio-api-key"><?php esc_html_e( 'API key', 'helpcenter-io' ); ?></label>
				<div class="hcio-inline">
					<input type="password" id="hcio-api-key" name="api_key" class="regular-text code" autocomplete="off" spellcheck="false" required>
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Connect', 'helpcenter-io' ); ?></button>
				</div>
			</form>

			<details class="hcio-alt">
				<summary><?php esc_html_e( 'No API key? Use your widget ID instead', 'helpcenter-io' ); ?></summary>
				<p><?php esc_html_e( 'The widget ID is the app_id in the widget code on the Embeddables page of HelpCenter.io. With an ID alone you add this site to the help center’s allowed websites yourself, and paste each FAQ section’s key.', 'helpcenter-io' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hcio-inline">
					<input type="hidden" name="action" value="helpcenter_io_use_widget_id">
					<?php wp_nonce_field( 'helpcenter_io_use_widget_id' ); ?>
					<label for="hcio-app-id" class="screen-reader-text"><?php esc_html_e( 'Widget ID', 'helpcenter-io' ); ?></label>
					<input type="text" id="hcio-app-id" name="app_id" class="regular-text code" placeholder="<?php esc_attr_e( 'Widget ID', 'helpcenter-io' ); ?>" autocomplete="off" spellcheck="false" required>
					<button type="submit" class="button"><?php esc_html_e( 'Use this widget', 'helpcenter-io' ); ?></button>
				</form>
			</details>
		</section>
		<?php
	}

	/**
	 * What is done and what is left, each with its fix.
	 */
	private static function status_card( bool $connected ): void {
		$host     = HelpCenter_IO_Hosts::site_host();
		$widget   = HelpCenter_IO_Connection::widget();
		$settings = HelpCenter_IO_Settings::all();
		$items    = array();

		if ( $connected ) {
			$entitlements = (array) ( $widget['entitlements'] ?? array() );
			if ( isset( $entitlements['widget'] ) && ! $entitlements['widget'] ) {
				$items[] = array(
					'state'  => 'error',
					'title'  => __( 'Your plan does not include the widget', 'helpcenter-io' ),
					'detail' => __( 'Upgrade your HelpCenter.io plan to show the widget and FAQ sections on your site.', 'helpcenter-io' ),
					'link'   => array( HelpCenter_IO_Environment::dashboard_url( 'account/billing' ), __( 'See plans', 'helpcenter-io' ) ),
				);
			}

			$allowed = HelpCenter_IO_Connection::site_is_allowed();
			if ( $allowed ) {
				$items[] = array(
					'state'  => 'ok',
					/* translators: %s: this website's host name. */
					'title'  => sprintf( __( '%s may show the widget', 'helpcenter-io' ), $host ),
					'detail' => __( 'This site is on your help center’s Embedding origins.', 'helpcenter-io' ),
				);
			} elseif ( ! empty( $widget['embedding_origins_editable'] ) ) {
				$items[] = array(
					'state'  => 'error',
					/* translators: %s: this website's host name. */
					'title'  => sprintf( __( '%s is not allowed to show the widget yet', 'helpcenter-io' ), $host ),
					'detail' => __( 'HelpCenter.io answers the widget only on websites on its Embedding origins. Until this one is added, the widget does not appear.', 'helpcenter-io' ),
					/* translators: %s: this website's host name. */
					'action' => array( 'allow_site', sprintf( __( 'Allow %s', 'helpcenter-io' ), $host ) ),
				);
			} else {
				$items[] = array(
					'state'  => 'error',
					/* translators: %s: this website's host name. */
					'title'  => sprintf( __( '%s is not allowed to show the widget yet', 'helpcenter-io' ), $host ),
					'detail' => __( 'This API key can only read. Add this site under Settings → Embedding origins in HelpCenter.io, or connect with a Read & write key to do it from here.', 'helpcenter-io' ),
					'link'   => array( HelpCenter_IO_Connection::dashboard_url( 'settings' ), __( 'Open Settings', 'helpcenter-io' ) ),
					'copy'   => $host,
				);
			}

			$visitors = (array) ( $widget['visitors'] ?? array() );
			if ( isset( $visitors['served'] ) ) {
				$items[] = $visitors['served']
					? array(
						'state'  => 'ok',
						'title'  => __( 'Your help center is open to visitors', 'helpcenter-io' ),
						'detail' => (string) HelpCenter_IO_Connection::help_center_url(),
					)
					: array(
						'state'  => 'warning',
						'title'  => __( 'The widget is not serving every visitor', 'helpcenter-io' ),
						'detail' => (string) ( $visitors['message'] ?? '' ),
						'link'   => array( HelpCenter_IO_Connection::dashboard_url( 'settings' ), __( 'Open Settings', 'helpcenter-io' ) ),
					);
			}

			if ( ! empty( $widget['installed'] ) ) {
				$seen    = strtotime( (string) ( $widget['last_seen_at'] ?? '' ) );
				$items[] = array(
					'state'  => 'ok',
					'title'  => __( 'Widget seen running', 'helpcenter-io' ),
					'detail' => $seen
						/* translators: %s: a span of time, such as "3 hours". */
						? sprintf( __( 'Last seen %s ago.', 'helpcenter-io' ), human_time_diff( $seen ) )
						: '',
				);
			} else {
				$items[] = array(
					'state'  => 'pending',
					'title'  => __( 'Waiting to see the widget run', 'helpcenter-io' ),
					'detail' => __( 'HelpCenter.io checks once a day, so this turns green up to a day after the widget first loads on a page.', 'helpcenter-io' ),
					'link'   => array( home_url( '/' ), __( 'View your site', 'helpcenter-io' ) ),
				);
			}
		} else {
			$items[] = array(
				'state'  => 'warning',
				/* translators: %s: this website's host name. */
				'title'  => sprintf( __( 'Make sure %s may show the widget', 'helpcenter-io' ), $host ),
				'detail' => __( 'In HelpCenter.io, add this host under Settings → Embedding origins. Each FAQ section also needs it under Display on URLs.', 'helpcenter-io' ),
				'link'   => array( HelpCenter_IO_Environment::dashboard_url(), __( 'Open HelpCenter.io', 'helpcenter-io' ) ),
				'copy'   => $host,
			);
		}

		if ( ! $settings['widget_enabled'] ) {
			$items[] = array(
				'state'  => 'pending',
				'title'  => __( 'The widget is switched off on this site', 'helpcenter-io' ),
				'detail' => __( 'FAQ sections still show. Switch the widget on below.', 'helpcenter-io' ),
			);
		}

		$open = count(
			array_filter(
				$items,
				static function ( array $item ): bool {
					return 'ok' !== $item['state'];
				}
			)
		);
		?>
		<section class="hcio-card" aria-labelledby="hcio-status-title">
			<div class="hcio-card__head">
				<h2 id="hcio-status-title"><?php esc_html_e( 'Setup', 'helpcenter-io' ); ?></h2>
				<?php if ( $connected ) : ?>
					<button type="submit" form="hcio-form-refresh" class="button button-link hcio-refresh"><?php esc_html_e( 'Check again', 'helpcenter-io' ); ?></button>
				<?php endif; ?>
			</div>
			<p class="hcio-card__lede">
				<?php
				echo esc_html(
					0 === $open
						? __( 'Everything is in place. The widget and your FAQ sections show on this site.', 'helpcenter-io' )
						/* translators: %d: number of setup steps still open. */
						: sprintf( _n( '%d thing left to do.', '%d things left to do.', $open, 'helpcenter-io' ), $open )
				);
				?>
			</p>
			<ul class="hcio-checklist">
				<?php foreach ( $items as $item ) : ?>
					<li class="hcio-check hcio-check--<?php echo esc_attr( $item['state'] ); ?>">
						<span class="hcio-check__icon" aria-hidden="true"></span>
						<div class="hcio-check__body">
							<strong><?php echo esc_html( $item['title'] ); ?></strong>
							<?php if ( '' !== $item['detail'] ) : ?>
								<span><?php echo esc_html( $item['detail'] ); ?></span>
							<?php endif; ?>
						</div>
						<div class="hcio-check__actions">
							<?php if ( isset( $item['action'] ) ) : ?>
								<button type="submit" form="hcio-form-<?php echo esc_attr( str_replace( '_', '-', $item['action'][0] ) ); ?>" class="button button-primary"><?php echo esc_html( $item['action'][1] ); ?></button>
							<?php endif; ?>
							<?php if ( isset( $item['copy'] ) ) : ?>
								<button type="button" class="button hcio-copy" data-copy="<?php echo esc_attr( $item['copy'] ); ?>"><?php esc_html_e( 'Copy host', 'helpcenter-io' ); ?></button>
							<?php endif; ?>
							<?php if ( isset( $item['link'] ) ) : ?>
								<?php self::external_link( $item['link'][0], $item['link'][1], 'button' ); ?>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	private static function settings_form( bool $connected ): void {
		$settings  = HelpCenter_IO_Settings::all();
		$languages = HelpCenter_IO_Connection::languages();
		$secret    = HelpCenter_IO_Settings::sso_secret();
		$consent   = function_exists( 'wp_has_consent' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="hcio-settings">
			<input type="hidden" name="action" value="helpcenter_io_save">
			<?php wp_nonce_field( 'helpcenter_io_save' ); ?>

			<section class="hcio-card" aria-labelledby="hcio-widget-title">
				<div class="hcio-card__head">
					<h2 id="hcio-widget-title"><?php esc_html_e( 'Widget', 'helpcenter-io' ); ?></h2>
					<?php self::toggle( 'widget_enabled', __( 'Show the widget on this site', 'helpcenter-io' ), (bool) $settings['widget_enabled'] ); ?>
				</div>
				<p class="hcio-card__lede"><?php esc_html_e( 'Visitors search your help center, read articles and ask AI without leaving the page. Its look and messages are set in HelpCenter.io; where it shows is set here.', 'helpcenter-io' ); ?></p>

				<div class="hcio-fields" data-hcio-depends="widget_enabled"<?php echo $settings['widget_enabled'] ? '' : ' hidden'; ?>>
					<fieldset class="hcio-field">
						<legend><?php esc_html_e( 'Position', 'helpcenter-io' ); ?></legend>
						<div class="hcio-positions">
							<?php
							foreach ( array(
								'bottom-right' => __( 'Bottom right', 'helpcenter-io' ),
								'bottom-left'  => __( 'Bottom left', 'helpcenter-io' ),
							) as $value => $label ) :
								?>
								<label class="hcio-position hcio-position--<?php echo esc_attr( $value ); ?>">
									<input type="radio" name="helpcenter_io[position]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['position'], $value ); ?>>
									<span class="hcio-position__screen" aria-hidden="true"><span class="hcio-position__bar"></span><span class="hcio-position__launcher"></span></span>
									<span class="hcio-position__label"><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<div class="hcio-field">
						<label for="hcio-language"><?php esc_html_e( 'Language', 'helpcenter-io' ); ?></label>
						<select id="hcio-language" name="helpcenter_io[language]">
							<option value="auto" <?php selected( $settings['language'], 'auto' ); ?>><?php esc_html_e( 'Match the page’s language (recommended)', 'helpcenter-io' ); ?></option>
							<option value="default" <?php selected( $settings['language'], 'default' ); ?>><?php esc_html_e( 'Always the help center’s main language', 'helpcenter-io' ); ?></option>
							<?php foreach ( $languages as $language ) : ?>
								<option value="<?php echo esc_attr( $language ); ?>" <?php selected( $settings['language'], $language ); ?>>
									<?php
									/* translators: %s: a language code, such as "de". */
									echo esc_html( sprintf( __( 'Always %s', 'helpcenter-io' ), self::language_name( $language ) ) );
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php
							if ( array() !== $languages ) {
								/* translators: %s: a list of languages. */
								echo esc_html( sprintf( __( 'Your help center publishes in %s. With a translation plugin, each page shows its own language.', 'helpcenter-io' ), implode( ', ', array_map( array( __CLASS__, 'language_name' ), $languages ) ) ) );
							} else {
								esc_html_e( 'With a translation plugin, each page shows its own language.', 'helpcenter-io' );
							}
							?>
						</p>
					</div>

					<div class="hcio-field">
						<?php self::checkbox( 'show_launcher', __( 'Show the help button', 'helpcenter-io' ), (bool) $settings['show_launcher'], __( 'Turn this off to open the widget only from your own links and buttons (see Tips).', 'helpcenter-io' ) ); ?>
						<?php self::checkbox( 'proactive_messages', __( 'Show proactive messages', 'helpcenter-io' ), (bool) $settings['proactive_messages'], __( 'The messages you set up under Embeddables in HelpCenter.io, such as a nudge on the pricing page.', 'helpcenter-io' ) ); ?>
					</div>

					<fieldset class="hcio-field">
						<legend><?php esc_html_e( 'Pages', 'helpcenter-io' ); ?></legend>
						<div class="hcio-radios">
							<?php
							foreach ( array(
								'all'    => __( 'Every page', 'helpcenter-io' ),
								'only'   => __( 'Only on these pages', 'helpcenter-io' ),
								'except' => __( 'Every page except these', 'helpcenter-io' ),
							) as $value => $label ) :
								?>
								<label><input type="radio" name="helpcenter_io[pages_mode]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['pages_mode'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</div>
						<div class="hcio-pages" data-hcio-pages<?php echo 'all' === $settings['pages_mode'] ? ' hidden' : ''; ?>>
							<label for="hcio-pages" class="screen-reader-text"><?php esc_html_e( 'Page addresses', 'helpcenter-io' ); ?></label>
							<textarea id="hcio-pages" name="helpcenter_io[pages]" rows="4" class="large-text code" placeholder="/pricing&#10;/docs/*"><?php echo esc_textarea( (string) $settings['pages'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One address per line, such as /pricing. A * matches anything: /docs/* is every page under /docs.', 'helpcenter-io' ); ?></p>
						</div>
					</fieldset>
				</div>

				<div class="hcio-field hcio-field--rule">
					<?php
					self::checkbox(
						'respect_consent',
						__( 'Respect visitors’ cookie choices', 'helpcenter-io' ),
						(bool) $settings['respect_consent'],
						$consent
							? __( 'A consent plugin that supports the WP Consent API is active: the widget records usage statistics only for visitors who allowed statistics cookies.', 'helpcenter-io' )
							: __( 'Works with consent plugins that support the WP Consent API. None is active right now, so the widget records usage statistics for every visitor.', 'helpcenter-io' )
					);
					?>
				</div>
			</section>

			<section class="hcio-card" aria-labelledby="hcio-sso-title">
				<div class="hcio-card__head">
					<h2 id="hcio-sso-title"><?php esc_html_e( 'Sign-in', 'helpcenter-io' ); ?></h2>
					<?php self::toggle( 'sso_enabled', __( 'Sign WordPress users in to the help center', 'helpcenter-io' ), (bool) $settings['sso_enabled'] ); ?>
				</div>
				<p class="hcio-card__lede"><?php esc_html_e( 'Signed-in members read your private articles in the widget, and on the help center itself, without a second account. Uses HelpCenter.io single sign-on, on plans that include it.', 'helpcenter-io' ); ?></p>

				<div class="hcio-fields" data-hcio-depends="sso_enabled"<?php echo $settings['sso_enabled'] ? '' : ' hidden'; ?>>
					<div class="hcio-field">
						<label for="hcio-sso-secret"><?php esc_html_e( 'Shared secret', 'helpcenter-io' ); ?></label>
						<input type="password" id="hcio-sso-secret" name="helpcenter_io[sso_secret]" autocomplete="new-password" spellcheck="false"
							placeholder="<?php echo esc_attr( '' === $secret ? __( 'Paste the shared secret', 'helpcenter-io' ) : sprintf( /* translators: %s: last four characters of the saved secret. */ __( 'Saved, ends in %s. Paste a new one to replace it.', 'helpcenter-io' ), HelpCenter_IO_Settings::last_four( $secret ) ) ); ?>">
						<p class="description">
							<?php esc_html_e( 'Copy it from Settings → Single sign-on in HelpCenter.io. It stays on this server and signs a fresh token for each request.', 'helpcenter-io' ); ?>
							<?php self::external_link( HelpCenter_IO_Connection::dashboard_url( 'settings' ), __( 'Open Single sign-on', 'helpcenter-io' ) ); ?>
						</p>
					</div>

					<fieldset class="hcio-field">
						<legend><?php esc_html_e( 'Who is signed in', 'helpcenter-io' ); ?></legend>
						<div class="hcio-roles">
							<?php foreach ( wp_roles()->get_names() as $role => $name ) : ?>
								<label><input type="checkbox" name="helpcenter_io[sso_roles][]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) $settings['sso_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $name ) ); ?></label>
							<?php endforeach; ?>
						</div>
						<p class="description"><?php esc_html_e( 'Leave every role unticked to sign in every user with an account on this site. HelpCenter.io makes each one a reader, never a member of your team.', 'helpcenter-io' ); ?></p>
					</fieldset>

					<?php if ( $connected ) : ?>
						<div class="hcio-field">
							<label for="hcio-login-url"><?php esc_html_e( 'Login URL for your help center', 'helpcenter-io' ); ?></label>
							<div class="hcio-inline">
								<input type="text" id="hcio-login-url" class="large-text code" value="<?php echo esc_attr( HelpCenter_IO_Sso::login_url() ); ?>" readonly>
								<button type="button" class="button hcio-copy" data-copy="<?php echo esc_attr( HelpCenter_IO_Sso::login_url() ); ?>"><?php esc_html_e( 'Copy', 'helpcenter-io' ); ?></button>
							</div>
							<p class="description"><?php esc_html_e( 'Paste this as the Login URL under Single sign-on in HelpCenter.io, so a private help center sends readers here to sign in, and back.', 'helpcenter-io' ); ?></p>
						</div>
					<?php endif; ?>

					<details class="hcio-advanced">
						<summary><?php esc_html_e( 'Issuer and audience', 'helpcenter-io' ); ?></summary>
						<p class="description"><?php esc_html_e( 'Only if you set them in HelpCenter.io. They must match exactly.', 'helpcenter-io' ); ?></p>
						<div class="hcio-pair">
							<label><?php esc_html_e( 'Issuer', 'helpcenter-io' ); ?> <input type="text" name="helpcenter_io[sso_issuer]" class="regular-text code" value="<?php echo esc_attr( (string) $settings['sso_issuer'] ); ?>"></label>
							<label><?php esc_html_e( 'Audience', 'helpcenter-io' ); ?> <input type="text" name="helpcenter_io[sso_audience]" class="regular-text code" value="<?php echo esc_attr( (string) $settings['sso_audience'] ); ?>"></label>
						</div>
					</details>
				</div>
			</section>

			<div class="hcio-savebar">
				<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save changes', 'helpcenter-io' ); ?></button>
			</div>
		</form>
		<?php
	}

	private static function faq_card( bool $connected ): void {
		$settings = HelpCenter_IO_Settings::all();
		$sections = $connected ? HelpCenter_IO_Connection::faq_sections() : array();
		$missing  = is_array( $sections ) ? count(
			array_filter(
				$sections,
				static function ( array $section ): bool {
					return ! $section['allowed_here'];
				}
			)
		) : 0;
		?>
		<section class="hcio-card" aria-labelledby="hcio-faq-title">
			<div class="hcio-card__head">
				<h2 id="hcio-faq-title"><?php esc_html_e( 'FAQ sections', 'helpcenter-io' ); ?></h2>
				<?php if ( $missing > 1 ) : ?>
					<button type="submit" form="hcio-form-allow-faq-all" class="button"><?php esc_html_e( 'Allow all on this site', 'helpcenter-io' ); ?></button>
				<?php endif; ?>
			</div>
			<p class="hcio-card__lede"><?php esc_html_e( 'Write each answer once in HelpCenter.io and show it on any page. Add the FAQ section block in the editor, or the shortcode anywhere else; edits in HelpCenter.io show up everywhere at once.', 'helpcenter-io' ); ?></p>

			<?php if ( is_wp_error( $sections ) ) : ?>
				<p class="hcio-empty"><?php echo esc_html( $sections->get_error_message() ); ?></p>
			<?php elseif ( ! $connected ) : ?>
				<p class="hcio-empty"><?php esc_html_e( 'Connect with an API key to list your sections here and pick them in the block editor. Until then, paste a section’s key into the block or the shortcode.', 'helpcenter-io' ); ?></p>
			<?php elseif ( array() === $sections ) : ?>
				<div class="hcio-empty">
					<p><?php esc_html_e( 'No FAQ sections yet. Create one under Embeddables → FAQ sections in HelpCenter.io, then come back to place it.', 'helpcenter-io' ); ?></p>
					<?php self::external_link( HelpCenter_IO_Connection::dashboard_url( 'widget/faqs' ), __( 'Create a FAQ section', 'helpcenter-io' ), 'button' ); ?>
				</div>
			<?php else : ?>
				<table class="hcio-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Section', 'helpcenter-io' ); ?></th>
							<th scope="col"><?php esc_html_e( 'On this site', 'helpcenter-io' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Shortcode', 'helpcenter-io' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sections as $section ) : ?>
							<?php $shortcode = sprintf( '[%s id="%s"]', HelpCenter_IO_Faq::SHORTCODE, $section['key'] ); ?>
							<tr>
								<td>
									<strong><?php echo esc_html( '' !== $section['title'] ? $section['title'] : __( 'Untitled section', 'helpcenter-io' ) ); ?></strong>
									<span class="hcio-meta">
										<?php
										echo esc_html(
											'full' === $section['type']
												? __( 'Every published FAQ', 'helpcenter-io' )
												/* translators: %d: number of questions in the section. */
												: sprintf( _n( '%d question', '%d questions', $section['article_count'], 'helpcenter-io' ), $section['article_count'] )
										);
										?>
									</span>
								</td>
								<td>
									<?php if ( $section['allowed_here'] ) : ?>
										<span class="hcio-pill hcio-pill--ok"><span class="hcio-dot" aria-hidden="true"></span><?php esc_html_e( 'Allowed', 'helpcenter-io' ); ?></span>
									<?php else : ?>
										<button type="submit" form="hcio-form-allow-faq-<?php echo esc_attr( (string) $section['id'] ); ?>" class="button button-small"><?php esc_html_e( 'Allow here', 'helpcenter-io' ); ?></button>
									<?php endif; ?>
								</td>
								<td>
									<code class="hcio-code"><?php echo esc_html( $shortcode ); ?></code>
									<button type="button" class="button-link hcio-copy" data-copy="<?php echo esc_attr( $shortcode ); ?>"><?php esc_html_e( 'Copy', 'helpcenter-io' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<div class="hcio-field hcio-field--rule">
				<?php
				self::checkbox(
					'faq_schema',
					__( 'Add FAQ structured data to pages with a FAQ section', 'helpcenter-io' ),
					(bool) $settings['faq_schema'],
					__( 'Sections are drawn with JavaScript. This also prints their questions and answers as schema.org FAQPage data, so search engines and AI assistants can read them.', 'helpcenter-io' ),
					'hcio-settings'
				);
				?>
			</div>
		</section>
		<?php
	}

	private static function connection_card( bool $connected ): void {
		$site   = HelpCenter_IO_Connection::site();
		$app_id = (string) HelpCenter_IO_Settings::get( 'app_id' );
		?>
		<section class="hcio-card hcio-card--compact" aria-labelledby="hcio-connection-title">
			<h2 id="hcio-connection-title"><?php esc_html_e( 'Connection', 'helpcenter-io' ); ?></h2>
			<dl class="hcio-facts">
				<?php if ( $connected && array() !== $site ) : ?>
					<dt><?php esc_html_e( 'Help center', 'helpcenter-io' ); ?></dt>
					<dd>
						<strong><?php echo esc_html( (string) ( $site['name'] ?? '' ) ); ?></strong>
						<?php self::external_link( HelpCenter_IO_Connection::help_center_url(), (string) wp_parse_url( HelpCenter_IO_Connection::help_center_url(), PHP_URL_HOST ) ); ?>
					</dd>
					<dt><?php esc_html_e( 'API key', 'helpcenter-io' ); ?></dt>
					<dd><code>••••<?php echo esc_html( HelpCenter_IO_Settings::last_four( HelpCenter_IO_Settings::api_key() ) ); ?></code></dd>
				<?php endif; ?>
				<dt><?php esc_html_e( 'Widget ID', 'helpcenter-io' ); ?></dt>
				<dd><code><?php echo esc_html( $app_id ); ?></code></dd>
			</dl>
			<div class="hcio-stack">
				<?php self::external_link( HelpCenter_IO_Connection::dashboard_url( 'widget' ), __( 'Design the widget in HelpCenter.io', 'helpcenter-io' ), 'button' ); ?>
				<button type="submit" form="hcio-form-disconnect" class="button-link hcio-danger"><?php esc_html_e( 'Disconnect', 'helpcenter-io' ); ?></button>
			</div>
		</section>
		<?php
	}

	private static function tips_card(): void {
		?>
		<section class="hcio-card hcio-card--compact" aria-labelledby="hcio-tips-title">
			<h2 id="hcio-tips-title"><?php esc_html_e( 'Tips', 'helpcenter-io' ); ?></h2>
			<ul class="hcio-tips">
				<li>
					<strong><?php esc_html_e( 'Open the widget from a menu', 'helpcenter-io' ); ?></strong>
					<?php
					printf(
						/* translators: 1: the link address to use, "#helpcenter". 2: a CSS class name, "hcio-open-widget". */
						esc_html__( 'Add a Custom Link with the address %1$s. Any element with the class %2$s works too.', 'helpcenter-io' ),
						'<code>#helpcenter</code>',
						'<code>hcio-open-widget</code>'
					);
					?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Open an article in the widget', 'helpcenter-io' ); ?></strong>
					<?php
					printf(
						/* translators: %s: the HTML attribute, "data-hc-article". */
						esc_html__( 'Give a link to one of your articles the %s attribute and it opens in the widget instead of a new page.', 'helpcenter-io' ),
						'<code>data-hc-article</code>'
					);
					?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Page caching', 'helpcenter-io' ); ?></strong>
					<?php esc_html_e( 'Clear your cache after changing these settings, so cached pages pick them up.', 'helpcenter-io' ); ?>
				</li>
			</ul>
		</section>
		<?php
	}

	/**
	 * The one-button forms the screen's actions submit, outside the settings
	 * form (forms cannot nest; the buttons name these with `form=`).
	 */
	private static function action_forms(): void {
		$forms = array(
			'refresh'    => array( 'refresh', array() ),
			'allow-site' => array( 'allow_site', array() ),
			'disconnect' => array( 'disconnect', array() ),
		);

		$sections = HelpCenter_IO_Connection::has_api_key() ? HelpCenter_IO_Connection::faq_sections() : array();
		if ( is_array( $sections ) ) {
			$forms['allow-faq-all'] = array( 'allow_faq', array( 'section' => 'all' ) );
			foreach ( $sections as $section ) {
				$forms[ 'allow-faq-' . $section['id'] ] = array( 'allow_faq', array( 'section' => (string) $section['id'] ) );
			}
		}

		foreach ( $forms as $id => $form ) {
			list( $action, $fields ) = $form;

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="hcio-form-' . esc_attr( $id ) . '" hidden>';
			echo '<input type="hidden" name="action" value="helpcenter_io_' . esc_attr( $action ) . '">';
			wp_nonce_field( 'helpcenter_io_' . $action, '_wpnonce', true, true );
			foreach ( $fields as $name => $value ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
			echo '</form>';
		}
	}

	/*
	 * Small pieces.
	 */

	private static function toggle( string $name, string $label, bool $checked ): void {
		?>
		<label class="hcio-toggle">
			<input type="checkbox" role="switch" name="helpcenter_io[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( $checked ); ?> data-hcio-toggle="<?php echo esc_attr( $name ); ?>">
			<span class="hcio-toggle__track" aria-hidden="true"><span class="hcio-toggle__thumb"></span></span>
			<span class="hcio-toggle__label"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	private static function checkbox( string $name, string $label, bool $checked, string $description = '', string $form = '' ): void {
		$id = 'hcio-' . str_replace( '_', '-', $name );
		?>
		<div class="hcio-checkbox">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="helpcenter_io[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( $checked ); ?><?php echo '' !== $form ? ' form="' . esc_attr( $form ) . '"' : ''; ?><?php echo '' !== $description ? ' aria-describedby="' . esc_attr( $id ) . '-description"' : ''; ?>>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( '' !== $description ) : ?>
				<p class="description" id="<?php echo esc_attr( $id ); ?>-description"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function external_link( string $url, string $label, string $class = '' ): void {
		printf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer"%2$s>%3$s<span class="screen-reader-text"> %4$s</span><span aria-hidden="true" class="hcio-external">↗</span></a>',
			esc_url( $url ),
			'' !== $class ? ' class="' . esc_attr( $class ) . '"' : '',
			esc_html( $label ),
			esc_html__( '(opens in a new tab)', 'helpcenter-io' )
		);
	}

	/**
	 * A language code's name in the admin's language, when PHP knows it.
	 */
	public static function language_name( string $code ): string {
		if ( function_exists( 'locale_get_display_language' ) ) {
			$name = locale_get_display_language( str_replace( '-', '_', $code ), get_user_locale() );
			if ( is_string( $name ) && '' !== $name && strtolower( $name ) !== strtolower( $code ) ) {
				return function_exists( 'mb_convert_case' ) ? mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' ) : ucfirst( $name );
			}
		}

		return $code;
	}
}
