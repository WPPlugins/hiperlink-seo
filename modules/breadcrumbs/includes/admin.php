<?php
/** Breadcrumbs module, dashboard only: the Breadcrumbs tab. */

namespace Hiperlink\SEO\Breadcrumbs;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    if ( ! is_array( $input ) || ! $input ) {
        return array();
    }
    $input = is_array( $input ) ? wp_unslash( $input ) : array();
    $clean = array(
        'sep'          => '' !== trim( (string) ( $input['sep'] ?? '' ) ) ? mb_substr( sanitize_text_field( (string) $input['sep'] ), 0, 5 ) : '»',
        'home'         => sanitize_text_field( (string) ( $input['home'] ?? '' ) ),
        'show_home'    => empty( $input['show_home'] ) ? 0 : 1,
        'show_current' => empty( $input['show_current'] ) ? 0 : 1,
        'prefix'       => sanitize_text_field( (string) ( $input['prefix'] ?? '' ) ),
        'blog'         => empty( $input['blog'] ) ? 0 : 1,
        'taxonomy'     => array(),
        // Set by the import from Yoast SEO; kept when a form without them is saved.
        'search_prefix'  => sanitize_text_field( (string) ( $input['search_prefix'] ?? Suite\breadcrumb_settings()['search_prefix'] ) ),
        'archive_prefix' => sanitize_text_field( (string) ( $input['archive_prefix'] ?? Suite\breadcrumb_settings()['archive_prefix'] ) ),
    );
    foreach ( (array) ( $input['taxonomy'] ?? array() ) as $type => $taxonomy ) {
        $type     = sanitize_key( (string) $type );
        $taxonomy = sanitize_key( (string) $taxonomy );
        if ( post_type_exists( $type ) && ( '' === $taxonomy || taxonomy_exists( $taxonomy ) ) ) {
            $clean['taxonomy'][ $type ] = $taxonomy;
        }
    }
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_seo_breadcrumbs', Suite\BREADCRUMBS_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Breadcrumbs\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s   = Suite\breadcrumb_settings();
    $opt = Suite\BREADCRUMBS_OPTION;
    echo '<p>' . esc_html__( 'Add the Breadcrumbs block to a template, the [hiperlink_breadcrumbs] shortcode to content, or this to a theme file:', 'hiperlink-seo' ) . ' <code>&lt;?php if ( function_exists( \'hiperlink_seo_breadcrumbs\' ) ) { hiperlink_seo_breadcrumbs(); } ?&gt;</code></p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_breadcrumbs' );
    echo '<table class="form-table" role="presentation"><tbody>';
    $texts = array(
        'sep'            => __( 'Separator', 'hiperlink-seo' ),
        'home'           => __( 'Name of the home page (empty: "Home")', 'hiperlink-seo' ),
        'prefix'         => __( 'Text before the trail', 'hiperlink-seo' ),
        'search_prefix'  => __( 'Text before the search words (empty: Search results for "…")', 'hiperlink-seo' ),
        'archive_prefix' => __( 'Text before the date of a date archive (empty: year, month and day as separate items)', 'hiperlink-seo' ),
    );
    foreach ( $texts as $key => $label ) {
        echo '<tr><th scope="row"><label for="hl-seo-bc-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="regular-text" id="hl-seo-bc-' . esc_attr( $key ) . '" name="' . esc_attr( $opt . '[' . $key . ']' ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '"></td></tr>';
    }
    $checks = array(
        'show_home'    => __( 'Start with the home page', 'hiperlink-seo' ),
        'show_current' => __( 'End with the current page', 'hiperlink-seo' ),
        'blog'         => __( 'Put the posts page before the categories of posts', 'hiperlink-seo' ),
    );
    echo '<tr><th scope="row">' . esc_html__( 'Trail', 'hiperlink-seo' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Trail', 'hiperlink-seo' ) . '</legend>';
    foreach ( $checks as $key => $label ) {
        echo '<label style="display:block" for="hl-seo-bc-' . esc_attr( $key ) . '"><input type="checkbox" id="hl-seo-bc-' . esc_attr( $key ) . '" name="' . esc_attr( $opt . '[' . $key . ']' ) . '" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label>';
    }
    echo '</fieldset></td></tr>';
    foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
        if ( is_post_type_hierarchical( $type->name ) || 'attachment' === $type->name ) {
            continue;
        }
        $taxonomies = get_object_taxonomies( $type->name, 'objects' );
        if ( ! $taxonomies ) {
            continue;
        }
        $id = 'hl-seo-bc-tax-' . $type->name;
        /* translators: %s: post type name, such as Posts */
        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( sprintf( __( 'Trail of %s goes through', 'hiperlink-seo' ), $type->labels->name ) ) . '</label></th><td><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $opt . '[taxonomy][' . $type->name . ']' ) . '">';
        echo '<option value="">' . esc_html__( 'Nothing', 'hiperlink-seo' ) . '</option>';
        $current = Suite\trail_taxonomy( $type->name );
        foreach ( $taxonomies as $taxonomy ) {
            if ( $taxonomy->public ) {
                echo '<option value="' . esc_attr( $taxonomy->name ) . '"' . selected( $current, $taxonomy->name, false ) . '>' . esc_html( $taxonomy->labels->name ) . '</option>';
            }
        }
        echo '</select></td></tr>';
    }
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'breadcrumbs', __NAMESPACE__ . '\render_tab' );
} );
