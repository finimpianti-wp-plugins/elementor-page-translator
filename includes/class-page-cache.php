<?php
/**
 * Page cache of the site (SiteGround Optimizer, verified; other common cache plugins when present).
 *
 * Visitors receive pages from the cache, logged-in users never do. A UAE header / footer is part
 * of every page: when it or one of its translations changes, purging only the template's own
 * address leaves every cached page with the old one (for example the Italian footer on the
 * English pages, while the administrator, who bypasses the cache, sees the English one). So a
 * change to a translated UAE template purges the whole cache, once per request at the end.
 *
 * @package EPT
 */

namespace EPT;

defined( 'ABSPATH' ) || exit;

/**
 * Page cache.
 */
final class Page_Cache {

	/**
	 * Whether the whole cache must be purged at the end of the request.
	 *
	 * @var bool
	 */
	private static bool $purge_all = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'transition_post_status', array( self::class, 'on_status' ), 10, 3 );
		add_action( 'save_post_' . Uae_Templates::POST_TYPE, array( self::class, 'on_template_save' ) );
		add_action( 'elementor/document/after_save', array( self::class, 'on_elementor_save' ) );
		add_action( 'shutdown', array( self::class, 'flush' ) );
	}

	/**
	 * Whether a UAE template belongs to a translation group (Italian with translations, or a translation).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function is_translated_template( int $post_id ): bool {
		if ( $post_id <= 0 || Uae_Templates::POST_TYPE !== get_post_type( $post_id ) ) {
			return false;
		}
		if ( Translations::source_of( $post_id ) > 0 ) {
			return true;
		}
		return array() !== Translations::map( $post_id );
	}

	/**
	 * Purge the cache of one page, or of the whole site for a translated UAE template.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function purge_post( int $post_id ): void {
		if ( self::is_translated_template( $post_id ) ) {
			self::schedule_all();
			return;
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) && 'publish' === get_post_status( $post_id ) ) {
			sg_cachepress_purge_cache( (string) get_permalink( $post_id ) );
		}
	}

	/**
	 * Ask for a purge of the whole cache at the end of the request.
	 */
	public static function schedule_all(): void {
		self::$purge_all = true;
	}

	/**
	 * Whether a purge of the whole cache is waiting (tests).
	 */
	public static function pending(): bool {
		return self::$purge_all;
	}

	/**
	 * Published, unpublished or trashed template: what visitors see changes.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_status( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof \WP_Post || Uae_Templates::POST_TYPE !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		if ( ( 'publish' === $new_status || 'publish' === $old_status ) && self::is_translated_template( (int) $post->ID ) ) {
			self::schedule_all();
		}
	}

	/**
	 * Published template saved (WordPress editor, quick edit, the plugin).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_template_save( $post_id ): void {
		$post_id = (int) $post_id;
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		if ( self::is_translated_template( $post_id ) ) {
			self::schedule_all();
		}
	}

	/**
	 * Template saved in Elementor (its content is meta: save_post may not run).
	 *
	 * @param mixed $document Elementor document.
	 */
	public static function on_elementor_save( $document ): void {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return;
		}
		$post_id = (int) $document->get_main_id();
		if ( 'publish' === get_post_status( $post_id ) && self::is_translated_template( $post_id ) ) {
			self::schedule_all();
		}
	}

	/**
	 * End of the request: purge everything once.
	 */
	public static function flush(): void {
		if ( ! self::$purge_all ) {
			return;
		}
		self::$purge_all = false;
		self::purge_everything();
	}

	/**
	 * Purge the whole page cache of the cache plugins found.
	 */
	public static function purge_everything(): void {
		if ( function_exists( 'sg_cachepress_purge_everything' ) ) {
			sg_cachepress_purge_everything(); // SiteGround Optimizer.
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all(); // W3 Total Cache.
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		do_action( 'litespeed_purge_all' ); // LiteSpeed Cache (no-op when absent).
		/**
		 * After the plugin asked to purge the whole page cache.
		 */
		do_action( 'ept_purged_page_cache' );
	}
}
