<?php
/**
 * x-default module: hreflang="x-default" on every group of translations Polylang links with hreflang, pointing at the
 * chosen language. Loaded by hiperlink-seo.php only when the module is on; the tab is in includes/admin.php.
 */

namespace Hiperlink\SEO\XDefault;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_seo_x-default';

/** Slug of the language x-default points at: the saved one, or Polylang's default language. */
function target_language() {
    $saved = (string) get_option( OPTION, '' );
    if ( '' !== $saved && function_exists( 'pll_languages_list' ) && in_array( $saved, (array) pll_languages_list( array( 'fields' => 'slug' ) ), true ) ) {
        return $saved;
    }
    return function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'slug' ) : '';
}

/**
 * Hreflang codes Polylang may use for a language: its W3C locale (en-GB) and the language part alone (en), because
 * Polylang adds the region only when two languages share the same code.
 */
function hreflang_codes( $slug ) {
    if ( ! function_exists( 'pll_languages_list' ) ) {
        return array();
    }
    foreach ( (array) pll_languages_list( array( 'fields' => '' ) ) as $language ) {
        if ( is_object( $language ) && $slug === $language->slug ) {
            $w3c = ! empty( $language->w3c ) ? (string) $language->w3c : str_replace( '_', '-', (string) $language->locale );
            return array_values( array_unique( array_filter( array( $w3c, strtok( $w3c, '-' ), $slug ) ) ) );
        }
    }
    return array();
}

/**
 * Polylang adds x-default only on the front page, and only when the language is detected from the browser.
 * For every other group of translations, x-default points at the chosen language, when that translation exists.
 */
function add_x_default( $hreflangs ) {
    if ( ! is_array( $hreflangs ) || isset( $hreflangs['x-default'] ) || count( $hreflangs ) < 2 ) {
        return $hreflangs;
    }
    foreach ( hreflang_codes( target_language() ) as $code ) {
        if ( ! empty( $hreflangs[ $code ] ) ) {
            $hreflangs['x-default'] = $hreflangs[ $code ];
            break;
        }
    }
    return $hreflangs;
}
add_filter( 'pll_rel_hreflang_attributes', __NAMESPACE__ . '\add_x_default' );

// The setting and the tab under Settings > SEO are needed only in the dashboard.
if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
