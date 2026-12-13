<?php
/**
 * The SEO suite's shared core, dashboard and WP-CLI only: the list of template variables for the settings page, the
 * strings registered with Polylang, the notice about another SEO plugin, image sizes for the settings and the helpers
 * of the import. Loaded by includes/seo.php, so visitors' page views do not compile it.
 */

namespace Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

/** Separators Yoast SEO stores by name. */
function yoast_separators() {
    return array(
        'sc-dash'   => '-',
        'sc-ndash'  => '–',
        'sc-mdash'  => '—',
        'sc-colon'  => ':',
        'sc-middot' => '·',
        'sc-bull'   => '•',
        'sc-star'   => '*',
        'sc-smstar' => '⋆',
        'sc-pipe'   => '|',
        'sc-tilde'  => '~',
        'sc-laquo'  => '«',
        'sc-raquo'  => '»',
        'sc-lt'     => '<',
        'sc-gt'     => '>',
    );
}

/**
 * The variables a template can use, with a description for the settings page (called only there).
 *
 * @return array name => description
 */
function variables() {
    return array(
        'title'            => __( 'Title of the post, page or term', 'hiperlink-seo' ),
        'sitename'         => __( 'Site title', 'hiperlink-seo' ),
        'sitedesc'         => __( 'Tagline', 'hiperlink-seo' ),
        'sep'              => __( 'Separator', 'hiperlink-seo' ),
        'page'             => __( '"Page 2 of 5" on later pages, otherwise nothing', 'hiperlink-seo' ),
        'excerpt'          => __( 'Excerpt, or the start of the content', 'hiperlink-seo' ),
        'excerpt_only'     => __( 'Excerpt written for the post, otherwise nothing', 'hiperlink-seo' ),
        'term'             => __( 'Name of the category, tag or term', 'hiperlink-seo' ),
        'term_description' => __( 'Description of the term', 'hiperlink-seo' ),
        'category'         => __( 'Categories of the post', 'hiperlink-seo' ),
        'primary_category' => __( 'Primary category of the post', 'hiperlink-seo' ),
        'tag'              => __( 'Tags of the post', 'hiperlink-seo' ),
        'date'             => __( 'Publication date, or the date of a date archive', 'hiperlink-seo' ),
        'modified'         => __( 'Date of the last change', 'hiperlink-seo' ),
        'name'             => __( 'Author name', 'hiperlink-seo' ),
        'user_description' => __( 'Author biography', 'hiperlink-seo' ),
        'search_query'     => __( 'Search words', 'hiperlink-seo' ),
        'pt_single'        => __( 'Post type name, singular', 'hiperlink-seo' ),
        'pt_plural'        => __( 'Post type name, plural', 'hiperlink-seo' ),
        'archive_title'    => __( 'Archive title', 'hiperlink-seo' ),
        'currentyear'      => __( 'Current year', 'hiperlink-seo' ),
        'currentmonth'     => __( 'Current month', 'hiperlink-seo' ),
        'currentday'       => __( 'Current day', 'hiperlink-seo' ),
        'currentdate'      => __( 'Current date', 'hiperlink-seo' ),
        'focuskw'          => __( 'Focus keyword', 'hiperlink-seo' ),
        'id'               => __( 'ID of the post', 'hiperlink-seo' ),
    );
}

/**
 * The templates of the settings are registered with Polylang (Languages > Translations), so every language can have
 * its own home page title and descriptions; Rank Math and Yoast SEO registered theirs the same way, and a template
 * imported unchanged keeps its translations.
 */
function register_strings() {
    if ( ! function_exists( 'pll_register_string' ) ) {
        return;
    }
    $s       = settings();
    $strings = array( $s['home_title'], $s['home_description'], $s['author_title'], $s['author_description'], $s['date_title'], $s['search_title'], $s['notfound_title'] );
    foreach ( array( 'pt', 'tax' ) as $group ) {
        foreach ( (array) $s[ $group ] as $row ) {
            foreach ( array( 'title', 'description', 'archive_title', 'archive_description' ) as $key ) {
                if ( is_array( $row ) && ! empty( $row[ $key ] ) ) {
                    $strings[] = (string) $row[ $key ];
                }
            }
        }
    }
    $crumbs = get_option( 'hiperlink_seo_breadcrumbs', array() );
    foreach ( array( 'home', 'prefix', 'search_prefix', 'archive_prefix' ) as $key ) {
        if ( is_array( $crumbs ) && ! empty( $crumbs[ $key ] ) ) {
            $strings[] = (string) $crumbs[ $key ];
        }
    }
    foreach ( array_unique( array_filter( $strings ) ) as $string ) {
        pll_register_string( 'hiperlink-seo', $string, 'Hiperlink SEO' );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\register_strings' );

/** The notice on every tab of the suite while another SEO plugin is active (dashboard only). */
function other_seo_notice() {
    $other = other_seo();
    if ( '' === $other ) {
        return;
    }
    /* translators: %s: another SEO plugin, such as Yoast SEO */
    echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( '%s is active, so this module prints nothing for visitors and the SEO box in the editor is hidden. Import its data on the Import tab, check the settings here, then deactivate it: this module takes over from the next page view.', 'hiperlink-seo' ), $other ) ) . '</p></div>';
}

/** An image address with its width and height when it is in the media library: array( url, w, h ). Dashboard only (a query). */
function image_with_size( $url ) {
    $url = esc_url_raw( trim( (string) $url ) );
    if ( '' === $url ) {
        return array( '', 0, 0 );
    }
    $id = attachment_url_to_postid( $url );
    if ( $id ) {
        $src = wp_get_attachment_image_src( $id, 'full' );
        if ( is_array( $src ) ) {
            return array( $url, (int) $src[1], (int) $src[2] );
        }
    }
    return array( $url, 0, 0 );
}

/** Two addresses of the same page: compared without the scheme's case, a trailing slash or a fragment. */
function same_url_simple( $a, $b ) {
    $clean = static function ( $url ) {
        return untrailingslashit( strtolower( (string) strtok( (string) $url, '#' ) ) );
    };
    return $clean( $a ) === $clean( $b );
}

