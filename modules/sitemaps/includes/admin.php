<?php
/** Sitemaps module, dashboard only: the Sitemaps tab. */

namespace Hiperlink\SEO\Sitemaps;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    if ( ! is_array( $input ) || ! $input ) {
        return array();
    }
    $input = is_array( $input ) ? wp_unslash( $input ) : array();
    $clean = array(
        'users'      => empty( $input['users'] ) ? 0 : 1,
        'post_types' => array(),
        'taxonomies' => array(),
        'skip_posts' => implode( ',', array_filter( wp_parse_id_list( (string) ( $input['skip_posts'] ?? '' ) ) ) ),
    );
    foreach ( get_post_types( array( 'public' => true ) ) as $name ) {
        if ( 'attachment' !== $name ) {
            $clean['post_types'][ $name ] = empty( $input['post_types'][ $name ] ) ? 0 : 1;
        }
    }
    foreach ( get_taxonomies( array( 'public' => true ) ) as $name ) {
        if ( 'post_format' !== $name ) {
            $clean['taxonomies'][ $name ] = empty( $input['taxonomies'][ $name ] ) ? 0 : 1;
        }
    }
    forget_excluded();
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_seo_sitemaps', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Sitemaps\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Suite\other_seo_notice();
    $index = (string) get_sitemap_url( 'index' );
    // get_sitemap_url() gives false when WordPress makes no sitemaps (the warning below says why).
    echo '' === $index ? '' : '<p>' . esc_html__( 'Sitemap index:', 'hiperlink-seo' ) . ' <a href="' . esc_url( $index ) . '">' . esc_html( $index ) . '</a>. ' . esc_html__( 'WordPress lists it in robots.txt. Submit it in Google Search Console and Bing Webmaster Tools; the old addresses (sitemap_index.xml and the others) redirect to it.', 'hiperlink-seo' ) . '</p>';
    if ( ! get_option( 'blog_public' ) ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The site asks search engines not to index it (Settings > Reading), so WordPress makes no sitemaps.', 'hiperlink-seo' ) . '</p></div>';
    }
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_sitemaps' );
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row">' . esc_html__( 'Post types', 'hiperlink-seo' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Post types', 'hiperlink-seo' ) . '</legend>';
    foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
        if ( 'attachment' === $type->name ) {
            continue;
        }
        $id = 'hl-seo-sm-pt-' . $type->name;
        $hidden = hidden( 'post_types', $type->name );
        echo '<label style="display:block" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[post_types][' . $type->name . ']' ) . '" value="1"' . checked( ! left_out( 'post_types', $type->name ), true, false ) . disabled( $hidden, true, false ) . '> ' . esc_html( $type->labels->name ) . ( $hidden ? ' <span class="description">' . esc_html__( '(hidden from search engines in Titles and meta)', 'hiperlink-seo' ) . '</span>' : '' ) . '</label>';
    }
    echo '</fieldset></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Taxonomies', 'hiperlink-seo' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Taxonomies', 'hiperlink-seo' ) . '</legend>';
    foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
        if ( 'post_format' === $taxonomy->name ) {
            continue;
        }
        $id = 'hl-seo-sm-tax-' . $taxonomy->name;
        $hidden = hidden( 'taxonomies', $taxonomy->name );
        echo '<label style="display:block" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[taxonomies][' . $taxonomy->name . ']' ) . '" value="1"' . checked( ! left_out( 'taxonomies', $taxonomy->name ), true, false ) . disabled( $hidden, true, false ) . '> ' . esc_html( $taxonomy->labels->name ) . ( $hidden ? ' <span class="description">' . esc_html__( '(hidden from search engines in Titles and meta)', 'hiperlink-seo' ) . '</span>' : '' ) . '</label>';
    }
    echo '</fieldset></td></tr>';
    $s = settings();
    echo '<tr><th scope="row">' . esc_html__( 'Authors', 'hiperlink-seo' ) . '</th><td><label for="hl-seo-sm-users"><input type="checkbox" id="hl-seo-sm-users" name="' . esc_attr( OPTION . '[users]' ) . '" value="1"' . checked( ! empty( $s['users'] ), true, false ) . '> ' . esc_html__( 'Include author archives', 'hiperlink-seo' ) . '</label></td></tr>';
    if ( ! authors_public() ) {
        echo '<tr><td></td><td><p class="description">' . esc_html__( 'Author archives are turned off, hidden from search engines or hidden by Hiperlink Security (Hide user names), so there is no author sitemap.', 'hiperlink-seo' ) . '</p></td></tr>';
    }
    echo '<tr><th scope="row"><label for="hl-seo-sm-exclude">' . esc_html__( 'Leave out posts', 'hiperlink-seo' ) . '</label></th><td><input type="text" class="regular-text" id="hl-seo-sm-exclude" name="' . esc_attr( OPTION . '[skip_posts]' ) . '" value="' . esc_attr( (string) $s['skip_posts'] ) . '"><p class="description">' . esc_html__( 'IDs separated by commas. Posts and terms hidden from search engines, or with a canonical URL of another page, are left out anyway.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'sitemaps', __NAMESPACE__ . '\render_tab' );
} );
