<?php
/**
 * Redirects module: import from the Redirection plugin and Rank Math, CSV in and out, and Apache and nginx rules to copy.
 * Imports read the other plugin's tables directly, so they work with that plugin switched off; nothing is deleted there.
 * Server rules are only shown for copying, never written to server configuration.
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

/** Rows read from the other plugin's table in one import. */
const IMPORT_LIMIT = 20000;

const CSV_HEADER = array( 'source', 'target', 'code', 'regex', 'query', 'match' );
// The match column: path flags (see save_rule()).
const CSV_MATCH = array( 1 => 'case', 2 => 'slash', 3 => 'case+slash' );

function table_exists( $table ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

function redirection_table() {
    global $wpdb;
    return $wpdb->prefix . 'redirection_items';
}

function rank_math_table() {
    global $wpdb;
    return $wpdb->prefix . 'rank_math_redirections';
}

/**
 * A Redirection item as array( source, target, code, regex, more for save_rule() ), or null for kinds we do not have
 * (login, referrer, cookie or other conditions, pass-through, random). Redirection keeps a plain URL target in
 * action_data, and how the item treats query strings in match_data (flag_query, else the plugin's default): exact
 * (only that query string, also none; Redirection's default), ignore (any, not passed on) or pass (any, passed on).
 * Its flag_case and flag_trailing (ignore case, ignore a trailing slash; both off by default) become path flags, so a
 * rule answers the spellings it answered there. Hits and the last visit come along, so rules nobody uses can still be
 * found; targets are kept as they were. $defaults are Redirection's own defaults (redirection_defaults()).
 */
function from_redirection( $row, $defaults = array() ) {
    if ( 'enabled' !== ( $row->status ?? 'enabled' ) ) {
        return null;
    }
    $match = (string) ( $row->match_type ?? 'url' );
    if ( ! in_array( $match, array( 'url', 'server' ), true ) ) {
        /* translators: %s: a Redirection match type, such as "login" or "referrer" */
        return sprintf( __( 'Redirection rules that depend on a condition (%s) are not imported.', 'hiperlink-seo' ), $match );
    }
    $data  = json_decode( (string) ( $row->match_data ?? '' ), true );
    $flags = array_merge( array( 'flag_query' => 'exact', 'flag_case' => false, 'flag_trailing' => false ), (array) $defaults, is_array( $data ) && isset( $data['source'] ) && is_array( $data['source'] ) ? $data['source'] : array() );
    $query = (string) $flags['flag_query'];
    $last  = (string) ( $row->last_access ?? '' );
    $more  = array(
        'query'    => in_array( $query, array( 'ignore', 'pass' ), true ) ? $query : 'exact',
        'path'     => ( empty( $flags['flag_case'] ) ? PATH_CASE : 0 ) | ( empty( $flags['flag_trailing'] ) ? PATH_SLASH : 0 ),
        'flatten'  => false,
        'hits'     => (int) ( $row->last_count ?? 0 ),
        'last_hit' => '' !== $last && $last > '1971' ? $last : null,
        'map'      => false,
    );
    $code   = (int) $row->action_code;
    $source = (string) $row->url;
    if ( 'error' === $row->action_type && 410 === $code && 'url' === $match ) {
        return array( $source, '', 410, (bool) $row->regex, $more );
    }
    if ( 'url' !== $row->action_type || ! in_array( $code, array( 301, 302, 307, 308 ), true ) ) {
        return null;
    }
    $target = (string) $row->action_data;
    if ( 'server' === $match ) {
        $target = redirection_server_target( $target );
        if ( ! is_array( $target ) ) {
            return $target;
        }
        $target = $target[0];
    } elseif ( '' === $target || is_serialized( $target ) ) {
        return null;
    }
    // A source with a query string whose target is the same path (/?author=3 to the home page) needs that query
    // string: with "ignore" (a site's default in Redirection) it would be a rule from / to /, refused as a loop.
    if ( ! $row->regex && '' !== source_query( $source ) && 'exact' !== $more['query'] && normalise( relative_path( $source ) ) === normalise( (string) strtok( clean_target( $target ), '?#' ) ) ) {
        $more['query'] = 'exact';
    }
    return array( $source, $target, 308 === $code ? 301 : $code, (bool) $row->regex, $more );
}

/**
 * The target of a Redirection rule that matches the server (host): url_from when the request comes to that host,
 * url_notfrom when it does not. On this site the requests come to its own host, so the rule for its own host gives
 * url_from, and a rule for another host gives url_notfrom. Returns array( target ) or the reason it is skipped.
 */
function redirection_server_target( $data ) {
    $data = is_serialized( $data ) ? maybe_unserialize( $data ) : json_decode( (string) $data, true );
    if ( ! is_array( $data ) ) {
        return __( 'A Redirection rule for a server (host) without readable settings is not imported.', 'hiperlink-seo' );
    }
    $bare   = static function ( $url ) {
        return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) );
    };
    $own    = $bare( home_url() );
    $server = (string) ( $data['server'] ?? '' );
    $host   = $bare( preg_match( '#^https?://#i', $server ) ? $server : 'http://' . $server );
    $target = $host === $own ? (string) ( $data['url_from'] ?? '' ) : (string) ( $data['url_notfrom'] ?? '' );
    if ( '' === $target ) {
        /* translators: %1$s: a host name, such as www.example.com */
        return sprintf( __( 'A Redirection rule that redirects only requests for %1$s is not imported, because this site answers for its own address. If %1$s also leads to this site, set that redirect up on the server or in DNS.', 'hiperlink-seo' ), '' !== $host ? $host : $server );
    }
    return array( $target );
}

