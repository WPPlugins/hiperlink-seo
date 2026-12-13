<?php
/**
 * IndexNow module (off by default): sends the addresses of published, updated and removed content to
 * https://api.indexnow.org/indexnow, which shares them with the search engines that use IndexNow.
 *
 * Works in every kind of request (dashboard, block editor, WP-CLI, server cron), sends once per request at shutdown,
 * only from a production site with a public host name that search engines may index, and steps aside when Rank Math's
 * own Instant Indexing module is on. The key is made on this site and served at /<key>.txt by WordPress itself, so
 * no file is written. Loaded by hiperlink-seo.php only when the module is on.
 */

namespace Hiperlink\SEO\IndexNow;

use function Hiperlink\SEO\object_problem;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/indexable.php';

const OPTION   = 'hiperlink_seo_indexnow';
const ENDPOINT = 'https://api.indexnow.org/indexnow';
const ACTION   = 'hiperlink_seo_indexnow';
const MAX_URLS = 1000;
const REPEAT   = 60;

/** The key of this site (32 letters and digits), made the first time it is needed. */
function site_key() {
    $data = get_option( OPTION, array() );
    $data = is_array( $data ) ? $data : array();
    if ( empty( $data['key'] ) || ! preg_match( '/^[a-zA-Z0-9-]{8,128}$/', (string) $data['key'] ) ) {
        $data['key'] = wp_generate_password( 32, false, false );
        update_option( OPTION, $data, false );
    }
    return (string) $data['key'];
}

function key_url() {
    return home_url( '/' . site_key() . '.txt' );
}

/** Serves the key file that search engines read to check that the URLs come from the site owner. */
function serve_key() {
    $uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
    if ( '.txt' !== substr( $path, -4 ) ) {
        return;
    }
    $data = get_option( OPTION, array() );
    $key  = is_array( $data ) && ! empty( $data['key'] ) ? (string) $data['key'] : '';
    if ( '' === $key || wp_parse_url( key_url(), PHP_URL_PATH ) !== $path ) {
        return;
    }
    status_header( 200 );
    header( 'Content-Type: text/plain; charset=utf-8' );
    header( 'X-Robots-Tag: noindex' );
    echo esc_html( $key );
    exit;
}
add_action( 'init', __NAMESPACE__ . '\serve_key', 0 );

/** Rank Math submits to IndexNow itself when its Instant Indexing module is on. */
function rank_math_indexing() {
    return class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'instant-indexing' );
}

/**
 * Why nothing is sent from this site, or '' when it can send: not-production (wp_get_environment_type), private
 * (Settings > Reading discourages search engines), local-host (an IP address or a local name) or rank-math.
 */
function blocked_reason() {
    $reason = '';
    $host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    if ( rank_math_indexing() ) {
        $reason = 'rank-math';
    } elseif ( 'production' !== wp_get_environment_type() ) {
        $reason = 'not-production';
    } elseif ( ! get_option( 'blog_public' ) ) {
        $reason = 'private';
    } elseif ( '' === $host || false === strpos( $host, '.' ) || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(local|localhost|test|example|invalid|internal|lan|home\.arpa)$/', $host ) ) {
        $reason = 'local-host';
    }
    return (string) apply_filters( 'hiperlink_seo_indexnow_blocked', $reason );
}

/**
 * Posts and URLs to send at the end of this request: IDs are read at shutdown (after the language, the SEO meta and
 * the slug are saved), URLs are addresses that stopped working (unpublished, trashed, deleted or renamed).
 */
function queue( $id = 0, $url = '', $reset = false ) {
    static $queue = array( 'ids' => array(), 'urls' => array() );
    if ( $reset ) {
        $queue = array( 'ids' => array(), 'urls' => array() );
        return $queue;
    }
    if ( $id ) {
        $queue['ids'][ (int) $id ] = true;
    }
    if ( '' !== $url ) {
        $queue['urls'][ $url ] = true;
    }
    if ( ( $id || '' !== $url ) && false === has_action( 'shutdown', __NAMESPACE__ . '\send_queued' ) ) {
        add_action( 'shutdown', __NAMESPACE__ . '\send_queued' );
    }
    return $queue;
}

/**
 * Pages search engines may get: not revisions, attachments or types left out of search (page builder templates).
 * hiperlink_seo_indexnow_post lets a site add or leave out more.
 */
function viewable( $post ) {
    $ok = $post && ! wp_is_post_revision( $post ) && 'attachment' !== $post->post_type && is_post_type_viewable( $post->post_type );
    if ( $ok ) {
        $type = get_post_type_object( $post->post_type );
        $ok   = ! ( $type && ! empty( $type->exclude_from_search ) );
    }
    return (bool) apply_filters( 'hiperlink_seo_indexnow_post', $ok, $post );
}

function on_status( $new_status, $old_status, $post ) {
    if ( 'publish' === $new_status && viewable( $post ) ) {
        queue( $post->ID );
    }
}
add_action( 'transition_post_status', __NAMESPACE__ . '\on_status', 20, 3 );

