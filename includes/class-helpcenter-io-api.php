<?php
/**
 * The HelpCenter.io public API (/v1), with the site's API key.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every call returns the decoded body, or a WP_Error whose message is the
 * one HelpCenter.io gave. The key is the one an Owner or Admin issued under
 * Settings → API & webhooks → API keys; it reaches exactly one help center.
 */
final class HelpCenter_IO_Api {

	/**
	 * @var string
	 */
	private $api_key;

	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	public static function from_settings(): ?self {
		$key = HelpCenter_IO_Settings::api_key();

		return '' === $key ? null : new self( $key );
	}

	/**
	 * The help center this key reaches: name, subdomain, url, languages…
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function site() {
		$body = $this->request( 'GET', '/sites' );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$site = $body['sites'][0] ?? null;

		return is_array( $site ) ? $site : new WP_Error( 'helpcenter_io_no_site', __( 'This API key does not reach a help center.', 'helpcenter-io' ) );
	}

	/**
	 * The widget's id, embedding origins and whether it is serving visitors.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function widget() {
		$body = $this->request( 'GET', '/widget' );

		return is_wp_error( $body ) ? $body : (array) ( $body['widget'] ?? array() );
	}

	/**
	 * Add hosts to the help center's Embedding origins. Entries already there
	 * are kept; nothing is removed.
	 *
	 * @param array<string> $hosts Hosts to allow.
	 * @return array<string, mixed>|WP_Error
	 */
	public function allow_embedding_origins( array $hosts ) {
		return $this->request( 'PATCH', '/widget/embedding-origins', array( 'add' => array_values( $hosts ) ) );
	}

	/**
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function faq_sections() {
		$body = $this->request( 'GET', '/faq-sections' );

		return is_wp_error( $body ) ? $body : (array) ( $body['faq_sections'] ?? array() );
	}

	/**
	 * Replace a section's Display on URLs.
	 *
	 * @param int           $section_id The section's numeric id.
	 * @param array<string> $hosts      The whole list, as it should be saved.
	 * @return array<string, mixed>|WP_Error
	 */
	public function set_faq_display_urls( int $section_id, array $hosts ) {
		$body = $this->request( 'PATCH', '/faq-sections/' . $section_id, array( 'display_urls' => array_values( $hosts ) ) );

		return is_wp_error( $body ) ? $body : (array) ( $body['faq_section'] ?? array() );
	}

	/**
	 * Where subfolder hosting stands, and what the proxy needs: the body's
	 * `subfolder_hosting` object. Every subfolder call needs the key to hold
	 * `subfolder.manage` ("Allow managing subfolder hosting"), or it answers
	 * `insufficient_scope`.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function subfolder_hosting() {
		return $this->request( 'GET', '/subfolder-hosting' );
	}

	/**
	 * Save the address the help center is served at, in testing.
	 *
	 * @param string $address Such as `https://www.example.com/help`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_subfolder_address( string $address ) {
		return $this->request( 'PUT', '/subfolder-hosting', array( 'address' => $address ) );
	}

	/**
	 * Run the setup check through this site. HelpCenter.io requests the
	 * address several times while this call waits, so it gets a long timeout.
	 *
	 * @return array<string, mixed>|WP_Error The body: `check` and `subfolder_hosting`.
	 */
	public function check_subfolder() {
		return $this->request( 'POST', '/subfolder-hosting/check', null, 60 );
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function remove_subfolder() {
		return $this->request( 'DELETE', '/subfolder-hosting' );
	}

	/**
	 * @param array<string, mixed>|null $data    JSON body.
	 * @param int                       $timeout Seconds to wait for the answer.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request( string $method, string $path, ?array $data = null, int $timeout = 10 ) {
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array(
				'apikey' => $this->api_key,
				'Accept' => 'application/json',
			),
		);

		if ( null !== $data ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $data );
		}

		$response = wp_remote_request( HelpCenter_IO_Environment::api_base() . $path, HelpCenter_IO_Environment::http_args( $args ) );

		return self::decode( $response );
	}

	/**
	 * A response body as an array, or the error HelpCenter.io answered with.
	 *
	 * @param array<string, mixed>|WP_Error $response From wp_remote_request().
	 * @return array<string, mixed>|WP_Error
	 */
	public static function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'helpcenter_io_unreachable',
				/* translators: %s: the network error. */
				sprintf( __( 'HelpCenter.io could not be reached: %s', 'helpcenter-io' ), $response->get_error_message() )
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$body   = is_array( $body ) ? $body : array();

		if ( $status >= 200 && $status < 300 ) {
			return $body;
		}

		$data = array(
			'status' => $status,
			'body'   => $body,
		);

		// A refusal that says when to come back (429, Retry-After in seconds).
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		if ( is_string( $retry_after ) && ctype_digit( trim( $retry_after ) ) ) {
			$data['retry_after'] = (int) trim( $retry_after );
		}

		return new WP_Error(
			isset( $body['code'] ) && is_string( $body['code'] ) ? 'helpcenter_io_' . $body['code'] : 'helpcenter_io_http_' . $status,
			self::error_message( $status, $body ),
			$data
		);
	}

	/**
	 * @param array<string, mixed> $body The error body.
	 */
	private static function error_message( int $status, array $body ): string {
		if ( 401 === $status ) {
			return __( 'HelpCenter.io did not accept this API key. Check that it was copied whole and has not been deleted.', 'helpcenter-io' );
		}

		if ( 429 === $status ) {
			return __( 'HelpCenter.io is receiving too many requests from this key. Try again in a minute.', 'helpcenter-io' );
		}

		$message = isset( $body['message'] ) && is_string( $body['message'] ) ? $body['message'] : '';

		if ( isset( $body['errors'] ) && is_array( $body['errors'] ) ) {
			$details = array();
			foreach ( $body['errors'] as $field_errors ) {
				foreach ( (array) $field_errors as $error ) {
					$details[] = (string) $error;
				}
			}
			$message = trim( $message . ' ' . implode( ' ', $details ) );
		}

		if ( '' === $message ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'HelpCenter.io answered with an error (HTTP %d).', 'helpcenter-io' ), $status );
		}

		return $message;
	}
}
