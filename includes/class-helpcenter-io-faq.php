<?php
/**
 * FAQ sections: the block, the shortcode, and their structured data.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

/**
 * A FAQ section is placed with a placeholder,
 * `<div class="hc-faq-section" data-id="KEY" data-type="custom">`, which the
 * widget loader finds and draws with the section's own template. Its
 * questions are written once in HelpCenter.io and stay in sync everywhere the
 * section is shown.
 *
 * HelpCenter.io draws a section only on hosts in its Display on URLs, so the
 * block says when this website is missing from that list.
 */
final class HelpCenter_IO_Faq {

	const BLOCK     = 'helpcenter-io/faq-section';
	const SHORTCODE = 'helpcenter_faq';

	/**
	 * Questions of every section drawn on this page, for one FAQPage.
	 *
	 * @var array<int, array{name: string, text: string}>
	 */
	private static $questions = array();

	/**
	 * Section keys already drawn on this page.
	 *
	 * @var array<string, bool>
	 */
	private static $drawn = array();

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'describe_connection_to_editor' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_structured_data' ), 30 );
	}

	public static function register_block(): void {
		register_block_type(
			HELPCENTER_IO_DIR . 'blocks/faq-section',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);

		wp_set_script_translations( generate_block_asset_handle( self::BLOCK, 'editorScript' ), 'helpcenter-io', HELPCENTER_IO_DIR . 'languages' );
	}

	public static function describe_connection_to_editor(): void {
		wp_add_inline_script(
			generate_block_asset_handle( self::BLOCK, 'editorScript' ),
			'window.helpcenterIoEditor = ' . wp_json_encode( self::editor_context() ) . ';',
			'before'
		);
	}

	/**
	 * What the block editor needs to know about the connection.
	 *
	 * @return array<string, mixed>
	 */
	private static function editor_context(): array {
		return array(
			'connected'   => HelpCenter_IO_Connection::has_api_key(),
			'hasWidgetId' => HelpCenter_IO_Connection::has_widget_id(),
			'host'        => HelpCenter_IO_Hosts::site_host(),
			'settingsUrl' => admin_url( 'admin.php?page=' . HelpCenter_IO_Admin::PAGE ),
			'faqsUrl'     => HelpCenter_IO_Connection::dashboard_url( 'widget/faqs' ),
			'canManage'   => current_user_can( 'manage_options' ),
		);
	}

	/**
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render_block( array $attributes ): string {
		$key = self::clean_key( (string) ( $attributes['sectionKey'] ?? '' ) );
		if ( '' === $key ) {
			return '';
		}

		$placeholder = self::placeholder( $key, (string) ( $attributes['sectionType'] ?? '' ) );

		return '' === $placeholder ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $placeholder . '</div>';
	}

	/**
	 * `[helpcenter_faq id="KEY"]`, for the classic editor and page builders.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'   => '',
				'type' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		return self::placeholder( self::clean_key( $atts['id'] ), (string) $atts['type'] );
	}

	/**
	 * The placeholder the loader draws a section into, and the loader itself.
	 *
	 * @param string $key  The section's key, as its install snippet names it.
	 * @param string $type `custom` or `full`; looked up when empty.
	 */
	public static function placeholder( string $key, string $type = '' ): string {
		if ( '' === $key || ! HelpCenter_IO_Connection::has_widget_id() ) {
			return '';
		}

		$data = null;
		if ( ! in_array( $type, array( 'custom', 'full' ), true ) || self::wants_structured_data() ) {
			$data = self::section_data( $key, HelpCenter_IO_Frontend::language() );
		}

		if ( ! in_array( $type, array( 'custom', 'full' ), true ) ) {
			$type = 'full' === ( $data['section']['type'] ?? '' ) ? 'full' : 'custom';
		}

		if ( null !== $data && ! isset( self::$drawn[ $key ] ) ) {
			self::$questions = array_merge( self::$questions, self::questions_in( $data ) );
		}
		self::$drawn[ $key ] = true;

		HelpCenter_IO_Frontend::require_loader();

		return sprintf( '<div class="hc-faq-section" data-id="%s" data-type="%s"></div>', esc_attr( $key ), esc_attr( $type ) );
	}

	/**
	 * Section keys are short letters and digits (`Ab3dE`).
	 */
	public static function clean_key( string $key ): string {
		return substr( preg_replace( '/[^A-Za-z0-9]/', '', $key ), 0, 32 );
	}

	private static function wants_structured_data(): bool {
		return (bool) HelpCenter_IO_Settings::get( 'faq_schema' ) && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/**
	 * The section as visitors see it: its published questions and answers,
	 * from the same endpoint the loader reads. Cached for six hours (a failure
	 * for ten minutes), so a page view almost never waits on it.
	 *
	 * @param string      $key      The section's key.
	 * @param string|null $language A help center language, or null for its default.
	 * @return array<string, mixed>|null
	 */
	public static function section_data( string $key, ?string $language ): ?array {
		$cache_key = 'helpcenter_io_faq_' . md5( $key . '|' . (string) $language );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return array() === $cached ? null : $cached;
		}

		$url = HelpCenter_IO_Environment::embed_base() . '/widget/faqs/' . rawurlencode( $key );
		if ( null !== $language ) {
			$url = add_query_arg( 'lang', rawurlencode( $language ), $url );
		}

		$body = HelpCenter_IO_Api::decode( wp_remote_get( $url, HelpCenter_IO_Environment::http_args( array( 'timeout' => 3 ) ) ) );
		$data = is_wp_error( $body ) || ! isset( $body['section'] ) ? array() : $body;

		set_transient( $cache_key, $data, array() === $data ? 10 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );

		return array() === $data ? null : $data;
	}

	/**
	 * Every question a section lists, in reading order.
	 *
	 * @param array<string, mixed> $data A section, as section_data() reads it.
	 * @return array<int, array{name: string, text: string}>
	 */
	public static function questions_in( array $data ): array {
		$articles = array();

		if ( isset( $data['categories'] ) && is_array( $data['categories'] ) ) {
			foreach ( $data['categories'] as $category ) {
				foreach ( (array) ( $category['articles'] ?? array() ) as $article ) {
					$articles[] = $article;
				}
			}
		} elseif ( isset( $data['articles'] ) && is_array( $data['articles'] ) ) {
			$articles = $data['articles'];
		}

		$questions = array();
		foreach ( $articles as $article ) {
			$name = trim( wp_strip_all_tags( (string) ( $article['title'] ?? '' ) ) );
			$text = trim( wp_kses( (string) ( $article['content'] ?? '' ), self::answer_tags() ) );

			if ( '' !== $name && '' !== $text ) {
				$questions[] = array(
					'name' => $name,
					'text' => $text,
				);
			}
		}

		return $questions;
	}

	/**
	 * The markup schema.org answers may carry, as search engines read them.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function answer_tags(): array {
		$tags = array();
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'br', 'ol', 'ul', 'li', 'p', 'div', 'b', 'strong', 'i', 'em' ) as $tag ) {
			$tags[ $tag ] = array();
		}
		$tags['a'] = array( 'href' => true );

		return $tags;
	}

	/**
	 * One FAQPage for every section on the page, so search engines and AI
	 * assistants can read the questions the sections draw with JavaScript.
	 */
	public static function print_structured_data(): void {
		if ( array() === self::$questions || ! self::wants_structured_data() ) {
			return;
		}

		$schema = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => array_map(
				static function ( array $question ): array {
					return array(
						'@type'          => 'Question',
						'name'           => $question['name'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => $question['text'],
						),
					);
				},
				self::$questions
			),
		);

		/**
		 * Filters the FAQPage structured data printed for the page's FAQ
		 * sections. Return an empty array to print none.
		 *
		 * @param array<string, mixed> $schema The FAQPage.
		 */
		$schema = (array) apply_filters( 'helpcenter_io_faq_schema', $schema );
		if ( array() === $schema ) {
			return;
		}

		echo "\n" . '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped.
	}

	/**
	 * For tests: forget the previous page's sections.
	 */
	public static function reset(): void {
		self::$questions = array();
		self::$drawn     = array();
	}
}
