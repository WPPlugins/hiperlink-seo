<?php
/**
 * Copy attribution module: text copied from a published post or page gets a blank line, "Source:" and the page's
 * address (a link in the HTML copy). One small script (assets/copy-attribution.js, under 2 KB) on those pages only;
 * its settings are printed as JSON, which is never run, so a Content-Security-Policy without inline scripts still
 * allows it. No cookies, no tracking, no requests. Loaded by hiperlink-seo.php only when the module is on.
 */

namespace Hiperlink\SEO\CopyAttribution;

defined( 'ABSPATH' ) || exit;

const OPTION  = 'hiperlink_seo_copy-attribution';
const MIN     = 10;
const MAX     = 1000;
const HANDLE  = 'hiperlink-seo-copy-attribution';
const DATA_ID = 'hiperlink-seo-copy-data';

function defaults() {
    return array(
        'min'        => 40,
        'label'      => '',
        'skip_types' => array(),
        'logged_in'  => 0,
    );
}

/** The settings; 'logged_in' 1 adds the source also for logged-in users (by default editors copy without it). */
function settings() {
    $saved           = get_option( OPTION, array() );
    $s               = array_merge( defaults(), is_array( $saved ) ? $saved : array() );
    $s['min']        = max( MIN, min( MAX, (int) $s['min'] ) );
    $s['label']      = (string) $s['label'];
    $s['skip_types'] = array_values( array_map( 'strval', (array) $s['skip_types'] ) );
    $s['logged_in']  = empty( $s['logged_in'] ) ? 0 : 1;
    return $s;
}

add_filter(
    'hiperlink_seo_autoload_options',
    static function ( $options ) {
        return $options + array( OPTION => array() );
    }
);

/** The label in the page's language: the saved one (translated with Polylang's strings), else "Source:". */
function label( array $s ) {
    $label = trim( $s['label'] );
    if ( '' === $label ) {
        return __( 'Source:', 'hiperlink-seo' );
    }
    return function_exists( 'pll__' ) ? (string) pll__( $label ) : $label;
}

/** The post types the source can be added on: public ones with their own pages, without attachments. */
function post_types() {
    $types = array();
    foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
        if ( 'attachment' !== $name && is_post_type_viewable( $type ) ) {
            $types[ $name ] = $type;
        }
    }
    return $types;
}

/** The address added after copied text: the canonical address of the page being viewed. */
function page_url( $post ) {
    if ( \Hiperlink\SEO\module_enabled( 'meta' ) && function_exists( '\Hiperlink\SEO\Suite\canonical' ) && ! \Hiperlink\SEO\other_seo_active() ) {
        $url = (string) \Hiperlink\SEO\Suite\canonical();
        if ( '' !== $url ) {
            return $url;
        }
    }
    $url = function_exists( 'wp_get_canonical_url' ) ? wp_get_canonical_url( $post ) : false;
    return $url ? (string) $url : (string) get_permalink( $post );
}

/** Whether this page view gets the script: a published, public post or page without a password, not excluded. */
function applies( array $s ) {
    if ( ! is_singular() || is_feed() || is_preview() || is_embed() ) {
        return false;
    }
    $post = get_queried_object();
    if ( ! is_object( $post ) || empty( $post->post_type ) || 'publish' !== ( $post->post_status ?? '' ) || post_password_required( $post ) ) {
        return false;
    }
    if ( ! isset( post_types()[ $post->post_type ] ) || in_array( $post->post_type, $s['skip_types'], true ) ) {
        return false;
    }
    return $s['logged_in'] || ! is_user_logged_in();
}

/** The script's settings: the shortest copied text, the label and the address. */
function data( array $s, $post ) {
    return array(
        'min'   => $s['min'],
        'label' => label( $s ),
        'url'   => page_url( $post ),
    );
}

function enqueue() {
    $s = settings();
    if ( ! applies( $s ) ) {
        return;
    }
    $file = dirname( __DIR__, 2 ) . '/assets/copy-attribution.js';
    wp_enqueue_script(
        HANDLE,
        plugins_url( 'assets/copy-attribution.js', dirname( __DIR__, 2 ) . '/hiperlink-seo.php' ),
        array(),
        (string) filemtime( $file ),
        array(
            'in_footer' => true,
            'strategy'  => 'defer',
        )
    );
    $json = (string) wp_json_encode( data( $s, get_queried_object() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
    add_action(
        'wp_footer',
        static function () use ( $json ) {
            // Data, not code: a JSON script is never run, so a strict Content-Security-Policy does not block it.
            wp_print_inline_script_tag(
                $json,
                array(
                    'type' => 'application/json',
                    'id'   => DATA_ID,
                )
            );
        },
        5
    );
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\enqueue' );

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