/** Redirection's defaults for items that do not set their own: query matching, case and trailing slash. */
function redirection_defaults() {
    $options = get_option( 'redirection_options', array() ); // wporg-ok: prefix the Redirection plugin's settings, read only for the import of its redirects.
    return array_intersect_key( is_array( $options ) ? $options : array(), array_flip( array( 'flag_query', 'flag_case', 'flag_trailing' ) ) );
}

/** Whether Rank Math's Redirections module is on, so its rules are in use on the site now. */
function rank_math_redirections_on() {
    return in_array( 'redirections', (array) get_option( 'rank_math_modules', array() ), true );
}

/** Rank Math's 404 Monitor, a second log of the same 404s. */
function rank_math_monitor_on() {
    return in_array( '404-monitor', (array) get_option( 'rank_math_modules', array() ), true );
}

/**
 * The sources of a Rank Math redirection as rows array( source, target, code, regex ). Rank Math compares sources
 * without the leading slash: exact, contains, start, end or regex.
 */
function from_rank_math( $row ) {
    if ( 'active' !== ( $row->status ?? 'active' ) ) {
        return array();
    }
    $code    = (int) $row->header_code;
    $code    = 308 === $code ? 301 : ( 451 === $code ? 410 : $code );
    $sources = maybe_unserialize( $row->sources );
    if ( ! in_array( $code, CODES, true ) || ! is_array( $sources ) ) {
        return array();
    }
    $last = (string) ( $row->last_accessed ?? '' );
    $more = array( 'flatten' => false, 'hits' => (int) ( $row->hits ?? 0 ), 'last_hit' => '' !== $last && $last > '1971' ? $last : null, 'map' => false );
    $out = array();
    foreach ( $sources as $source ) {
        $raw = isset( $source['pattern'] ) ? (string) $source['pattern'] : '';
        // Rank Math trims the slashes of the address and of the pattern before it compares; this module compares the
        // path with its slashes, so an "ends with" rule must allow the trailing slash (/foo-old/ for "-old").
        $pattern = trim( $raw, '/' );
        if ( '' === $pattern ) {
            continue;
        }
        $quoted = preg_quote( $pattern, '#' );
        switch ( $source['comparison'] ?? 'exact' ) {
            case 'exact':
                $out[] = array( '/' . ltrim( $raw, '/' ), (string) $row->url_to, $code, false, $more );
                break;
            case 'contains':
                $out[] = array( $quoted, (string) $row->url_to, $code, true, $more );
                break;
            case 'start':
                $out[] = array( '^/' . $quoted, (string) $row->url_to, $code, true, $more );
                break;
            case 'end':
                $out[] = array( $quoted . '/?$', (string) $row->url_to, $code, true, $more );
                break;
            case 'regex':
                $out[] = array( rank_math_regex( $raw ), (string) $row->url_to, $code, true, $more );
                break;
        }
    }
    return $out;
}

