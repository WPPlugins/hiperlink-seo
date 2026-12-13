<?php
/**
 * Meta module, "Remove /category/ from category links" (Rank Math's and Yoast SEO's "strip category base"): category
 * links lose the base, rewrite rules match each category's path at the root, and an old link with the base answers
 * with a 301 to the new one. Loaded only while the setting is on.
 */

namespace Hiperlink\SEO\Meta\CategoryBase;

defined( 'ABSPATH' ) || exit;

const QUERY_VAR = 'hiperlink_seo_category_redirect';

function base() {
    $base = trim( (string) get_option( 'category_base' ), '/' );
    return '' !== $base ? $base : 'category';
}

/** A category link without the base: https://example.com/category/news/ becomes https://example.com/news/. */
function link( $link ) {
    $base = base();
    $home = trailingslashit( home_url() );
    if ( 0 !== strpos( $link, $home ) ) {
        // Polylang may put the language first: https://example.com/en/category/news/.
        return preg_replace( '#/' . preg_quote( $base, '#' ) . '/#', '/', $link, 1 );
    }
    $path = substr( $link, strlen( $home ) );
    $path = preg_replace( '#(^|/)' . preg_quote( $base, '#' ) . '/#', '$1', $path, 1 );
    return $home . $path;
}

/** The path of a category with its parents: parent/child. */
function path( $term, $all ) {
    $parts = array( $term->slug );
    $seen  = array( $term->term_id => true );
    while ( $term->parent && isset( $all[ $term->parent ] ) && empty( $seen[ $term->parent ] ) ) {
        $term                     = $all[ $term->parent ];
        $seen[ $term->term_id ] = true;
        array_unshift( $parts, $term->slug );
    }
    return implode( '/', $parts );
}

/** Rewrite rules for every category at the root, plus the old base, which is redirected. */
function rules() {
    global $wp_rewrite;
    $all = array();
    foreach ( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) ) as $term ) {
        if ( $term instanceof \WP_Term ) {
            $all[ $term->term_id ] = $term;
        }
    }
    $rules = array();
    $page  = $wp_rewrite instanceof \WP_Rewrite ? $wp_rewrite->pagination_base : 'page';
    foreach ( $all as $term ) {
        $path = preg_quote( path( $term, $all ), '#' );
        $rules[ '(' . $path . ')/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
        $rules[ '(' . $path . ')/' . $page . '/?([0-9]{1,})/?$' ]       = 'index.php?category_name=$matches[1]&paged=$matches[2]';
        $rules[ '(' . $path . ')/?$' ]                                    = 'index.php?category_name=$matches[1]';
    }
    $rules[ preg_quote( base(), '#' ) . '/(.+)$' ] = 'index.php?' . QUERY_VAR . '=$matches[1]';
    return $rules;
}

function query_vars( $vars ) {
    $vars[] = QUERY_VAR;
    return $vars;
}

/** /category/news/ (or a deeper path) answers with a 301 to /news/. */
function redirect_old( $query ) {
    if ( empty( $query[ QUERY_VAR ] ) ) {
        return $query;
    }
    $path = trim( preg_replace( '#[^a-z0-9/_%-]#i', '', (string) $query[ QUERY_VAR ] ), '/' );
    wp_safe_redirect( home_url( user_trailingslashit( $path, 'category' ) ), 301 );
    exit;
}

/** Rules are made again on the next request after a category is added, renamed or deleted. */
function refresh() {
    delete_option( 'rewrite_rules' );
}

add_filter( 'category_link', __NAMESPACE__ . '\link', 10, 1 );
add_filter( 'category_rewrite_rules', __NAMESPACE__ . '\rules' );
add_filter( 'query_vars', __NAMESPACE__ . '\query_vars' );
add_filter( 'request', __NAMESPACE__ . '\redirect_old' );
foreach ( array( 'created_category', 'edited_category', 'delete_category' ) as $hiperlink_seo_hook ) {
    add_action( $hiperlink_seo_hook, __NAMESPACE__ . '\refresh' );
}
unset( $hiperlink_seo_hook );
