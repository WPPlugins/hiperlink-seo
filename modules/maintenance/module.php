<?php
/**
 * Maintenance and coming soon mode.
 *
 * Modes: maintenance (503 with Retry-After: search engines come back later and keep the rankings), coming soon with
 * 200 and noindex (a new site that search engines may see but should not index yet) and coming soon with 503.
 * Visitors' page requests (index.php with the theme) get the page; feeds and sitemaps get the same status code
 * (a 503 in every mode, so nothing is offered for indexing); robots.txt and favicon.ico are served as usual;
 * anonymous REST API requests get a 503 error, while logged-in users and application passwords keep working;
 * wp-login.php, the dashboard, WP-Cron and WP-CLI are never touched. Users who can do the chosen task and visitors
 * with a valid preview link see the real site. Nothing the mode serves may be stored by a page cache.
 * Loaded by hiperlink-seo.php only when the module is on; with the mode off a request reads one autoloaded option.
 */

namespace Hiperlink\SEO\Maintenance;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_seo_maintenance';
const COOKIE = 'hiperlink_seo_preview';
const PARAM  = 'hl_preview';

/**
 * The preview link's cookie and parameter: names of this plugin, or in quiet mode names made from the site's salt.
 * Changing the mode or the salt makes an open preview ask for the link again; the old cookie expires by itself.
 */
function cookie_name() {
    return \Hiperlink\SEO\quiet() ? \Hiperlink\SEO\quiet_name( 'seo-preview-cookie' ) : COOKIE;
}

function param_name() {
    return \Hiperlink\SEO\quiet() ? \Hiperlink\SEO\quiet_name( 'seo-preview-param' ) : PARAM;
}

/** The admin bar notice's id and class: authors and contributors see it on the front end too. */
function bar_name() {
    return \Hiperlink\SEO\quiet() ? \Hiperlink\SEO\quiet_name( 'seo-maintenance-bar' ) : 'hiperlink-seo-maintenance';
}
const MODES  = array( 'off', 'maintenance', 'soon', 'soon-503' );

function settings() {
    $saved = get_option( OPTION, array() );
    return array_merge(
        array(
            'mode'    => 'off',
            'who'     => 'edit_others_posts',
            'retry'   => 1,
            'title'   => '',
            'text'    => '',
            'logo'    => 0,
            'preview' => array(),
        ),
        is_array( $saved ) ? $saved : array()
    );
}

add_filter(
    'hiperlink_seo_autoload_options',
    static function ( $options ) {
        return $options + array( OPTION => array() );
    }
);

function active() {
    return in_array( settings()['mode'], array( 'maintenance', 'soon', 'soon-503' ), true );
}

/** The status code visitors get: 503 for maintenance and the 503 coming soon mode, 200 for coming soon. */
function status_code( $mode ) {
    return 'soon' === $mode ? 200 : 503;
}

/* Who sees the real site. */

/** A preview link token is valid when it matches the saved hash and has not expired. */
function valid_token( $token ) {
    $preview = settings()['preview'];
    if ( ! is_string( $token ) || '' === $token || empty( $preview['hash'] ) || empty( $preview['expires'] ) || time() > (int) $preview['expires'] ) {
        return false;
    }
    return hash_equals( (string) $preview['hash'], hash( 'sha256', $token ) );
}

function can_see_site() {
    if ( is_user_logged_in() && current_user_can( settings()['who'] ) ) {
        return true;
    }
    $cookie = isset( $_COOKIE[ cookie_name() ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ cookie_name() ] ) ) : '';
    return valid_token( $cookie );
}

/** A visitor's page request through index.php with the theme; not the dashboard, AJAX, cron or WP-CLI. */
function front_request() {
    return defined( 'WP_USE_THEMES' ) && WP_USE_THEMES && ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

/**
 * A login page served from another address (Hiperlink Security's custom login address and other plugins that hide
 * wp-login.php set $pagenow to wp-login.php before init and answer later, on wp_loaded). The 503 page there would
 * lock the administrators out. hiperlink_seo_maintenance_login_request lets other login plugins say so.
 */
function login_request() {
    $login = isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
    return (bool) apply_filters( 'hiperlink_seo_maintenance_login_request', $login, request_path() );
}

function request_path() {
    $uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
    $home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
    // Only the site's own folder: for a site at /blog, /blogger/ is not /blog plus "ger/".
    if ( '' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
        $path = substr( $path, strlen( $home ) );
    }
    return '/' . ltrim( $path, '/' );
}

/** What a path is for the mode: rest (handled after authentication), pass (robots.txt, favicon) or page. */
function request_kind( $path, $query = array() ) {
    $prefix = '/' . trim( rest_get_url_prefix(), '/' );
    if ( 0 === strpos( $path . '/', $prefix . '/' ) || isset( $query['rest_route'] ) ) {
        return 'rest';
    }
    return in_array( strtolower( $path ), array( '/robots.txt', '/favicon.ico' ), true ) ? 'pass' : 'page';
}

/* The preview link: ?hl_preview=<token> sets a cookie until the link expires, then shows the site without it. */

function handle_preview_link() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token itself is the secret; it is checked against the saved hash.
    $token = isset( $_GET[ param_name() ] ) ? sanitize_text_field( wp_unslash( $_GET[ param_name() ] ) ) : '';
    if ( '' === $token ) {
        return;
    }
    nocache_headers();
    if ( valid_token( $token ) ) {
        setcookie( cookie_name(), $token, array( 'expires' => (int) settings()['preview']['expires'], 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
    }
    wp_safe_redirect( remove_query_arg( param_name() ) );
    exit;
}

/* Answering requests. */

function no_cache() {
    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant page cache plugins read.
    }
    header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
}

function retry_after() {
    return max( 1, min( 72, (int) settings()['retry'] ) ) * HOUR_IN_SECONDS;
}

/**
 * The headers other plugins give every page (security headers from Hiperlink Security and the like). They add them
 * through wp_headers in WP::send_headers(), which a page answered on init never reaches, so the same filter runs here.
 */
function site_headers() {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, run as WP::send_headers() runs it.
    return array_filter( (array) apply_filters( 'wp_headers', array(), $GLOBALS['wp'] ?? null ), static fn( $value ) => is_scalar( $value ) && '' !== (string) $value );
}

function send_site_headers() {
    foreach ( site_headers() as $name => $value ) {
        header( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $name ) . ': ' . str_replace( array( chr( 13 ), chr( 10 ) ), '', (string) $value ) );
    }
}