/**
 * A Rank Math regex for the path with its slashes. Rank Math matched the address without its leading and trailing
 * slash, so every anchor of an alternative changes: a ^ at the start of the pattern, after | or after ( gets the
 * leading slash (a slash written after it is dropped), and a $ before |, ) or at the end allows the trailing slash.
 * Escaped characters and character classes ([^a]) are left alone.
 */
function rank_math_regex( $raw ) {
    $raw   = (string) $raw;
    $out   = '';
    $len   = strlen( $raw );
    $start = true;
    for ( $i = 0; $i < $len; $i++ ) {
        $c = $raw[ $i ];
        if ( '\\' === $c ) {
            $out  .= substr( $raw, $i, 2 );
            $start = false;
            ++$i;
            continue;
        }
        if ( '[' === $c ) {
            // A class runs to the first ] that is not escaped and not its first character.
            $j = $i + 1;
            if ( $j < $len && '^' === $raw[ $j ] ) {
                ++$j;
            }
            if ( $j < $len && ']' === $raw[ $j ] ) {
                ++$j;
            }
            while ( $j < $len && ']' !== $raw[ $j ] ) {
                $j += '\\' === $raw[ $j ] ? 2 : 1;
            }
            $out  .= substr( $raw, $i, $j - $i + 1 );
            $i     = $j;
            $start = false;
            continue;
        }
        if ( '^' === $c && $start ) {
            $out .= '^/';
            if ( $i + 1 < $len && '/' === $raw[ $i + 1 ] ) {
                ++$i;
            }
            $start = false;
            continue;
        }
        if ( '$' === $c && ( $i + 1 === $len || '|' === $raw[ $i + 1 ] || ')' === $raw[ $i + 1 ] ) ) {
            // Already written for the slash (/$ or /?$): kept as it is.
            $out .= preg_match( '#/\??$#', $out ) ? '$' : '/?$';
            $start = false;
            continue;
        }
        $out .= $c;
        if ( '(' === $c ) {
            // A group's alternatives start after "(" and after "(?:", "(?i)" and the like.
            if ( $i + 1 < $len && '?' === $raw[ $i + 1 ] && preg_match( '/\G\?[a-zA-Z:]*[:)]/', $raw, $m, 0, $i + 1 ) ) {
                $out .= $m[0];
                $i   += strlen( $m[0] );
            }
            $start = true;
            continue;
        }
        $start = '|' === $c;
    }
    return $out;
}

/**
 * Saves imported rows; returns array( imported, skipped, left out ). Existing rules with the same source are replaced.
 * Without $external, rows that lead to another site are left out: a file from someone else must not send visitors
 * elsewhere unless the administrator chose to import such redirects.
 */
