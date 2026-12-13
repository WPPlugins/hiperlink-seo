<?php
/**
 * Sitemaps module, built on WordPress's sitemaps (wp-sitemap.xml, since 5.5): every post and term gets its lastmod,
 * post types and taxonomies hidden from search engines (meta module settings) and posts or terms marked noindex or
 * with a canonical pointing elsewhere are left out, author sitemaps are optional, and the addresses Rank Math and
 * Yoast SEO used (sitemap_index.xml, post-sitemap.xml …) answer with a 301 to the new ones. Polylang splits
 * WordPress's sitemaps by language itself.
 */

namespace Hiperlink\SEO\Sitemaps;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/seo.php';

const OPTION = 'hiperlink_seo_sitemaps';

function settings() {
    $saved = get_option( OPTION, array() );
    return array_replace(
        array(
            'users'      => 0,
            'post_types' => array(),
            'taxonomies' => array(),
            'skip_posts' => '',
        ),
        is_array( $saved ) ? $saved : array()
    );
}

/**
 * Whether author archives are pages search engines can read: not turned off or hidden by the meta module, and not
 * hidden by Hiperlink Security's "Hide user names" (author archives answer 404 there). Only then is there an author
 * sitemap. hiperlink_seo_sitemap_authors lets other plugins that hide authors say so.
 */
function authors_public() {
    $meta   = Suite\settings();
    $public = empty( $meta['author_disabled'] ) && ! Suite\author_noindex() && ! has_filter( 'request', 'Hiperlink\Security\Hardening\hide_author_query' );
    return (bool) apply_filters( 'hiperlink_seo_sitemap_authors', $public );
}

function providers( $provider, $name ) {
    return 'users' === $name && ! ( settings()['users'] && authors_public() ) ? false : $provider;
}

/**
 * Rank Math and Yoast SEO turn WordPress's sitemaps off and add their own rule for <type>-sitemap<n>.xml, which also
 * catches wp-sitemap.xml. Rewrite rules saved while one of them was active keep that rule (and may lack WordPress's),
 * so wp-sitemap.xml answers 404 after the switch until the rules are made again. The rules are an autoloaded option,
 * so this check reads no database; they are rebuilt once, and then the check finds nothing to do.
 */
function repair_rules() {
    $rules = get_option( 'rewrite_rules' );
    if ( ! is_array( $rules ) || ! $rules || ! get_option( 'blog_public' ) ) {
        return;
    }
    $leftover = isset( $rules['([^/]+?)-sitemap([0-9]+)?\.xml$'] ) || isset( $rules['sitemap_index\.xml$'] );
    if ( isset( $rules['^wp-sitemap\.xml$'] ) && ! $leftover ) {
        return;
    }
    // Another plugin that keeps such a rule would bring it back with every rebuild: one rebuild a day is enough.
    $last = (int) get_option( 'hiperlink_seo_sitemap_rules', 0 );
    if ( $last > time() - DAY_IN_SECONDS ) {
        return;
    }
    update_option( 'hiperlink_seo_sitemap_rules', time(), true );
    $server = function_exists( 'wp_sitemaps_get_server' ) ? wp_sitemaps_get_server() : null;
    if ( $server && $server->sitemaps_enabled() ) {
        flush_rewrite_rules( false );
    }
}

/**
 * A hook callback that loads includes/build.php only when it runs: the sitemap filters run on sitemap requests (and
 * robots.txt), so other page views never compile that code.
 */
function lazy( $callback ) {
    return static function ( ...$args ) use ( $callback ) {
        require_once __DIR__ . '/includes/build.php';
        return call_user_func_array( __NAMESPACE__ . '\\' . $callback, $args );
    };
}

if ( '' === Suite\other_seo() ) {
    add_action( 'wp_loaded', __NAMESPACE__ . '\repair_rules' );
    add_filter( 'wp_sitemaps_enabled', '__return_true', 20 );
    add_filter( 'wp_sitemaps_add_provider', __NAMESPACE__ . '\providers', 10, 2 );
    add_filter( 'wp_sitemaps_post_types', lazy( 'post_types' ) );
    add_filter( 'wp_sitemaps_taxonomies', lazy( 'taxonomies' ) );
    add_filter( 'wp_sitemaps_posts_query_args', lazy( 'posts_query' ) );
    add_filter( 'wp_sitemaps_taxonomies_query_args', lazy( 'terms_query' ) );
    add_filter( 'wp_sitemaps_posts_entry', lazy( 'post_entry' ), 10, 2 );
    add_filter( 'wp_sitemaps_posts_show_on_front_entry', lazy( 'home_entry' ) );
    add_filter( 'wp_sitemaps_taxonomies_entry', lazy( 'term_entry' ), 10, 3 );
    // Old sitemap addresses end in .xml; every other request returns here without loading anything.
    add_action(
        'parse_request',
        static function () {
            // Only searched for ".xml"; redirect_old() reads the path itself.
            $uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            if ( false !== stripos( $uri, '.xml' ) ) {
                require_once __DIR__ . '/includes/build.php';
                redirect_old();
            }
        },
        0
    );
}
foreach ( array( 'updated_post_meta', 'added_post_meta', 'deleted_post_meta', 'updated_term_meta', 'added_term_meta', 'deleted_term_meta' ) as $hiperlink_seo_hook ) {
    add_action(
        $hiperlink_seo_hook,
        static function ( $meta_id, $object_id, $meta_key ) {
            if ( in_array( $meta_key, array( Suite\PREFIX . 'robots', Suite\PREFIX . 'canonical' ), true ) ) {
                require_once __DIR__ . '/includes/build.php';
                forget_excluded();
            }
        },
        10,
        3
    );
}
unset( $hiperlink_seo_hook );

if ( is_admin() ) {
    require_once __DIR__ . '/includes/build.php';
    require_once __DIR__ . '/includes/admin.php';
}
