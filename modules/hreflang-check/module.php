<?php
/**
 * Hreflang check module for Polylang.
 *
 * Polylang links every translation it finds with hreflang, also translations that Rank Math or Yoast SEO set to
 * noindex or give a canonical URL pointing at another page. Search engines ignore such pairs and site audits report
 * them as hreflang errors ("hreflang to non-canonical", "hreflang to noindex page"). This module removes those links
 * before they are printed, removes all hreflang links from a page that is itself not indexable, and lists on its tab
 * the pages that miss a translation, have no language or link to a translation that was removed.
 * Loaded by hiperlink-seo.php only when the module is on.
 */

namespace Hiperlink\SEO\HreflangCheck;

use function Hiperlink\SEO\object_problem;

defined( 'ABSPATH' ) || exit;

const REPORT_LIMIT = 1000;
const SHOW_ROWS    = 200;

/** Hreflang code => language slug, for both codes Polylang prints (en-GB, or en when no other English exists). */
function code_languages() {
    $codes = array();
    $base  = array();
    foreach ( (array) pll_languages_list( array( 'fields' => '' ) ) as $language ) {
        if ( ! is_object( $language ) ) {
            continue;
        }
        $w3c             = ! empty( $language->w3c ) ? (string) $language->w3c : str_replace( '_', '-', (string) $language->locale );
        $codes[ $w3c ]   = $language->slug;
        $short           = strtok( $w3c, '-' );
        $base[ $short ][] = $language->slug;
    }
    foreach ( $base as $short => $slugs ) {
        if ( 1 === count( $slugs ) && ! isset( $codes[ $short ] ) ) {
            $codes[ $short ] = $slugs[0];
        }
    }
    return $codes;
}

/** The post or term the hreflang links are printed for, as array( type, id ), or null for other pages. */
function current_object() {
    if ( is_singular() ) {
        $id = (int) get_queried_object_id();
        return $id ? array( 'post', $id ) : null;
    }
    if ( is_category() || is_tag() || is_tax() ) {
        $id = (int) get_queried_object_id();
        return $id ? array( 'term', $id ) : null;
    }
    return null;
}

/** Language slug => ID of each translation of the object, the object included. */
function translations( $type, $id ) {
    $list = 'post' === $type ? pll_get_post_translations( $id ) : pll_get_term_translations( $id );
    return array_map( 'intval', (array) $list );
}

/**
 * Runs before x-default (priority 5), so x-default never points at a removed translation. A page left with fewer than
 * two languages gets no hreflang links at all.
 */
function clean( $hreflangs ) {
    if ( ! is_array( $hreflangs ) || ! $hreflangs || ! function_exists( 'pll_languages_list' ) ) {
        return $hreflangs;
    }
    $object = current_object();
    if ( ! $object ) {
        return $hreflangs;
    }
    // The indexability checks are needed only here, on a post or term page (not on the home page or an archive).
    require_once dirname( __DIR__, 2 ) . '/includes/indexable.php';
    list( $type, $id ) = $object;
    if ( '' !== object_problem( $type, $id ) ) {
        return array();
    }
    $translations = translations( $type, $id );
    // Polylang has loaded the translations already; their meta (robots, canonical) comes in one query for all.
    $others = array_values( array_diff( $translations, array( $id ) ) );
    if ( $others ) {
        update_meta_cache( 'post' === $type ? 'post' : 'term', $others );
    }
    $languages = code_languages();
    $removed   = array();
    foreach ( $hreflangs as $code => $url ) {
        if ( 'x-default' === $code ) {
            continue;
        }
        if ( isset( $languages[ $code ] ) ) {
            $tr = $translations[ $languages[ $code ] ] ?? 0;
        } else {
            // A short code shared by two regional languages (en for en-GB and en-US, printed where only one of
            // them has a translation): the translation is found by its address.
            $tr = 0;
            foreach ( $translations as $candidate ) {
                $link = 'post' === $type ? get_permalink( (int) $candidate ) : get_term_link( (int) $candidate );
                if ( is_string( $link ) && \Hiperlink\SEO\same_url( $link, $url ) ) {
                    $tr = (int) $candidate;
                    break;
                }
            }
        }
        if ( $tr && $tr !== $id && '' !== object_problem( $type, $tr ) ) {
            $removed[] = $url;
            unset( $hreflangs[ $code ] );
        }
    }
    if ( isset( $hreflangs['x-default'] ) && in_array( $hreflangs['x-default'], $removed, true ) ) {
        unset( $hreflangs['x-default'] );
    }
    $languages_left = array_diff_key( $hreflangs, array( 'x-default' => true ) );
    return count( $languages_left ) < 2 ? array() : $hreflangs;
}
add_filter( 'pll_rel_hreflang_attributes', __NAMESPACE__ . '\clean', 5 );

/**
 * When Hiperlink Cache clears a post, its published translations are cleared too: their hreflang links change when
 * the post is published (a scheduled translation going out), unpublished or set to noindex. Hiperlink Cache 1.0.6 and
 * later clear them itself.
 */
function cache_urls( $urls, $post ) {
    if ( defined( 'Hiperlink\Cache\VERSION' ) && version_compare( (string) constant( 'Hiperlink\Cache\VERSION' ), '1.0.6', '>=' ) ) {
        return $urls;
    }
    $post = get_post( $post );
    if ( ! $post || ! function_exists( 'pll_get_post_translations' ) ) {
        return $urls;
    }
    foreach ( translations( 'post', $post->ID ) as $tr ) {
        if ( $tr !== $post->ID && 'publish' === get_post_status( $tr ) ) {
            $urls[] = get_permalink( $tr );
        }
    }
    return $urls;
}
add_filter( 'hiperlink_cache_post_urls', __NAMESPACE__ . '\cache_urls', 10, 2 );

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