function import_rows( array $rows, $origin, $external = true ) {
    $done    = 0;
    $skipped = 0;
    $left    = 0;
    $seen    = array();
    $any     = array();
    $reasons = array();
    foreach ( $rows as $row ) {
        if ( ! is_array( $row ) ) {
            if ( is_string( $row ) ) {
                $reasons[ $row ] = ( $reasons[ $row ] ?? 0 ) + 1;
            }
            $skipped++;
            continue;
        }
        if ( ! $external && 410 !== (int) $row[2] && ! in_array( substr( clean_target( $row[1] ), 0, 1 ), array( '', '/' ), true ) ) {
            $left++;
            continue;
        }
        $more = array_merge( array( 'map' => false ), isset( $row[4] ) && is_array( $row[4] ) ? $row[4] : array() );
        // The same source twice: the other plugin answers with the first, so the first is kept.
        $exact = ! $row[3] && ( 'exact' === ( $more['query'] ?? null ) || ( null === ( $more['query'] ?? null ) && '' !== source_query( $row[0] ) ) );
        $flags = (int) ( $more['path'] ?? 0 );
        $twice = ( $row[3] ? 'r:' . $row[0] : path_key( relative_path( $row[0] ) ) ) . '|' . ( $exact ? 'q:' . query_key( source_query( $row[0] ) ) : '*' ) . '|' . $flags . ( $flags ? relative_path( $row[0] ) : '' );
        if ( isset( $seen[ $twice ] ) ) {
            $skipped++;
            continue;
        }
        // Rows come in the other plugin's order (Redirection's position). A rule for one query string after a rule for
        // any query string on the same path never ran there: the earlier rule answered first. Here the rule for the
        // exact query string would win, so it is left out.
        // Keyed with the case and trailing-slash flags, as above: a strict rule for /page never answered /page/.
        $path = $row[3] ? '' : path_key( relative_path( $row[0] ) ) . '|' . $flags . ( $flags ? relative_path( $row[0] ) : '' );
        if ( $exact && isset( $any[ $path ] ) ) {
            $reason             = __( 'A rule for one query string after a rule for any query string on the same address: the earlier rule answered these requests, so it keeps them.', 'hiperlink-seo' );
            $reasons[ $reason ] = ( $reasons[ $reason ] ?? 0 ) + 1;
            $skipped++;
            continue;
        }
        if ( ! $row[3] && in_array( $more['query'] ?? '', array( 'ignore', 'pass' ), true ) ) {
            $any[ $path ] = true;
        }
        $seen[ $twice ] = true;
        $result = save_rule( $row[0], $row[1], $row[2], $row[3], $origin, false, $more );
        is_wp_error( $result ) ? $skipped++ : $done++;
    }
    // The map is built once for the whole import.
    rebuild_map();
    do_action( 'hiperlink_seo_redirects_changed' );
    if ( $reasons && get_current_user_id() ) {
        // Why rows were skipped, for the notice after the import.
        set_transient( 'hiperlink_seo_import_reasons_' . get_current_user_id(), $reasons, HOUR_IN_SECONDS );
    }
    return array( $done, $skipped, $left, $reasons );
}

