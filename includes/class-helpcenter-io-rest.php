<?php
/**
 * The plugin's own REST routes, for the block editor and the widget.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * The block editor never talks to HelpCenter.io directly: the API key stays
 * on this server, and these routes answer for it.
 */
final class HelpCenter_IO_Rest {

	const NAMESPACE = 'helpcenter-io/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/faq-sections',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'faq_sections' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'fresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/faq-sections/(?P<key>[A-Za-z0-9]{1,32})/preview',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'faq_section_preview' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/faq-sections/(?P<id>\d+)/allow',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'allow_faq_section' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/token',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	public static function can_edit(): bool {
		return current_user_can( 'edit_posts' );
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function faq_sections( WP_REST_Request $request ) {
		$sections = HelpCenter_IO_Connection::faq_sections( (bool) $request->get_param( 'fresh' ) );
		if ( is_wp_error( $sections ) ) {
			return self::error( $sections );
		}

		return rest_ensure_response(
			array(
				'host'     => HelpCenter_IO_Hosts::site_host(),
				'sections' => $sections,
			)
		);
	}

	/**
	 * The first questions of a section, for the block's preview.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function faq_section_preview( WP_REST_Request $request ) {
		$key  = HelpCenter_IO_Faq::clean_key( (string) $request['key'] );
		$data = HelpCenter_IO_Faq::section_data( $key, HelpCenter_IO_Frontend::language() );

		if ( null === $data ) {
			return new WP_Error(
				'helpcenter_io_section_unavailable',
				__( 'HelpCenter.io could not show this FAQ section. Check that its key is right and that its help center is published.', 'helpcenter-io' ),
				array( 'status' => 404 )
			);
		}

		$questions = HelpCenter_IO_Faq::questions_in( $data );

		return rest_ensure_response(
			array(
				'key'       => $key,
				'title'     => HelpCenter_IO_Connection::text( $data['section']['title'] ?? null ),
				'type'      => (string) ( $data['section']['type'] ?? 'custom' ),
				'count'     => count( $questions ),
				'questions' => array_slice( array_column( $questions, 'name' ), 0, 6 ),
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function allow_faq_section( WP_REST_Request $request ) {
		$result = HelpCenter_IO_Connection::allow_faq_section_here( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}

		return self::faq_sections( new WP_REST_Request( 'GET' ) );
	}

	/**
	 * A fresh, single-use sign-in token for the widget.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function token() {
		$token = HelpCenter_IO_Sso::token_for_current_user();
		if ( null === $token ) {
			return new WP_Error( 'helpcenter_io_no_token', __( 'Single sign-on is not available for this account.', 'helpcenter-io' ), array( 'status' => 403 ) );
		}

		$response = rest_ensure_response( array( 'token' => $token ) );
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}

	/**
	 * HelpCenter.io's refusal, as this site's answer. Always 502: a 401 or 403
	 * from HelpCenter.io is about the API key, not about the person asking,
	 * and must not read as one to WordPress's own REST client.
	 */
	private static function error( WP_Error $error ): WP_Error {
		return new WP_Error( $error->get_error_code(), $error->get_error_message(), array( 'status' => 502 ) );
	}
}
