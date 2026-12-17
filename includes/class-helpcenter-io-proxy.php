<?php
/**
 * Serves the help center under a path of this site, as its reverse proxy.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * With subfolder hosting on, a request for the path prefix or anything below
 * it (`/help`, `/help/content/returns?x=1`) is sent on to the help center's
 * own address with the same path and query, method, body and cookies, and its
 * answer (status, headers with every Set-Cookie, body) is sent back as this
 * site's. Nothing else on the site changes.
 *
 * It runs on `plugins_loaded`, first: after every plugin has loaded, so their
 * filters below apply, and before WordPress routes the request, redirects it
 * to a canonical address, or loads the theme. Filters in a theme's
 * functions.php load too late to change it.
 *
 * What it sends HelpCenter.io:
 *  - `Host`: the help center's own host, which is what HelpCenter.io routes on;
 *  - the proxy secret, in the header HelpCenter.io named;
 *  - `X-Forwarded-For`: the visitor's address as WordPress sees it, which the
 *    secret vouches for, so rate limits and article ratings count visitors
 *    rather than this server;
 *  - the visitor's other headers and cookies, except WordPress's own sign-in
 *    and session cookies, any credentials, and any claim about the visitor's
 *    address (`X-Forwarded-*`, `X-Real-IP`, `CF-Connecting-IP`…), which only
 *    this proxy may make.
 *
 * What it sends back: the help center's answer, never redirected, marked as
 * uncacheable. Page caches key on the address alone, and a help center page
 * carries the reader's own session cookie and form token: a cached copy would
 * hand one reader's session to the next. `DONOTCACHEPAGE` covers caching
 * plugins; the no-cache headers cover most server caches; the readme lists the
 * hosts whose cache must be told to skip the path by hand.
 */
final class HelpCenter_IO_Proxy {

	/**
	 * Request headers that describe the connection to this site, carry
	 * credentials for it, or say where the visitor is. Compared lower-case.
	 */
	const DROPPED_REQUEST_HEADERS = array(
		'host',
		'connection',
		'keep-alive',
		'proxy-connection',
		'proxy-authorization',
		'proxy',
		'authorization',
		'te',
		'trailer',
		'transfer-encoding',
		'upgrade',
		'content-length',
		'accept-encoding',
		'cookie',
		'forwarded',
		'x-forwarded-for',
		'x-forwarded-host',
		'x-forwarded-proto',
		'x-forwarded-port',
		'x-forwarded-server',
		'x-real-ip',
		'x-client-ip',
		'x-cluster-client-ip',
		'cf-connecting-ip',
		'true-client-ip',
		'fastly-client-ip',
		'x-helpcenter-proxy-secret',
	);

	/**
	 * Response headers that describe HelpCenter.io's connection rather than
	 * the page, that this proxy writes itself, or that would bind the whole of
	 * this site's host to HelpCenter.io's policy (HSTS, Alt-Svc).
	 */
	const DROPPED_RESPONSE_HEADERS = array(
		'connection',
		'keep-alive',
		'proxy-connection',
		'transfer-encoding',
		'te',
		'trailer',
		'upgrade',
		'content-encoding',
		'content-length',
		'cache-control',
		'expires',
		'pragma',
		'age',
		'strict-transport-security',
		'alt-svc',
	);