/** Runs late on init: user known, nothing parsed or queried yet. */
function intercept() {
    if ( ! active() || ! front_request() || login_request() ) {
        return;
    }
    $path = request_path();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether the REST API is asked through ?rest_route=.
    $kind = request_kind( $path, $_GET );
    if ( 'page' !== $kind ) {
        return;
    }
    if ( isset( $_GET[ param_name() ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- handled as a preview link.
        handle_preview_link();
    }
    if ( can_see_site() ) {
        // The real site for a preview visitor or a chosen user must not land in a page cache.
        no_cache();
        return;
    }
    respond( $path );
}

/** The maintenance or coming-soon answer for a request at $path, then exit. */
function respond( $path ) {
    $mode = settings()['mode'];
    $code = status_code( $mode );
    no_cache();
    status_header( $code );
    if ( 503 === $code ) {
        header( 'Retry-After: ' . retry_after() );
    }
    header( 'X-Robots-Tag: noindex' );
    send_site_headers();
    if ( 'HEAD' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
        exit;
    }
    // Feeds and sitemaps say 503 in every mode, in plain text: nothing to read or index yet.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether a feed is asked through ?feed=.
    if ( isset( $_GET['feed'] ) || isset( $_GET['sitemap'] ) || preg_match( '#(/feed(/|$)|/(rss2?|atom|rdf)/?$|\.(xml|xsl)$)#i', $path ) ) {
        status_header( 503 );
        header( 'Retry-After: ' . retry_after() );
        header( 'Content-Type: text/plain; charset=utf-8' );
        echo esc_html( get_bloginfo( 'name' ) ) . ': 503 Service Unavailable';
        exit;
    }
    require_once __DIR__ . '/includes/page.php';
    render_page( $mode );
    exit;
}
add_action( 'init', __NAMESPACE__ . '\intercept', 9999 );

/**
 * With Hiperlink Security's custom login address, a logged-out request to wp-login.php or /wp-admin/ gets Security's
 * "not found" page, drawn with the site's theme: during coming soon or maintenance that would show the unfinished
 * site. Just before Security answers (wp_loaded 100), the same requests get this mode's page instead; Security's own
 * rule (blocked()) decides which they are, so its open wp-login.php actions and the login address keep working.
 */
function hidden_login_paths() {
    if ( ! active() || can_see_site() || ! function_exists( 'Hiperlink\Security\LoginUrl\slug' ) ) {
        return;
    }
    $answer = dirname( ( new \ReflectionFunction( 'Hiperlink\Security\LoginUrl\slug' ) )->getFileName() ) . '/includes/answer.php';
    if ( ! is_readable( $answer ) ) {
        return;
    }
    require_once $answer;
    if ( function_exists( 'Hiperlink\Security\LoginUrl\blocked' ) && \Hiperlink\Security\LoginUrl\blocked() ) {
        respond( request_path() );
    }
}
add_action( 'wp_loaded', __NAMESPACE__ . '\hidden_login_paths', 99 );

/** Anonymous REST API requests get a 503 error; logged-in users and application passwords are authenticated by now. */
function rest_gate( $result ) {
    if ( null !== $result || ! active() || can_see_site() || is_user_logged_in() ) {
        return $result;
    }
    no_cache();
    header( 'Retry-After: ' . retry_after() );
    // The error code is in the JSON visitors get; in quiet mode it does not name the plugin.
    return new \WP_Error( \Hiperlink\SEO\quiet() ? 'site_unavailable' : 'hiperlink_seo_maintenance',__( 'The site is not available right now.', 'hiperlink-seo' ), array( 'status' => 503 ) );
}
add_filter( 'rest_pre_dispatch', __NAMESPACE__ . '\rest_gate', 5 );

/* A notice in the admin bar while a mode is on, for everyone who sees the admin bar. */

function admin_bar( $bar ) {
    if ( ! active() || ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    $labels = array(
        'maintenance' => __( 'Maintenance mode is on', 'hiperlink-seo' ),
        'soon'        => __( 'Coming soon mode is on', 'hiperlink-seo' ),
        'soon-503'    => __( 'Coming soon mode is on', 'hiperlink-seo' ),
    );
    $bar->add_node(
        array(
            'id'    => bar_name(),
            'title' => esc_html( $labels[ settings()['mode'] ] ),
            'href'  => current_user_can( 'manage_options' ) ? \Hiperlink\SEO\tab_url( 'maintenance' ) : false,
            'meta'  => array( 'class' => bar_name() . '-on' ),
        )
    );
}
add_action( 'admin_bar_menu', __NAMESPACE__ . '\admin_bar', 100 );

/** The notice's colour, only for those who get the notice (a subscriber's admin bar has none). */
function admin_bar_style() {
    if ( active() && is_admin_bar_showing() && current_user_can( 'edit_posts' ) ) {
        wp_add_inline_style( 'admin-bar', '#wpadminbar .' . bar_name() . '-on > .ab-item{background:#b32d2e;color:#fff}' );
    }
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\admin_bar_style' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\admin_bar_style' );

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
