<?php
/**
 * Sitemaps module, loaded on sitemap requests (and robots.txt) and in the dashboard: which post types, taxonomies,
 * posts and terms the sitemaps list, their lastmod, and the old sitemap addresses of Rank Math and Yoast SEO.
 */

namespace Hiperlink\SEO\Sitemaps;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

/** Whether a post type or taxonomy is hidden from search engines (meta module settings). */
function hidden( $group, $name ) {
    return 'post_types' === $group ? (bool) Suite\pt_setting( $name, 'noindex' ) : (bool) Suite\tax_setting( $name, 'noindex' );
}

/**
 * Whether a post type or taxonomy is left out: always while it is hidden from search engines (a sitemap lists only
 * pages to index, as Rank Math and Yoast SEO do), else by the sitemap setting.
 */
function left_out( $group, $name ) {
    if ( hidden( $group, $name ) ) {
        return true;
    }
    $saved = (array) settings()[ $group ];
    if ( isset( $saved[ $name ] ) ) {
        return empty( $saved[ $name ] );
    }
    return false;
}

function post_types( $types ) {
    foreach ( array_keys( $types ) as $name ) {
        if ( left_out( 'post_types', $name ) ) {
            unset( $types[ $name ] );
        }
    }
    return $types;
}

function taxonomies( $taxonomies ) {
    foreach ( array_keys( $taxonomies ) as $name ) {
        if ( 'post_format' === $name || left_out( 'taxonomies', $name ) ) {
            unset( $taxonomies[ $name ] );
        }
    }
    return $taxonomies;
}

/**
 * IDs of posts or terms that must stay out: own noindex, or an own canonical URL (another page is the one to index),
 * plus the IDs typed in the settings. One query per sitemap request, kept for an hour (cleared when a post or term is saved).
 */
function excluded( $type ) {
    global $wpdb;
    $key   = 'hiperlink_seo_sitemap_exclude_' . $type;
    $found = get_transient( $key );
    if ( ! is_array( $found ) ) {
        if ( 'term' === $type ) {
            $found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE ( meta_key = %s AND meta_value LIKE %s ) OR ( meta_key = %s AND meta_value <> '' )", Suite\PREFIX . 'robots', '%noindex%', Suite\PREFIX . 'canonical' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached in a transient just below.
        } else {
            $found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE ( meta_key = %s AND meta_value LIKE %s ) OR ( meta_key = %s AND meta_value <> '' )", Suite\PREFIX . 'robots', '%noindex%', Suite\PREFIX . 'canonical' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached in a transient just below.
        }
        $found = array_map( 'intval', (array) $found );
        set_transient( $key, $found, HOUR_IN_SECONDS );
    }
    if ( 'post' === $type ) {
        foreach ( preg_split( '/[\s,]+/', (string) settings()['skip_posts'] ) as $id ) {
            if ( (int) $id > 0 ) {
                $found[] = (int) $id;
            }
        }
    }
    return array_values( array_unique( array_merge( $found, thin_ids( $type ) ) ) );
}

/**
 * IDs hidden as thin pages (Titles and meta > Thin pages): terms with fewer posts than set, posts with fewer words.
 * One with its own robots "index" stays in. Terms without posts are not in WordPress's sitemaps anyway.
 */
