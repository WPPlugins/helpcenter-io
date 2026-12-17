<?php
/**
 * Subfolder hosting: the help center served at a path of this site.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * What HelpCenter.io says about subfolder hosting (`/v1/subfolder-hosting`),
 * kept so that every request can tell, without a database query or an API
 * call, whether it belongs to the help center:
 *
 *  - `helpcenter_io_subfolder` (autoloaded): the status, the address and its
 *    path prefix, the origin to send requests to and the header for the
 *    secret, and what the settings screen shows;
 *  - `helpcenter_io_subfolder_secret`: the proxy secret, never autoloaded and
 *    never sent to a browser;
 *  - `helpcenter_io_subfolder_check`: the last setup check, for the screen.
 *
 * The state is read again when the settings screen opens (once a minute at
 * most), after every change made from it, and every hour while subfolder
 * hosting is on, so a secret replaced or a status changed in the dashboard
 * reaches the proxy within the hour. A setup check whose secret step fails
 * reads it at once and checks again.
 *
 * Going live, going back to testing and replacing the secret are done in the
 * HelpCenter.io dashboard, never here: going live redirects the help center's
 * own address and hands its search ranking to this site.
 */
final class HelpCenter_IO_Subfolder {

	const OPTION       = 'helpcenter_io_subfolder';
	const SECRET       = 'helpcenter_io_subfolder_secret';
	const CHECK        = 'helpcenter_io_subfolder_check';
	const REFRESH_HOOK = 'helpcenter_io_subfolder_refresh';

	const DEFAULT_PATH = 'help';

	/**
	 * First path segments WordPress answers on itself. A help center there
	 * would take the admin, the REST API or the site's files off the site.
	 */
	const WORDPRESS_SEGMENTS = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login.php', 'wp-cron.php', 'wp-signup.php', 'wp-activate.php', 'xmlrpc.php', 'feed', 'robots.txt', 'favicon.ico', 'sitemap.xml', 'wp-sitemap.xml' );

	public static function register(): void {
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20 );
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'scheduled_refresh' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_schedule' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'status'           => 'off',
			'address'          => '',
			'host'             => '',
			'prefix'           => '',
			'check_passed_at'  => '',
			'origin'           => '',
			'secret_header'    => '',
			'sitemap_url'      => '',
			'published'        => true,
			'included_in_plan' => true,
			'blockers'         => array(),
			'settings_url'     => '',
			'guide_url'        => '',
			'refreshed_at'     => 0,
			'error'            => null,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function secret(): string {
		return (string) get_option( self::SECRET, '' );
	}

	/**
	 * Whether this site serves the help center now: an address saved in
	 * testing or live, with an origin to send its requests to.
	 */
	public static function is_serving( ?array $state = null ): bool {
		$state = $state ?? self::state();

		return in_array( $state['status'], array( 'testing', 'live' ), true ) && '' !== $state['prefix'] && '' !== $state['origin'];
	}

	/**
	 * The last setup check: `passed`, `checks` and `at`, or null before one ran.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function last_check(): ?array {
		$check = get_option( self::CHECK, null );

		return is_array( $check ) ? $check : null;
	}

	/*
	 * Addresses.
	 */

	/**
	 * This site's address, where the help center's path goes after: `https://`,
	 * the host, and the path WordPress lives at, with a trailing slash.
	 * HelpCenter.io serves subfolders over https only.
	 */
	public static function base_url(): string {
		$home = (string) home_url( '/' );
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$path = (string) wp_parse_url( $home, PHP_URL_PATH );

		return 'https://' . strtolower( $host ) . '/' . ltrim( trailingslashit( $path ), '/' );
	}

	/**
	 * The address for a path below this site, such as `https://www.example.com/help`.
	 *
	 * @param string $path What the admin typed: `help`, `/help/`, `docs/v2`.
	 */
	public static function address_for( string $path ): string {
		return untrailingslashit( self::base_url() . self::clean_path( $path ) );
	}

