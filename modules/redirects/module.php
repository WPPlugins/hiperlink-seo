<?php
/**
 * Redirects module: manual and automatic 301, 302, 307 and 410 redirects, a 404 log, import and export.
 *
 * A front-end request is checked once, on plugins_loaded, before WordPress parses the request or runs the main query:
 * regex rules from the autoloaded map without a query, and exact rules with one indexed query, only when exact rules
 * exist. Loaded by hiperlink-seo.php only when the module is on; the tab, imports and exports are in includes/, and so
 * are the automatic redirects (auto.php, loaded when content is saved) and the 404 log (log.php, loaded on a 404).
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/store.php';
// Saving rules, import, export and the tab are needed only in the dashboard and WP-CLI (and save.php when an
// automatic redirect is added, see add_auto()).
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
    require_once __DIR__ . '/includes/save.php';
    require_once __DIR__ . '/includes/io.php';
    require_once __DIR__ . '/includes/admin.php';
}

// The map is read on every front-end request, so it must exist (autoloaded) even before the first rule.
add_filter(
    'hiperlink_seo_autoload_options',
    static function ( $options ) {
        return $options + array( MAP_OPTION => array( 'exact' => 0, 'regex' => array() ), OPTION => array() );
    }
);

// A page cache would keep serving a page whose address now redirects: Hiperlink Cache is cleared on every change.
add_action(
    'hiperlink_seo_redirects_changed',
    static function () {
        do_action( 'hiperlink_cache_clear_all' );
    }
);

/* Answering requests. */

