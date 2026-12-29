<?php
/**
 * UAE 2.9.6 header / footer / before-footer templates per language.
 *
 * Verified on the installed plugin (docs/verifiche.md): Header_Footer_Elementor::get_settings()
 * applies "hfe_get_settings_type_header|type_footer|type_before_footer" to the ID chosen by
 * the display rules; hfe_header_enabled() and get_hfe_header_id() both go through it.
 * The [hfe_template id] shortcode applies "hfe_render_template_id".
 *
 * On a page in another language the Italian template ID is replaced by its translation
 * (published, or any status for users who can edit it). Translated templates have no
 * display rules, so UAE never selects them by itself.
 *
 * An unpublished translation is shown only to users who can edit it, so they can check it:
 * visitors still see the Italian template. The admin bar says so, with a link to publish it.
 *
 * @package EPT
 */

namespace EPT;

defined( 'ABSPATH' ) || exit;

/**
 * UAE templates.
 */
final class Uae_Templates {

	public const POST_TYPE = 'elementor-hf';

	/**
	 * Display-rule meta of UAE templates (cleared on translations).
	 */
	public const RULE_META = array( 'ehf_target_include_locations', 'ehf_target_exclude_locations', 'ehf_target_user_roles' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		foreach ( array( 'type_header', 'type_footer', 'type_before_footer' ) as $type ) {
			add_filter( 'hfe_get_settings_' . $type, array( self::class, 'swap' ), 20 );
		}
		add_filter( 'hfe_render_template_id', array( self::class, 'swap' ), 20 );
		add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 90 );
	}

	/**
	 * Unpublished translations shown on this page to the current editor: translated ID => Italian ID.
	 *
	 * @var array<int,int>
	 */
	private static array $unpublished = array();

	/**
	 * Unpublished translations shown on this page (tests, admin bar).
	 *
	 * @return array<int,int>
	 */
	public static function unpublished_shown(): array {
		return self::$unpublished;
	}

	/**
	 * Admin bar item: the translated templates on this page that visitors do not see yet.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) || is_admin() ) {
			return;
		}
		// The bar is printed at the top of the body, before the footer: ask UAE now which
		// templates this page uses (the call goes through swap(), which records them).
		if ( class_exists( '\\Header_Footer_Elementor' ) && method_exists( '\\Header_Footer_Elementor', 'get_settings' ) ) {
			foreach ( array( 'type_header', 'type_before_footer', 'type_footer' ) as $type ) {
				\Header_Footer_Elementor::get_settings( $type, '' );
			}
		}
		if ( ! self::$unpublished ) {
			return;
		}
		$lang = strtoupper( Current_Language::code() );
		$bar->add_node(
			array(
				'id'    => 'ept-uae-unpublished',
				'title' => '<span class="ab-icon dashicons dashicons-warning" style="top:2px"></span>' . esc_html(
					sprintf(
						/* translators: 1: number of templates, 2: language code. */
						_n( '%1$d template %2$s non pubblicato', '%1$d template %2$s non pubblicati', count( self::$unpublished ), 'ept' ),
						count( self::$unpublished ),
						$lang
					)
				),
				'href'  => (string) get_edit_post_link( (int) array_key_first( self::$unpublished ), 'url' ),
				'meta'  => array(
					'html'  => '<style>#wp-admin-bar-ept-uae-unpublished>.ab-item{background:#b32d2e!important;color:#fff!important}</style>',
					'title' => __( 'Lo vedi perché sei collegato: i visitatori vedono ancora quello italiano. Pubblicalo per mostrarlo a tutti.', 'ept' ),
				),
			)
		);
		foreach ( self::$unpublished as $tid => $source ) {
			$bar->add_node(
				array(
					'parent' => 'ept-uae-unpublished',
					'id'     => 'ept-uae-unpublished-' . $tid,
					/* translators: 1: template title, 2: post status. */
					'title'  => esc_html( sprintf( __( 'Pubblica "%1$s" (ora: %2$s) — i visitatori vedono l\'italiano', 'ept' ), get_the_title( $tid ), self::status_label( (string) get_post_status( $tid ) ) ) ),
					'href'   => (string) get_edit_post_link( $tid, 'url' ),
				)
			);
		}
	}

	/**
	 * Human label of a post status.
	 *
	 * @param string $status Status.
	 */
	private static function status_label( string $status ): string {
		$object = get_post_status_object( $status );
		return $object && isset( $object->label ) ? (string) $object->label : $status;
	}

	/**
	 * Template ID for the current language.
	 *
	 * @param mixed $template_id Template ID chosen by UAE ('' or false when none).
	 * @return mixed
	 */
	public static function swap( $template_id ) {
		$id = (int) $template_id;
		if ( ! $id || is_admin() || Languages::default_code() === Current_Language::code() ) {
			return $template_id;
		}
		$source = Translations::is_source( $id ) ? $id : Translations::source_of( $id );
		$tid    = $source ? Translations::get_id( $source, Current_Language::code() ) : null;
		if ( ! $tid ) {
			return $template_id;
		}
		$status = get_post_status( $tid );
		if ( 'publish' === $status || ( $status && current_user_can( 'edit_post', $tid ) ) ) {
			if ( 'publish' !== $status ) {
				self::$unpublished[ (int) $tid ] = (int) $source;
			}
			return is_string( $template_id ) ? (string) $tid : $tid;
		}
		return $template_id;
	}

	/**
	 * Remove display rules from a translated template.
	 *
	 * @param int $template_id Translated template ID.
	 */
	public static function clear_rules( int $template_id ): void {
		foreach ( self::RULE_META as $key ) {
			delete_post_meta( $template_id, $key );
		}
	}
}