	/**
	 * A path as HelpCenter.io stores it: lowercase, no slash at either end, no
	 * empty segment. What is left may still be refused, by
	 * {@see self::path_problem()} or by HelpCenter.io.
	 */
	public static function clean_path( string $path ): string {
		$path     = strtolower( trim( sanitize_text_field( $path ) ) );
		$segments = array_filter(
			explode( '/', $path ),
			static function ( string $segment ): bool {
				return '' !== $segment;
			}
		);

		return implode( '/', $segments );
	}

	/**
	 * Why a path cannot be used, before HelpCenter.io is asked; empty when it
	 * can. HelpCenter.io has rules of its own (its own paths, language codes)
	 * and says so when it refuses.
	 */
	public static function path_problem( string $path ): string {
		$path = self::clean_path( $path );

		if ( '' === $path ) {
			return __( 'Choose a path for your help center, such as help or docs.', 'helpcenter-io' );
		}

		if ( ! preg_match( '#^[a-z0-9][a-z0-9-]*(/[a-z0-9][a-z0-9-]*){0,2}$#', $path ) ) {
			return __( 'Use lowercase letters, numbers and hyphens, with up to three parts separated by a slash, such as help or docs/v2.', 'helpcenter-io' );
		}

		$first = explode( '/', $path )[0];
		if ( in_array( $first, self::WORDPRESS_SEGMENTS, true ) || 0 === strpos( $first, 'wp-' ) ) {
			/* translators: %s: a path, such as "/wp-json". */
			return sprintf( __( 'WordPress uses %s itself. Choose another path, such as help.', 'helpcenter-io' ), '/' . $first );
		}

		return '';
	}

	/**
	 * The path below this site that the saved address uses, such as `help`, or
	 * the default for a new one.
	 */
	public static function path(): string {
		$state = self::state();
		$base  = self::base_url();

		if ( '' !== $state['address'] && 0 === strpos( $state['address'] . '/', $base ) ) {
			return trim( substr( $state['address'], strlen( $base ) ), '/' );
		}

		return self::DEFAULT_PATH;
	}

