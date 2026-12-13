<?php
/**
 * Breadcrumbs module: the trail of includes/trail.php as HTML, through a block (hiperlink-seo/breadcrumbs), a shortcode
 * ([hiperlink_breadcrumbs]) and a function for themes (hiperlink_seo_breadcrumbs()). It prints only where a theme or
 * an editor puts it, so it works next to other SEO plugins too.
 */

namespace Hiperlink\SEO\Breadcrumbs;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/trail.php';

/** The trail as HTML: links, separators hidden from screen readers, the current page marked with aria-current. */
function html( $args = array() ) {
    $s      = Suite\breadcrumb_settings();
    $crumbs = Suite\trail();
    if ( ! $s['show_current'] && count( $crumbs ) > 1 ) {
        array_pop( $crumbs );
        $current = false;
    } else {
        $current = true;
    }
    if ( ! $crumbs || ( 1 === count( $crumbs ) && is_front_page() ) ) {
        return '';
    }
    $args  = wp_parse_args( $args, array( 'class' => '' ) );
    $parts = array();
    $last  = count( $crumbs ) - 1;
    foreach ( $crumbs as $i => $crumb ) {
        if ( $i === $last && $current ) {
            $parts[] = '<span class="hiperlink-seo-breadcrumbs__current" aria-current="page">' . esc_html( $crumb[0] ) . '</span>';
        } elseif ( '' !== $crumb[1] ) {
            $parts[] = '<a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a>';
        } else {
            $parts[] = '<span>' . esc_html( $crumb[0] ) . '</span>';
        }
    }
    $sep    = ' <span class="hiperlink-seo-breadcrumbs__sep" aria-hidden="true">' . esc_html( (string) $s['sep'] ) . '</span> ';
    $prefix = '' !== $s['prefix'] ? '<span class="hiperlink-seo-breadcrumbs__prefix">' . esc_html( function_exists( 'pll__' ) ? (string) pll__( (string) $s['prefix'] ) : (string) $s['prefix'] ) . '</span> ' : '';
    $class  = trim( 'hiperlink-seo-breadcrumbs ' . sanitize_html_class( (string) $args['class'] ) );
    return '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( 'Breadcrumbs', 'hiperlink-seo' ) . '">' . $prefix . implode( $sep, $parts ) . '</nav>';
}

/** The tags and attributes html() makes, for wp_kses() when the trail is printed. */
function allowed_html() {
    return array(
        'nav'  => array(
            'class'      => true,
            'aria-label' => true,
        ),
        'a'    => array( 'href' => true ),
        'span' => array(
            'class'        => true,
            'aria-current' => true,
            'aria-hidden'  => true,
        ),
    );
}

function shortcode( $atts ) {
    $atts = shortcode_atts( array( 'class' => '' ), (array) $atts, 'hiperlink_breadcrumbs' );
    return html( $atts );
}
add_shortcode( 'hiperlink_breadcrumbs', __NAMESPACE__ . '\shortcode' );

/** The block: rendered on the server, previewed in the editor with ServerSideRender. */
function register_block() {
    if ( ! function_exists( 'register_block_type' ) ) {
        return;
    }
    wp_register_script( 'hiperlink-seo-breadcrumbs-block', false, array( 'wp-blocks', 'wp-element', 'wp-server-side-render' ), '1', true );
    wp_add_inline_script( 'hiperlink-seo-breadcrumbs-block', '(function(b,e,s){if(!b||!e||!s)return;b.registerBlockType("hiperlink-seo/breadcrumbs",{edit:function(){return e.createElement(s,{block:"hiperlink-seo/breadcrumbs"});},save:function(){return null;}});})(window.wp&&wp.blocks,window.wp&&wp.element,window.wp&&wp.serverSideRender);' );
    register_block_type(
        'hiperlink-seo/breadcrumbs',
        array(
            'api_version'     => 2,
            'title'           => __( 'Breadcrumbs', 'hiperlink-seo' ),
            'description'     => __( 'The trail from the home page to this page.', 'hiperlink-seo' ),
            'category'        => 'theme',
            'icon'            => 'arrow-right-alt2',
            'editor_script'   => 'hiperlink-seo-breadcrumbs-block',
            'supports'        => array( 'html' => false, 'align' => array( 'wide', 'full' ), 'spacing' => array( 'margin' => true, 'padding' => true ), 'typography' => array( 'fontSize' => true ) ),
            'render_callback' => static function ( $attributes, $content, $block = null ) {
                $html = html();
                if ( '' === $html || ! function_exists( 'get_block_wrapper_attributes' ) ) {
                    return $html;
                }
                return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
            },
        )
    );
}
add_action( 'init', __NAMESPACE__ . '\register_block' );

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}

require_once __DIR__ . '/includes/template-tag.php';