/** Only real front-end page requests: index.php with the theme, GET or HEAD, not WP-CLI, cron, REST or AJAX. */
function front_request() {
    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
    return defined( 'WP_USE_THEMES' ) && WP_USE_THEMES && in_array( $method, array( 'GET', 'HEAD' ), true ) && ! is_admin() && ! wp_doing_cron() && ! wp_doing_ajax() && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

/**
 * The requested path and query string. esc_url_raw() keeps a path's %XX octets (sanitize_text_field() would remove
 * them, and /caf%C3%A9/ would no longer match its rule) and drops characters a URL cannot have.
 */
function request_uri() {
    return isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
}

/**
 * The rule for a path and the request's query string: array( id, target with captures filled in, code, query mode )
 * or null. Regex rules are tried after exact ones, in the order they were added, and look at the path only.
 */
function match_path( $path, $query = '' ) {
    $map = map();
    if ( $map['exact'] > 0 ) {
        $rule = rule_by_key( path_key( $path ), $query, $path );
        if ( $rule ) {
            return array( (int) $rule->id, (string) $rule->target, (int) $rule->code, (string) ( $rule->query_mode ?? '' ) );
        }
    }
    // No real address is this long; a crafted one must not make every regex rule work through it.
    $regex = strlen( $path ) <= MAX_REGEX_PATH ? $map['regex'] : array();
    foreach ( $regex as $rule ) {
        list( $id, $pattern, $target, $code ) = $rule;
        $mode                                = (string) ( $rule[4] ?? '' );
        if ( capture_in_host( $target ) ) {
            continue; // Saved before captures were limited to the path.
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- patterns are checked when saved; a broken one must not break the site.
        if ( @preg_match( regex( $pattern ), $path, $m ) ) {
            $target = preg_replace_callback(
                '/\$(\d)/',
                static function ( $ref ) use ( $m ) {
                    return isset( $m[ (int) $ref[1] ] ) ? str_replace( '%2F', '/', rawurlencode( $m[ (int) $ref[1] ] ) ) : '';
                },
                $target
            );
            return array( (int) $id, $target, (int) $code, $mode );
        }
    }
    return null;
}

/** The address to send the visitor to, with the request's query string when the rule passes it on and the target has none. */
function location( $target, $uri, $mode = '' ) {
    $url   = target_url( $target );
    $query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
    if ( '' !== $query && passes_query( $mode ) && false === strpos( $url, '?' ) ) {
        $hash = strpos( $url, '#' );
        $url  = false === $hash ? $url . '?' . $query : substr( $url, 0, $hash ) . '?' . $query . substr( $url, $hash );
    }
    return $url;
}

function count_hit( $id ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', rules_table(), gmdate( 'Y-m-d H:i:s' ), $id ) );
}

/** A 410 is answered later with the theme's 404 page, so visitors still see the site. */
function gone( $value = null ) {
    static $gone = false;
    if ( null !== $value ) {
        $gone = (bool) $value;
    }
    return $gone;
}

function redirect_request() {
    $map = map();
    if ( ! $map['exact'] && ! $map['regex'] ) {
        return;
    }
    if ( ! front_request() ) {
        return;
    }
    $uri  = request_uri();
    $path = relative_path( $uri );
    if ( '' === $path ) {
        return;
    }
    // The REST API (the block editor, other plugins) is no page: an unanchored regex rule must not redirect it.
    $rest = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
    if ( 0 === strpos( $path . '/', $rest ) || isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether the REST API is asked through ?rest_route=.
        return;
    }
    $rule = match_path( $path, (string) wp_parse_url( $uri, PHP_URL_QUERY ) );
    if ( ! $rule ) {
        return;
    }
    if ( 410 === $rule[2] ) {
        count_hit( $rule[0] );
        gone( true );
        return;
    }
    $url  = location( $rule[1], $uri, $rule[3] );
    $same = query_key( (string) wp_parse_url( $url, PHP_URL_QUERY ) ) === query_key( (string) wp_parse_url( $uri, PHP_URL_QUERY ) );
    if ( $same && normalise( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === normalise( home_path() . $path ) && false === strpos( $rule[1], '://' ) ) {
        return; // A regex that sends a path to itself (a rule for /a?x=1 may send it to /a).
    }
    // Counted only when the rule really redirects: a regex that sends a path to itself answered nothing.
    count_hit( $rule[0] );
    // X-Redirect-By names who redirected; in quiet mode it says WordPress, as WordPress's own redirects do.
    // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- targets are chosen by administrators and may be other sites.
    if ( wp_redirect( $url, $rule[2], \Hiperlink\SEO\quiet() ? 'WordPress' : 'Hiperlink SEO' ) ) {
        exit;
    }
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\redirect_request', 1 );

function send_gone() {
    if ( ! gone() ) {
        return;
    }
    global $wp_query;
    $wp_query->set_404();
    status_header( 410 );
    nocache_headers();
    // WordPress guesses a similar address for a 404 (/summer-sale/ to /summer-sale-2026/) and follows old slugs, both
    // with a 301 later on template_redirect: a page removed on purpose must keep its 410.
    remove_action( 'template_redirect', 'redirect_canonical' );
    remove_action( 'template_redirect', 'wp_old_slug_redirect' );
}
add_action( 'template_redirect', __NAMESPACE__ . '\send_gone', 0 );

/*
 * Automatic redirects when a published address changes: includes/auto.php, loaded when a post or a term is saved
 * (in any request: the block editor saves through the REST API, scheduled posts go out in cron), so a visitor's page
 * view does not compile it.
 */
function load_auto() {
    require_once __DIR__ . '/includes/auto.php';
}
add_action( 'pre_post_update', static function ( $post_id ) {
    load_auto();
    before_post_update( $post_id );
} );
add_action( 'post_updated', static function ( $post_id, $after ) {
    load_auto();
    after_post_update( $post_id, $after );
}, 10, 2 );
// New content at an address with a redirect (SEO-3): content_live() in includes/auto.php.
add_action( 'transition_post_status', static function ( $new, $old, $post ) {
    if ( 'publish' !== $new || 'publish' === $old || ! $post || 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
        return;
    }
    load_auto();
    content_live( get_permalink( $post ) );
}, 20, 3 );
add_action( 'created_term', static function ( $term_id, $tt_id, $taxonomy ) {
    if ( ! is_taxonomy_viewable( $taxonomy ) ) {
        return;
    }
    load_auto();
    content_live( get_term_link( (int) $term_id, $taxonomy ) );
}, 20, 3 );
add_action( 'admin_notices', static function () {
    if ( current_user_can( 'manage_options' ) ) {
        // Administrators see every address a hand-made redirect hides, until one of them has seen the notice.
        // The option stays (autoloaded, emptied after it is shown), so other dashboard pages read no database.
        $urls = get_option( 'hiperlink_seo_redirect_shadow', null );
        if ( null === $urls ) {
            add_option( 'hiperlink_seo_redirect_shadow', array(), '', true );
        }
        if ( ! is_array( $urls ) || ! $urls ) {
            return;
        }
        update_option( 'hiperlink_seo_redirect_shadow', array(), true );
        foreach ( $urls as $url ) {
            /* translators: %s: address of the page just published */
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( __( 'A redirect you added sends %s elsewhere, so visitors cannot reach the page just published there.', 'hiperlink-seo' ), (string) $url ) ) . ' <a href="' . esc_url( \Hiperlink\SEO\tab_url( 'redirects' ) ) . '">' . esc_html__( 'Open the redirects', 'hiperlink-seo' ) . '</a></p></div>';
        }
        return;
    }
    // An editor who published learns why the page does not open, and whom to ask.
    $key = 'hiperlink_seo_redirect_shadow_' . get_current_user_id();
    $url = get_transient( $key );
    if ( ! $url ) {
        return;
    }
    delete_transient( $key );
    /* translators: %s: address of the page just published */
    echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( __( 'A redirect sends %s elsewhere, so visitors cannot reach the page you just published. Ask an administrator to remove the redirect under Settings > SEO > Redirects.', 'hiperlink-seo' ), (string) $url ) ) . '</p></div>';
} );
add_action( 'edit_terms', static function ( $term_id, $taxonomy ) {
    load_auto();
    before_term_update( $term_id, $taxonomy );
}, 10, 2 );
add_action( 'edited_term', static function ( $term_id, $tt_id, $taxonomy ) {
    load_auto();
    after_term_update( $term_id, $tt_id, $taxonomy );
}, 10, 3 );

/* 404 log. */

function log_404() {
    if ( ! is_404() || gone() || ! settings()['log'] || ! front_request() ) {
        return;
    }
    require_once __DIR__ . '/includes/log.php';
    $path = relative_path( request_uri() );
    // A home page (or a language's home with Polylang) answers 404 only for a query string another plugin turns away
    // (?author=1 with Hiperlink Security's hardening, ?p= of a missing post): logged, it would look as if the home
    // page were missing. /login, /admin and /dashboard are not missing pages either.
    if ( home_404( $path ) || admin_404( $path ) ) {
        return;
    }
    if ( (int) get_option( DB_OPTION, 0 ) < 1 ) {
        // Turned on without a dashboard visit: the first 404 makes the tables.
        require_once __DIR__ . '/includes/save.php';
        install();
    }
    // Paths that are not valid UTF-8 could not be shown or redirected anyway.
    if ( '' === $path || '' === wp_check_invalid_utf8( $path ) || noise_404( $path ) ) {
        return;
    }
    record_404( $path );
}
add_action( 'template_redirect', __NAMESPACE__ . '\log_404', 99 );

/* Tables are made the first time the module runs in the dashboard or with WP-CLI. */
add_action( 'admin_init', __NAMESPACE__ . '\install' );
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    add_action( 'init', __NAMESPACE__ . '\install' );
}
