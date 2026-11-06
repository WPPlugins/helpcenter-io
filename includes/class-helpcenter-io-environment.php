<?php
/**
 * Where HelpCenter.io lives: the API, the widget script and the embed host.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Production by default. A development or staging copy of HelpCenter.io is
 * chosen in wp-config.php, never from the admin screens:
 *
 *     define( 'HELPCENTER_IO_ENV', 'dev' );          // or 'staging'
 *     define( 'HELPCENTER_IO_API_URL', 'http://api.helpcenter-io.test:8123/v1' );
 *     define( 'HELPCENTER_IO_EMBED_URL', 'http://embed.helpcenter-io.test:8123' );
 *
 * `HELPCENTER_IO_ENV` is also what the widget script reads (`hcOptions.env`)
 * to pick its own embed host, so the browser and this server agree.
 */
final class HelpCenter_IO_Environment {

	/**
	 * Root domain per environment, as the widget script maps `hcOptions.env`.
	 */
	const ROOT_DOMAINS = array(
		'prod'    => 'helpcenter.io',
		'staging' => 'helpcenter-io-staging.com',
		'dev'     => 'helpcenter-io.test',
	);

	/**
	 * `prod`, `staging` or `dev`.
	 */
	public static function name(): string {
		$name = defined( 'HELPCENTER_IO_ENV' ) ? (string) HELPCENTER_IO_ENV : 'prod';

		return isset( self::ROOT_DOMAINS[ $name ] ) ? $name : 'prod';
	}

	public static function is_production(): bool {
		return 'prod' === self::name();
	}

	public static function root_domain(): string {
		return self::ROOT_DOMAINS[ self::name() ];
	}

	/**
	 * The public API, without a trailing slash.
	 */
	public static function api_base(): string {
		if ( defined( 'HELPCENTER_IO_API_URL' ) && '' !== (string) HELPCENTER_IO_API_URL ) {
			return untrailingslashit( (string) HELPCENTER_IO_API_URL );
		}

		return 'https://api.' . self::root_domain() . '/v1';
	}

	/**
	 * The host that answers the widget and FAQ section endpoints, as this
	 * server reaches it (the browser derives its own from `hcOptions.env`).
	 */
	public static function embed_base(): string {
		if ( defined( 'HELPCENTER_IO_EMBED_URL' ) && '' !== (string) HELPCENTER_IO_EMBED_URL ) {
			return untrailingslashit( (string) HELPCENTER_IO_EMBED_URL );
		}

		return 'https://embed.' . self::root_domain();
	}

	/**
	 * The widget loader. It also finds and draws every FAQ section on the page.
	 */
	public static function script_url(): string {
		return 'https://' . self::root_domain() . '/js/init.js';
	}

	/**
	 * A page of the HelpCenter.io dashboard.
	 *
	 * @param string $path Path under the app, such as `sites/acme/settings`.
	 */
	public static function dashboard_url( string $path = '' ): string {
		return 'https://' . self::root_domain() . '/app' . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) );
	}

	/**
	 * Arguments for every request this plugin sends to HelpCenter.io.
	 *
	 * @param array<string, mixed> $args Request arguments to extend.
	 * @return array<string, mixed>
	 */
	public static function http_args( array $args = array() ): array {
		$args = array_merge(
			array(
				'timeout'    => 10,
				'user-agent' => 'HelpCenterIO-WordPress/' . HELPCENTER_IO_VERSION . '; ' . home_url( '/' ),
			),
			$args
		);

		/**
		 * Filters the arguments of every request to HelpCenter.io.
		 *
		 * @param array<string, mixed> $args Arguments for wp_remote_request().
		 */
		return (array) apply_filters( 'helpcenter_io_http_args', $args );
	}
}
