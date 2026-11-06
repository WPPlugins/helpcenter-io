<?php
/**
 * The plugin's stored settings.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Three options, kept apart on purpose:
 *  - `helpcenter_io_settings`: what every page needs to draw the widget
 *    (autoloaded);
 *  - `helpcenter_io_api_key` and `helpcenter_io_sso_secret`: credentials,
 *    never autoloaded, never sent to a browser.
 */
final class HelpCenter_IO_Settings {

	const OPTION     = 'helpcenter_io_settings';
	const API_KEY    = 'helpcenter_io_api_key';
	const SSO_SECRET = 'helpcenter_io_sso_secret';

	const POSITIONS  = array( 'bottom-right', 'bottom-left' );
	const PAGE_MODES = array( 'all', 'only', 'except' );

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'app_id'             => '',
			'widget_enabled'     => true,
			'position'           => 'bottom-right',
			'language'           => 'auto',
			'show_launcher'      => true,
			'proactive_messages' => true,
			'pages_mode'         => 'all',
			'pages'              => '',
			'faq_schema'         => true,
			'respect_consent'    => true,
			'sso_enabled'        => false,
			'sso_issuer'         => '',
			'sso_audience'       => '',
			'sso_roles'          => array(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();

		return $all[ $key ] ?? null;
	}

	/**
	 * Merge values into the stored settings, each one sanitized.
	 *
	 * @param array<string, mixed> $values Raw values, as a form posts them.
	 */
	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), self::sanitize( $values ) ), true );
	}

	/**
	 * Only known keys survive, each coerced to its type and allowed values.
	 *
	 * @param array<string, mixed> $values Raw values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $values ): array {
		$clean = array();

		foreach ( $values as $key => $value ) {
			switch ( $key ) {
				case 'app_id':
					$clean[ $key ] = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value );
					break;
				case 'widget_enabled':
				case 'show_launcher':
				case 'proactive_messages':
				case 'faq_schema':
				case 'respect_consent':
				case 'sso_enabled':
					$clean[ $key ] = (bool) $value;
					break;
				case 'position':
					$clean[ $key ] = in_array( $value, self::POSITIONS, true ) ? $value : 'bottom-right';
					break;
				case 'pages_mode':
					$clean[ $key ] = in_array( $value, self::PAGE_MODES, true ) ? $value : 'all';
					break;
				case 'language':
					$language      = preg_replace( '/[^A-Za-z-]/', '', (string) $value );
					$clean[ $key ] = '' === $language ? 'auto' : $language;
					break;
				case 'pages':
					$clean[ $key ] = self::sanitize_paths( (string) $value );
					break;
				case 'sso_issuer':
				case 'sso_audience':
					$clean[ $key ] = sanitize_text_field( (string) $value );
					break;
				case 'sso_roles':
					$roles         = array_keys( wp_roles()->get_names() );
					$clean[ $key ] = array_values( array_intersect( array_map( 'strval', (array) $value ), $roles ) );
					break;
			}
		}

		return $clean;
	}

	/**
	 * One path pattern per line, each starting with `/`; `*` matches anything.
	 */
	public static function sanitize_paths( string $value ): string {
		$lines = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' === $line ) {
				continue;
			}

			$path = wp_parse_url( $line, PHP_URL_PATH );
			$path = is_string( $path ) && '' !== $path ? $path : $line;
			if ( 0 !== strpos( $path, '/' ) ) {
				$path = '/' . $path;
			}

			$lines[] = $path;
		}

		return implode( "\n", array_unique( $lines ) );
	}

	public static function api_key(): string {
		return (string) get_option( self::API_KEY, '' );
	}

	public static function set_api_key( string $key ): void {
		if ( '' === $key ) {
			delete_option( self::API_KEY );
			return;
		}

		update_option( self::API_KEY, $key, false );
	}

	public static function sso_secret(): string {
		return (string) get_option( self::SSO_SECRET, '' );
	}

	public static function set_sso_secret( string $secret ): void {
		if ( '' === $secret ) {
			delete_option( self::SSO_SECRET );
			return;
		}

		update_option( self::SSO_SECRET, $secret, false );
	}

	/**
	 * The last four characters of a credential, for showing which one is saved.
	 */
	public static function last_four( string $credential ): string {
		return strlen( $credential ) > 4 ? substr( $credential, -4 ) : '';
	}
}
