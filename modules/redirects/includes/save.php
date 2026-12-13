<?php
/**
 * Redirects module: saving, following and listing rules, the tables and the map. Loaded in the dashboard and WP-CLI,
 * and when an automatic redirect is added; a visitor's page view needs only includes/store.php.
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

/** Creates or updates both tables once per schema version. */
function install() {
    $old = (int) get_option( DB_OPTION, 0 );
    if ( $old >= DB_VERSION ) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta(
        'CREATE TABLE ' . rules_table() . " (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 source varchar(255) NOT NULL,
 source_key char(32) NOT NULL,
 source_query varchar(255) NOT NULL DEFAULT '',
 query_mode varchar(10) NOT NULL DEFAULT '',
 path_flags tinyint(1) unsigned NOT NULL DEFAULT 0,
 regex tinyint(1) unsigned NOT NULL DEFAULT 0,
 target text NOT NULL,
 target_key char(32) NOT NULL DEFAULT '',
 code smallint(3) unsigned NOT NULL DEFAULT 301,
 origin varchar(20) NOT NULL DEFAULT 'manual',
 hits bigint(20) unsigned NOT NULL DEFAULT 0,
 last_hit datetime DEFAULT NULL,
 created datetime NOT NULL,
 PRIMARY KEY  (id),
 KEY source_key (source_key),
 KEY target_key (target_key)
) $charset;"
    );
    dbDelta(
        'CREATE TABLE ' . log_table() . " (
 path_key char(32) NOT NULL,
 path varchar(255) NOT NULL,
 hits bigint(20) unsigned NOT NULL DEFAULT 1,
 bots bigint(20) unsigned NOT NULL DEFAULT 0,
 last_seen datetime NOT NULL,
 PRIMARY KEY  (path_key),
 KEY last_seen (last_seen)
) $charset;"
    );
    if ( $old > 0 && $old < 7 ) {
        // Versions 4, 5 and 7 skip more paths in the 404 log (language home pages, folder, secret and debug probes,
        // /login): drop rows logged before.
        clean_log();
    }
    update_option( DB_OPTION, DB_VERSION );
    rebuild_map();
}

/** Removes rows of the 404 log that would no longer be logged: home pages, /login and paths only scanners ask for. */
function clean_log() {
    global $wpdb;
    require_once __DIR__ . '/log.php';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT path_key, path FROM %i ORDER BY last_seen DESC LIMIT %d', log_table(), 5000 ) );
    $keys = array();
    foreach ( $rows as $row ) {
        if ( home_404( $row->path ) || admin_404( $row->path ) || noise_404( $row->path ) ) {
            $keys[] = $row->path_key;
        }
    }
    foreach ( array_chunk( $keys, 500 ) as $chunk ) {
        $in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; one placeholder per key.
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE path_key IN ($in)", array_merge( array( log_table() ), $chunk ) ) );
    }
}

/**
 * A target as stored: a path for an address on this site (so a domain change does not break it), the URL as it is
 * otherwise. Returns '' for a target that is not an http(s) URL or a path.
 */
function clean_target( $target ) {
    $target = trim( (string) $target );
    // A scheme-relative //host/path would leave the site without saying so; other sites need a full address.
    if ( '' === $target || 0 === strpos( $target, '//' ) ) {
        return '';
    }
    if ( '/' === $target[0] ) {
        return esc_url_raw( home_url( $target ) ) ? $target : '';
    }
    $url = esc_url_raw( $target, array( 'http', 'https' ) );
    if ( '' === $url ) {
        return '';
    }
    $home = wp_parse_url( get_option( 'home' ) );
    $to   = wp_parse_url( $url );
    if ( isset( $to['host'], $home['host'] ) && strtolower( $to['host'] ) === strtolower( $home['host'] ) && ( $to['port'] ?? null ) === ( $home['port'] ?? null ) ) {
        $relative = relative_path( $url );
        if ( '' !== $relative ) {
            return $relative . ( isset( $to['query'] ) ? '?' . $to['query'] : '' ) . ( isset( $to['fragment'] ) ? '#' . $to['fragment'] : '' );
        }
    }
    return $url;
}