/** The old address of content that was published before this update and is gone or renamed after it. */
function on_update( $post_id, $after, $before ) {
    if ( ! $before || 'publish' !== $before->post_status || ! viewable( $before ) ) {
        return;
    }
    $old = get_permalink( $before );
    if ( $old && ( 'publish' !== $after->post_status || get_permalink( $after ) !== $old ) ) {
        queue( 0, $old );
    }
}
add_action( 'post_updated', __NAMESPACE__ . '\on_update', 10, 3 );

function on_delete( $post_id, $post = null ) {
    $post = $post ? $post : get_post( $post_id );
    if ( $post && 'publish' === $post->post_status && viewable( $post ) ) {
        queue( 0, (string) get_permalink( $post ) );
    }
}
add_action( 'before_delete_post', __NAMESPACE__ . '\on_delete', 10, 2 );

/**
 * The queued URLs on this site. A live page sent in the last minute is left out (the block editor saves twice); an
 * address that stopped working is always sent, also right after the page was sent as live.
 */
function queued_urls() {
    $queue = queue();
    $data  = get_option( OPTION, array() );
    $last  = is_array( $data ) && isset( $data['last'] ) && is_array( $data['last'] ) ? $data['last'] : array();
    $sent  = ! empty( $last['urls'] ) && time() - (int) ( $last['time'] ?? 0 ) < REPEAT ? (array) $last['urls'] : array();
    $urls  = array_keys( $queue['urls'] );
    foreach ( array_keys( $queue['ids'] ) as $id ) {
        $url = (string) get_permalink( $id );
        if ( '' === object_problem( 'post', $id ) && ! in_array( $url, $sent, true ) ) {
            $urls[] = $url;
        }
    }
    $urls = (array) apply_filters( 'hiperlink_seo_indexnow_urls', array_values( array_unique( array_filter( $urls ) ) ) );
    $host = wp_parse_url( home_url(), PHP_URL_HOST );
    $urls = array_filter(
        $urls,
        static function ( $url ) use ( $host ) {
            return is_string( $url ) && wp_parse_url( $url, PHP_URL_HOST ) === $host;
        }
    );
    return array_slice( array_values( $urls ), 0, MAX_URLS );
}

function send_queued() {
    $urls = '' === blocked_reason() ? queued_urls() : array();
    queue( 0, '', true );
    if ( ! $urls ) {
        return;
    }
    // Addresses a failed send left behind go along with these (at most MAX_URLS in all).
    $data  = get_option( OPTION, array() );
    $retry = is_array( $data ) && ! empty( $data['retry'] ) ? (array) $data['retry'] : array();
    $urls  = array_slice( array_values( array_unique( array_merge( $urls, $retry ) ) ), 0, MAX_URLS );
    // The editor or the visitor gets the answer first; the request to IndexNow happens after it (PHP-FPM, LiteSpeed).
    if ( function_exists( 'fastcgi_finish_request' ) ) {
        fastcgi_finish_request();
    } elseif ( function_exists( 'litespeed_finish_request' ) ) {
        litespeed_finish_request();
    }
    $code = submit( $urls );
    // A refused key (403, 422) would fail again; a timeout or a busy service (429, 5xx) is tried with the next send.
    $again = ! is_int( $code ) || 429 === $code || $code >= 500;
    $data  = get_option( OPTION, array() );
    $data  = is_array( $data ) ? $data : array();
    if ( $again ) {
        $data['retry'] = $urls;
    } else {
        unset( $data['retry'] );
    }
    update_option( OPTION, $data, false );
}

/** Sends URLs and keeps the result (time, HTTP code or error, URLs) in the module's option; returns the code. */
function submit( array $urls ) {
    $host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
    $response = wp_remote_post(
        ENDPOINT,
        array(
            'timeout' => 5,
            'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
            'body'    => wp_json_encode(
                array(
                    'host'        => $host,
                    'key'         => site_key(),
                    'keyLocation' => key_url(),
                    'urlList'     => array_values( $urls ),
                ),
                JSON_UNESCAPED_SLASHES
            ),
        )
    );
    $code         = is_wp_error( $response ) ? $response->get_error_message() : (int) wp_remote_retrieve_response_code( $response );
    $data         = get_option( OPTION, array() );
    $data         = is_array( $data ) ? $data : array();
    $data['last'] = array( 'time' => time(), 'code' => $code, 'urls' => array_values( $urls ) );
    update_option( OPTION, $data, false );
    return $code;
}

/* Settings tab. */

function handle_test() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( ACTION );
    $result = '' === blocked_reason() ? 'sent' : 'blocked';
    if ( 'sent' === $result ) {
        submit( array( home_url( '/' ) ) );
    }
    wp_safe_redirect( add_query_arg( 'indexnow', $result, \Hiperlink\SEO\tab_url( 'indexnow' ) ) );
    exit;
}
add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\handle_test' );

