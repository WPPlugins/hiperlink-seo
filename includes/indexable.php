<?php
/**
 * Whether a post or term is a page search engines may index, as the active SEO plugin decides it. Shared by the modules
 * that must not point search engines at pages hidden from them (hreflang-check, indexnow).
 */

namespace Hiperlink\SEO;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

/** URLs compared without scheme case, a trailing slash or a fragment. */
function same_url( $a, $b ) {
    $clean = static function ( $url ) {
        return untrailingslashit( strtolower( strtok( (string) $url, '#' ) ) );
    };
    return $clean( $a ) === $clean( $b );
}

/**
 * Why search engines should not get this object: '' when it is indexable, otherwise missing, not-published, password,
 * noindex or canonical (its canonical URL points at another page). Rank Math and Yoast SEO settings are read when they
 * are active; the hiperlink_seo_object_problem filter can add other SEO plugins.
 *
 * @param string $type 'post' or 'term'.
 * @param int    $id   Post or term ID.
 */
function object_problem( $type, $id ) {
    $problem = 'post' === $type ? post_problem( (int) $id ) : term_problem( (int) $id );
    return (string) apply_filters( 'hiperlink_seo_object_problem', $problem, $type, (int) $id );
}

function post_problem( $id ) {
    $post = get_post( $id );
    if ( ! $post ) {
        return 'missing';
    }
    if ( 'publish' !== $post->post_status && ! ( 'attachment' === $post->post_type && 'inherit' === $post->post_status ) ) {
        return 'not-published';
    }
    if ( '' !== $post->post_password ) {
        return 'password';
    }
    // The address is built only when a canonical URL has to be compared with it (it may need term queries).
    $url = static function () use ( $post ) {
        return (string) get_permalink( $post );
    };
    if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_post_indexable' ) ) {
        // Second argument false: leaving a post out of the sitemap is not the same as noindex.
        if ( ! \RankMath\Helper::is_post_indexable( $id, false ) ) {
            return 'noindex';
        }
        $canonical = (string) get_post_meta( $id, 'rank_math_canonical_url', true );
        if ( '' !== $canonical && ! same_url( $canonical, $url() ) ) {
            return 'canonical';
        }
    }
    if ( defined( 'WPSEO_VERSION' ) ) {
        // Yoast SEO's stored choices: the post's own robots and canonical, then the default of its post type.
        $own     = (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true );
        $noindex = '1' === $own || ( '2' !== $own && yoast_default_noindex( 'noindex-' . $post->post_type ) );
        return yoast_result( $noindex, (string) get_post_meta( $id, '_yoast_wpseo_canonical', true ), $url );
    }
    if ( suite_active() ) {
        $own     = Suite\robots_list( Suite\value( 'post', $id, 'robots' ) );
        $noindex = in_array( 'noindex', $own, true ) || ( ! in_array( 'index', $own, true ) && Suite\post_default_noindex( $post ) );
        return yoast_result( $noindex, Suite\value( 'post', $id, 'canonical' ), $url );
    }
    return '';
}

/** A post type's or taxonomy's "show in search results: no" in Yoast SEO's settings. */
function yoast_default_noindex( $key ) {
    $titles = get_option( 'wpseo_titles', array() );
    return is_array( $titles ) && ! empty( $titles[ $key ] );
}

function yoast_result( $noindex, $canonical, $url ) {
    if ( $noindex ) {
        return 'noindex';
    }
    // $url may be a function that builds the address, called only when there is a canonical URL to compare.
    return '' !== $canonical && ! same_url( $canonical, $url instanceof \Closure ? $url() : $url ) ? 'canonical' : '';
}

function term_problem( $id ) {
    $term = get_term( $id );
    if ( ! $term || is_wp_error( $term ) ) {
        return 'missing';
    }
    $url = get_term_link( $term );
    if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_term_indexable' ) ) {
        if ( ! \RankMath\Helper::is_term_indexable( $term ) ) {
            return 'noindex';
        }
        // Rank Math's "Noindex Empty Category and Tag Archives", on by default.
        if ( 0 === (int) $term->count && method_exists( '\RankMath\Helper', 'get_settings' ) && \RankMath\Helper::get_settings( 'titles.noindex_empty_taxonomies' ) ) {
            return 'noindex';
        }
        $canonical = (string) get_term_meta( $id, 'rank_math_canonical_url', true );
        if ( '' !== $canonical && ! is_wp_error( $url ) && ! same_url( $canonical, $url ) ) {
            return 'canonical';
        }
    }
    if ( defined( 'WPSEO_VERSION' ) && ! is_wp_error( $url ) ) {
        // Yoast SEO keeps term choices in one option: [taxonomy][term ID] => wpseo_noindex (index, noindex, default).
        $all     = get_option( 'wpseo_taxonomy_meta', array() );
        $own     = is_array( $all ) && isset( $all[ $term->taxonomy ][ $id ] ) ? (array) $all[ $term->taxonomy ][ $id ] : array();
        $choice  = (string) ( $own['wpseo_noindex'] ?? 'default' );
        $noindex = 'noindex' === $choice || ( 'index' !== $choice && yoast_default_noindex( 'noindex-tax-' . $term->taxonomy ) );
        return yoast_result( $noindex, (string) ( $own['wpseo_canonical'] ?? '' ), $url );
    }
    if ( suite_active() && ! is_wp_error( $url ) ) {
        $own     = Suite\robots_list( Suite\value( 'term', $id, 'robots' ) );
        $noindex = in_array( 'noindex', $own, true ) || ( ! in_array( 'index', $own, true ) && Suite\term_default_noindex( $term ) );
        return yoast_result( $noindex, Suite\value( 'term', $id, 'canonical' ), $url );
    }
    return '';
}

/** Whether this plugin's meta module decides robots and canonical (it is on and no other SEO plugin is active). */
function suite_active() {
    if ( ! module_enabled( 'meta' ) || other_seo_active() ) {
        return false;
    }
    require_once __DIR__ . '/seo.php';
    return true;
}
