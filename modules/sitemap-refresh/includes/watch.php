<?php
/**
 * Sitemap refresh module: the watcher, loaded by module.php with the first change in a request that alters a sitemap,
 * so a page view that changes nothing does not compile it.
 */

namespace Hiperlink\SEO\SitemapRefresh;

defined( 'ABSPATH' ) || exit;

/**
 * Sitemap types to clear in this request: a post type, a taxonomy, 'author', or '*' for all. Called with a type, it
 * queues it and makes sure the cache is cleared once at shutdown; $reset empties the queue after returning it.
 */
function queue( $type = null, $reset = false ) {
    static $types = array();
    if ( $reset ) {
        $queued = array_keys( $types );
        $types  = array();
        return $queued;
    }
    if ( null !== $type && supported() ) {
        $types[ (string) $type ] = true;
        if ( false === has_action( 'shutdown', __NAMESPACE__ . '\refresh' ) ) {
            add_action( 'shutdown', __NAMESPACE__ . '\refresh' );
        }
    }
    return array_keys( $types );
}

/** The kind of request, for the log on the settings tab. */
function context() {
    if ( defined( 'WP_CLI' ) && WP_CLI ) {
        return 'wp-cli';
    }
    if ( wp_doing_cron() ) {
        return 'cron';
    }
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        return 'rest';
    }
    return is_admin() ? 'admin' : 'front';
}

/** Clears the queued sitemap types through Rank Math's own cache API, and keeps a short log. */
function refresh() {
    $types = queue( null, true );
    if ( ! $types || ! supported() ) {
        return;
    }
    clear( $types );
    update_option( OPTION, array( 'time' => time(), 'types' => $types, 'context' => context() ), false );
}

function clear( array $types ) {
    $watcher = '\RankMath\Sitemap\Cache_Watcher';
    if ( in_array( '*', $types, true ) || ! method_exists( $watcher, 'clear' ) || ! method_exists( $watcher, 'clear_queued' ) ) {
        \RankMath\Sitemap\Cache::invalidate_storage();
        return;
    }
    // Rank Math adds the sitemap index itself and skips everything when its sitemap caching is turned off by filter.
    $watcher::clear( $types );
    $watcher::clear_queued();
}

/* Changes that alter a sitemap. */

/** Publishing, unpublishing, trashing, and every update of published content: lastmod tells crawlers what changed. */
function on_status( $new_status, $old_status, $post ) {
    if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
        return;
    }
    if ( wp_is_post_revision( $post ) || ! is_post_type_viewable( $post->post_type ) ) {
        return;
    }
    queue( $post->post_type );
}

/** Deleting published content without the trash (wp post delete --force) changes no status. */
function on_delete( $post_id, $post = null ) {
    $post = $post ? $post : get_post( $post_id );
    if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
        queue( $post->post_type );
    }
}

/** Taxonomies that can have a sitemap: public ones, without Polylang's own language and translation groups. */
function sitemap_taxonomy( $taxonomy ) {
    return $taxonomy && is_taxonomy_viewable( $taxonomy ) && ! in_array( $taxonomy, array( 'language', 'term_language', 'post_translations', 'term_translations' ), true );
}

function on_term( $term_id, $tt_id = 0, $taxonomy = '' ) {
    if ( sitemap_taxonomy( $taxonomy ) ) {
        queue( $taxonomy );
    }
}

/** Terms added to or removed from published content change the term sitemaps. */
function on_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append = false, $old_tt_ids = array() ) {
    $tt_ids     = array_map( 'intval', (array) $tt_ids );
    $old_tt_ids = array_map( 'intval', (array) $old_tt_ids );
    sort( $tt_ids );
    sort( $old_tt_ids );
    if ( $tt_ids === $old_tt_ids || ! sitemap_taxonomy( $taxonomy ) ) {
        return;
    }
    $post = get_post( $object_id );
    if ( $post && 'publish' === $post->post_status ) {
        queue( $taxonomy );
    }
}

/**
 * Only users who can write posts appear in the author sitemap; a shop customer registering or changing a profile does
 * not change it (Rank Math's own watcher skips them too).
 */
function on_user( $user_id = 0 ) {
    if ( $user_id && ! user_can( (int) $user_id, 'edit_posts' ) ) {
        return;
    }
    queue( 'author' );
}

/** Every URL in the sitemaps changes with these (wp option update, wp rewrite structure). */
function on_site_option() {
    queue( '*' );
}