/** Why nothing is sent, as HTML (escaped; a screen it names is a link). */
function blocked_text( $reason ) {
    $texts = array(
        'rank-math'      => esc_html__( 'Rank Math\'s Instant Indexing module is on and already sends your URLs to IndexNow, so this module sends nothing. Turn one of them off.', 'hiperlink-seo' ),
        'not-production' => esc_html__( 'Nothing is sent: this site is not marked as production (WP_ENVIRONMENT_TYPE), so a staging or local copy never submits URLs.', 'hiperlink-seo' ),
        /* translators: %s: link to Settings > Reading */
        'private'        => sprintf( esc_html__( 'Nothing is sent: %s asks search engines not to index this site.', 'hiperlink-seo' ), '<a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Settings > Reading', 'hiperlink-seo' ) . '</a>' ),
        'local-host'     => esc_html__( 'Nothing is sent: the site address is an IP address or a local name that search engines cannot reach.', 'hiperlink-seo' ),
    );
    return $texts[ $reason ] ?? esc_html__( 'Nothing is sent: a filter on hiperlink_seo_indexnow_blocked stops it.', 'hiperlink-seo' );
}

/** What an IndexNow answer means. */
function code_text( $code ) {
    $texts = array(
        200 => __( 'accepted', 'hiperlink-seo' ),
        202 => __( 'received; the key is still being checked', 'hiperlink-seo' ),
        400 => __( 'bad request', 'hiperlink-seo' ),
        403 => __( 'the key file was not found or does not match', 'hiperlink-seo' ),
        422 => __( 'the URLs are not on this site or the key does not match', 'hiperlink-seo' ),
        429 => __( 'too many requests; try again later', 'hiperlink-seo' ),
    );
    if ( is_int( $code ) ) {
        return isset( $texts[ $code ] ) ? $code . ' (' . $texts[ $code ] . ')' : (string) $code;
    }
    /* translators: %s: error message from WordPress, such as a timeout */
    return sprintf( __( 'no answer: %s', 'hiperlink-seo' ), $code );
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result of the redirect after the button.
    $result = isset( $_GET['indexnow'] ) ? sanitize_key( wp_unslash( $_GET['indexnow'] ) ) : '';
    if ( 'blocked' === $result ) {
        echo '<div class="notice notice-error is-dismissible"><p>' . wp_kses_post( blocked_text( blocked_reason() ) ) . '</p></div>';
    }
    echo '<p>' . esc_html__( 'IndexNow tells search engines at once that a page was published, changed or removed, so they do not have to wait for their next crawl. This module sends the address to api.indexnow.org, which shares it with Bing, Yandex, Seznam, Naver and the other search engines that use IndexNow. Google does not use IndexNow.', 'hiperlink-seo' ) . '</p>';
    echo '<p>' . esc_html__( 'What is sent: your site\'s host name, the key below and the addresses of the pages. Nothing about your visitors or users is sent. Content that is set to noindex, protected with a password or not published is never sent; the old address of content you unpublish, trash or rename is.', 'hiperlink-seo' ) . '</p>';
    $reason = blocked_reason();
    if ( '' !== $reason ) {
        echo '<p><strong>' . wp_kses_post( blocked_text( $reason ) ) . '</strong></p>';
    }
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row">' . esc_html__( 'Key file', 'hiperlink-seo' ) . '</th><td><a href="' . esc_url( key_url() ) . '">' . esc_html( key_url() ) . '</a>';
    echo '<p class="description">' . esc_html__( 'Search engines open this address to check that the URLs come from you. WordPress serves it; there is no file to upload.', 'hiperlink-seo' ) . '</p></td></tr>';
    $data = get_option( OPTION, array() );
    echo '<tr><th scope="row">' . esc_html__( 'Last submission', 'hiperlink-seo' ) . '</th><td>';
    if ( is_array( $data ) && ! empty( $data['last']['time'] ) ) {
        $last = $data['last'];
        /* translators: 1: date and time, 2: number of URLs, 3: answer such as "200 (accepted)" */
        echo esc_html( sprintf( _n( '%1$s: %2$s URL, answer %3$s.', '%1$s: %2$s URLs, answer %3$s.', count( (array) $last['urls'] ), 'hiperlink-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ), number_format_i18n( count( (array) $last['urls'] ) ), code_text( $last['code'] ) ) );
        echo '<ul>';
        foreach ( array_slice( (array) $last['urls'], 0, 20 ) as $url ) {
            echo '<li><code>' . esc_html( $url ) . '</code></li>';
        }
        echo '</ul>';
    } else {
        echo esc_html__( 'None yet.', 'hiperlink-seo' );
    }
    echo '</td></tr></tbody></table>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '">';
    wp_nonce_field( ACTION );
    submit_button( __( 'Send the home page now', 'hiperlink-seo' ), 'secondary', 'submit', false, array( 'id' => 'hl-indexnow-send' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'indexnow', __NAMESPACE__ . '\render_tab' );
} );
