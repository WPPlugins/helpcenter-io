<?php
/**
 * Host names, compared the way HelpCenter.io compares them.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * HelpCenter.io answers the widget only on hosts in the help center's
 * Embedding origins, and a FAQ section only on hosts in its Display on URLs.
 * Both lists hold bare host names, matched exactly, except that a leading dot
 * (`.example.com`) covers the domain and every subdomain. `www.example.com`
 * and `example.com` are different hosts.
 *
 * This mirrors the server's matcher so the settings screen can say whether
 * this website is allowed before a visitor finds out.
 */
final class HelpCenter_IO_Hosts {

	/**
	 * The host this WordPress site is served on, as a browser sends it.
	 */
	public static function site_host(): string {
		return self::normalize( (string) home_url( '/' ) );
	}

	/**
	 * The host part of a URL or host name, lower-cased; empty when there is none.
	 *
	 * @param string $value A URL, a host name, or a `.example.com` wildcard.
	 */
	public static function normalize( string $value ): string {
		$value = strtolower( trim( $value ) );
		if ( '' === $value ) {
			return '';
		}

		$wildcard = 0 === strpos( $value, '.' ) || 0 === strpos( $value, '*.' );
		if ( $wildcard ) {
			$value = ltrim( substr( $value, strpos( $value, '.' ) ), '.' );
		}

		$host = wp_parse_url( false !== strpos( $value, '://' ) ? $value : 'https://' . $value, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}

		$host = rtrim( strtolower( $host ), '.' );

		return $wildcard ? '.' . $host : $host;
	}

	/**
	 * Whether a list of allowed hosts admits a host.
	 *
	 * @param string        $host    The host a page is served on.
	 * @param array<string> $allowed Hosts and `.example.com` wildcards.
	 */
	public static function is_allowed( string $host, array $allowed ): bool {
		$host = self::normalize( $host );
		if ( '' === $host ) {
			return false;
		}

		foreach ( $allowed as $entry ) {
			$entry = self::normalize( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}

			if ( $host === $entry ) {
				return true;
			}

			if ( 0 === strpos( $entry, '.' ) ) {
				$root = substr( $entry, 1 );
				if ( $host === $root || substr( $host, -strlen( $entry ) ) === $entry ) {
					return true;
				}
			}
		}

		return false;
	}
}
