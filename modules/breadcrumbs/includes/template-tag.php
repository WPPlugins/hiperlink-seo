<?php
/**
 * Breadcrumbs module: the function for themes, outside the plugin's namespace so a theme can call it as
 * hiperlink_seo_breadcrumbs(). Themes should check function_exists() first, so the site works with the module off.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'hiperlink_seo_breadcrumbs' ) ) {
    /**
     * Prints the breadcrumb trail, or returns it with $display false.
     *
     * @param bool  $display Print it (true) or return it.
     * @param array $args    'class': an extra class on the <nav>.
     * @return string The HTML ('' when there is no trail, on the front page).
     */
    function hiperlink_seo_breadcrumbs( $display = true, $args = array() ) {
        $html = \Hiperlink\SEO\Breadcrumbs\html( $args );
        if ( $display ) {
            echo wp_kses( $html, \Hiperlink\SEO\Breadcrumbs\allowed_html() );
        }
        return $html;
    }
}
