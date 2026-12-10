<?php
/**
 * What the plugin last learned about the connected help center.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * A snapshot of the help center and its widget, read from the API when an
 * administrator opens the settings screen. Pages never call the API: they
 * read the snapshot (languages, the help center's address) from here.
 */
final class HelpCenter_IO_Connection {

	const OPTION       = 'helpcenter_io_connection';
	const SECTIONS_KEY = 'helpcenter_io_faq_sections';

	/**
	 * @return array<string, mixed>
	 */
	public static function snapshot(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Whether an API key is saved (the full, automatic setup).
	 */
	public static function has_api_key(): bool {
		return '' !== HelpCenter_IO_Settings::api_key();
	}

	/**
	 * Whether the widget can be drawn: an id, from the API or pasted.
	 */
	public static function has_widget_id(): bool {
		return '' !== (string) HelpCenter_IO_Settings::get( 'app_id' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function site(): array {
		$snapshot = self::snapshot();

		return isset( $snapshot['site'] ) && is_array( $snapshot['site'] ) ? $snapshot['site'] : array();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function widget(): array {
		$snapshot = self::snapshot();

		return isset( $snapshot['widget'] ) && is_array( $snapshot['widget'] ) ? $snapshot['widget'] : array();
	}

	/**
	 * @return array<string>
	 */
	public static function languages(): array {
		$languages = self::site()['languages'] ?? array();

		return is_array( $languages ) ? array_values( array_map( 'strval', $languages ) ) : array();
	}

	/**
	 * The help center's public address, such as `https://help.example.com`.
	 */
	public static function help_center_url(): string {
		return untrailingslashit( (string) ( self::site()['url'] ?? '' ) );
	}

	/**
	 * A page of this help center's dashboard, or the dashboard itself when the
	 * help center is not known yet.
	 *
	 * @param string $page `settings`, `widget`, `widget/faqs`, …
	 */
	public static function dashboard_url( string $page = '' ): string {
		$subdomain = (string) ( self::site()['subdomain'] ?? '' );

		if ( '' === $subdomain ) {
			return HelpCenter_IO_Environment::dashboard_url();
		}

		return HelpCenter_IO_Environment::dashboard_url( 'sites/' . rawurlencode( $subdomain ) . ( '' === $page ? '' : '/' . $page ) );
	}

	/**
	 * Whether this website is on the help center's Embedding origins, as of
	 * the last check: true, false, or null when not known (no API key).
	 */
	public static function site_is_allowed(): ?bool {
		$widget = self::widget();
		if ( ! isset( $widget['embedding_origins'] ) || ! is_array( $widget['embedding_origins'] ) ) {
			return null;
		}

		return HelpCenter_IO_Hosts::is_allowed( HelpCenter_IO_Hosts::site_host(), $widget['embedding_origins'] );
	}

	/**
	 * Read the help center and its widget again, and remember the widget id.
	 *
	 * @return true|WP_Error
	 */
	public static function refresh() {
		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$site = $api->site();
		if ( is_wp_error( $site ) ) {
			return $site;
		}

		$widget = $api->widget();
		if ( is_wp_error( $widget ) ) {
			return $widget;
		}

		update_option(
			self::OPTION,
			array(
				'site'       => self::only( $site, array( 'id', 'name', 'subdomain', 'domain', 'url', 'default_language', 'languages', 'visibility', 'published' ) ),
				'widget'     => self::only( $widget, array( 'app_id', 'script_url', 'embedding_origins', 'embedding_origins_editable', 'installed', 'last_seen_at', 'install_window_days', 'visitors', 'entitlements' ) ),
				'checked_at' => time(),
			),
			true
		);

		if ( ! empty( $widget['app_id'] ) ) {
			HelpCenter_IO_Settings::update( array( 'app_id' => (string) $widget['app_id'] ) );
		}

		delete_transient( self::SECTIONS_KEY );

		return true;
	}

	/**
	 * Allow this website on the help center's Embedding origins.
	 *
	 * @return true|WP_Error
	 */
	public static function allow_this_site() {
		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$result = $api->allow_embedding_origins( array( HelpCenter_IO_Hosts::site_host() ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::refresh();
	}

	/**
	 * Allow this website when the last check says it is not allowed yet and the
	 * key may change Embedding origins. Connect calls it, so the widget shows
	 * without a second click; a key that may not change them leaves the Setup
	 * card's Allow step to the admin.
	 *
	 * @return bool|WP_Error True when this site was added, false when nothing
	 *                       was needed or possible, or the API's error.
	 */
	public static function allow_this_site_if_needed() {
		$widget = self::widget();
		if ( false !== self::site_is_allowed() || empty( $widget['embedding_origins_editable'] ) || '' === HelpCenter_IO_Hosts::site_host() ) {
			return false;
		}

		$result = self::allow_this_site();

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The help center's FAQ sections, each with whether it may show here.
	 * Cached for a minute: the block editor asks on every block it draws.
	 *
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function faq_sections( bool $fresh = false ) {
		$cached = $fresh ? false : get_transient( self::SECTIONS_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$sections = $api->faq_sections();
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}

		$host = HelpCenter_IO_Hosts::site_host();
		$list = array();
		foreach ( $sections as $section ) {
			$urls   = isset( $section['display_urls'] ) && is_array( $section['display_urls'] ) ? $section['display_urls'] : array();
			$list[] = array(
				'id'            => (int) ( $section['id'] ?? 0 ),
				'key'           => (string) ( $section['key'] ?? '' ),
				'type'          => (string) ( $section['type'] ?? 'custom' ),
				'title'         => self::text( $section['title'] ?? null ),
				'template'      => (string) ( $section['template'] ?? 'classic' ),
				'article_count' => (int) ( $section['article_count'] ?? 0 ),
				'display_urls'  => array_values( array_map( 'strval', $urls ) ),
				'allowed_here'  => HelpCenter_IO_Hosts::is_allowed( $host, $urls ),
			);
		}

		set_transient( self::SECTIONS_KEY, $list, MINUTE_IN_SECONDS );

		return $list;
	}

	/**
	 * One section from the cached list, by its key.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function faq_section( string $key ): ?array {
		$sections = self::faq_sections();
		if ( is_wp_error( $sections ) ) {
			return null;
		}

		foreach ( $sections as $section ) {
			if ( $section['key'] === $key ) {
				return $section;
			}
		}

		return null;
	}

	/**
	 * Add this website to a section's Display on URLs.
	 *
	 * @return true|WP_Error
	 */
	public static function allow_faq_section_here( int $section_id ) {
		$api = HelpCenter_IO_Api::from_settings();
		if ( null === $api ) {
			return new WP_Error( 'helpcenter_io_no_key', __( 'No API key is saved.', 'helpcenter-io' ) );
		}

		$sections = self::faq_sections( true );
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}

		foreach ( $sections as $section ) {
			if ( $section['id'] !== $section_id ) {
				continue;
			}

			if ( $section['allowed_here'] ) {
				return true;
			}

			$urls   = $section['display_urls'];
			$urls[] = HelpCenter_IO_Hosts::site_host();

			$result = $api->set_faq_display_urls( $section_id, array_values( array_unique( $urls ) ) );
			delete_transient( self::SECTIONS_KEY );

			return is_wp_error( $result ) ? $result : true;
		}

		return new WP_Error( 'helpcenter_io_no_section', __( 'That FAQ section no longer exists.', 'helpcenter-io' ) );
	}

	public static function forget(): void {
		delete_option( self::OPTION );
		delete_transient( self::SECTIONS_KEY );
	}

	/**
	 * A section title or description in the help center's default language.
	 * Sections store text by language, keyed `default` for the main one.
	 *
	 * @param mixed $text A map of text by language, or a string.
	 */
	public static function text( $text ): string {
		if ( is_string( $text ) ) {
			return $text;
		}

		if ( ! is_array( $text ) ) {
			return '';
		}

		if ( isset( $text['default'] ) && '' !== $text['default'] ) {
			return (string) $text['default'];
		}

		$first = reset( $text );

		return is_string( $first ) ? $first : '';
	}

	/**
	 * @param array<string, mixed> $values Values to keep from.
	 * @param array<string>        $keys   Keys to keep.
	 * @return array<string, mixed>
	 */
	private static function only( array $values, array $keys ): array {
		return array_intersect_key( $values, array_flip( $keys ) );
	}
}
