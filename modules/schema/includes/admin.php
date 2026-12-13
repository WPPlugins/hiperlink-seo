<?php
/** Schema module, dashboard only: the Schema tab (organisation or person, logo, profiles, article types). */

namespace Hiperlink\SEO\Schema;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    if ( ! is_array( $input ) || ! $input ) {
        return array();
    }
    $input = is_array( $input ) ? wp_unslash( $input ) : array();
    $logo  = Suite\image_with_size( $input['logo'] ?? '' );
    $clean = array(
        'type'     => in_array( $input['type'] ?? '', array( 'Person', '' ), true ) ? (string) $input['type'] : 'Organization',
        'name'     => sanitize_text_field( (string) ( $input['name'] ?? '' ) ),
        'logo'     => $logo[0],
        'logo_w'   => $logo[1],
        'logo_h'   => $logo[2],
        'same_as'  => implode( "\n", array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', (string) ( $input['same_as'] ?? '' ) ) ) ) ),
        'articles' => array(),
        'search'   => empty( $input['search'] ) ? 0 : 1,
        'crumbs'     => empty( $input['crumbs'] ) ? 0 : 1,
        'home_crumb' => empty( $input['home_crumb'] ) ? 0 : 1,
        // The tab sends video_shown with its checkbox; an import or older code that saves without it keeps the setting.
        'video'      => array_key_exists( 'video', $input ) || ! empty( $input['video_shown'] ) ? ( empty( $input['video'] ) ? 0 : 1 ) : ( empty( settings()['video'] ) ? 0 : 1 ),
        // Yoast SEO's way of describing archives, set by the import; the tab has no field for it, so saving keeps it.
        'archive_image' => array_key_exists( 'archive_image', $input ) ? ( empty( $input['archive_image'] ) ? 0 : 1 ) : ( empty( settings()['archive_image'] ) ? 0 : 1 ),
    );
    foreach ( (array) ( $input['articles'] ?? array() ) as $type => $article ) {
        $type = sanitize_key( (string) $type );
        if ( post_type_exists( $type ) && in_array( (string) $article, article_types(), true ) ) {
            $clean['articles'][ $type ] = (string) $article;
        }
    }
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_seo_schema', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Schema\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Suite\other_seo_notice();
    $s = settings();
    echo '<p>' . esc_html__( 'Every page gets one block of structured data. Test a page with Google\'s Rich Results Test after you change something here.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_schema' );
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="hl-seo-schema-type">' . esc_html__( 'The site belongs to', 'hiperlink-seo' ) . '</label></th><td><select id="hl-seo-schema-type" name="' . esc_attr( OPTION . '[type]' ) . '">';
    echo '<option value="Organization"' . selected( $s['type'], 'Organization', false ) . '>' . esc_html__( 'An organisation or company', 'hiperlink-seo' ) . '</option>';
    echo '<option value="Person"' . selected( $s['type'], 'Person', false ) . '>' . esc_html__( 'A person', 'hiperlink-seo' ) . '</option>';
    echo '<option value=""' . selected( $s['type'], '', false ) . '>' . esc_html__( 'None (no publisher in the structured data)', 'hiperlink-seo' ) . '</option></select></td></tr>';
    echo '<tr><th scope="row"><label for="hl-seo-schema-name">' . esc_html__( 'Name', 'hiperlink-seo' ) . '</label></th><td><input type="text" class="regular-text" id="hl-seo-schema-name" name="' . esc_attr( OPTION . '[name]' ) . '" value="' . esc_attr( (string) $s['name'] ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"></td></tr>';
    echo '<tr><th scope="row"><label for="hl-seo-schema-logo">' . esc_html__( 'Logo or photo address', 'hiperlink-seo' ) . '</label></th><td><input type="url" class="regular-text" id="hl-seo-schema-logo" name="' . esc_attr( OPTION . '[logo]' ) . '" value="' . esc_attr( (string) $s['logo'] ) . '"><p class="description">' . esc_html__( 'From the media library, square or wide, at least 112 pixels.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row"><label for="hl-seo-schema-same">' . esc_html__( 'Profiles on other sites', 'hiperlink-seo' ) . '</label></th><td><textarea id="hl-seo-schema-same" class="large-text code" rows="4" name="' . esc_attr( OPTION . '[same_as]' ) . '">' . esc_textarea( (string) $s['same_as'] ) . '</textarea><p class="description">' . esc_html__( 'One address per line (LinkedIn, Instagram, YouTube …). The Facebook page and X account from Social sharing are added.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Site search', 'hiperlink-seo' ) . '</th><td><label for="hl-seo-schema-search"><input type="checkbox" id="hl-seo-schema-search" name="' . esc_attr( OPTION . '[search]' ) . '" value="1"' . checked( ! empty( $s['search'] ), true, false ) . '> ' . esc_html__( 'Describe the site\'s search (SearchAction)', 'hiperlink-seo' ) . '</label></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Breadcrumbs', 'hiperlink-seo' ) . '</th><td><label for="hl-seo-schema-crumbs"><input type="checkbox" id="hl-seo-schema-crumbs" name="' . esc_attr( OPTION . '[crumbs]' ) . '" value="1"' . checked( ! empty( $s['crumbs'] ), true, false ) . '> ' . esc_html__( 'Describe the trail to the page (BreadcrumbList)', 'hiperlink-seo' ) . '</label></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Breadcrumbs of the home page', 'hiperlink-seo' ) . '</th><td><label for="hl-seo-schema-home-crumb"><input type="checkbox" id="hl-seo-schema-home-crumb" name="' . esc_attr( OPTION . '[home_crumb]' ) . '" value="1"' . checked( ! empty( $s['home_crumb'] ), true, false ) . '> ' . esc_html__( 'Also describe the home page alone as a trail of one item (as Yoast SEO does)', 'hiperlink-seo' ) . '</label></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Videos', 'hiperlink-seo' ) . '</th><td><input type="hidden" name="' . esc_attr( OPTION . '[video_shown]' ) . '" value="1"><label for="hl-seo-schema-video"><input type="checkbox" id="hl-seo-schema-video" name="' . esc_attr( OPTION . '[video]' ) . '" value="1"' . checked( ! empty( $s['video'] ), true, false ) . '> ' . esc_html__( 'Describe YouTube videos embedded in posts and pages (VideoObject)', 'hiperlink-seo' ) . '</label><p class="description">' . esc_html__( 'Up to three videos per page, with the page\'s title, description and date and YouTube\'s thumbnail. Nothing is fetched from YouTube.', 'hiperlink-seo' ) . '</p></td></tr>';
    $labels = array(
        ''            => __( 'None (only WebPage)', 'hiperlink-seo' ),
        'Article'     => 'Article',
        'BlogPosting' => 'BlogPosting',
        'NewsArticle' => 'NewsArticle',
        'TechArticle' => 'TechArticle',
    );
    foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
        if ( 'attachment' === $type->name ) {
            continue;
        }
        $id      = 'hl-seo-schema-article-' . $type->name;
        $current = (string) ( $s['articles'][ $type->name ] ?? '' );
        /* translators: %s: post type name, such as Posts */
        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( sprintf( __( 'Article type of %s', 'hiperlink-seo' ), $type->labels->name ) ) . '</label></th><td><select id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[articles][' . $type->name . ']' ) . '">';
        foreach ( $labels as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></td></tr>';
    }
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'schema', __NAMESPACE__ . '\render_tab' );
} );
