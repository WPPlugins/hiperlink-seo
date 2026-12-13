<?php
/**
 * Maintenance module: the page visitors see. Plain HTML with a few lines of inline CSS and no script; colours come
 * from the theme (theme.json of block themes, the custom background of classic themes), with a light fallback.
 */

namespace Hiperlink\SEO\Maintenance;

defined( 'ABSPATH' ) || exit;

/** Background and text colours: theme.json styles first, then the classic custom background. */
function colours() {
    $background = '';
    $text       = '';
    if ( function_exists( 'wp_get_global_styles' ) && function_exists( 'wp_theme_has_theme_json' ) && wp_theme_has_theme_json() ) {
        $styles     = (array) wp_get_global_styles( array( 'color' ) );
        $background = isset( $styles['background'] ) ? (string) $styles['background'] : '';
        $text       = isset( $styles['text'] ) ? (string) $styles['text'] : '';
    }
    if ( '' === $background && get_background_color() ) {
        $background = '#' . get_background_color();
    }
    $safe = static function ( $value, $fallback ) {
        // theme.json may keep a preset as var:preset|color|base.
        $value = preg_replace( '/^var:preset\|color\|([a-z0-9-]+)$/i', 'var(--wp--preset--color--$1)', trim( $value ) );
        // var(--wp--preset--color--x) from theme.json is resolved by the theme's preset variables printed below.
        return preg_match( '/^(#[0-9a-f]{3,8}|var\(--wp--preset--color--[a-z0-9-]+\)|[a-z]+)$/i', $value ) ? $value : $fallback;
    };
    return array( $safe( $background, '#ffffff' ), $safe( $text, '#1e1e1e' ) );
}

/** The default title and text when none is set. */
function default_texts( $mode ) {
    if ( 'maintenance' === $mode ) {
        return array( __( 'We will be back soon', 'hiperlink-seo' ), __( 'The site is being updated. Please come back in a little while.', 'hiperlink-seo' ) );
    }
    return array( __( 'Coming soon', 'hiperlink-seo' ), __( 'A new website is on its way. Please come back soon.', 'hiperlink-seo' ) );
}

function render_page( $mode ) {
    $settings = settings();
    list( $default_title, $default_text ) = default_texts( $mode );
    $title = '' !== trim( $settings['title'] ) ? $settings['title'] : $default_title;
    $text  = '' !== trim( $settings['text'] ) ? $settings['text'] : $default_text;
    list( $background, $color ) = colours();
    $presets = function_exists( 'wp_get_global_stylesheet' ) && function_exists( 'wp_theme_has_theme_json' ) && wp_theme_has_theme_json() ? wp_get_global_stylesheet( array( 'variables' ) ) : '';
    header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
    echo '<!doctype html><html ';
    language_attributes();
    echo '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">';
    echo '<title>' . esc_html( $title . ' - ' . get_bloginfo( 'name' ) ) . '</title>';
    $icon = get_site_icon_url( 64 );
    if ( $icon ) {
        echo '<link rel="icon" href="' . esc_url( $icon ) . '">';
    }
    // The theme's colour variables (if any) and a few rules, printed by WordPress as an inline style of a handle
    // without a file; no stylesheet file, no script. Colours are checked in colours(). In quiet mode the handle
    // (it is the id of the <style>) does not name the plugin.
    $handle = \Hiperlink\SEO\quiet() ? \Hiperlink\SEO\quiet_name( 'seo-maintenance-page' ) : 'hiperlink-seo-maintenance-page';
    wp_register_style( $handle, false, array(), '1' );
    wp_add_inline_style( $handle, wp_strip_all_tags( $presets ) . 'html{height:100%}body{margin:0;min-height:100%;display:flex;align-items:center;justify-content:center;background:' . $background . ';color:' . $color . ';font:18px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center}main{max-width:36rem;padding:2rem 1.5rem}img{max-width:220px;height:auto}h1{font-size:2rem;line-height:1.2;margin:1rem 0}a{color:inherit}' );
    wp_print_styles( $handle );
    echo '</head><body><main>';
    if ( $settings['logo'] ) {
        echo wp_get_attachment_image( (int) $settings['logo'], 'medium', false, array( 'alt' => get_bloginfo( 'name' ), 'loading' => 'eager' ) );
    }
    echo '<h1>' . esc_html( $title ) . '</h1>';
    echo wp_kses_post( wpautop( $text ) );
    echo '</main></body></html>';
}
