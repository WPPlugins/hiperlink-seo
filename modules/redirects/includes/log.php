<?php
/**
 * Redirects module: the 404 log, loaded by log_404() for a request that answers 404 while the log is on, and by
 * clean_log() when the schema is updated.
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

/**
 * Whether a request comes from a search engine's crawler, by its user agent. Not verified: scanners send Googlebot's
 * name too (on hiperlink.digital every row with a crawler hit on 12 Nov was a probe), so it is a hint to read next to
 * the count. The user agent is only compared, never stored.
 */
function search_bot() {
    $agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
    return (bool) preg_match( '#(googlebot|google-inspectiontool|bingbot|yandexbot|duckduckbot|applebot|baiduspider|seznambot|qwantbot)#i', $agent );
}

/**
 * Counts a 404 for a path: one row per path (by its normalised form) with a count, how many of the requests came from
 * search engine crawlers, and the last time. Only the path is kept, cut at 255 characters; no query string, IP
 * address, user agent or referrer. The log is trimmed to the newest rows whenever a new path is added (one time in ten).
 */
function record_404( $path ) {
    global $wpdb;
    $table = log_table();
    $now   = gmdate( 'Y-m-d H:i:s' );
    $short = function_exists( 'mb_substr' ) ? mb_substr( $path, 0, 255, 'UTF-8' ) : substr( $path, 0, 255 );
    $key   = path_key( $path );
    // The crawler count is a column of schema 6, which the dashboard or WP-CLI adds after an update.
    $bots = (int) get_option( DB_OPTION, 0 ) >= 6;
    $bot  = $bots && search_bot() ? 1 : 0;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, with prepared queries.
    $updated = $bots
        ? $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, bots = bots + %d, last_seen = %s WHERE path_key = %s', $table, $bot, $now, $key ) )
        : $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_seen = %s WHERE path_key = %s', $table, $now, $key ) );
    if ( $updated ) {
        return;
    }
    // Two first requests for the same path at once: the second insert counts as a hit instead of a duplicate key
    // error in the PHP log.
    if ( $bots ) {
        $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (path_key, path, hits, bots, last_seen) VALUES (%s, %s, 1, %d, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, bots = bots + VALUES(bots), last_seen = VALUES(last_seen)', $table, $key, $short, $bot, $now ) );
    } else {
        $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (path_key, path, hits, last_seen) VALUES (%s, %s, 1, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)', $table, $key, $short, $now ) );
    }
    // phpcs:enable
    if ( 1 === wp_rand( 1, 10 ) ) {
        trim_log();
    }
}

/** Keeps the newest log_size paths (default 500) and drops paths not seen for 90 days. */
function trim_log() {
    global $wpdb;
    $table = log_table();
    $size  = max( 50, (int) apply_filters( 'hiperlink_seo_redirects_log_size', (int) settings()['log_size'] ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', $table, gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
    // Rows over the size go by key, oldest and least asked for first: a flood of new paths in one second has the
    // same last_seen everywhere, so a cut by time alone would keep them all.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $keys = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT path_key FROM %i ORDER BY last_seen DESC, hits DESC LIMIT %d OFFSET %d', $table, 1000, $size ) );
    if ( $keys ) {
        $in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; one placeholder per key.
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE path_key IN ($in)", array_merge( array( $table ), $keys ) ) );
    }
}

/** Whether a path is the home page or, with Polylang, the home page of one of its languages (/hr/). */
function home_404( $path ) {
    $path = normalise( $path );
    if ( '/' === $path ) {
        return true;
    }
    if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
        foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
            if ( normalise( relative_path( (string) pll_home_url( $slug ) ) ) === $path ) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Whether a path is one of WordPress's shortcuts to the dashboard and the login page: /admin, /dashboard and /login,
 * also under the WordPress folder (/wp/login). WordPress redirects them after this log runs
 * (wp_redirect_admin_locations, priority 1000), and a plugin that hides the login page answers 404 for them on purpose.
 */
function admin_404( $path ) {
    $wp = untrailingslashit( normalise( relative_path( site_url( '/', 'relative' ) ) ) );
    return (bool) preg_match( '#^(' . preg_quote( $wp, '#' ) . ')?/(admin|dashboard|login)$#', normalise( $path ) );
}

/**
 * Paths that only scanners and bots ask for: nobody redirects them, and a bot flood of them would only fill the log.
 * - Hidden files and folders (/.env, /.git/config), and files a page never is: scripts, archives, backups, data and
 *   settings files (.php, .zip, .bak, .sql, .sqlite, .json, .js, .env, .config), copies of wp-config.php, names
 *   ending in ~.
 * - Secrets and debug pages by name at the root or under a language code (/env, /hr/credentials, /Dockerfile, /phpinfo,
 *   /server-status, /actuator/env, /nacos/; /_profiler/ and /_debugbar/ anywhere, .axd handlers such as elmah.axd), WordPress's readme.html and license.txt (hardening removes them),
 *   and files crawlers ask every site for (/llms.txt, /humans.txt, and /ads.txt unless Hiperlink Ads is active).
 * - Plugin and core folders, wp-admin and wp-includes under any folder, folders under wp-content such as
 *   /wp-content/uploads/2024/, phpMyAdmin, /vendor/, Joomla's folders (/administrator/components/, /media/jui/,
 *   /plugins/editors/), and a MIME type read from an attribute as a relative link (/page/image/webp).
 */
function noise_404( $path ) {
    $noise = (bool) preg_match(
        '#(' . implode(
            '|',
            array(
                '^/\.|/\.(env|git|svn|ht)',
                '\.(php\d?|phtml|cgi|asp|aspx|axd|jsp|sh|exe|dll|zip|tar|tgz|gz|bz2|xz|rar|7z|sql|db|sqlite3?|mdb|bak|old|orig|save|swp|log|ini|conf|config|properties|toml|ya?ml|json|js|mjs|lock|env|pem|key)$|~$|/wp-config\.[^/]*$',
                '^(/[a-z]{2})?/(env(\.[a-z0-9]+)?|credentials|dockerfile|phpinfo|server-status|server-info)/?$|/(_profiler|_ignition|_debugbar)(/|$)|^(/api)?/actuator(/[a-z]+)?/?$|^/nacos(/|$)',
                '^/(readme\.html|license\.txt|llms\.txt|llms-full\.txt|humans\.txt|security\.txt)$',
                '/(wp-admin|wp-includes)(/|$)|^/wp-content/(plugins|themes|mu-plugins)/|^/wp-content(/[^.]*)?$',
                '^/(cgi-bin|phpmyadmin|pma|vendor|node_modules)(/|$)|^/administrator/(components|modules|templates|manifests)/|^/media/(jui|system|vendor)/|^/plugins/(editors|system|content|authentication)/',
                '/(image/(webp|avif|png|jpe?g|gif|svg\+xml)|text/(css|javascript|html|plain)|application/(json|javascript|ld\+json|pdf))/?$',
            )
        ) . ')#i',
        $path
    );
    // ads.txt is asked for on every site; with Hiperlink Ads a missing one means ads without it, which is worth seeing.
    if ( ! $noise && preg_match( '#^/(app-)?ads\.txt$#i', $path ) ) {
        $noise = ! in_array( 'hiperlink-ads/hiperlink-ads.php', (array) get_option( 'active_plugins', array() ), true );
    }
    return (bool) apply_filters( 'hiperlink_seo_redirects_404_noise', $noise, $path );
}