	/**
	 * A WordPress page or post this site already shows at a path, which the
	 * help center would hide while it is served there.
	 */
	public static function content_at( string $path ): ?WP_Post {
		$path = self::clean_path( $path );
		if ( '' === $path ) {
			return null;
		}

		$post_id = url_to_postid( home_url( '/' . $path . '/' ) );
		$post    = $post_id ? get_post( $post_id ) : get_page_by_path( $path );

		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * Whether WordPress writes this site's robots.txt itself: there is no
	 * robots.txt file, and WordPress is at the root of its host, the only
	 * place search engines read it.
	 */
	public static function wordpress_serves_robots_txt(): bool {
		$path = (string) wp_parse_url( (string) home_url( '/' ), PHP_URL_PATH );

		return '/' === trailingslashit( $path ) && ! file_exists( ABSPATH . 'robots.txt' );
	}

	/**
	 * The robots.txt line that points search engines at the help center's
	 * sitemap, or empty while there is none.
	 */
	public static function sitemap_line(): string {
		$state = self::state();

		return self::is_serving( $state ) && '' !== $state['sitemap_url'] ? 'Sitemap: ' . $state['sitemap_url'] : '';
	}

	/**
	 * Search engines read robots.txt only at the root of a host, so the help
	 * center's own sitemap, under the subfolder, is found through this site's.
	 *
	 * @param string $output The robots.txt WordPress is about to send.
	 */
	public static function robots_txt( $output ) {
		$line = self::sitemap_line();
		if ( '' === $line || ! is_string( $output ) || false !== strpos( $output, $line ) ) {
			return $output;
		}

		return rtrim( $output ) . "\n\n" . $line . "\n";
	}

	/*
	 * Talking to HelpCenter.io.
	 */

	/**
	 * Read the state again. A failure keeps the last state, so the proxy goes
	 * on serving, and is remembered for the screen to explain.
	 *
	 * @return true|WP_Error
	 */
	public static function refresh() {
		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$body = $api->subfolder_hosting();
		if ( is_wp_error( $body ) ) {
			self::remember_error( $body );

			return $body;
		}

		return self::store( $body );
	}

	/**
	 * Save an address in testing, then check it: the proxy starts serving the
	 * moment the address is stored, so the check can run straight away.
	 *
	 * @param string $path The path below this site, such as `help`.
	 * @return array<string, mixed>|WP_Error The check, or why it could not run.
	 */
	public static function save( string $path ) {
		$problem = self::path_problem( $path );
		if ( '' !== $problem ) {
			return new WP_Error( 'helpcenter_io_subfolder_path', $problem );
		}

		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$body = $api->save_subfolder_address( self::address_for( $path ) );
		if ( is_wp_error( $body ) ) {
			self::remember_error( $body );

			return $body;
		}

		$stored = self::store( $body );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		delete_option( self::CHECK );

		return self::check();
	}

	/**
	 * Run the setup check through this site and keep its result.
	 *
	 * When the secret step fails, the secret was replaced in the dashboard
	 * since it was last read: read it again and, if it did change, check once
	 * more with the new one.
	 *
	 * @return array<string, mixed>|WP_Error The check: `passed`, `checks`, `at`.
	 */
	public static function check() {
		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$body = self::run_check( $api );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		if ( self::step_failed( $body['check'], 'secret' ) ) {
			$used      = self::secret();
			$refreshed = self::refresh();
			if ( true === $refreshed && self::secret() !== $used ) {
				$body = self::run_check( $api );
				if ( is_wp_error( $body ) ) {
					return $body;
				}
			}
		}

		$check = array(
			'passed' => (bool) ( $body['check']['passed'] ?? false ),
			'checks' => self::steps( $body['check']['checks'] ?? array() ),
			'at'     => time(),
		);
		update_option( self::CHECK, $check, false );

		return $check;
	}

	/**
	 * Turn subfolder hosting off. The proxy stops at once.
	 *
	 * @return true|WP_Error
	 */
	public static function turn_off() {
		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$body = $api->remove_subfolder();
		if ( is_wp_error( $body ) ) {
			self::remember_error( $body );

			return $body;
		}

		delete_option( self::CHECK );

		return self::store( $body );
	}

	/**
	 * Everything this site keeps about subfolder hosting, gone: on uninstall,
	 * and in tests.
	 */
	public static function forget(): void {
		delete_option( self::OPTION );
		delete_option( self::SECRET );
		delete_option( self::CHECK );
		wp_clear_scheduled_hook( self::REFRESH_HOOK );
	}

	/**
	 * The hourly read, while subfolder hosting is on.
	 */
	public static function scheduled_refresh(): void {
		self::refresh();
	}

	/**
	 * Read hourly while the help center is served here, and not otherwise.
	 */
	public static function keep_schedule(): void {
		$scheduled = wp_next_scheduled( self::REFRESH_HOOK );

		if ( self::is_serving() && false === $scheduled ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::REFRESH_HOOK );
		} elseif ( ! self::is_serving() && false !== $scheduled ) {
			wp_clear_scheduled_hook( self::REFRESH_HOOK );
		}
	}

	/**
	 * Whether HelpCenter.io turned a check down only for now: another check of
	 * the help center is running, or too many ran this minute.
	 *
	 * @param WP_Error $error What a call returned.
	 */
	public static function is_not_now( WP_Error $error ): bool {
		$data = $error->get_error_data();

		return 'helpcenter_io_subfolder_check_running' === $error->get_error_code() || ( is_array( $data ) && 429 === ( $data['status'] ?? null ) );
	}

