<?php
/**
 * WordPress locales, read as help center languages.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * A help center names its languages with short codes (`en`, `de`, `de-AT`,
 * `zh-Hans`, `no`); WordPress with locales (`en_US`, `de_DE_formal`, `zh_TW`,
 * `nb_NO`). This picks the help center language a visitor reading WordPress in
 * a given locale should see, among the languages the help center publishes.
 */
final class HelpCenter_IO_Locale {

	/**
	 * WordPress locales whose help center language is not their own prefix.
	 */
	const ALIASES = array(
		'zh_cn' => 'zh-Hans',
		'zh_sg' => 'zh-Hans',
		'zh_tw' => 'zh-Hant',
		'zh_hk' => 'zh-Hant',
		'nb_no' => 'no',
		'nn_no' => 'no',
		'tl'    => 'fil',
	);

	/**
	 * The help center language for a WordPress locale, or null when the help
	 * center has none that fits (it then shows its default language).
	 *
	 * @param string        $locale    A WordPress locale, such as `de_DE_formal`.
	 * @param array<string> $languages The help center's language codes.
	 */
	public static function language_for( string $locale, array $languages ): ?string {
		$by_lower = array();
		foreach ( $languages as $language ) {
			$by_lower[ strtolower( (string) $language ) ] = (string) $language;
		}

		$locale = strtolower( preg_replace( '/_(formal|informal)$/', '', trim( $locale ) ) );
		if ( '' === $locale || array() === $by_lower ) {
			return null;
		}

		$candidates = array( str_replace( '_', '-', $locale ) );
		if ( isset( self::ALIASES[ $locale ] ) ) {
			$candidates[] = strtolower( self::ALIASES[ $locale ] );
		}
		$candidates[] = strtok( $locale, '_' );

		foreach ( $candidates as $candidate ) {
			if ( isset( $by_lower[ $candidate ] ) ) {
				return $by_lower[ $candidate ];
			}
		}

		return null;
	}
}
