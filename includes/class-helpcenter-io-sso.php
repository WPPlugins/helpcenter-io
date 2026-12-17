<?php
/**
 * Signs WordPress users in to the help center.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * HelpCenter.io's JWT single sign-on, with WordPress as the identity provider.
 *
 * Two ways in, one shared secret (HelpCenter.io → Settings → Access & security → Single sign-on):
 *  - the widget: a signed-in user's page carries a token, and the widget asks
 *    for a fresh one (`/wp-json/helpcenter-io/v1/token`) for every request,
 *    because HelpCenter.io accepts each token once;
 *  - the help center itself: set its Login URL to this site's
 *    `wp-admin/admin-post.php?action=helpcenter_io_sso`. A private help center
 *    sends a signed-out reader there with a one-time `key`; WordPress signs
 *    them in if needed and sends them back with a token whose `jti` is that
 *    key. Not `wp-login.php`: it reads any `key` parameter as a password-reset
 *    key and turns the request into a reset before a plugin sees it. And
 *    admin-post.php is never served from a page cache.
 *
 * Every reader HelpCenter.io creates this way is a reader, never staff: it
 * ignores any role claim.
 */
final class HelpCenter_IO_Sso {

	const LOGIN_ACTION = 'helpcenter_io_sso';

	public static function register(): void {
		add_action( 'admin_post_' . self::LOGIN_ACTION, array( __CLASS__, 'handle_login_url' ) );
		add_action( 'admin_post_nopriv_' . self::LOGIN_ACTION, array( __CLASS__, 'handle_login_url' ) );
	}

	/**
	 * Whether single sign-on is switched on and has a secret.
	 */
	public static function is_configured(): bool {
		return (bool) HelpCenter_IO_Settings::get( 'sso_enabled' ) && '' !== HelpCenter_IO_Settings::sso_secret();
	}

	/**
	 * The address to paste into HelpCenter.io as the Login URL.
	 */
	public static function login_url(): string {
		return add_query_arg( 'action', self::LOGIN_ACTION, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Whether a user may read the help center through WordPress. Every
	 * signed-in user may, unless the settings name the roles that may.
	 */
	public static function user_may_sign_in( WP_User $user ): bool {
		$roles = (array) HelpCenter_IO_Settings::get( 'sso_roles' );

		$allowed = array() === $roles || array() !== array_intersect( $roles, (array) $user->roles );

		/**
		 * Filters whether a WordPress user is signed in to the help center.
		 *
		 * @param bool    $allowed Whether the user may sign in.
		 * @param WP_User $user    The user.
		 */
		return (bool) apply_filters( 'helpcenter_io_sso_user_allowed', $allowed, $user );
	}

	/**
	 * A fresh token for the signed-in user, or null when there is no one to
	 * sign in or single sign-on is off.
	 *
	 * @param string|null $jti A one-time id HelpCenter.io handed out; random when null.
	 */
	public static function token_for_current_user( ?string $jti = null ): ?string {
		if ( ! self::is_configured() || ! is_user_logged_in() ) {
			return null;
		}

		$user = wp_get_current_user();
		if ( ! $user->exists() || '' === (string) $user->user_email || ! self::user_may_sign_in( $user ) ) {
			return null;
		}

		$claims = HelpCenter_IO_Jwt::reader_claims( self::person( $user ), $jti );

		$issuer = (string) HelpCenter_IO_Settings::get( 'sso_issuer' );
		if ( '' !== $issuer ) {
			$claims['iss'] = $issuer;
		}

		$audience = (string) HelpCenter_IO_Settings::get( 'sso_audience' );
		if ( '' !== $audience ) {
			$claims['aud'] = $audience;
		}

		/**
		 * Filters the claims of a token that signs a WordPress user in to the
		 * help center. `custom_fields` (an object) is passed to HelpCenter.io as is.
		 *
		 * @param array<string, mixed> $claims The claims.
		 * @param WP_User              $user   The user.
		 */
		$claims = (array) apply_filters( 'helpcenter_io_sso_claims', $claims, $user );

		return HelpCenter_IO_Jwt::encode( $claims, HelpCenter_IO_Settings::sso_secret() );
	}

	/**
	 * Who a user is, as HelpCenter.io's reader claims describe them.
	 *
	 * @return array{email: string, name: string, external_id: string, lang?: string, avatar_url?: string}
	 */
	private static function person( WP_User $user ): array {
		$name = trim( (string) $user->display_name );

		$person = array(
			'email'       => (string) $user->user_email,
			'name'        => '' !== $name ? $name : (string) $user->user_login,
			// Scoped to this site: one help center may sign in readers from several.
			'external_id' => HelpCenter_IO_Hosts::site_host() . ':' . $user->ID,
		);

		$language = HelpCenter_IO_Locale::language_for( get_user_locale( $user ), HelpCenter_IO_Connection::languages() );
		if ( null !== $language ) {
			$person['lang'] = $language;
		}

		$avatar = get_avatar_url( $user->ID, array( 'size' => 128 ) );
		if ( is_string( $avatar ) && '' !== $avatar ) {
			$person['avatar_url'] = $avatar;
		}

		return $person;
	}

	/**
	 * `admin-post.php?action=helpcenter_io_sso&subdomain=…&key=…`: the help
	 * center's Login URL.
	 */
	public static function handle_login_url(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- HelpCenter.io's one-time key is the request's proof; it is checked by HelpCenter.io itself.
		// The key is matched as sent, against a strict pattern below: sanitizing
		// it first would turn `abc<x>` into a valid-looking `abc`.
		$key       = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wp_unslash( $_GET['key'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
		$subdomain = isset( $_GET['subdomain'] ) ? sanitize_text_field( wp_unslash( $_GET['subdomain'] ) ) : '';
		// phpcs:enable

		$help_center = HelpCenter_IO_Connection::help_center_url();
		$expected    = (string) ( HelpCenter_IO_Connection::site()['subdomain'] ?? '' );

		if ( ! self::is_configured() || '' === $help_center ) {
			self::refuse( __( 'Single sign-on to the help center is not set up on this site.', 'helpcenter-io' ) );
		}

		if ( 1 !== preg_match( '/^[A-Za-z0-9]{1,64}$/', $key ) || ( '' !== $expected && $subdomain !== $expected ) ) {
			self::refuse( __( 'This sign-in link is not valid. Open the help center again to get a new one.', 'helpcenter-io' ) );
		}

		if ( ! is_user_logged_in() ) {
			$here = add_query_arg(
				array(
					'subdomain' => rawurlencode( $subdomain ),
					'key'       => rawurlencode( $key ),
				),
				self::login_url()
			);

			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}

		$token = self::token_for_current_user( $key );
		if ( null === $token ) {
			self::refuse( __( 'Your account does not have access to the help center.', 'helpcenter-io' ) );
		}

		// The destination is the connected help center's own address, from
		// HelpCenter.io, never from the request.
		wp_redirect( $help_center . '/sso/jwt?jwt=' . rawurlencode( $token ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- see above.
		exit;
	}

	private static function refuse( string $message ): void {
		wp_die(
			esc_html( $message ),
			esc_html__( 'Help center sign-in', 'helpcenter-io' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
}
