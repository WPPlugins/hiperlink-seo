<?php
/**
 * Redirects module: what a visitor's page view needs, that is settings, path normalisation and finding the rule for a
 * request. Saving rules (without chains or loops), the tables and the map are in save.php.
 *
 * Sources and internal targets are paths relative to the site address (so /blog/old on a site at example.com/blog is
 * stored as /old). Exact sources are found by the MD5 of their normalised form (decoded, lower case, without a trailing
 * slash), so /Old-Page/ and /old-page match the same rule. Regular-expression rules are kept in the autoloaded map
 * option, so a request needs no query unless exact rules exist.
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

const OPTION     = 'hiperlink_seo_redirects';
const MAP_OPTION = 'hiperlink_seo_redirects_map';
const DB_OPTION  = 'hiperlink_seo_redirects_db';
const DB_VERSION = 7;
const CODES      = array( 301, 302, 307, 410 );
// How a rule treats the query string of a request; see save_rule().
const QUERY_MODES = array( '', 'exact', 'ignore', 'pass' );
// Path flags of a rule: the same case, the same trailing slash (Redirection's defaults; rules made here have neither).
const PATH_CASE  = 1;
const PATH_SLASH = 2;
const MAX_REGEX  = 200;
const MAX_HOPS   = 10;
// Sources are kept in a varchar(255); requests with longer paths are not matched against regex rules.
const MAX_SOURCE     = 255;
const MAX_REGEX_PATH = 1000;

/** Module settings with their defaults. */
function settings() {
    $saved = get_option( OPTION, array() );
    return array_merge( array( 'auto' => 1, 'log' => 1, 'query' => 0, 'log_size' => 500 ), is_array( $saved ) ? $saved : array() );
}

function rules_table() {
    global $wpdb;
    return $wpdb->prefix . 'hiperlink_seo_redirects';
}

function log_table() {
    global $wpdb;
    return $wpdb->prefix . 'hiperlink_seo_404';
}

/* Paths. */

/** Path part of the site address, without a trailing slash ('' for a site at the domain root). */
function home_path() {
    return untrailingslashit( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ) );
}

/**
 * A path relative to the site address, with a leading slash, decoded once, without the query string. On a site in a
 * subdirectory the subdirectory is removed when it is there (requests always have it; a typed source may not).
 * Returns '' for something that is not a path.
 */
function relative_path( $uri ) {
    $uri = (string) $uri;
    if ( '' !== $uri && '/' !== $uri[0] && ! preg_match( '#^https?://#i', $uri ) ) {
        $uri = '/' . $uri;
    }
    $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
    if ( '' === $path ) {
        // https://example.com is the home page.
        return '' !== (string) wp_parse_url( $uri, PHP_URL_HOST ) ? '/' : '';
    }
    $path = rawurldecode( $path );
    if ( preg_match( '/[\x00-\x1f\x7f]/', $path ) ) {
        return '';
    }
    $home = home_path();
    if ( '' !== $home && 0 === stripos( $path . '/', $home . '/' ) ) {
        $path = substr( $path, strlen( $home ) );
    }
    return '/' . ltrim( $path, '/' );
}

/** The form used to compare paths: lower case, without a trailing slash (except the home page). */
function normalise( $path ) {
    $path = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $path, 'UTF-8' ) : strtolower( (string) $path );
    $path = '/' . ltrim( $path, '/' );
    return '/' === $path ? '/' : untrailingslashit( $path );
}

function path_key( $path ) {
    return md5( normalise( $path ) );
}

/** The full URL of a stored target. */
function target_url( $target ) {
    return '/' === substr( (string) $target, 0, 1 ) ? untrailingslashit( get_option( 'home' ) ) . $target : (string) $target;
}

/**
 * Whether a target fills in its scheme or host name from captures ($1), so a visitor could choose the site the
 * redirect leads to. Captures may fill in the path and the query string only; a path target always stays on this site.
 */
function capture_in_host( $target ) {
    if ( '/' === substr( (string) $target, 0, 1 ) || ! preg_match( '/\$\d/', (string) $target ) ) {
        return false;
    }
    $rest = preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', (string) $target, 1, $scheme );
    return ! $scheme || (bool) preg_match( '/\$\d/', preg_split( '#[/?\#]#', $rest, 2 )[0] );
}

function regex( $pattern ) {
    // A # already escaped in the pattern (\#) stays as it is; only a bare one is escaped for the delimiter.
    return '#' . preg_replace( '/(?<!\\\\)#/', '\\#', (string) $pattern ) . '#iu';
}

/* Rules. */

/**
 * The exact rule for a path key and a request's query string, with one query: a rule for that very query string
 * (query mode exact, as Redirection's "exact match, in any order") comes first, then a rule for the path with any
 * query string. A rule for a query string never answers the path without it, so no rule is wider than it was made.
 * With $path, a rule whose path flags ask for the same case or trailing slash (imported from Redirection, where that
 * is the default) answers only a path written that way.
 */
function rule_by_key( $key, $query = '', $path = null ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source_key = %s AND regex = 0 ORDER BY id ASC LIMIT 200', rules_table(), $key ) );
    $want = query_key( $query );
    $any  = null;
    foreach ( $rows as $row ) {
        $flags = (int) ( $row->path_flags ?? 0 );
        if ( null !== $path && $flags && ! path_matches( (string) $row->source, (string) $path, $flags ) ) {
            continue;
        }
        if ( 'exact' === ( $row->query_mode ?? '' ) ) {
            if ( (string) $row->source_query === $want ) {
                return $row;
            }
        } elseif ( ! $any ) {
            $any = $row;
        }
    }
    return $any;
}

/**
 * Whether a request path fits a rule's source (both with the same lower-case, untrailed form, found by the key):
 * PATH_CASE asks for the same case, PATH_SLASH for the same trailing slash.
 */
function path_matches( $source, $path, $flags ) {
    if ( $flags & PATH_CASE ) {
        list( $source, $path ) = $flags & PATH_SLASH ? array( $source, $path ) : array( untrailingslashit( $source ), untrailingslashit( $path ) );
        return '' === $source && '' === $path || $source === $path;
    }
    if ( $flags & PATH_SLASH ) {
        return ( '/' === substr( $source, -1 ) ) === ( '/' === substr( $path, -1 ) );
    }
    return true;
}

/**
 * A query string as rules compare it: decoded name=value pairs in sorted order, so ?b=2&a=1 is ?a=1&b=2. Empty pairs
 * are left out.
 */
function query_key( $query ) {
    $pairs = array();
    foreach ( explode( '&', (string) $query ) as $pair ) {
        if ( '' !== $pair ) {
            $pairs[] = urldecode( $pair );
        }
    }
    sort( $pairs, SORT_STRING );
    return implode( '&', $pairs );
}

/** Whether a rule adds the request's query string to its target: pass always, the default mode as the settings say. */
function passes_query( $mode ) {
    return 'pass' === $mode || ( '' === $mode && settings()['query'] );
}

/** The query string part of a source as typed or imported (/page/10/?s=x gives s=x), without a fragment. */
function source_query( $source ) {
    $at = strpos( (string) $source, '?' );
    return false === $at ? '' : (string) strtok( substr( (string) $source, $at + 1 ), '#' );
}

function map() {
    $map = get_option( MAP_OPTION, array() );
    return array_merge( array( 'exact' => 0, 'regex' => array() ), is_array( $map ) ? $map : array() );
}
