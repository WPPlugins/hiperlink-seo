<?php
/**
 * Link check module: broken internal links from the link index (no HTTP requests) and, only when switched on, checks
 * of links to other sites in background batches. Nothing runs for visitors; the dashboard code loads only in the
 * dashboard. Loaded by hiperlink-seo.php only when the module is on.
 */

namespace Hiperlink\SEO\LinkCheck;

use Hiperlink\SEO\Links;

defined( 'ABSPATH' ) || exit;

const OPTION     = 'hiperlink_seo_link-check';
const CRON       = 'hiperlink_seo_link_check_batch';
const PER_RUN    = 30;
const RUN_TIME   = 20;
const RECHECK    = 7;
const HOST_PAUSE = 1.0;
const COUNT_KEY  = 'hiperlink_seo_link_check_count';

function settings() {
    $saved = get_option( OPTION, array() );
    return array_merge( array( 'external' => 0, 'file_hosts' => array() ), is_array( $saved ) ? $saved : array() );
}

/* Internal links: findings straight from the index. */

/**
 * Broken internal links in published content: rows with id, source_id, url, anchor, target_id, problem (missing,
 * missing-file, deleted, trash, unpublished, redirect). At most $limit from $offset on, newest sources first.
 */
function findings( $limit = 500, $offset = 0 ) {
    global $wpdb;
    if ( ! Links\installed() ) {
        return array();
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read by its indexes; the count below has the same FROM and WHERE.
    $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.id, l.source_id, l.url, l.anchor, l.target_id, l.target_type, t.ID AS target_exists, t.post_status AS target_status FROM %i l INNER JOIN %i s ON s.ID = l.source_id AND s.post_status = 'publish' LEFT JOIN %i t ON t.ID = l.target_id WHERE l.external = 0 AND ( l.target_type IN ('missing', 'missing-file', 'redirect', 'term-redirect') OR ( l.target_type = 'post' AND ( t.ID IS NULL OR t.post_status <> 'publish' ) ) ) ORDER BY l.source_id DESC, l.id ASC LIMIT %d OFFSET %d", Links\table(), $wpdb->posts, $wpdb->posts, (int) $limit, max( 0, (int) $offset ) ) );
    foreach ( $rows as $row ) {
        $row->problem = problem( $row );
        $row->final   = final_url( $row );
    }
    return $rows;
}

/** How many broken internal links there are, all of them (the list shows them a page at a time). */
function count_findings() {
    global $wpdb;
    if ( ! Links\installed() ) {
        return 0;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; the same FROM and WHERE as findings().
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i l INNER JOIN %i s ON s.ID = l.source_id AND s.post_status = 'publish' LEFT JOIN %i t ON t.ID = l.target_id WHERE l.external = 0 AND ( l.target_type IN ('missing', 'missing-file', 'redirect', 'term-redirect') OR ( l.target_type = 'post' AND ( t.ID IS NULL OR t.post_status <> 'publish' ) ) )", Links\table(), $wpdb->posts, $wpdb->posts ) );
}

/** Where a link that goes through a redirect ends: the post or term it now points at, or ''. */
function final_url( $row ) {
    if ( 'term-redirect' === $row->target_type ) {
        $link = get_term_link( (int) $row->target_id );
        return is_wp_error( $link ) ? '' : (string) $link;
    }
    return 'redirect' === $row->target_type && $row->target_id ? (string) get_permalink( (int) $row->target_id ) : '';
}

function problem( $row ) {
    if ( 'term-redirect' === $row->target_type ) {
        return 'redirect';
    }
    if ( 'post' !== $row->target_type ) {
        return $row->target_type;
    }
    if ( ! $row->target_exists ) {
        return 'deleted';
    }
    return 'trash' === $row->target_status ? 'trash' : 'unpublished';
}

/* Links to other sites: only when switched on, in WP-Cron batches. */

/** External URLs in published content that were never checked or not for RECHECK days, oldest first. */
function due_urls( $limit = PER_RUN ) {
    global $wpdb;
    $before = gmdate( 'Y-m-d H:i:s', time() - RECHECK * DAY_IN_SECONDS );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
    return (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.url_key, MIN(l.url) AS url FROM %i l INNER JOIN %i s ON s.ID = l.source_id AND s.post_status = 'publish' LEFT JOIN %i c ON c.url_key = l.url_key WHERE l.external = 1 AND ( c.checked IS NULL OR c.checked < %s ) GROUP BY l.url_key ORDER BY MIN(c.checked) ASC LIMIT %d", Links\table(), $wpdb->posts, Links\status_table(), $before, (int) $limit ) );
}

/**
 * One check: HEAD first, GET (first 64 KB) when the server does not answer HEAD properly. Requests go only to public
 * addresses (wp_safe_remote_*), with a plain user agent; redirects are followed up to 5 times.
 *
 * @return array( HTTP code or 0, error text )
 */
function check_url( $url ) {
    $args     = array( 'timeout' => 8, 'redirection' => 5, 'user-agent' => 'Mozilla/5.0 (compatible; WordPress link check)' );
    $response = wp_safe_remote_head( $url, $args );
    $code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
    if ( is_wp_error( $response ) || in_array( $code, array( 400, 403, 404, 405, 406, 429, 500, 501, 503 ), true ) ) {
        $response = wp_safe_remote_get( $url, $args + array( 'limit_response_size' => 65536 ) );
        $code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
    }
    return array( $code, is_wp_error( $response ) ? substr( $response->get_error_message(), 0, 190 ) : '' );
}

/** Checks due URLs for at most RUN_TIME seconds, waiting HOST_PAUSE seconds between requests to the same host. */
function run_batch( $limit = PER_RUN, $seconds = RUN_TIME ) {
    global $wpdb;
    $until = microtime( true ) + $seconds;
    $last  = array();
    $done  = 0;
    foreach ( due_urls( $limit ) as $row ) {
        if ( microtime( true ) > $until ) {
            break;
        }
        $host = Links\host_of( $row->url );
        if ( isset( $last[ $host ] ) ) {
            $wait = HOST_PAUSE - ( microtime( true ) - $last[ $host ] );
            if ( $wait > 0 ) {
                usleep( (int) ( $wait * 1000000 ) );
            }
        }
        list( $code, $error ) = check_url( $row->url );
        $last[ $host ]        = microtime( true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
        $wpdb->replace( Links\status_table(), array( 'url_key' => $row->url_key, 'url' => $row->url, 'host' => substr( $host, 0, 191 ), 'code' => $code, 'error' => $error, 'checked' => gmdate( 'Y-m-d H:i:s' ) ) );
        ++$done;
    }
    // Results of URLs that are no longer linked anywhere are dropped.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
    $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE url_key NOT IN ( SELECT url_key FROM %i WHERE external = 1 )', Links\status_table(), Links\table() ) );
    delete_transient( COUNT_KEY );
    return $done;
}

function cron_run() {
    if ( ! settings()['external'] || ! Links\installed() ) {
        return;
    }
    run_batch();
    // More to check: again in a minute; otherwise once a day for links that are due again.
    wp_schedule_single_event( time() + ( due_urls( 1 ) ? MINUTE_IN_SECONDS : DAY_IN_SECONDS ), CRON );
}
add_action( CRON, __NAMESPACE__ . '\cron_run' );

function schedule() {
    if ( settings()['external'] && ! wp_next_scheduled( CRON ) ) {
        wp_schedule_single_event( time() + 10, CRON );
    } elseif ( ! settings()['external'] ) {
        wp_clear_scheduled_hook( CRON );
    }
}
add_action( 'update_option_' . OPTION, __NAMESPACE__ . '\schedule' );
add_action( 'add_option_' . OPTION, __NAMESPACE__ . '\schedule' );
// Turning the module or the plugin off and on again clears the job (deactivate()); the dashboard schedules it again.
add_action( 'admin_init', __NAMESPACE__ . '\schedule' );

/** What an external result means: '' for fine, otherwise broken, check (may work in a browser) or pending. */
function external_state( $code, $error ) {
    if ( ! $code && '' !== $error ) {
        return 'broken';
    }
    if ( in_array( $code, array( 404, 410 ), true ) || $code >= 500 ) {
        return 'broken';
    }
    if ( $code >= 400 ) {
        return 'check';
    }
    return $code ? '' : 'pending';
}

/** Broken internal and external links for the dashboard, counted at most every 15 minutes. */
function counts() {
    global $wpdb;
    $counts = get_transient( COUNT_KEY );
    if ( is_array( $counts ) ) {
        return $counts;
    }
    $external = 0;
    if ( settings()['external'] && Links\installed() ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, cached in a transient.
        $external = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ( code = 0 AND error <> %s ) OR code IN (404, 410) OR code >= 500', Links\status_table(), '' ) );
    }
    $counts = array( 'internal' => count_findings(), 'external' => $external );
    set_transient( COUNT_KEY, $counts, 15 * MINUTE_IN_SECONDS );
    return $counts;
}
add_action( 'hiperlink_seo_links_changed', static function () {
    delete_transient( COUNT_KEY );
} );

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
