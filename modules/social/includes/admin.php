<?php
/**
 * Social module, dashboard only: the Social sharing tab (default image, Facebook page and app ID, Twitter account,
 * card type). The default image's size is read once here, so visitors' pages need no query for it.
 */

namespace Hiperlink\SEO\Social;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    if ( ! is_array( $input ) || ! $input ) {
        return array();
    }
    $input = is_array( $input ) ? wp_unslash( $input ) : array();
    $image = Suite\image_with_size( $input['image'] ?? '' );
    return array(
        'site_name' => sanitize_text_field( (string) ( $input['site_name'] ?? '' ) ),
        'image_full' => empty( $input['image_full'] ) ? 0 : 1,
        'image'     => $image[0],
        'image_w'   => $image[1],
        'image_h'   => $image[2],
        'facebook'  => esc_url_raw( trim( (string) ( $input['facebook'] ?? '' ) ) ),
        'fb_app_id' => preg_replace( '/\D/', '', (string) ( $input['fb_app_id'] ?? '' ) ),
        'twitter'   => preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $input['twitter'] ?? '' ) ),
        'card'      => 'summary' === ( $input['card'] ?? '' ) ? 'summary' : 'summary_large_image',
        'home_title'       => sanitize_text_field( (string) ( $input['home_title'] ?? '' ) ),
        'home_description' => sanitize_text_field( (string) ( $input['home_description'] ?? '' ) ),
        'first_page'       => empty( $input['first_page'] ) ? 0 : 1,
        // og:type of archives (article after an import from Yoast SEO); the tab has no field for it, so saving keeps it.
        'archive_type'     => 'article' === ( $input['archive_type'] ?? settings()['archive_type'] ) ? 'article' : 'website',
    );
}

function register_settings() {
    register_setting( 'hiperlink_seo_social', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Social\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Suite\other_seo_notice();
    $s = settings();
    echo '<p>' . esc_html__( 'A shared post uses its own social title, description and image from the editor, then its SEO title and description, then its featured image or the first image in the content, then the default image below.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_social' );
    echo '<table class="form-table" role="presentation"><tbody>';
    $rows = array(
        'site_name' => array( __( 'Site name', 'hiperlink-seo' ), 'text', __( 'For shared pages and the website in the structured data. Empty: the site title.', 'hiperlink-seo' ) ),
        'image'     => array( __( 'Default image address', 'hiperlink-seo' ), 'url', __( 'From the media library, at least 1200 × 630 pixels.', 'hiperlink-seo' ) ),
        'facebook'  => array( __( 'Facebook page address', 'hiperlink-seo' ), 'url', '' ),
        'fb_app_id' => array( __( 'Facebook app ID', 'hiperlink-seo' ), 'text', '' ),
        'twitter'   => array( __( 'X (Twitter) account', 'hiperlink-seo' ), 'text', __( 'Without the @.', 'hiperlink-seo' ) ),
    );
    foreach ( $rows as $key => $row ) {
        $id = 'hl-seo-social-' . $key;
        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $row[0] ) . '</label></th><td><input type="' . esc_attr( $row[1] ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[' . $key . ']' ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '">';
        if ( '' !== $row[2] ) {
            echo '<p class="description">' . esc_html( $row[2] ) . '</p>';
        }
        echo '</td></tr>';
    }
    echo '<tr><th scope="row"><label for="hl-seo-social-card">' . esc_html__( 'Card type', 'hiperlink-seo' ) . '</label></th><td><select id="hl-seo-social-card" name="' . esc_attr( OPTION . '[card]' ) . '">';
    echo '<option value="summary_large_image"' . selected( $s['card'], 'summary_large_image', false ) . '>' . esc_html__( 'Large image', 'hiperlink-seo' ) . '</option>';
    echo '<option value="summary"' . selected( $s['card'], 'summary', false ) . '>' . esc_html__( 'Small image', 'hiperlink-seo' ) . '</option>';
    echo '</select></td></tr>';
    foreach ( array( 'home_title' => __( 'Front page title when shared', 'hiperlink-seo' ), 'home_description' => __( 'Front page description when shared', 'hiperlink-seo' ) ) as $key => $label ) {
        $id = 'hl-seo-social-' . $key;
        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="large-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[' . $key . ']' ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '" placeholder="%sitename%"><p class="description">' . esc_html__( 'Empty: the front page\'s SEO title and description. Variables work as in the templates.', 'hiperlink-seo' ) . '</p></td></tr>';
    }
    echo '<tr><th scope="row">' . esc_html__( 'Later pages of archives', 'hiperlink-seo' ) . '</th><td><label for="hl-seo-social-first"><input type="checkbox" id="hl-seo-social-first" name="' . esc_attr( OPTION . '[first_page]' ) . '" value="1"' . checked( ! empty( $s['first_page'] ), true, false ) . '> ' . esc_html__( 'Share page 2 and later as the first page of the archive (as Yoast SEO does)', 'hiperlink-seo' ) . '</label></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Featured image size', 'hiperlink-seo' ) . '</th><td><label for="hl-seo-social-full"><input type="checkbox" id="hl-seo-social-full" name="' . esc_attr( OPTION . '[image_full]' ) . '" value="1"' . checked( ! empty( $s['image_full'] ), true, false ) . '> ' . esc_html__( 'Share the featured image at full size (as Rank Math), not in the largest size up to 2000 pixels (as Yoast SEO)', 'hiperlink-seo' ) . '</label></td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'social', __NAMESPACE__ . '\render_tab' );
} );
