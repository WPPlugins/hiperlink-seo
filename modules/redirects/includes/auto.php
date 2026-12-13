<?php
/**
 * Redirects module: automatic 301 redirects when the address of published content changes (slug, parent, term).
 * Loaded by module.php when a post or a term is saved, so a visitor's page view does not compile it.
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

/**
 * Old addresses read before an update, per updated item ('p12', 't5'): ID => address of the item and its descendants.
 * Reading takes them out, so an update that ends unpublished (or a save that never finishes) leaves nothing that a
 * later update in the same request would turn into redirects.
 */
function old_links( $ref, $links = null ) {
    static $old = array();
    if ( is_array( $links ) ) {
        $old[ $ref ] = $links;
        return $links;
    }
    $found = $old[ $ref ] ?? array();
    unset( $old[ $ref ] );
    return $found;
}

function redirectable_post( $post ) {
    return $post && 'publish' === $post->post_status && 'attachment' !== $post->post_type && is_post_type_viewable( $post->post_type );
}

function before_post_update( $post_id ) {
    $post = get_post( $post_id );
    if ( ! settings()['auto'] || ! redirectable_post( $post ) ) {
        return;
    }
    $links = array( (int) $post_id => get_permalink( $post ) );
    if ( is_post_type_hierarchical( $post->post_type ) ) {
        foreach ( descendants( $post->post_type, $post_id ) as $child ) {
            $links[ (int) $child ] = get_permalink( $child );
        }
    }
    old_links( 'p' . (int) $post_id, $links );
}

/** Published descendants of a page (at most 200), so moving a parent keeps the old addresses of its children. */
function descendants( $type, $id ) {
    $found = array();
    $queue = array( (int) $id );
    while ( $queue && count( $found ) < 200 ) {
        $parent = array_shift( $queue );
        $kids   = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'post_parent' => $parent, 'numberposts' => 200, 'fields' => 'ids', 'lang' => '', 'suppress_filters' => false ) );
        foreach ( $kids as $kid ) {
            $found[] = (int) $kid;
            $queue[] = (int) $kid;
        }
    }
    return array_slice( $found, 0, 200 );
}

/**
 * Only content that is still published gets a redirect: a post moved to draft, pending, private or trash has no
 * public address to send visitors to (its link would be ?p=123, a 404 for them).
 */
function after_post_update( $post_id, $after ) {
    $old = old_links( 'p' . (int) $post_id );
    if ( ! $old || ! redirectable_post( $after ) ) {
        return;
    }
    foreach ( $old as $id => $url ) {
        // Children are read again: their address is built from the parent saved a moment ago.
        $post = (int) $id === (int) $post_id ? $after : get_post( (int) $id );
        if ( redirectable_post( $post ) ) {
            add_auto( $url, get_permalink( $post ) );
        }
    }
}

function term_taxonomy_ok( $taxonomy ) {
    return is_taxonomy_viewable( $taxonomy ) && ! in_array( $taxonomy, array( 'language', 'term_language', 'post_translations', 'term_translations', 'post_format' ), true );
}

function before_term_update( $term_id, $taxonomy ) {
    if ( ! settings()['auto'] || ! term_taxonomy_ok( $taxonomy ) ) {
        return;
    }
    $links = array();
    $ids   = array( (int) $term_id );
    if ( is_taxonomy_hierarchical( $taxonomy ) ) {
        $ids = array_merge( $ids, array_slice( array_map( 'intval', (array) get_term_children( $term_id, $taxonomy ) ), 0, 200 ) );
    }
    foreach ( $ids as $id ) {
        $link = get_term_link( $id, $taxonomy );
        if ( ! is_wp_error( $link ) ) {
            $links[ $id ] = $link;
        }
    }
    old_links( 't' . (int) $term_id, $links );
}

function after_term_update( $term_id, $tt_id, $taxonomy ) {
    $old = old_links( 't' . (int) $term_id );
    if ( empty( $old[ (int) $term_id ] ) ) {
        return;
    }
    clean_term_cache( $term_id, $taxonomy );
    foreach ( $old as $id => $url ) {
        clean_term_cache( (int) $id, $taxonomy );
        $new = get_term_link( (int) $id, $taxonomy );
        if ( ! is_wp_error( $new ) ) {
            add_auto( $url, $new );
        }
    }
}

/**
 * A 301 from an old address to the new one, when they differ and both are on this site. A rule someone made for the
 * old address (by hand or by an import) is kept: it says where that address should go.
 */
function add_auto( $old_url, $new_url ) {
    global $wpdb;
    if ( ! $old_url || ! $new_url ) {
        return;
    }
    // Content is also saved through the REST API (the block editor) and cron, where save.php is not loaded yet.
    require_once __DIR__ . '/save.php';
    $old = relative_path( $old_url );
    $new = clean_target( $new_url );
    if ( '' === $old || '' === $new || '/' !== $new[0] || normalise( $old ) === normalise( strtok( $new, '?#' ) ) || '/' === normalise( $old ) ) {
        return;
    }
    // Query-string addresses (?p=123, ?page_id=) are what WordPress itself already resolves, and not a public address.
    if ( false !== strpos( (string) $old_url, '?' ) || false !== strpos( $new, '?' ) ) {
        return;
    }
    install();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, once when an address changes.
    $kept = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source_key = %s AND regex = 0 AND query_mode <> %s AND origin <> %s', rules_table(), path_key( $old ), 'exact', 'auto' ) );
    if ( $kept > 0 ) {
        return;
    }
    // The new address is live content now: an automatic rule from it goes, a hand-made one stays and is reported.
    content_live( $new_url );
    save_rule( $old, $new, 301, false, 'auto' );
}

/**
 * New content went live at an address that has a redirect: the redirect runs before WordPress looks for content, so
 * the new page could never be reached. An automatic rule (made by an earlier rename) is removed; a rule someone made
 * by hand is kept and the next dashboard page says so, with a link to the Redirects tab.
 */
function content_live( $url ) {
    global $wpdb;
    if ( ! $url || is_wp_error( $url ) ) {
        return;
    }
    require_once __DIR__ . '/save.php';
    $key = target_key( clean_target( (string) $url ) );
    if ( '' === $key || (int) get_option( DB_OPTION, 0 ) < 1 ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, once when content is published.
    $rows    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, origin FROM %i WHERE source_key = %s AND regex = 0 AND query_mode <> %s', rules_table(), $key, 'exact' ) );
    $manual  = array();
    foreach ( $rows as $row ) {
        if ( 'auto' === (string) $row->origin ) {
            delete_rule( (int) $row->id );
        } else {
            $manual[] = (int) $row->id;
        }
    }
    if ( $manual ) {
        // For the administrators (whoever publishes may be an editor without access to the redirects), kept a week.
        $shadowed   = (array) get_option( 'hiperlink_seo_redirect_shadow', array() );
        $shadowed[] = (string) $url;
        update_option( 'hiperlink_seo_redirect_shadow', array_slice( array_values( array_unique( $shadowed ) ), -20 ), true );
        if ( get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
            set_transient( 'hiperlink_seo_redirect_shadow_' . get_current_user_id(), (string) $url, HOUR_IN_SECONDS );
        }
    }
}