/** Key of an internal target's path, to find chains; '' for outside URLs and regex targets with captures. */
function target_key( $target ) {
    if ( '' === $target || '/' !== $target[0] || preg_match( '/\$\d/', $target ) ) {
        return '';
    }
    return path_key( strtok( $target, '?#' ) );
}

/** Whether a regular expression compiles; patterns are used between # delimiters, case-insensitive. */
function valid_regex( $pattern ) {
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern only means "not valid" here.
    return '' !== $pattern && false !== @preg_match( regex( $pattern ), '' );
}

/**
 * Why a regular expression cannot be a source, or '': regex (too long, control characters or does not compile) or
 * slow (runs into PCRE's backtracking limit on a long address, so every request could spend that time on it).
 * Requests longer than MAX_REGEX_PATH are not matched against regex rules at all.
 */
function regex_problem( $pattern ) {
    if ( strlen( $pattern ) > MAX_SOURCE || preg_match( '/[\x00-\x1f\x7f]/', $pattern ) || ! valid_regex( $pattern ) ) {
        return 'regex';
    }
    $long = MAX_REGEX_PATH - 2;
    foreach ( array( str_repeat( 'a', $long ), str_repeat( '/a', $long / 2 ), str_repeat( 'a-', $long / 2 ), '/' . str_repeat( '1', $long ) ) as $probe ) {
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed match is what is being measured.
        if ( false === @preg_match( regex( $pattern ), $probe . '!' ) ) {
            return 'slow';
        }
    }
    return '';
}

/**
 * Adds or replaces a rule. Exact rules never form a chain: a target that is itself redirected is followed to the end,
 * rules that pointed at the new source are pointed at the new target, and a rule that would lead back to its own
 * source is refused. With $live (automatic redirects), a rule whose source is the new target is deleted, because that
 * address is now live content.
 *
 * A source with a query string (/page/10/?s=x) answers only that query string unless $more['query'] says otherwise.
 * $more: query (QUERY_MODES: '' any query string, passed on as the settings say; exact; ignore, never passed on; pass,
 * always passed on), flatten (false for imports: targets are kept as the other plugin had them, chains included),
 * hits and last_hit (counts brought along by an import), map (false to rebuild the map once after many rules).
 *
 * @return int|\WP_Error Rule ID.
 */
