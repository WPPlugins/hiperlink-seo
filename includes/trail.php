<?php
/**
 * The breadcrumb trail of the current request, shared by the breadcrumbs module (what visitors see) and the schema
 * module (BreadcrumbList). Posts go through their primary category with its parents, pages through their parents.
 */

namespace Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/seo.php';

const BREADCRUMBS_OPTION = 'hiperlink_seo_breadcrumbs';

function breadcrumb_settings() {
    $saved = get_option( BREADCRUMBS_OPTION, array() );
    return array_replace(
        array(
            'sep'          => '»',
            'home'         => '',
            'show_home'    => 1,
            'show_current' => 1,
            'prefix'       => '',
            'blog'         => 0,
            'taxonomy'     => array(),
            'search_prefix'  => '',
            'archive_prefix' => '',
        ),
        is_array( $saved ) ? $saved : array()
    );
}

/** The name of a post or term in the trail: its own breadcrumb title, or its name. */
function crumb_name( $type, $object ) {
    $id  = 'post' === $type ? $object->ID : $object->term_id;
    $own = value( $type, $id, 'breadcrumb' );
    if ( '' !== $own ) {
        return $own;
    }
    return 'post' === $type ? plain( get_the_title( $object ) ) : plain( $object->name );
}

/** A term and its parents, the top one first. */
function term_crumbs( $term ) {
    $crumbs = array();
    $seen   = array();
    while ( $term instanceof \WP_Term && empty( $seen[ $term->term_id ] ) ) {
        $seen[ $term->term_id ] = true;
        $link                   = get_term_link( $term );
        array_unshift( $crumbs, array( crumb_name( 'term', $term ), is_wp_error( $link ) ? '' : $link ) );
        $term = $term->parent ? get_term( (int) $term->parent, $term->taxonomy ) : null;
    }
    return $crumbs;
}

/** The taxonomy whose terms a post type's trail goes through: the saved one, category for posts, else the first hierarchical public one. */
function trail_taxonomy( $post_type ) {
    $saved = (array) breadcrumb_settings()['taxonomy'];
    if ( isset( $saved[ $post_type ] ) ) {
        return '' === $saved[ $post_type ] || taxonomy_exists( $saved[ $post_type ] ) ? (string) $saved[ $post_type ] : '';
    }
    if ( 'post' === $post_type ) {
        return 'category';
    }
    foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
        if ( $taxonomy->hierarchical && $taxonomy->public ) {
            return $taxonomy->name;
        }
    }
    return '';
}

/** The primary term of a post in a taxonomy, or its first term (lowest ID for a stable choice). */
function main_term( $post, $taxonomy ) {
    $id = primary_term( $post->ID, $taxonomy );
    if ( $id ) {
        $term = get_term( $id, $taxonomy );
        return $term instanceof \WP_Term ? $term : null;
    }
    $terms = get_the_terms( $post, $taxonomy );
    if ( ! is_array( $terms ) || ! $terms ) {
        return null;
    }
    usort( $terms, static function ( $a, $b ) {
        return $a->term_id <=> $b->term_id;
    } );
    return $terms[0];
}

/** The trail: list of array( name, url ); the last one is the current page. */
function trail() {
    list( $kind, $object ) = current();
    $s                     = breadcrumb_settings();
    $crumbs                = array();
    if ( $s['show_home'] ) {
        $home     = '' !== $s['home'] ? ( function_exists( 'pll__' ) ? (string) pll__( (string) $s['home'] ) : (string) $s['home'] ) : __( 'Home', 'hiperlink-seo' );
        $crumbs[] = array( $home, home_url( '/' ) );
    }
    switch ( $kind ) {
        case 'singular':
            $post = $object;
            if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
                break;
            }
            $type = get_post_type_object( $post->post_type );
            // The posts page only while the front page is a static page: a posts page left set after switching back to
            // the latest posts on the front page is not shown (Yoast SEO checks the same; savjetnik.hr).
            if ( 'post' === $post->post_type && $s['blog'] && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) && (int) get_option( 'page_for_posts' ) !== (int) $post->ID ) {
                $blog     = get_post( (int) get_option( 'page_for_posts' ) );
                $crumbs[] = array( crumb_name( 'post', $blog ), (string) get_permalink( $blog ) );
            } elseif ( $type && $type->has_archive && 'post' !== $post->post_type ) {
                $crumbs[] = array( plain( $type->labels->name ), (string) get_post_type_archive_link( $post->post_type ) );
            }
            if ( is_post_type_hierarchical( $post->post_type ) ) {
                foreach ( array_reverse( get_post_ancestors( $post ) ) as $parent ) {
                    $parent   = get_post( $parent );
                    $crumbs[] = array( crumb_name( 'post', $parent ), (string) get_permalink( $parent ) );
                }
            } else {
                $taxonomy = trail_taxonomy( $post->post_type );
                $term     = '' !== $taxonomy ? main_term( $post, $taxonomy ) : null;
                if ( $term ) {
                    $crumbs = array_merge( $crumbs, is_taxonomy_hierarchical( $taxonomy ) ? term_crumbs( $term ) : array( array( crumb_name( 'term', $term ), (string) get_term_link( $term ) ) ) );
                }
            }
            $crumbs[] = array( crumb_name( 'post', $post ), (string) get_permalink( $post ) );
            break;
        case 'term':
            $crumbs = array_merge( $crumbs, term_crumbs( $object ) );
            break;
        case 'author':
            $crumbs[] = array( plain( $object->display_name ), get_author_posts_url( $object->ID ) );
            break;
        case 'post_type_archive':
            $crumbs[] = array( plain( $object->labels->name ), (string) get_post_type_archive_link( $object->name ) );
            break;
        case 'date':
            // Yoast SEO names a date archive in one item ("Archives for October 2026"); carried over by the import.
            if ( '' !== (string) $s['archive_prefix'] ) {
                $crumbs[] = array( trim( pll_string( (string) $s['archive_prefix'] ) . ' ' . var_value( 'archive_title', null ) ), archive_base() );
                break;
            }
            $year     = (int) get_query_var( 'year' );
            $crumbs[] = array( (string) $year, get_year_link( $year ) );
            if ( is_month() || is_day() ) {
                $month    = (int) get_query_var( 'monthnum' );
                $crumbs[] = array( (string) $GLOBALS['wp_locale']->get_month( $month ), get_month_link( $year, $month ) );
            }
            if ( is_day() ) {
                $day      = (int) get_query_var( 'day' );
                $crumbs[] = array( (string) $day, get_day_link( $year, (int) get_query_var( 'monthnum' ), $day ) );
            }
            break;
        case 'search':
            if ( '' !== (string) $s['search_prefix'] ) {
                $crumbs[] = array( trim( pll_string( (string) $s['search_prefix'] ) . ' ' . plain( get_search_query( false ) ) ), get_search_link() );
                break;
            }
            /* translators: %s: search words */
            $crumbs[] = array( sprintf( __( 'Search results for "%s"', 'hiperlink-seo' ), plain( get_search_query( false ) ) ), get_search_link() );
            break;
        case '404':
            $crumbs[] = array( __( 'Page not found', 'hiperlink-seo' ), '' );
            break;
    }
    return (array) apply_filters( 'hiperlink_seo_breadcrumbs', $crumbs, $kind, $object );
}

/** A text from the settings, translated with Polylang's string translations when Polylang is active. */
function pll_string( $text ) {
    return function_exists( 'pll__' ) ? (string) pll__( (string) $text ) : (string) $text;
}
