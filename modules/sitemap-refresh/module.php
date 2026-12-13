<?php
/**
 * Sitemap refresh module: clears Rank Math's sitemap cache when published content changes in any request.
 *
 * Rank Math caches each sitemap (files without expiry, or transients kept for 100 days) and starts its own cache
 * watcher only in admin and WP-Cron requests. Changes made through the REST API, WP-CLI (a server cron publishing
 * scheduled posts, scripted edits) or front-end forms leave old lastmod dates and miss new URLs until something else
 * clears the cache. This module queues the same sitemap types Rank Math would and clears them once, at shutdown. It
 * runs in every request, because whether Rank Math watches is decided when it loads (wp cron event run in WP-CLI is a
 * cron run that Rank Math does not watch); where both watch, they share Rank Math's queue and it is cleared once.
 * Yoast SEO keeps no sitemap cache by default and watches every request, and WordPress's own sitemaps are not cached,
 * so neither needs this. Loaded by hiperlink-seo.php only when the module is on; the watcher is in includes/watch.php
 * and the tab in includes/admin.php.
 */

namespace Hiperlink\SEO\SitemapRefresh;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_seo_sitemap-refresh';
const ACTION = 'hiperlink_seo_sitemap_refresh';

/** Whether Rank Math's sitemap cache classes are there. */
function supported() {
    return class_exists( '\RankMath\Sitemap\Cache' );
}

/*
 * Changes that alter a sitemap. The watcher (includes/watch.php) is loaded with the first of them in a request (in any
 * request: REST, WP-CLI and cron included), so a page view that changes nothing does not compile it.
 */
function watch( $callback, ...$args ) {
    require_once __DIR__ . '/includes/watch.php';
    call_user_func_array( __NAMESPACE__ . '\\' . $callback, $args );
}
// Publishing, unpublishing, trashing, and every update of published content: lastmod tells crawlers what changed.
add_action( 'transition_post_status', static function ( ...$args ) {
    watch( 'on_status', ...$args );
}, 20, 3 );
// Deleting published content without the trash (wp post delete --force) changes no status.
add_action( 'deleted_post', static function ( ...$args ) {
    watch( 'on_delete', ...$args );
}, 10, 2 );
foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hiperlink_seo_hook ) {
    add_action( $hiperlink_seo_hook, static function ( ...$args ) {
        watch( 'on_term', ...$args );
    }, 10, 3 );
}
// Terms added to or removed from published content change the term sitemaps.
add_action( 'set_object_terms', static function ( ...$args ) {
    watch( 'on_object_terms', ...$args );
}, 10, 6 );
foreach ( array( 'user_register', 'profile_update', 'delete_user' ) as $hiperlink_seo_hook ) {
    add_action( $hiperlink_seo_hook, static function ( $user_id = 0 ) {
        watch( 'on_user', $user_id );
    } );
}
// Every URL in the sitemaps changes with these (wp option update, wp rewrite structure).
foreach ( array( 'home', 'permalink_structure', 'category_base', 'tag_base' ) as $hiperlink_seo_option ) {
    add_action( 'update_option_' . $hiperlink_seo_option, static function () {
        watch( 'on_site_option' );
    } );
}
unset( $hiperlink_seo_hook, $hiperlink_seo_option );

// The tab and its button are needed only in the dashboard (admin-post.php counts as one).
if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