	/**
	 * How to get a key that may manage subfolder hosting, for an error code
	 * that says this one may not; null for any other code.
	 */
	public static function key_fix( string $code ): ?string {
		switch ( $code ) {
			case 'helpcenter_io_insufficient_scope':
				return __( 'In HelpCenter.io, open Settings → API & webhooks → API keys and tick “Allow managing subfolder hosting” for the key this site uses. Only a Read & write key can have it, and only an Owner or Admin can tick it.', 'helpcenter-io' );
			case 'helpcenter_io_agent_not_allowed':
				return __( 'It belongs to an AI agent, and subfolder hosting needs a key of your own. Create one under Settings → API & webhooks → API keys in HelpCenter.io, tick “Allow managing subfolder hosting”, and connect with it.', 'helpcenter-io' );
		}

		return null;
	}

	/**
	 * What to tell the admin when HelpCenter.io refused a call, in this
	 * plugin's words when the fix is on this side.
	 */
	public static function error_message( WP_Error $error ): string {
		$fix = self::key_fix( (string) $error->get_error_code() );
		if ( null !== $fix ) {
			return __( 'This API key cannot manage subfolder hosting.', 'helpcenter-io' ) . ' ' . $fix;
		}

		$data = $error->get_error_data();

		// HelpCenter.io runs one setup check of a help center at a time, for
		// every caller (this site, the dashboard, other tools), and at most 10
		// a minute between them.
		if ( 'helpcenter_io_subfolder_check_running' === $error->get_error_code() ) {
			return __( 'Another setup check of this help center is running, from this site or from HelpCenter.io. Wait a moment for it to finish, then check again.', 'helpcenter-io' );
		}
		if ( is_array( $data ) && 429 === ( $data['status'] ?? null ) ) {
			$why = 'helpcenter_io_subfolder_check_rate_limited' === $error->get_error_code()
				? __( 'HelpCenter.io runs at most 10 setup checks a minute for each help center.', 'helpcenter-io' )
				: __( 'HelpCenter.io is receiving too many requests from this API key.', 'helpcenter-io' );
			$seconds = (int) ( $data['retry_after'] ?? 0 );
			$when    = __( 'Try again in a minute.', 'helpcenter-io' );
			if ( $seconds > 0 ) {
				/* translators: %d: a number of seconds. */
				$when = sprintf( _n( 'Try again in %d second.', 'Try again in %d seconds.', $seconds, 'helpcenter-io' ), $seconds );
			}

			return $why . ' ' . $when;
		}

		// A refused address: HelpCenter.io's reason alone, without the
		// envelope around it.
		$reason = is_array( $data ) ? ( $data['body']['errors']['address'][0] ?? null ) : null;
		if ( is_string( $reason ) && '' !== $reason ) {
			return $reason;
		}

		return $error->get_error_message();
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	private static function run_check( HelpCenter_IO_Api $api ) {
		$body = $api->check_subfolder();
		if ( is_wp_error( $body ) ) {
			// "Not now" says nothing about subfolder hosting itself, so the
			// card keeps what it knew.
			if ( ! self::is_not_now( $body ) ) {
				self::remember_error( $body );
			}

			return $body;
		}

		$stored = self::store( $body );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		if ( ! isset( $body['check'] ) || ! is_array( $body['check'] ) ) {
			return new WP_Error( 'helpcenter_io_subfolder_no_check', __( 'HelpCenter.io did not return the setup check. Try again in a minute.', 'helpcenter-io' ) );
		}

		return $body;
	}

	/**
	 * Keep what an answer says, each value checked: the origin especially,
	 * since every request under the path, cookies included, goes there.
	 *
	 * @param array<string, mixed> $body An answer that carries `subfolder_hosting`.
	 * @return true|WP_Error
	 */
	private static function store( array $body ) {
		$hosting = $body['subfolder_hosting'] ?? null;
		if ( ! is_array( $hosting ) ) {
			return new WP_Error( 'helpcenter_io_subfolder_unreadable', __( 'HelpCenter.io answered in a way this plugin does not understand. Update the plugin, then try again.', 'helpcenter-io' ) );
		}

		$proxy  = isset( $hosting['proxy'] ) && is_array( $hosting['proxy'] ) ? $hosting['proxy'] : array();
		$status = in_array( $hosting['status'] ?? '', array( 'testing', 'live' ), true ) ? (string) $hosting['status'] : 'off';
		$prefix = (string) ( $hosting['prefix'] ?? '' );
		$header = (string) ( $proxy['secret_header'] ?? '' );

		$state = array(
			'status'           => $status,
			'address'          => esc_url_raw( (string) ( $hosting['address'] ?? '' ), array( 'https' ) ),
			'host'             => HelpCenter_IO_Hosts::normalize( (string) ( $hosting['host'] ?? '' ) ),
			'prefix'           => preg_match( '#^(/[^/?\#\s]+)+$#', $prefix ) ? $prefix : '',
			'check_passed_at'  => sanitize_text_field( (string) ( $hosting['check_passed_at'] ?? '' ) ),
			'origin'           => self::valid_origin( (string) ( $proxy['origin'] ?? '' ) ),
			'secret_header'    => preg_match( '/^[A-Za-z0-9-]+$/', $header ) ? $header : '',
			'sitemap_url'      => esc_url_raw( (string) ( $hosting['sitemap_url'] ?? '' ), array( 'https' ) ),
			'published'        => (bool) ( $hosting['published'] ?? true ),
			'included_in_plan' => (bool) ( $hosting['included_in_plan'] ?? true ),
			'blockers'         => array_values( array_map( 'sanitize_text_field', array_filter( (array) ( $hosting['blockers'] ?? array() ), 'is_string' ) ) ),
			'settings_url'     => esc_url_raw( (string) ( $hosting['settings_url'] ?? '' ) ),
			'guide_url'        => esc_url_raw( (string) ( $hosting['guide_url'] ?? '' ) ),
			'refreshed_at'     => time(),
			'error'            => null,
		);

		update_option( self::OPTION, $state, true );

		$secret = isset( $proxy['secret'] ) && is_string( $proxy['secret'] ) ? $proxy['secret'] : '';
		if ( 'off' === $status || '' === $secret ) {
			delete_option( self::SECRET );
		} else {
			update_option( self::SECRET, $secret, false );
		}

		self::keep_schedule();

		return true;
	}

	/**
	 * The help center's own https address, and only one on HelpCenter.io:
	 * whatever answered, this plugin never sends a visitor's request elsewhere.
	 */
	private static function valid_origin( string $origin ): string {
		$parts = wp_parse_url( $origin );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		$host = strtolower( (string) $parts['host'] );
		$root = '.' . HelpCenter_IO_Environment::root_domain();
		if ( substr( $host, -strlen( $root ) ) !== $root ) {
			return '';
		}

		return 'https://' . $host . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
	}

	/**
	 * Remember why the last call failed, keeping the state the proxy serves.
	 */
	private static function remember_error( WP_Error $error ): void {
		$state          = self::state();
		$state['error'] = array(
			'code'    => $error->get_error_code(),
			'message' => self::error_message( $error ),
		);
		$state['refreshed_at'] = time();

		update_option( self::OPTION, $state, true );
	}

	/**
	 * @param mixed $check A check, as HelpCenter.io answers it.
	 */
	private static function step_failed( $check, string $key ): bool {
		foreach ( (array) ( $check['checks'] ?? array() ) as $step ) {
			if ( is_array( $step ) && ( $step['key'] ?? '' ) === $key && ( $step['status'] ?? '' ) === 'fail' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param mixed $steps The check's steps.
	 * @return array<int, array<string, string>>
	 */
	private static function steps( $steps ): array {
		$clean = array();

		foreach ( (array) $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}

			$clean[] = array(
				'key'    => sanitize_key( (string) ( $step['key'] ?? '' ) ),
				'status' => in_array( $step['status'] ?? '', array( 'pass', 'warn', 'fail' ), true ) ? (string) $step['status'] : 'fail',
				'title'  => sanitize_text_field( (string) ( $step['title'] ?? '' ) ),
				'detail' => sanitize_text_field( (string) ( $step['detail'] ?? '' ) ),
			);
		}

		return $clean;
	}
}
