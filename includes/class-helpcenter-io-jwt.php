<?php
/**
 * HS256 JSON Web Tokens, as HelpCenter.io's single sign-on reads them.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signs reader tokens with the help center's shared secret. HelpCenter.io
 * requires `jti`, `iat`, `exp`, `email` and `name`, checks `iss` and `aud`
 * only when the help center is configured with them, and accepts each `jti`
 * once: every token this class makes is single use.
 */
final class HelpCenter_IO_Jwt {

	/**
	 * How long a token is valid. HelpCenter.io refuses one older than its
	 * configured token TTL (five minutes unless changed), whatever `exp` says.
	 */
	const LIFETIME = 300;

	/**
	 * A signed token.
	 *
	 * @param array<string, mixed> $claims Claims to sign.
	 * @param string               $secret The shared secret.
	 */
	public static function encode( array $claims, string $secret ): string {
		$header = array(
			'alg' => 'HS256',
			'typ' => 'JWT',
		);

		$signing_input = self::base64url( (string) wp_json_encode( $header ) ) . '.' . self::base64url( (string) wp_json_encode( $claims ) );

		return $signing_input . '.' . self::base64url( hash_hmac( 'sha256', $signing_input, $secret, true ) );
	}

	/**
	 * The claims of a reader token for a person, valid from now.
	 *
	 * @param array{email: string, name: string, external_id?: string, lang?: string, avatar_url?: string} $person Who it signs in.
	 * @param string|null                                                                                 $jti    A one-time id; random when null.
	 * @param int|null                                                                                    $now    The time to issue at.
	 * @return array<string, mixed>
	 */
	public static function reader_claims( array $person, ?string $jti = null, ?int $now = null ): array {
		$now = null === $now ? time() : $now;

		$claims = array(
			'jti'   => null === $jti ? wp_generate_uuid4() : $jti,
			'iat'   => $now,
			'exp'   => $now + self::LIFETIME,
			'email' => $person['email'],
			'name'  => $person['name'],
		);

		foreach ( array( 'external_id', 'lang', 'avatar_url' ) as $optional ) {
			if ( isset( $person[ $optional ] ) && '' !== $person[ $optional ] ) {
				$claims[ $optional ] = $person[ $optional ];
			}
		}

		return $claims;
	}

	private static function base64url( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding.
	}
}