function import_redirection() {
    global $wpdb;
    if ( ! table_exists( redirection_table() ) ) {
        return array( 0, 0 );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $items = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY position ASC, id ASC LIMIT %d', redirection_table(), IMPORT_LIMIT ) );
    $default = redirection_defaults();
    $result  = import_rows(
        array_map(
            static function ( $item ) use ( $default ) {
                return from_redirection( $item, $default );
            },
            $items
        ),
        'redirection'
    );
    note_import_limit( count( $items ) );
    return $result;
}

/** An import reads at most IMPORT_LIMIT rows; when it stopped there, the notice after it says so. */
function note_import_limit( $read ) {
    if ( $read < IMPORT_LIMIT || ! get_current_user_id() ) {
        return;
    }
    $key     = 'hiperlink_seo_import_reasons_' . get_current_user_id();
    $reasons = get_transient( $key );
    $reasons = is_array( $reasons ) ? $reasons : array();
    /* translators: %s: number of rows */
    $reasons[ sprintf( __( 'Only the first %s rules were read. Export the rest as CSV from the other plugin and import the file below.', 'hiperlink-seo' ), number_format_i18n( IMPORT_LIMIT ) ) ] = 1;
    set_transient( $key, $reasons, HOUR_IN_SECONDS );
}

/**
 * Rank Math's rules. While its Redirections module is off they are not in use on the site, so they are imported only
 * with $anyway (they then start to work here).
 */
function import_rank_math( $anyway = false ) {
    global $wpdb;
    if ( ! table_exists( rank_math_table() ) || ( ! $anyway && ! rank_math_redirections_on() ) ) {
        return array( 0, 0 );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $items = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT %d', rank_math_table(), IMPORT_LIMIT ) );
    $rows  = array();
    $bad   = 0;
    foreach ( $items as $item ) {
        $found = from_rank_math( $item );
        $bad  += $found ? 0 : 1;
        $rows  = array_merge( $rows, $found );
    }
    list( $done, $skipped ) = import_rows( $rows, 'rank-math' );
    note_import_limit( count( $items ) );
    return array( $done, $skipped + $bad );
}

/* CSV: source,target,code,regex,query with a header row. */

/**
 * Rows from CSV text; a header row is skipped, the code defaults to 301 and regex to 0. The query column may say exact,
 * ignore or pass (see save_rule()); without it a source with a query string answers only that query string.
 */
function parse_csv( $text ) {
    $rows = array();
    $text = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
    foreach ( preg_split( '/\r\n|\n|\r/', $text ) as $line ) {
        if ( '' === trim( $line ) ) {
            continue;
        }
        $cells = array_map( __NAMESPACE__ . '\csv_uncell', array_map( 'trim', str_getcsv( $line, ',', '"', '' ) ) );
        if ( 'source' === strtolower( $cells[0] ) ) {
            continue;
        }
        $code   = isset( $cells[2] ) && '' !== $cells[2] ? (int) $cells[2] : 301;
        $regex  = isset( $cells[3] ) && in_array( strtolower( $cells[3] ), array( '1', 'yes', 'true', 'regex' ), true );
        if ( ! in_array( $code, CODES, true ) ) {
            // A string row is counted as skipped, with this reason in the notice after the import.
            $rows[] = __( 'An unknown redirect type: the file may use 301, 302, 307 or 410.', 'hiperlink-seo' );
            continue;
        }
        // Cleaned as in the form for adding a redirect: a path or address loses tags, a regular expression only control
        // characters (wp_strip_all_tags() would break a pattern with < or >).
        $source = $regex ? preg_replace( '/[\x00-\x1F\x7F]/', '', $cells[0] ) : wp_strip_all_tags( $cells[0] );
        $row    = array( $source, wp_strip_all_tags( $cells[1] ?? '' ), $code, $regex );
        $mode   = strtolower( $cells[4] ?? '' );
        $more   = in_array( $mode, array( 'exact', 'ignore', 'pass' ), true ) ? array( 'query' => $mode ) : array();
        $match  = array_search( strtolower( $cells[5] ?? '' ), CSV_MATCH, true );
        if ( $match ) {
            $more['path'] = (int) $match;
        }
        if ( $more ) {
            $row[] = $more;
        }
        $rows[] = $row;
    }
    return $rows;
}

function csv_cell( $value ) {
    $value = (string) $value;
    // A leading =, +, -, @, tab or carriage return would run as a formula in a spreadsheet.
    if ( '' !== $value && ( false !== strpos( '=+-@', $value[0] ) || "\t" === $value[0] || "\r" === $value[0] ) ) {
        $value = "'" . $value;
    }
    return preg_match( '/[",\r\n]/', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
}

/** A cell of an imported file: the apostrophe csv_cell() puts before a formula-like text is taken off again. */
function csv_uncell( $value ) {
    $value = (string) $value;
    return strlen( $value ) > 1 && "'" === $value[0] && ( false !== strpos( '=+-@', $value[1] ) || "\t" === $value[1] || "\r" === $value[1] ) ? substr( $value, 1 ) : $value;
}

function build_csv( array $rules ) {
    $lines = array( implode( ',', CSV_HEADER ) );
    foreach ( $rules as $rule ) {
        $lines[] = implode( ',', array_map( __NAMESPACE__ . '\csv_cell', array( $rule->source . ( '' !== (string) ( $rule->source_query ?? '' ) ? '?' . $rule->source_query : '' ), $rule->target, $rule->code, $rule->regex ? 1 : 0, (string) ( $rule->query_mode ?? '' ) , CSV_MATCH[ (int) ( $rule->path_flags ?? 0 ) ] ?? '' ) ) );
    }
    return implode( "\r\n", $lines ) . "\r\n";
}

/* Server rules to copy. Paths include the site's subdirectory; exact sources match with or without a trailing slash. */

function server_pattern( $rule ) {
    if ( $rule->regex ) {
        $pattern = (string) $rule->source;
        $home    = home_path();
        $pattern = '' === $home ? $pattern : ( '^' === substr( $pattern, 0, 1 ) ? '^' . preg_quote( $home, '#' ) . substr( $pattern, 1 ) : $pattern );
    } else {
        // A rule that keeps the trailing slash (path flags) matches only the source as written.
        $slash   = (int) ( $rule->path_flags ?? 0 ) & PATH_SLASH;
        $pattern = '^' . preg_quote( home_path() . ( $slash ? (string) $rule->source : untrailingslashit( (string) $rule->source ) ), '#' ) . ( $slash ? '$' : '/?$' );
    }
    return quotable( $pattern );
}

/**
 * A regular expression that can sit between double quotes in Apache and nginx configuration: quotes and literal
 * backslashes become \x22 and \x5c, which mean the same to PCRE, so no pattern can end the quoted string early and
 * add directives of its own. Control characters (never in a saved rule) are removed.
 */
function quotable( $pattern ) {
    $pattern = (string) preg_replace( '/[\x00-\x1f\x7f]/', '', (string) $pattern );
    $out     = '';
    $length  = strlen( $pattern );
    for ( $i = 0; $i < $length; $i++ ) {
        $char = $pattern[ $i ];
        if ( '\\' === $char && $i + 1 < $length ) {
            $next = $pattern[ ++$i ];
            $out .= '"' === $next ? '\x22' : ( '\\' === $next ? '\x5c' : '\\' . $next );
        } elseif ( '\\' === $char ) {
            $out .= '\x5c';
        } else {
            $out .= '"' === $char ? '\x22' : $char;
        }
    }
    return $out;
}

/**
 * Exact rules first, then regex rules in the order they were added: the order the plugin itself checks them in.
 * Rules that depend on the query string are left out: these server rules see only the path, so they would answer
 * more addresses than the rule does (WordPress keeps answering those).
 */
function server_order( array $rules ) {
    $rules = array_values(
        array_filter(
            $rules,
            static function ( $rule ) {
                return 'exact' !== ( $rule->query_mode ?? '' );
            }
        )
    );
    usort(
        $rules,
        static function ( $a, $b ) {
            return array( (int) $a->regex, (int) $a->id ) <=> array( (int) $b->regex, (int) $b->id );
        }
    );
    return $rules;
}

function server_target( $rule ) {
    $target = (string) $rule->target;
    return '/' === substr( $target, 0, 1 ) ? home_path() . $target : $target;
}

/** Apache rules (mod_alias RedirectMatch), case-insensitive; query strings are passed on, as Apache does by itself. */
function build_htaccess( array $rules ) {
    $lines = array( '# BEGIN Hiperlink SEO redirects (copied by hand; WordPress does not change this block)', '<IfModule mod_alias.c>' );
    foreach ( server_order( $rules ) as $rule ) {
        $pattern = str_replace( ' ', '\s', server_pattern( $rule ) );
        $case    = (int) ( $rule->path_flags ?? 0 ) & PATH_CASE ? '' : '(?i)';
        if ( 410 === (int) $rule->code ) {
            $lines[] = 'RedirectMatch 410 "' . $case . $pattern . '"';
            continue;
        }
        $lines[] = 'RedirectMatch ' . (int) $rule->code . ' "' . $case . $pattern . '" "' . str_replace( '"', '%22', server_target( $rule ) ) . '"';
    }
    $lines[] = '</IfModule>';
    $lines[] = '# END Hiperlink SEO redirects';
    return implode( "\n", $lines ) . "\n";
}

/** nginx location blocks for the server block, case-insensitive, with the query string passed on where the rule does. */
function build_nginx( array $rules ) {
    $lines = array( '# Hiperlink SEO redirects: paste inside the server { } block and reload nginx.' );
    foreach ( server_order( $rules ) as $rule ) {
        $pattern = '"' . server_pattern( $rule ) . '"';
        $op      = (int) ( $rule->path_flags ?? 0 ) & PATH_CASE ? '~' : '~*';
        if ( 410 === (int) $rule->code ) {
            $lines[] = 'location ' . $op . ' ' . $pattern . ' { return 410; }';
            continue;
        }
        $target  = str_replace( array( '"', ';', '{', '}' ), array( '%22', '%3B', '%7B', '%7D' ), server_target( $rule ) );
        $args    = false === strpos( $target, '?' ) && passes_query( (string) ( $rule->query_mode ?? '' ) ) ? '$is_args$args' : '';
        $lines[] = 'location ' . $op . ' ' . $pattern . ' { return ' . (int) $rule->code . ' "' . $target . $args . '"; }';
    }
    return implode( "\n", $lines ) . "\n";
}
