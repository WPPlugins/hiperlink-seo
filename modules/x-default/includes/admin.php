<?php
/**
 * x-default module, dashboard only: the setting and its tab under Settings > SEO.
 */

namespace Hiperlink\SEO\XDefault;

defined( 'ABSPATH' ) || exit;

function sanitize( $value ) {
    $value = sanitize_key( (string) $value );
    $slugs = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array();
    return in_array( $value, $slugs, true ) ? $value : '';
}

function register_settings() {
    register_setting( 'hiperlink_seo_x-default', OPTION, array( 'type' => 'string', 'sanitize_callback' => 'Hiperlink\SEO\XDefault\sanitize', 'default' => '' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! function_exists( 'pll_languages_list' ) ) {
        echo '<p>' . esc_html__( 'Polylang is not active, so this module has nothing to do.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    echo '<p>' . esc_html__( 'On every page that has translations, the x-default link points at the version in this language. Choose the language that best serves visitors whose language your site does not have; for most sites that is English.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_x-default' );
    $saved = (string) get_option( OPTION, '' );
    echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="hiperlink-seo-x-default">' . esc_html__( 'x-default language', 'hiperlink-seo' ) . '</label></th><td>';
    echo '<select id="hiperlink-seo-x-default" name="' . esc_attr( OPTION ) . '" aria-describedby="hiperlink-seo-x-default-desc">';
    echo '<option value="">' . esc_html__( 'Polylang default language', 'hiperlink-seo' ) . '</option>';
    $names = (array) pll_languages_list( array( 'fields' => 'name' ) );
    foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $i => $slug ) {
        echo '<option value="' . esc_attr( $slug ) . '"' . selected( $saved, $slug, false ) . '>' . esc_html( $names[ $i ] ?? $slug ) . '</option>';
    }
    echo '</select>';
    echo '<p class="description" id="hiperlink-seo-x-default-desc">' . esc_html__( 'When a page has no translation in this language, it gets no x-default link.', 'hiperlink-seo' ) . '</p>';
    echo '</td></tr></tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'x-default', __NAMESPACE__ . '\render_tab' );
} );