function thin_ids( $type ) {
    global $wpdb;
    if ( 'term' === $type ) {
        $min = Suite\term_min_posts();
        if ( $min < 2 ) {
            return array();
        }
        $key = 'hiperlink_seo_sitemap_thin_term_' . $min;
        $ids = get_transient( $key );
        if ( ! is_array( $ids ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one query, cached in a transient just below.
            $ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE count > 0 AND count < %d", $min ) ) );
            set_transient( $key, $ids, HOUR_IN_SECONDS );
        }
    } else {
        $ids = empty( Suite\settings()['thin_posts'] ) ? array() : Suite\short_posts();
    }
    return array_values(
        array_filter(
            $ids,
            static function ( $id ) use ( $type ) {
                return ! in_array( 'index', Suite\robots_list( Suite\value( $type, $id, 'robots' ) ), true );
            }
        )
    );
}

/**
 * The lists are made again after a robots or canonical value changes. An own canonical is saved only when it points at
 * another page (the editor and the import drop one equal to the page's own address).
 */
function forget_excluded() {
    delete_transient( 'hiperlink_seo_sitemap_exclude_post' );
    delete_transient( 'hiperlink_seo_sitemap_exclude_term' );
    delete_transient( 'hiperlink_seo_sitemap_thin_term_' . Suite\term_min_posts() );
}

function posts_query( $args ) {
    $out = excluded( 'post' );
    if ( $out ) {
        $args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $out ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short list of posts hidden from search engines, on sitemap requests only.
    }
    return $args;
}

function terms_query( $args ) {
    $out = excluded( 'term' );
    if ( $out ) {
        $args['exclude'] = array_merge( isset( $args['exclude'] ) ? wp_parse_id_list( $args['exclude'] ) : array(), $out ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a short list of terms hidden from search engines, on sitemap requests only.
    }
    return $args;
}

/** lastmod of a post: its last change (GMT). */
function post_entry( $entry, $post ) {
    if ( $post instanceof \WP_Post && '0000-00-00 00:00:00' !== $post->post_modified_gmt ) {
        // The later of the last change and the publication: a scheduled post changed before it went out was published
        // after its last change (Rank Math takes the later one too).
        $date             = strcmp( (string) $post->post_date_gmt, (string) $post->post_modified_gmt ) > 0 ? $post->post_date_gmt : $post->post_modified_gmt;
        $entry['lastmod'] = mysql2date( DATE_W3C, $date, false );
    }
    return $entry;
}

/** lastmod of the home page in the page sitemap (latest posts on the front page): the newest change of a post. */
function home_entry( $entry ) {
    $last = get_lastpostmodified( 'GMT' );
    if ( $last ) {
        $entry['lastmod'] = mysql2date( DATE_W3C, $last, false );
    }
    return $entry;
}

/** lastmod of terms: the newest change of a published post in each term, one query per sitemap page. */
function term_entry( $entry, $term_id, $taxonomy ) {
    static $dates = array();
    if ( ! isset( $dates[ $taxonomy ] ) ) {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, MAX(p.post_modified_gmt) AS modified FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s AND p.post_status = 'publish' GROUP BY tt.term_id", $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one query per sitemap page.
        $dates[ $taxonomy ] = array();
        foreach ( (array) $rows as $row ) {
            $dates[ $taxonomy ][ (int) $row->term_id ] = (string) $row->modified;
        }
    }
    if ( ! empty( $dates[ $taxonomy ][ (int) $term_id ] ) ) {
        $entry['lastmod'] = mysql2date( DATE_W3C, $dates[ $taxonomy ][ (int) $term_id ], false );
    }
    return $entry;
}

/**
 * The address of a WordPress sitemap (get_sitemap_url(): the index, or the first page of a provider and subtype), with
 * a language folder ('en/', Polylang) after the site's address. The index when that sitemap does not exist.
 */
function address( $lang, $provider = 'index', $subtype = '' ) {
    $url = get_sitemap_url( $provider, $subtype, 1 );
    if ( ! $url && 'index' !== $provider ) {
        $url = get_sitemap_url( 'index' );
    }
    $url  = $url ? (string) $url : home_url( '/' );
    $home = home_url( '/' );
    if ( '' !== $lang && 0 === strpos( $url, $home ) ) {
        $url = $home . $lang . substr( $url, strlen( $home ) );
    }
    return $url;
}

/**
 * The address WordPress's sitemaps give an old sitemap address of Rank Math or Yoast SEO, or '' when it is not one.
 * sitemap_index.xml and sitemap.xml go to the index; <type>-sitemap<n>.xml to the first page of that type, because the
 * page sizes differ (search engines read the index again).
 */
function old_target( $path ) {
    $path = strtolower( trim( (string) $path, '/' ) );
    // Polylang (and other plugins) may put a language folder first: /en/sitemap_index.xml.
    $lang = '';
    if ( preg_match( '#^([a-z]{2}(?:-[a-z]{2})?)/(.+)$#', $path, $m ) ) {
        $lang = $m[1] . '/';
        $path = $m[2];
    }
    if ( in_array( $path, array( 'sitemap_index.xml', 'sitemap.xml', 'sitemap-index.xml' ), true ) ) {
        return address( $lang );
    }
    if ( ! preg_match( '#^([a-z0-9_-]+?)-sitemap([0-9]*)\.xml$#', $path, $m ) ) {
        return '';
    }
    $name = $m[1];
    if ( 'author' === $name ) {
        return settings()['users'] ? address( $lang, 'users' ) : address( $lang );
    }
    if ( post_type_exists( $name ) ) {
        return address( $lang, 'posts', $name );
    }
    if ( taxonomy_exists( $name ) ) {
        return address( $lang, 'taxonomies', $name );
    }
    // Yoast SEO names the tag sitemap post_tag-sitemap.xml; Rank Math names other sitemaps by slug (news, video, local).
    return address( $lang );
}

/** Old sitemap addresses, before WordPress looks for a page (they would be 404s). */
function redirect_old() {
    if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
        return;
    }
    $path = (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
    if ( '.xml' !== substr( $path, -4 ) || false !== strpos( $path, 'wp-sitemap' ) ) {
        return;
    }
    $home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
    if ( '' !== $home && '/' !== $home && 0 === strpos( $path, $home ) ) {
        $path = substr( $path, strlen( rtrim( $home, '/' ) ) );
    }
    $target = old_target( $path );
    if ( '' !== $target ) {
        wp_safe_redirect( $target, 301 );
        exit;
    }
}