	const METHODS = array( 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' );

	public static function register(): void {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_serve' ), PHP_INT_MIN );
	}

	/**
	 * Serve this request from the help center when it is under the path.
	 */
	public static function maybe_serve(): void {
		$state = HelpCenter_IO_Subfolder::state();
		if ( ! HelpCenter_IO_Subfolder::is_serving( $state ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$target = self::target( self::server( 'REQUEST_URI' ), (string) $state['prefix'] );
		if ( null === $target ) {
			return;
		}

		self::send( self::forward( $state, $target ) );
		exit;
	}

	/**
	 * The path and query to ask the help center for, or null when the request
	 * is not under the prefix. `/help` and everything below `/help/` is;
	 * `/helpdesk` is not.
	 *
	 * @param string $request_uri The request's path and query, as sent.
	 * @param string $prefix      Such as `/help`.
	 */
	public static function target( string $request_uri, string $prefix ): ?string {
		if ( '' === $prefix || '' === $request_uri ) {
			return null;
		}

		// An absolute-form request line (`GET https://host/help`) carries a
		// scheme and host; only its path and query matter here.
		if ( '/' !== $request_uri[0] ) {
			$path  = wp_parse_url( $request_uri, PHP_URL_PATH );
			$query = wp_parse_url( $request_uri, PHP_URL_QUERY );
			if ( ! is_string( $path ) || '' === $path || '/' !== $path[0] ) {
				return null;
			}
			$request_uri = $path . ( is_string( $query ) && '' !== $query ? '?' . $query : '' );
		}

		$path = strtok( $request_uri, '?' );
		if ( $path !== $prefix && 0 !== strpos( (string) $path, $prefix . '/' ) ) {
			return null;
		}

		return $request_uri;
	}

	/**
	 * Ask the help center for this request.
	 *
	 * @param array<string, mixed> $state  The subfolder state.
	 * @param string               $target The path and query.
	 * @return array<string, mixed>|WP_Error From wp_remote_request().
	 */
	public static function forward( array $state, string $target ) {
		$method = strtoupper( self::server( 'REQUEST_METHOD' ) );
		if ( ! in_array( $method, self::METHODS, true ) ) {
			return new WP_Error( 'helpcenter_io_proxy_method', 'Method not allowed', array( 'status' => 405 ) );
		}

		$origin = (string) $state['origin'];
		$args   = array(
			'method'      => $method,
			'headers'     => self::request_headers( $state, (string) wp_parse_url( $origin, PHP_URL_HOST ) ),
			'timeout'     => 20,
			'redirection' => 0,
			'httpversion' => '1.1',
			'user-agent'  => self::server( 'HTTP_USER_AGENT' ),
			'sslverify'   => true,
			'decompress'  => true,
		);

		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			list( $body, $content_type ) = self::request_body();
			$args['body'] = $body;
			if ( '' !== $content_type ) {
				$args['headers']['Content-Type'] = $content_type;
			}
		}

		/**
		 * Filters the address a request under the subfolder is sent to: the
		 * help center's own https address, followed by the request's path and
		 * query. Useful to reach a development copy of HelpCenter.io.
		 *
		 * @param string $url    The address.
		 * @param string $target The request's path and query.
		 */
		$url = (string) apply_filters( 'helpcenter_io_proxy_url', $origin . $target, $target );

		/**
		 * Filters the arguments a request under the subfolder is sent with.
		 *
		 * @param array<string, mixed> $args Arguments for wp_remote_request().
		 * @param string               $url  Where it goes.
		 */
		$args = (array) apply_filters( 'helpcenter_io_proxy_args', HelpCenter_IO_Environment::http_args( $args ), $url );

		return wp_remote_request( $url, $args );
	}

	/**
	 * The headers to send HelpCenter.io: the visitor's, less those this proxy
	 * owns, plus Host, the secret and X-Forwarded-For.
	 *
	 * @param array<string, mixed> $state The subfolder state.
	 * @param string               $host  The help center's own host.
	 * @return array<string, string>
	 */
	public static function request_headers( array $state, string $host ): array {
		$headers       = array();
		$secret_header = strtolower( (string) $state['secret_header'] );

		foreach ( $_SERVER as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- headers are forwarded as the visitor sent them; nothing here is output or stored.
			if ( ! is_string( $key ) || 0 !== strpos( $key, 'HTTP_' ) || ! is_string( $value ) ) {
				continue;
			}

			$name = strtolower( str_replace( '_', '-', substr( $key, 5 ) ) );
			if ( in_array( $name, self::DROPPED_REQUEST_HEADERS, true ) || $secret_header === $name || 'user-agent' === $name || 'content-type' === $name ) {
				continue;
			}

			$headers[ self::header_name( $name ) ] = $value;
		}

		$headers['Host'] = $host;

		$cookie = self::cookie_header( self::server( 'HTTP_COOKIE' ) );
		if ( '' !== $cookie ) {
			$headers['Cookie'] = $cookie;
		}

		$secret = HelpCenter_IO_Subfolder::secret();
		if ( '' !== $secret && '' !== (string) $state['secret_header'] ) {
			$headers[ (string) $state['secret_header'] ] = $secret;
		}

		$visitor = self::visitor_ip();
		if ( '' !== $visitor ) {
			$headers['X-Forwarded-For'] = $visitor;
		}

		return $headers;
	}

	/**
	 * The visitor's address, as WordPress sees it. Where a host puts its own
	 * proxy in front of WordPress without telling PHP the visitor's address,
	 * this is that proxy's: the `helpcenter_io_proxy_visitor_ip` filter is the
	 * place to say where the host keeps the real one.
	 */
	public static function visitor_ip(): string {
		/**
		 * Filters the address sent to HelpCenter.io as the visitor's.
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'helpcenter_io_proxy_visitor_ip', self::server( 'REMOTE_ADDR' ) );

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * The visitor's cookies without WordPress's own: its sign-in, session and
	 * comment cookies, and those of WooCommerce. The help center's cookies are
	 * scoped to its path and reach it untouched.
	 *
	 * @param string $header The Cookie header, as sent.
	 */
	public static function cookie_header( string $header ): string {
		$own = array_filter( array( defined( 'AUTH_COOKIE' ) ? AUTH_COOKIE : '', defined( 'SECURE_AUTH_COOKIE' ) ? SECURE_AUTH_COOKIE : '', defined( 'LOGGED_IN_COOKIE' ) ? LOGGED_IN_COOKIE : '', defined( 'PASS_COOKIE' ) ? PASS_COOKIE : '', defined( 'USER_COOKIE' ) ? USER_COOKIE : '' ) );
		$kept = array();

		foreach ( explode( ';', $header ) as $pair ) {
			$pair = trim( $pair );
			$name = trim( (string) strtok( $pair, '=' ) );
			if ( '' === $pair || '' === $name || in_array( $name, $own, true ) || preg_match( '/^(wordpress|wp-|wp_|comment_author|woocommerce)/i', $name ) ) {
				continue;
			}

			$kept[] = $pair;
		}

		return implode( '; ', $kept );
	}

	/**
	 * The request body and its content type. PHP keeps the raw body of every
	 * request but a multipart form (a contact form with a file), which it reads
	 * into $_POST and $_FILES; that one is written out again.
	 *
	 * @return array{0: string, 1: string} The body, and its Content-Type ('' to keep the visitor's).
	 */
	public static function request_body(): array {
		$type = self::server( 'CONTENT_TYPE' );

		if ( 0 !== stripos( $type, 'multipart/form-data' ) ) {
			$raw = file_get_contents( 'php://input' );

			return array( is_string( $raw ) ? $raw : '', $type );
		}

		return self::multipart_body( wp_unslash( $_POST ), $_FILES ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a form for the help center, forwarded as posted; HelpCenter.io checks its own token.
	}

	/**
	 * A multipart/form-data body from parsed fields and uploaded files.
	 *
	 * @param array<string, mixed> $fields Fields, as $_POST holds them (unslashed).
	 * @param array<string, mixed> $files  Uploads, as $_FILES holds them.
	 * @param string               $boundary The part boundary; random when empty.
	 * @return array{0: string, 1: string} The body and its Content-Type.
	 */
	public static function multipart_body( array $fields, array $files, string $boundary = '' ): array {
		$boundary = '' !== $boundary ? $boundary : '----HelpCenterIO' . wp_generate_password( 24, false );
		$body     = '';

		foreach ( self::flatten( $fields ) as $name => $value ) {
			$body .= '--' . $boundary . "\r\n"
				. 'Content-Disposition: form-data; name="' . self::quote( $name ) . "\"\r\n\r\n"
				. $value . "\r\n";
		}

		foreach ( self::uploads( $files ) as $name => $file ) {
			$contents = '' !== $file['tmp_name'] && is_uploaded_file( $file['tmp_name'] ) ? file_get_contents( $file['tmp_name'] ) : '';
			$body    .= '--' . $boundary . "\r\n"
				. 'Content-Disposition: form-data; name="' . self::quote( $name ) . '"; filename="' . self::quote( $file['name'] ) . "\"\r\n"
				. 'Content-Type: ' . ( '' !== $file['type'] ? $file['type'] : 'application/octet-stream' ) . "\r\n\r\n"
				. ( is_string( $contents ) ? $contents : '' ) . "\r\n";
		}

		$body .= '--' . $boundary . "--\r\n";

		return array( $body, 'multipart/form-data; boundary=' . $boundary );
	}

	/**
	 * Send the help center's answer, or say it could not be reached.
	 *
	 * @param array<string, mixed>|WP_Error $response From forward().
	 */
	public static function send( $response ): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the name every caching plugin reads.
		}

		if ( headers_sent() ) {
			return;
		}

		// Whatever this request picked up on its way here belongs to the
		// WordPress page it no longer is.
		header_remove();

		if ( is_wp_error( $response ) ) {
			self::send_error( $response );
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		header( self::status_line( $code, (string) wp_remote_retrieve_response_message( $response ) ), true, $code );

		foreach ( self::response_headers( $response ) as $line ) {
			header( $line, false );
		}

		nocache_headers();
		// LiteSpeed's server cache listens to its plugin's header, not to Cache-Control.
		header( 'X-LiteSpeed-Cache-Control: no-cache' );

		if ( 'HEAD' !== strtoupper( self::server( 'REQUEST_METHOD' ) ) ) {
			echo wp_remote_retrieve_body( $response ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the help center's page, passed through as it answered.
		}
	}

	/**
	 * The status line for a code, with a reason phrase. Apache answers 500 for
	 * a code it does not know, such as the 419 of an expired form, unless the
	 * line names a reason, so http_response_code() alone is not enough.
	 *
	 * @param int    $code   The help center's status code.
	 * @param string $reason The help center's reason phrase, if it sent one.
	 */
	public static function status_line( int $code, string $reason = '' ): string {
		$known  = get_status_header_desc( $code );
		$reason = trim( (string) preg_replace( '/[^\x20-\x7e]/', '', $reason ) );
		if ( '' !== $known ) {
			$reason = $known;
		} elseif ( '' === $reason ) {
			$reason = 'Unknown';
		}

		return wp_get_server_protocol() . ' ' . $code . ' ' . $reason;
	}

	/**
	 * The header lines to send back: every header of the answer that is about
	 * the page, each Set-Cookie on its own line.
	 *
	 * @param array<string, mixed> $response From wp_remote_request().
	 * @return array<int, string>
	 */
	public static function response_headers( array $response ): array {
		$lines = array();

		foreach ( wp_remote_retrieve_headers( $response ) as $name => $values ) {
			$name = strtolower( (string) $name );
			if ( in_array( $name, self::DROPPED_RESPONSE_HEADERS, true ) ) {
				continue;
			}

			foreach ( (array) $values as $value ) {
				$lines[] = self::header_name( $name ) . ': ' . str_replace( array( "\r", "\n" ), '', (string) $value );
			}
		}

		return $lines;
	}

	/**
	 * @param WP_Error $error Why the help center could not answer.
	 */
	private static function send_error( WP_Error $error ): void {
		$data    = $error->get_error_data();
		$status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : ( false !== stripos( $error->get_error_message(), 'timed out' ) ? 504 : 502 );
		$message = 405 === $status
			? __( 'This address does not accept that kind of request.', 'helpcenter-io' )
			: __( 'The help center could not be reached just now. Please try again in a moment.', 'helpcenter-io' );

		header( self::status_line( $status ), true, $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		if ( 405 !== $status ) {
			header( 'Retry-After: 30' );
		}

		printf(
			'<!DOCTYPE html><html lang="%1$s"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>%2$s</title></head><body style="font:16px/1.5 system-ui,sans-serif;max-width:32rem;margin:15vh auto;padding:0 1.5rem;color:#1d2327"><h1 style="font-size:1.5rem">%2$s</h1><p>%3$s</p></body></html>',
			esc_attr( get_bloginfo( 'language' ) ),
			esc_html( get_bloginfo( 'name' ) ),
			esc_html( $message )
		);
	}

	/**
	 * Nested fields (`answer[0]`) as the flat names a form posts.
	 *
	 * @param array<int|string, mixed> $values Fields.
	 * @return array<string, string>
	 */
	private static function flatten( array $values, string $prefix = '' ): array {
		$flat = array();

		foreach ( $values as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
			if ( is_array( $value ) ) {
				$flat += self::flatten( $value, $name );
			} else {
				$flat[ $name ] = (string) $value;
			}
		}

		return $flat;
	}

	/**
	 * Uploads as one entry per file, with the flat name it was posted under.
	 * PHP groups an array of files (`files[]`) by property, not by file.
	 *
	 * @param array<string, mixed> $files As $_FILES holds them.
	 * @return array<string, array{name: string, type: string, tmp_name: string}>
	 */
	private static function uploads( array $files ): array {
		$flat = array();

		foreach ( $files as $field => $file ) {
			if ( ! is_array( $file ) || ! isset( $file['name'], $file['tmp_name'] ) ) {
				continue;
			}

			$names = self::flatten( array( $field => $file['name'] ) );
			$tmps  = self::flatten( array( $field => $file['tmp_name'] ) );
			$types = self::flatten( array( $field => $file['type'] ?? '' ) );
			$errs  = self::flatten( array( $field => $file['error'] ?? 0 ) );

			foreach ( $names as $name => $original ) {
				if ( (int) ( $errs[ $name ] ?? 0 ) !== UPLOAD_ERR_OK || '' === $original ) {
					continue;
				}

				$flat[ $name ] = array(
					'name'     => $original,
					'type'     => (string) ( $types[ $name ] ?? '' ),
					'tmp_name' => (string) ( $tmps[ $name ] ?? '' ),
				);
			}
		}

		return $flat;
	}

	/**
	 * A name or file name inside a quoted Content-Disposition parameter.
	 */
	private static function quote( string $value ): string {
		return str_replace( array( '"', "\r", "\n" ), array( '%22', '%0D', '%0A' ), $value );
	}

	/**
	 * `x-forwarded-for` as `X-Forwarded-For`.
	 */
	private static function header_name( string $name ): string {
		return implode( '-', array_map( 'ucfirst', explode( '-', strtolower( $name ) ) ) );
	}

	/**
	 * A $_SERVER value, as the visitor or the web server set it.
	 */
	private static function server( string $key ): string {
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? $_SERVER[ $key ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- forwarded as sent; nothing here is output or stored.
	}
}