function save_rule( $source, $target, $code = 301, $regex = false, $origin = 'manual', $live = false, $more = array() ) {
    global $wpdb;
    install();
    $more   = array_merge( array( 'query' => null, 'path' => 0, 'flatten' => true, 'hits' => 0, 'last_hit' => null, 'map' => true ), (array) $more );
    $code   = in_array( (int) $code, CODES, true ) ? (int) $code : 301;
    $regex  = (bool) $regex;
    $source = trim( (string) $source );
    $query  = $regex ? '' : source_query( $source );
    $mode   = in_array( $more['query'], QUERY_MODES, true ) ? $more['query'] : ( '' !== $query ? 'exact' : '' );
    $mode   = $regex && 'exact' === $mode ? 'ignore' : $mode;
    $squery = 'exact' === $mode ? query_key( $query ) : '';
    $flags  = $regex ? 0 : (int) $more['path'] & ( PATH_CASE | PATH_SLASH );
    if ( strlen( $squery ) > MAX_SOURCE ) {
        return new \WP_Error( 'long', __( 'The source can be at most 255 characters long.', 'hiperlink-seo' ) );
    }
    if ( $regex ) {
        $problem = regex_problem( $source );
        if ( 'slow' === $problem ) {
            return new \WP_Error( 'slow', __( 'This regular expression takes too long on long addresses. Start it with ^ and make it more specific, for example ^/blog/(.*)$ instead of (.*)(.*).', 'hiperlink-seo' ) );
        }
        if ( '' !== $problem ) {
            return new \WP_Error( 'regex', __( 'The regular expression is not valid.', 'hiperlink-seo' ) );
        }
    } else {
        $source = relative_path( $source );
        if ( '' === $source ) {
            return new \WP_Error( 'source', __( 'The source must be a path on this site, such as /old-page/.', 'hiperlink-seo' ) );
        }
        if ( strlen( $source ) > MAX_SOURCE ) {
            return new \WP_Error( 'long', __( 'The source can be at most 255 characters long.', 'hiperlink-seo' ) );
        }
    }
    $target = 410 === $code ? '' : clean_target( $target );
    if ( 410 !== $code && '' === $target ) {
        return new \WP_Error( 'target', __( 'The target must be a path on this site or a full http(s) address.', 'hiperlink-seo' ) );
    }
    if ( $regex && capture_in_host( $target ) ) {
        return new \WP_Error( 'capture', __( 'In the target of a regular expression, $1 and the like can fill in the path, not the site address, so visitors cannot choose where they are sent.', 'hiperlink-seo' ) );
    }
    $key   = $regex ? md5( 'regex:' . $source ) : path_key( $source );
    $table = rules_table();
    if ( $live && '' !== target_key( $target ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_key = %s AND regex = 0 AND query_mode <> %s', $table, target_key( $target ), 'exact' ) );
    }
    if ( ! $regex && 410 !== $code ) {
        $final = final_target( $target );
        // A rule for /a?x=1 may lead to /a: only a request with that query string is redirected.
        if ( target_key( $final ) === $key && ( 'exact' !== $mode || query_key( source_query( $final ) ) === $squery ) ) {
            return new \WP_Error( 'loop', __( 'This redirect would lead back to its own address.', 'hiperlink-seo' ) );
        }
        $target = $more['flatten'] ? $final : $target;
    }
    $row = array(
        'source'       => $source,
        'source_key'   => $key,
        'source_query' => $squery,
        'query_mode'   => $mode,
        'path_flags'   => $flags,
        'regex'        => $regex ? 1 : 0,
        'target'       => $target,
        'target_key'   => target_key( $target ),
        'code'         => $code,
        'origin'       => sanitize_key( $origin ),
    );
    if ( (int) $more['hits'] > 0 ) {
        $row['hits']     = (int) $more['hits'];
        $row['last_hit'] = $more['last_hit'] ? gmdate( 'Y-m-d H:i:s', strtotime( $more['last_hit'] . ' UTC' ) ) : null;
    }
    // A source has one rule for its exact query string and one for any query string; a rule with path flags is one
    // of its own for that spelling (/About and /about are two rules in Redirection).
    // The spelling is compared here, because the table's collation ignores case.
    $same = 'exact' === $mode ? 'query_mode = %s' : 'query_mode <> %s';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own tables, with prepared queries; $same is one of two fixed strings with one placeholder.
    $found =(array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source FROM %i WHERE source_key = %s AND regex = %d AND source_query = %s AND path_flags = %d AND $same ORDER BY id ASC LIMIT 200", $table, $key, $regex ? 1 : 0, $squery, $flags, 'exact' ) );
    $id    = 0;
    foreach ( $found as $old ) {
        if ( ! $flags || (string) $old->source === $source ) {
            $id = (int) $old->id;
            break;
        }
    }
    if ( $id ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        $wpdb->update( $table, $row, array( 'id' => $id ) );
    } else {
        $row['created'] = gmdate( 'Y-m-d H:i:s' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        $wpdb->insert( $table, $row );
        $id = (int) $wpdb->insert_id;
    }
    // Rules that led to this source now lead straight to its target (A -> B, then B -> C makes A -> C). Only a rule
    // for any query string is a step every link to the path takes; imports keep the other plugin's targets.
    if ( ! $regex && 'exact' !== $mode && $more['flatten'] ) {
        if ( 410 === $code ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET target = %s, target_key = %s, code = 410 WHERE target_key = %s AND regex = 0 AND id <> %d', $table, '', '', $key, $id ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET target = %s, target_key = %s WHERE target_key = %s AND regex = 0 AND id <> %d', $table, $target, target_key( $target ), $key, $id ) );
            // A rule for any query string whose source is the new target would now point at itself.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE regex = 0 AND source_key = target_key AND target_key <> %s AND query_mode <> %s', $table, '', 'exact' ) );
        }
    }
    if ( $more['map'] ) {
        rebuild_map();
        do_action( 'hiperlink_seo_redirects_changed' );
    }
    return $id;
}

/** Follows exact rules from an internal target to the address that is not redirected any further. */
function final_target( $target ) {
    $seen = array();
    for ( $hop = 0; $hop < MAX_HOPS; $hop++ ) {
        $key = target_key( $target );
        if ( '' === $key || isset( $seen[ $key ] ) ) {
            break;
        }
        $seen[ $key ] = true;
        $rule         = rule_by_key( $key, source_query( $target ), relative_path( $target ) );
        if ( ! $rule || 410 === (int) $rule->code ) {
            break;
        }
        // The query string goes along only where a request's would (see passes_query()).
        $query  = strpos( $target, '?' ) !== false && strpos( $rule->target, '?' ) === false && passes_query( $rule->query_mode ?? '' ) ? strstr( $target, '?' ) : '';
        $target = $rule->target . $query;
    }
    return $target;
}

/** One rule by its ID, or null. */
function get_rule( $id ) {
    global $wpdb;
    if ( (int) $id < 1 || (int) get_option( DB_OPTION, 0 ) < DB_VERSION ) {
        return null;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables, with prepared queries.
    return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', rules_table(), (int) $id ) );
}

function delete_rule( $id ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $done = (bool) $wpdb->delete( rules_table(), array( 'id' => (int) $id ) );
    rebuild_map();
    do_action( 'hiperlink_seo_redirects_changed' );
    return $done;
}

/** Rules for the tab and the exports, newest first; with $search only those whose source or target contains it. */
function rules( $limit = 0, $offset = 0, $search = '' ) {
    global $wpdb;
    if ( (int) get_option( DB_OPTION, 0 ) < DB_VERSION ) {
        return array();
    }
    $limit  = $limit ? (int) $limit : PHP_INT_MAX;
    $offset = max( 0, (int) $offset );
    if ( '' !== (string) $search ) {
        $like = '%' . $wpdb->esc_like( (string) $search ) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source LIKE %s OR target LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d', rules_table(), $like, $like, $limit, $offset ) );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', rules_table(), $limit, $offset ) );
}

/** How many rules there are; with $search, how many have it in their source or target. */
function count_rules( $search = '' ) {
    global $wpdb;
    if ( (int) get_option( DB_OPTION, 0 ) < DB_VERSION ) {
        return 0;
    }
    if ( '' !== (string) $search ) {
        $like = '%' . $wpdb->esc_like( (string) $search ) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source LIKE %s OR target LIKE %s', rules_table(), $like, $like ) );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', rules_table() ) );
}

/**
 * The autoloaded map that the front end reads: how many exact rules there are (no query when none) and every regex
 * rule (matched without a query).
 */
function rebuild_map() {
    global $wpdb;
    $table = rules_table();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $exact = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE regex = 0', $table ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, target, code, query_mode FROM %i WHERE regex = 1 ORDER BY id ASC LIMIT %d', $table, MAX_REGEX ) );
    $regex = array();
    foreach ( $rows as $row ) {
        $regex[] = array( (int) $row->id, (string) $row->source, (string) $row->target, (int) $row->code, (string) $row->query_mode );
    }
    update_option( MAP_OPTION, array( 'exact' => $exact, 'regex' => $regex ), true );
}
