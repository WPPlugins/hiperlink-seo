<?php
/**
 * Link index shared by the internal-links and link-check modules: every link in published content, one row per link
 * (source post, its language, URL, the post or kind of page it points at, anchor text). Loaded by hiperlink-seo.php
 * only when one of those modules is on.
 *
 * Nothing here runs when a visitor loads a page. A saved post re-indexes its own links (and links that pointed at its
 * address while it did not exist); existing content is indexed in background batches by WP-Cron (each run works for
 * at most 20 seconds), by the progress box on the module tabs while it is open, or by `wp hiperlink-seo links index`.
 */

namespace Hiperlink\SEO\Links;

defined( 'ABSPATH' ) || exit;

const DB_OPTION    = 'hiperlink_seo_links_db';
const STATE_OPTION = 'hiperlink_seo_links_index';
const DB_VERSION   = 1;
const BATCH        = 25;
const BATCH_SECONDS = 1;
// Addresses kept in memory between batches before a cache starts again.
const CACHE_MAX = 5000;
const MAX_LINKS    = 500;
const CRON         = 'hiperlink_seo_links_batch';
const AJAX         = 'hiperlink_seo_links_batch';

function table() {
    global $wpdb;
    return $wpdb->prefix . 'hiperlink_seo_links';
}

function status_table() {
    global $wpdb;
    return $wpdb->prefix . 'hiperlink_seo_link_status';
}

function installed() {
    return (int) get_option( DB_OPTION, 0 ) >= DB_VERSION;
}

/** Creates the tables once and starts indexing existing content in the background. */
function install() {
    if ( installed() ) {
        return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta(
        'CREATE TABLE ' . table() . " (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 source_id bigint(20) unsigned NOT NULL,
 source_lang varchar(20) NOT NULL DEFAULT '',
 url text NOT NULL,
 url_key char(32) NOT NULL,
 target_id bigint(20) unsigned NOT NULL DEFAULT 0,
 target_type varchar(20) NOT NULL DEFAULT '',
 external tinyint(1) unsigned NOT NULL DEFAULT 0,
 anchor varchar(255) NOT NULL DEFAULT '',
 PRIMARY KEY  (id),
 KEY source_id (source_id),
 KEY target_id (target_id),
 KEY url_key (url_key),
 KEY target_type (target_type)
) $charset;"
    );
    dbDelta(
        'CREATE TABLE ' . status_table() . " (
 url_key char(32) NOT NULL,
 url text NOT NULL,
 host varchar(191) NOT NULL DEFAULT '',
 code smallint(5) unsigned NOT NULL DEFAULT 0,
 error varchar(191) NOT NULL DEFAULT '',
 checked datetime DEFAULT NULL,
 PRIMARY KEY  (url_key),
 KEY checked (checked)
) $charset;"
    );
    update_option( DB_OPTION, DB_VERSION );
    start();
}

/* What is indexed. */

/** Public post types with their own pages (attachments are not content). */
function post_types() {
    $types = array();
    // Types left out of search (Elementor templates, page builder sections) are building blocks, not pages.
    foreach ( get_post_types( array( 'public' => true, 'exclude_from_search' => false ) ) as $type ) {
        if ( 'attachment' !== $type && is_post_type_viewable( $type ) ) {
            $types[] = $type;
        }
    }
    return (array) apply_filters( 'hiperlink_seo_links_post_types', $types );
}

function indexable_post( $post ) {
    return $post && 'publish' === $post->post_status && in_array( $post->post_type, post_types(), true );
}

/* Parsing. */

function host_of( $url ) {
    return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
}

function is_internal( $url ) {
    return host_of( $url ) === host_of( home_url() );
}

/** An absolute http(s) address without a fragment for an href, or '' for anchors, mailto:, tel:, javascript: and the like. */
function absolute( $href, $base ) {
    $href = trim( html_entity_decode( (string) $href, ENT_QUOTES, 'UTF-8' ) );
    if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|sms|javascript|data|file|ftp):/i', $href ) ) {
        return '';
    }
    if ( ! preg_match( '#^https?://#i', $href ) ) {
        $href = 0 === strpos( $href, '//' ) ? ( is_ssl() ? 'https:' : 'http:' ) . $href : \WP_Http::make_absolute_url( $href, $base );
    }
    $href = (string) strtok( $href, '#' );
    return preg_match( '#^https?://[^/\s]+#i', $href ) ? $href : '';
}

function short_anchor( $text ) {
    $text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
    return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 255, 'UTF-8' ) : substr( $text, 0, 255 );
}

/**
 * Links in HTML as rows array( url, anchor ): absolute URLs (relative ones resolved against $base), without fragments.
 * Anchors, mailto:, tel:, javascript: and data: links are left out; at most MAX_LINKS per post. Links that WPBakery
 * keeps in shortcode attributes (link="url:…|title:…") are read too.
 */
function parse( $html, $base ) {
    $links = array();
    $html  = (string) $html;
    if ( false !== stripos( $html, '<a' ) ) {
        preg_match_all( '#<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER );
        foreach ( $m as $match ) {
            $href = absolute( $match[2], $base );
            if ( '' === $href ) {
                continue;
            }
            $anchor = short_anchor( $match[3] );
            if ( '' === $anchor && preg_match( '/<img[^>]*alt\s*=\s*(["\'])(.*?)\1/i', $match[3], $img ) ) {
                $anchor = short_anchor( $img[2] );
            }
            $links[] = array( $href, $anchor );
        }
    }
    if ( false !== strpos( $html, 'url:' ) && preg_match_all( '#\blink="url:([^|"]+)(?:\|title:([^|"]*))?#', $html, $m, PREG_SET_ORDER ) ) {
        foreach ( $m as $match ) {
            $href = absolute( rawurldecode( $match[1] ), $base );
            if ( '' !== $href ) {
                $links[] = array( $href, short_anchor( rawurldecode( $match[2] ?? '' ) ) );
            }
        }
    }
    return array_slice( $links, 0, MAX_LINKS );
}

/**
 * Links in Elementor's page data (the _elementor_data JSON): every link control (an array with url and is_external or
 * nofollow) and every <a> in text and HTML widgets. The anchor is the widget's text, title or button text when it has one.
 */
function elementor_links( $node, $base, array &$out = array() ) {
    if ( ! is_array( $node ) || count( $out ) >= MAX_LINKS ) {
        return $out;
    }
    foreach ( $node as $key => $value ) {
        if ( is_array( $value ) ) {
            if ( isset( $value['url'] ) && is_string( $value['url'] ) && ( array_key_exists( 'is_external', $value ) || array_key_exists( 'nofollow', $value ) ) ) {
                $href = absolute( $value['url'], $base );
                if ( '' !== $href ) {
                    $text  = $node['text'] ?? $node['title'] ?? $node['button_text'] ?? $node['title_text'] ?? '';
                    $out[] = array( $href, short_anchor( is_string( $text ) ? $text : '' ) );
                }
                continue;
            }
            elementor_links( $value, $base, $out );
        } elseif ( is_string( $value ) && false !== stripos( $value, '<a' ) ) {
            $out = array_merge( $out, parse( $value, $base ) );
        }
    }
    return $out;
}

/** The links of a post: Elementor's data for pages built with Elementor, the content otherwise. */
function post_links( $post ) {
    $base = (string) get_permalink( $post );
    if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
        $data = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
        if ( is_array( $data ) ) {
            return array_slice( elementor_links( $data, $base ), 0, MAX_LINKS );
        }
    }
    return parse( $post->post_content, $base );
}

/** Hosts that serve this site's files (link-check setting), without www. */
function file_hosts() {
    $settings = get_option( 'hiperlink_seo_link-check', array() );
    $hosts    = is_array( $settings ) && ! empty( $settings['file_hosts'] ) ? (array) $settings['file_hosts'] : array();
    return array_map( static fn( $h ) => preg_replace( '/^www\./', '', strtolower( (string) $h ) ), $hosts );
}

/**
 * A missing upload that the media library still knows (offloaded to S3 or a CDN, or not copied to this server): the
 * attachment ID, also for a resized copy (-300x200) or the original of a scaled image (-scaled), or 0.
 */
function attachment_for( $url ) {
    $files = upload_files( $url );
    $known = attachment_ids();
    if ( array_diff( $files, array_keys( $known ) ) ) {
        prime_attachments( array( $url ) );
        $known = attachment_ids();
    }
    foreach ( $files as $file ) {
        if ( ! empty( $known[ $file ] ) ) {
            return (int) $known[ $file ];
        }
    }
    return 0;
}

/**
 * The uploads folder and the content folder as paths of this site's address, with a trailing slash (wp-content/uploads
 * and wp-content on most sites), from wp_upload_dir() and content_url(), plus the uploads folder on disk. Once per site
 * address in a request.
 */
function folders() {
    static $cache = array();
    $key = home_url();
    if ( ! isset( $cache[ $key ] ) ) {
        $uploads       = wp_upload_dir( null, false );
        $cache[ $key ] = array(
            'uploads' => rtrim( path_of( (string) $uploads['baseurl'] ), '/' ) . '/',
            'content' => rtrim( path_of( content_url() ), '/' ) . '/',
            'basedir' => rtrim( (string) $uploads['basedir'], '/\\' ) . '/',
        );
    }
    return $cache[ $key ];
}

/**
 * The file on disk a path of this site's address points to, or '' when it is not under a folder WordPress knows: the
 * uploads folder (wp_upload_dir()), the plugins folder (plugins_url(), plugin_dir_path()), the themes folder
 * (get_theme_root_uri(), get_theme_root()), the rest of the content folder
 * (content_url(), WP_CONTENT_DIR), each of which may live elsewhere, and else WordPress's own folder (site_url(), where
 * wp-includes and wp-admin are). Only read (file_exists()); the plugin writes no files.
 */
function file_of( $path ) {
    $folders = folders();
    $places  = array(
        $folders['uploads']                                     => $folders['basedir'],
        rtrim( path_of( plugins_url() ), '/' ) . '/'            => dirname( plugin_dir_path( __DIR__ ) ),
        rtrim( path_of( get_theme_root_uri() ), '/' ) . '/'     => get_theme_root(),
        // wporg-ok: location other files of the content folder, as the plugin review asked (content_url() and WP_CONTENT_DIR).
        $folders['content']                                     => WP_CONTENT_DIR,
        rtrim( path_of( site_url( '/' ) ), '/' ) . '/'          => ABSPATH, // wporg-ok: location WordPress's own files (wp-includes, wp-admin) only: site_url() is where WordPress is served, ABSPATH where it is installed. Read with file_exists() only.
    );
    foreach ( $places as $url => $dir ) {
        if ( 0 === strpos( $path, $url ) ) {
            return rtrim( (string) $dir, '/\\' ) . '/' . substr( $path, strlen( $url ) );
        }
    }
    return '';
}

/**
 * The files in the uploads folder an upload URL can belong to, as the media library keeps them (_wp_attached_file,
 * relative to uploads): the file itself, the original of a resized copy (-300x200) and of a scaled image (-scaled).
 */
function upload_files( $url ) {
    $path    = path_of( (string) strtok( (string) $url, '?' ) );
    $uploads = folders()['uploads'];
    if ( 0 !== strpos( $path, $uploads ) ) {
        return array();
    }
    $file  = substr( $path, strlen( $uploads ) );
    $try   = array( $file, (string) preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $file ) );
    $try[] = (string) preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', end( $try ) );
    return array_values( array_unique( array_filter( $try ) ) );
}

/** Attachment IDs by file (0 when the media library has none), filled by prime_attachments(). */
function attachment_ids( $add = null ) {
    static $ids = array();
    if ( is_array( $add ) ) {
        $ids = count( $ids ) > CACHE_MAX ? $add : $add + $ids;
    }
    return $ids;
}

/**
 * Finds the attachments of many upload URLs with one query instead of up to three per link: meta_value has no index,
 * so each lookup reads every _wp_attached_file row (240,000 postmeta rows took 4 s for a post with 120 images).
 */
function prime_attachments( array $urls ) {
    global $wpdb;
    $known = attachment_ids();
    $want  = array();
    foreach ( $urls as $url ) {
        foreach ( upload_files( $url ) as $file ) {
            if ( ! array_key_exists( $file, $known ) ) {
                $want[ $file ] = 0;
            }
        }
    }
    foreach ( array_chunk( array_keys( $want ), 500 ) as $chunk ) {
        $in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s placeholder per file, values passed as an array; what attachment_url_to_postid() asks, for many files at once.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM %i WHERE meta_key = '_wp_attached_file' AND meta_value IN ($in)", array_merge( array( $wpdb->postmeta ), $chunk ) ) );
        foreach ( (array) $rows as $row ) {
            $want[ (string) $row->meta_value ] = (int) $row->post_id;
        }
    }
    attachment_ids( $want );
    $found = array_values( array_unique( array_filter( $want ) ) );
    if ( $found ) {
        // wp_get_attachment_url() then reads them from the cache.
        _prime_post_caches( $found, false, true );
    }
}

/** Old slugs looked up for a batch: slug => array( meta key => post ID ), an empty array for a slug without one. */
function old_slugs( $add = null ) {
    static $slugs = array();
    if ( is_array( $add ) ) {
        $slugs = count( $slugs ) > CACHE_MAX ? $add : $add + $slugs;
    }
    return $slugs;
}

/**
 * Finds the posts that many links lead to with two queries instead of one or more per link: published posts by the
 * slug at the end of each address (kept only when the post's own address is that link, so other permalink structures
 * and languages are compared as WordPress builds them), and the old slugs (_wp_old_slug, _wp_desired_post_slug) of
 * the rest, which resolve() would otherwise look up one by one in an unindexed meta_value. Links still unknown are
 * resolved as before.
 */
function prime_targets( array $urls ) {
    global $wpdb;
    $types = post_types();
    $slugs = array();
    foreach ( $urls as $url ) {
        if ( ! is_internal( $url ) ) {
            continue;
        }
        $path = path_of( $url );
        if ( preg_match( '#\.[a-z0-9]{2,5}$#i', $path ) && ! preg_match( '#\.(php|html?)$#i', $path ) ) {
            continue;
        }
        $slug = sanitize_title( basename( untrailingslashit( $path ) ) );
        if ( '' !== $slug ) {
            $slugs[ $slug ][] = $url;
        }
    }
    if ( ! $slugs || ! $types ) {
        return;
    }
    $found = array();
    foreach ( array_chunk( array_keys( $slugs ), 500 ) as $chunk ) {
        $in    = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
        $tin   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per slug and post type, values passed as an array.
        $found = array_merge( $found, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_status = 'publish' AND post_name IN ($in) AND post_type IN ($tin)", array_merge( array( $wpdb->posts ), $chunk, $types ) ) ) ) );
    }
    if ( $found ) {
        _prime_post_caches( $found, true, false );
    }
    $by_key = array();
    foreach ( $found as $id ) {
        $by_key[ url_key( (string) get_permalink( $id ) ) ] = $id;
    }
    $left = array();
    foreach ( $slugs as $slug => $links ) {
        $hit = false;
        foreach ( $links as $url ) {
            $key = url_key( $url );
            if ( isset( $by_key[ $key ] ) ) {
                resolve( $url, array( 'post', $by_key[ $key ] ) );
                $hit = true;
            }
        }
        if ( ! $hit && ! isset( old_slugs()[ $slug ] ) ) {
            $left[] = (string) $slug;
        }
    }
    if ( ! $left ) {
        return;
    }
    // Old slugs of the slugs no published post has: one query for the batch, kept for resolve().
    $old = array_fill_keys( $left, array() );
    foreach ( array_chunk( $left, 500 ) as $chunk ) {
        $in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per slug, values passed as an array.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key, m.meta_value FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key IN ('_wp_old_slug', '_wp_desired_post_slug') AND m.meta_value IN ($in) AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private', 'trash') ORDER BY m.post_id DESC", array_merge( array( $wpdb->postmeta, $wpdb->posts ), $chunk ) ) );
        foreach ( $rows as $row ) {
            $post = get_post( (int) $row->post_id );
            if ( $post && in_array( $post->post_type, $types, true ) && ! isset( $old[ $row->meta_value ][ $row->meta_key ] ) ) {
                $old[ $row->meta_value ][ $row->meta_key ] = (int) $row->post_id;
            }
        }
    }
    old_slugs( $old );
}

/** Whether a link is to an upload that is not on this server, the only case resolve() asks the media library about. */
function missing_upload( $url ) {
    if ( ! is_internal( $url ) ) {
        return false;
    }
    $path    = path_of( $url );
    $folders = folders();
    return 0 === strpos( $path, $folders['uploads'] ) && preg_match( '#\.[a-z0-9]{2,5}$#i', $path ) && ! file_exists( $folders['basedir'] . substr( $path, strlen( $folders['uploads'] ) ) );
}

/** A path on this site relative to its address, decoded, with a leading slash; '' when not on this site. */
function path_of( $url ) {
    $path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
    $home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
    if ( '' !== $home && 0 === stripos( $path . '/', $home . '/' ) ) {
        $path = substr( $path, strlen( $home ) );
    }
    return '/' . ltrim( $path, '/' );
}

function normal_path( $path ) {
    $path = function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
    return '/' === $path ? '/' : untrailingslashit( $path );
}

/** The key a URL is found by: its normalised path for this site (as the redirects module uses), the URL otherwise. */
function url_key( $url ) {
    if ( is_internal( $url ) ) {
        $query = (string) wp_parse_url( $url, PHP_URL_QUERY );
        return md5( normal_path( path_of( $url ) ) . ( '' !== $query ? '?' . $query : '' ) );
    }
    return md5( strtolower( (string) $url ) );
}

/* Resolving internal links. */

/** Normalised address => term ID for public taxonomies (at most 5000 terms), built once per request. */
function term_map() {
    static $map = null;
    if ( null !== $map ) {
        return $map;
    }
    $map        = array();
    $taxonomies = array_values( array_diff( get_taxonomies( array( 'public' => true ) ), array( 'language', 'term_language', 'post_translations', 'term_translations', 'post_format' ) ) );
    if ( ! $taxonomies ) {
        return $map;
    }
    $terms = get_terms( array( 'taxonomy' => $taxonomies, 'hide_empty' => false, 'number' => 5000, 'lang' => '' ) );
    foreach ( is_array( $terms ) ? $terms : array() as $term ) {
        $link = get_term_link( $term );
        if ( ! is_wp_error( $link ) ) {
            $map[ normal_path( path_of( $link ) ) ] = (int) $term->term_id;
        }
    }
    return $map;
}

/** Normalised paths of the home page in every language and of post type archives. */
function archive_paths() {
    static $paths = null;
    if ( null !== $paths ) {
        return $paths;
    }
    $paths = array( '/' => 'home' );
    if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
        foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
            $paths[ normal_path( path_of( pll_home_url( $slug ) ) ) ] = 'home';
        }
    }
    foreach ( post_types() as $type ) {
        $link = get_post_type_archive_link( $type );
        // The archive of posts is the home page when no page is chosen for posts; it stays the home page.
        if ( $link && ! isset( $paths[ normal_path( path_of( $link ) ) ] ) ) {
            $paths[ normal_path( path_of( $link ) ) ] = 'archive';
        }
    }
    $posts_page = (int) get_option( 'page_for_posts' );
    if ( $posts_page ) {
        $paths[ normal_path( path_of( get_permalink( $posts_page ) ) ) ] = 'archive';
    }
    return $paths;
}

/**
 * What an internal URL points at, as array( type, ID ): post, term, home, archive, file, other (admin, feeds,
 * REST), redirect (a redirect rule or an old slug that WordPress redirects), missing-file or missing.
 */
function resolve( $url, $seed = null ) {
    static $cache = array();
    if ( null === $url ) {
        $cache = array();
        return array( '', 0 );
    }
    $key = url_key( $url );
    if ( null !== $seed ) {
        // A target found for the whole batch at once (prime_targets()).
        return $cache[ $key ] = $seed;
    }
    if ( isset( $cache[ $key ] ) ) {
        return $cache[ $key ];
    }
    // A long run (WP-CLI, a large site) starts the cache again rather than keep every address in memory.
    if ( count( $cache ) > CACHE_MAX ) {
        $cache = array();
    }
    $path = path_of( $url );
    $norm = normal_path( $path );
    if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|xmlrpc\.php|wp-cron\.php)(/|$|\?)#i', $path ) || preg_match( '#/(feed|rss2?|atom|embed)/?$#i', $path ) ) {
        return $cache[ $key ] = array( 'other', 0 );
    }
    if ( preg_match( '#\.[a-z0-9]{2,5}$#i', $path ) && ! preg_match( '#\.(php|html?)$#i', $path ) ) {
        // Looked for in the folder its address belongs to (file_of()).
        $folders = folders();
        $upload  = 0 === strpos( $path, $folders['uploads'] );
        $file    = file_of( $path );
        if ( '' !== $file && file_exists( $file ) ) {
            return $cache[ $key ] = array( 'file', 0 );
        }
        if ( $upload || 0 === strpos( $path, $folders['content'] ) ) {
            // Fine only when the media library serves the file from elsewhere: offload and CDN plugins change the
            // attachment's real address (wp_get_attachment_url) to their own host.
            $attachment = $upload ? attachment_for( $url ) : 0;
            $served     = $attachment ? host_of( (string) wp_get_attachment_url( $attachment ) ) : '';
            $elsewhere  = '' !== $served && ( $served !== host_of( home_url() ) || in_array( $served, file_hosts(), true ) );
            return $cache[ $key ] = $elsewhere ? array( 'file', $attachment ) : array( 'missing-file', 0 );
        }
    }
    $id = url_to_postid( $url );
    if ( $id ) {
        return $cache[ $key ] = array( 'post', (int) $id );
    }
    $paged = preg_replace( '#/page/\d+$#', '', $norm );
    $paths = archive_paths();
    foreach ( array_unique( array( $norm, $paged ) ) as $try ) {
        if ( isset( $paths[ $try ] ) ) {
            // A static front page (in the language of that home address, with Polylang) gets the links to home.
            $front = 'home' === $paths[ $try ] && $try === $norm ? front_page( $url ) : 0;
            return $cache[ $key ] = $front ? array( 'post', $front ) : array( $paths[ $try ], 0 );
        }
        $terms = term_map();
        if ( isset( $terms[ $try ] ) ) {
            return $cache[ $key ] = array( 'term', $terms[ $try ] );
        }
    }
    if ( preg_match( '#^(/[a-z]{2}(-[a-z]{2})?)?/(\d{4}(/\d{2}(/\d{2})?)?|author/[^/]+|search/.*)$#', $paged ) ) {
        return $cache[ $key ] = array( 'archive', 0 );
    }
    if ( function_exists( '\Hiperlink\SEO\Redirects\match_path' ) ) {
        $rule = \Hiperlink\SEO\Redirects\match_path( $path, (string) wp_parse_url( $url, PHP_URL_QUERY ) );
        if ( $rule && 410 !== $rule[2] ) {
            $to     = \Hiperlink\SEO\Redirects\target_url( $rule[1] );
            $target = resolve_target( $to );
            $terms  = $target || ! is_internal( $to ) ? array() : term_map();
            $term   = $terms[ normal_path( path_of( $to ) ) ] ?? 0;
            return $cache[ $key ] = $term ? array( 'term-redirect', $term ) : array( 'redirect', $target );
        }
    }
    $slug = sanitize_title( basename( $norm ) );
    if ( '' !== $slug ) {
        // An old slug WordPress itself redirects from, or the address of a post that is now in the trash.
        foreach ( array( '_wp_old_slug' => 'redirect', '_wp_desired_post_slug' => 'post' ) as $meta => $type ) {
            $primed = old_slugs();
            $found  = isset( $primed[ $slug ] ) ? ( isset( $primed[ $slug ][ $meta ] ) ? array( $primed[ $slug ][ $meta ] ) : array() ) : get_posts( array( 'post_type' => post_types(), 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ), 'meta_key' => $meta, 'meta_value' => $slug, 'numberposts' => 1, 'fields' => 'ids', 'lang' => '', 'suppress_filters' => false ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- only for links that matched nothing else and were not looked up for the batch.
            if ( $found ) {
                return $cache[ $key ] = array( $type, (int) $found[0] );
            }
        }
    }
    return $cache[ $key ] = array( 'missing', 0 );
}

/** The static front page shown at a home address, or 0 when the home page lists posts. */
function front_page( $url ) {
    $front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
    if ( $front && function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) && function_exists( 'pll_get_post' ) ) {
        foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
            if ( normal_path( path_of( pll_home_url( $slug ) ) ) === normal_path( path_of( $url ) ) ) {
                return (int) pll_get_post( $front, $slug ) ?: $front;
            }
        }
    }
    return $front;
}

/** Post ID a redirect leads to, or 0. */
function resolve_target( $url ) {
    return is_internal( $url ) ? (int) url_to_postid( $url ) : 0;
}

/* Indexing. */

/** Removes the index rows of many posts with one query. */
function delete_links_of( array $ids ) {
    global $wpdb;
    $ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
    if ( ! $ids || ! installed() ) {
        return;
    }
    $in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; one placeholder per post ID.
    $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source_id IN ($in)", array_merge( array( table() ), $ids ) ) );
}

function delete_post_links( $post_id ) {
    global $wpdb;
    if ( ! installed() ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
    $wpdb->delete( table(), array( 'source_id' => (int) $post_id ) );
}

/**
 * Replaces the rows of one post: its links when it is published, none otherwise. $links are the post's links when
 * the caller has read them already (a batch reads them first to look up all their uploads at once).
 */
function index_post( $post_id, $links = null ) {
    if ( ! installed() ) {
        return 0;
    }
    delete_post_links( $post_id );
    $rows = post_rows( get_post( $post_id ), $links );
    insert_rows( $rows );
    return count( $rows );
}

/** The index rows of a post (none when it is not published), without writing them. */
function post_rows( $post, $links = null ) {
    if ( ! indexable_post( $post ) ) {
        return array();
    }
    $lang  = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $post->ID ) : '';
    // A batch has looked up the targets of all its posts already; a single saved post looks up its own.
    if ( ! is_array( $links ) ) {
        $links = post_links( $post );
        prime_attachments( array_filter( array_column( $links, 0 ), __NAMESPACE__ . '\missing_upload' ) );
        prime_targets( array_column( $links, 0 ) );
    }
    $rows = array();
    foreach ( $links as $link ) {
        list( $url, $anchor ) = $link;
        $internal             = is_internal( $url );
        list( $type, $target ) = $internal ? resolve( $url ) : array( 'external', 0 );
        if ( ! $internal && in_array( host_of( $url ), file_hosts(), true ) ) {
            // A host that serves this site's files (CDN, S3): its own files, never checked as an outside link.
            list( $internal, $type ) = array( true, 'file' );
        }
        $rows[] = array( (int) $post->ID, $lang, $url, url_key( $url ), (int) $target, $type, $internal ? 0 : 1, $anchor );
    }
    return $rows;
}

/**
 * Adds index rows, 100 to a query. A query the database refuses (a character the table cannot store, say) is
 * repeated row by row with $wpdb->insert(), which makes such values fit.
 */
function insert_rows( array $rows ) {
    global $wpdb;
    $columns = array( 'source_id', 'source_lang', 'url', 'url_key', 'target_id', 'target_type', 'external', 'anchor' );
    foreach ( array_chunk( $rows, 100 ) as $chunk ) {
        $args = array( table() );
        foreach ( $chunk as $row ) {
            array_push( $args, ...$row );
        }
        $values = implode( ', ', array_fill( 0, count( $chunk ), '(%d, %s, %s, %s, %d, %s, %d, %s)' ) );
        $quiet = $wpdb->suppress_errors();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; one group of placeholders per row, values passed as an array.
        $done = $wpdb->query( $wpdb->prepare( "INSERT INTO %i (source_id, source_lang, url, url_key, target_id, target_type, external, anchor) VALUES $values", $args ) );
        $wpdb->suppress_errors( $quiet );
        if ( false !== $done ) {
            continue;
        }
        foreach ( $chunk as $row ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
            $wpdb->insert( table(), array_combine( $columns, $row ) );
        }
    }
}

/** Links that pointed at a post's address before it existed (or was published) now point at it. */
function claim_links( $post_id ) {
    global $wpdb;
    $post = get_post( $post_id );
    if ( ! installed() || ! indexable_post( $post ) ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
    $wpdb->query( $wpdb->prepare( "UPDATE %i SET target_id = %d, target_type = 'post' WHERE url_key = %s AND target_type IN ('missing', 'redirect')", table(), (int) $post_id, url_key( (string) get_permalink( $post ) ) ) );
}

function on_save( $post_id, $post = null ) {
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
        return;
    }
    // A module turned on without a dashboard visit has no table yet: the first save makes it and starts the index.
    install();
    index_post( $post_id );
    claim_links( $post_id );
    do_action( 'hiperlink_seo_links_changed', $post_id );
}
// on_save, on_moved and delete_post_links are hooked by hiperlink-seo.php, which loads this file only when they run.

/** Term addresses read before a term is saved, to see whether it moved. */
function term_before( $term_id, $taxonomy ) {
    $link = get_term_link( (int) $term_id, $taxonomy );
    old_term_links( array( (int) $term_id => is_wp_error( $link ) ? '' : $link ) );
}

function old_term_links( $add = null ) {
    static $links = array();
    if ( is_array( $add ) ) {
        $links = $add + $links;
    }
    return $links;
}

/** Links to the old address of a category, tag or product category that moved now go through a redirect. */
function term_after( $term_id, $tt_id, $taxonomy ) {
    global $wpdb;
    $old = old_term_links()[ (int) $term_id ] ?? '';
    if ( ! installed() || '' === $old ) {
        return;
    }
    clean_term_cache( (int) $term_id, $taxonomy );
    $new = get_term_link( (int) $term_id, $taxonomy );
    if ( is_wp_error( $new ) || $new === $old ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
    $wpdb->query( $wpdb->prepare( "UPDATE %i SET target_type = 'term-redirect' WHERE target_id = %d AND target_type = 'term' AND url_key = %s", table(), (int) $term_id, url_key( $old ) ) );
}

/** Links to the old address of a post that moved now go through a redirect (or WordPress's old-slug redirect). */
function on_moved( $post_id, $after, $before ) {
    global $wpdb;
    // Only an address that changes while the post stays published; trashed or unpublished posts are reported as such.
    if ( ! installed() || ! $before || 'publish' !== $before->post_status || ! $after || 'publish' !== $after->post_status ) {
        return;
    }
    $old = (string) get_permalink( $before );
    if ( '' === $old || get_permalink( $after ) === $old ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
    $wpdb->query( $wpdb->prepare( "UPDATE %i SET target_type = 'redirect' WHERE target_id = %d AND target_type = 'post' AND url_key = %s", table(), (int) $post_id, url_key( $old ) ) );
}

/* Background build. */

function state() {
    $state = get_option( STATE_OPTION, array() );
    return array_merge( array( 'cursor' => 0, 'total' => 0, 'done' => 0, 'running' => false, 'finished' => 0 ), is_array( $state ) ? $state : array() );
}

function count_posts() {
    $total = 0;
    foreach ( post_types() as $type ) {
        $total += (int) ( wp_count_posts( $type )->publish ?? 0 );
    }
    return $total;
}

/** (Re)starts the build from the first post and schedules the first background run. */
function start() {
    update_option( STATE_OPTION, array( 'cursor' => 0, 'total' => count_posts(), 'done' => 0, 'running' => true, 'finished' => 0 ), false );
    if ( ! wp_next_scheduled( CRON ) ) {
        wp_schedule_single_event( time() + 5, CRON );
    }
}

/** Indexes the next BATCH published posts by ID; returns the state. */
/**
 * One batch of the index, never two at once: the open dashboard tab and WP-Cron could otherwise read the same posts
 * and write their links twice. The lock is an option added atomically (add_option() fails when it exists); a lock older
 * than two minutes belongs to a run that died and is taken over.
 */
function batch() {
    $lock = 'hiperlink_seo_links_lock';
    if ( ! add_option( $lock, time(), '', false ) ) {
        if ( (int) get_option( $lock, 0 ) > time() - 2 * MINUTE_IN_SECONDS ) {
            return state();
        }
        update_option( $lock, time(), false );
    }
    try {
        return batch_unlocked();
    } finally {
        delete_option( $lock );
    }
}

function batch_unlocked() {
    global $wpdb;
    static $runs = 0;
    $state = state();
    if ( ! $state['running'] || ! installed() ) {
        return $state;
    }
    // Many batches in one run (WP-CLI, a cron run) would keep every post seen in the object cache: it starts again
    // every 20 batches, which costs a few option reads.
    if ( 0 === ++$runs % 20 && function_exists( 'wp_cache_flush_runtime' ) ) {
        wp_cache_flush_runtime();
    }
    $types = post_types();
    if ( ! $types ) {
        $state['running'] = false;
        update_option( STATE_OPTION, $state, false );
        return $state;
    }
    $in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s placeholder per post type, values passed as an array.
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE ID > %d AND post_status = 'publish' AND post_type IN ($in) ORDER BY ID ASC LIMIT %d", array_merge( array( $wpdb->posts, (int) $state['cursor'] ), $types, array( BATCH ) ) ) );
    // The batch's posts and their meta (Elementor data, SEO settings) in one go instead of per post, then the
    // attachments of all their links to uploads that are not on this server in one more query.
    _prime_post_caches( array_map( 'intval', $ids ), false, true );
    $links = array();
    foreach ( $ids as $id ) {
        $post               = get_post( (int) $id );
        $links[ (int) $id ] = indexable_post( $post ) ? post_links( $post ) : array();
    }
    prime_attachments( array_filter( $links ? array_column( array_merge( ...array_values( $links ) ), 0 ) : array(), __NAMESPACE__ . '\missing_upload' ) );
    prime_targets( $links ? array_column( array_merge( ...array_values( $links ) ), 0 ) : array() );
    // A batch stops after about a second, so a tab's progress request or a cron run never waits long on one batch;
    // the rest of the posts are the start of the next one.
    $until = microtime( true ) + BATCH_SECONDS;
    $count = 0;
    $rows  = array();
    $done  = array();
    foreach ( $ids as $id ) {
        $rows   = array_merge( $rows, post_rows( get_post( (int) $id ), $links[ (int) $id ] ) );
        $done[] = (int) $id;
        $state['cursor'] = (int) $id;
        ++$state['done'];
        if ( ++$count < count( $ids ) && microtime( true ) > $until ) {
            break;
        }
    }
    // The old rows of the batch's posts go in one query and the new ones in a few, instead of two queries per post.
    delete_links_of( $done );
    insert_rows( $rows );
    if ( count( $ids ) < BATCH && count( $ids ) === $count ) {
        $state['running']  = false;
        $state['finished'] = time();
        $state['done']     = max( $state['done'], $state['total'] );
    }
    update_option( STATE_OPTION, $state, false );
    return $state;
}

/** One WP-Cron run: batches for at most 20 seconds, then the next run if there is more to do. */
function cron_run() {
    $until = microtime( true ) + 20;
    do {
        $state = batch();
    } while ( $state['running'] && microtime( true ) < $until );
    if ( $state['running'] && ! wp_next_scheduled( CRON ) ) {
        wp_schedule_single_event( time() + 30, CRON );
    }
}
add_action( CRON, __NAMESPACE__ . '\cron_run' );

/** The progress box asks for one batch at a time while a module tab is open. */
function ajax_batch() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( null, 403 );
    }
    check_ajax_referer( AJAX );
    wp_send_json_success( progress( batch() ) );
}
add_action( 'wp_ajax_' . AJAX, __NAMESPACE__ . '\ajax_batch' );

function progress( $state ) {
    $total = max( 1, (int) $state['total'] );
    return array(
        'running' => (bool) $state['running'],
        'done'    => min( (int) $state['done'], $total ),
        'total'   => (int) $state['total'],
        'percent' => $state['running'] ? (int) floor( 100 * min( $state['done'], $total ) / $total ) : 100,
    );
}

function handle_rebuild() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( 'hiperlink_seo_links_rebuild', 'hl_links_nonce' );
    install();
    start();
    $back = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : 'internal-links';
    wp_safe_redirect( \Hiperlink\SEO\tab_url( $back ) );
    exit;
}
add_action( 'admin_post_hiperlink_seo_links_rebuild', __NAMESPACE__ . '\handle_rebuild' );

/** The index status box on a module tab, with a progress bar that runs batches while the tab is open. */
function render_status( $tab ) {
    $state = state();
    $p     = progress( $state );
    echo '<div class="card" style="max-width:none">';
    if ( $state['running'] ) {
        /* translators: 1: posts indexed so far, 2: posts to index */
        echo '<p id="hiperlink-seo-links-progress" data-nonce="' . esc_attr( wp_create_nonce( AJAX ) ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-action="' . esc_attr( AJAX ) . '" data-done="' . esc_attr__( 'The link index is complete. Showing the results.', 'hiperlink-seo' ) . '"><progress max="100" value="' . esc_attr( $p['percent'] ) . '" aria-label="' . esc_attr__( 'Link index progress', 'hiperlink-seo' ) . '"></progress> <span aria-live="polite">' . esc_html( sprintf( __( 'Building the link index: %1$s of %2$s published posts. It continues in the background when you leave this page.', 'hiperlink-seo' ), number_format_i18n( $p['done'] ), number_format_i18n( $p['total'] ) ) ) . '</span></p>';
        wp_enqueue_script( 'hiperlink-seo-links', plugins_url( 'assets/links-index.js', dirname( __DIR__ ) . '/hiperlink-seo.php' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/links-index.js' ), true );
    } else {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
        $links = installed() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', table() ) ) : 0;
        /* translators: 1: number of links, 2: date and time */
        echo '<p>' . esc_html( sprintf( _n( 'Link index: %1$s link in published content, built %2$s and kept up to date when content is saved. Links in menus, widgets and the theme are not in the index.', 'Link index: %1$s links in published content, built %2$s and kept up to date when content is saved. Links in menus, widgets and the theme are not in the index.', $links, 'hiperlink-seo' ), number_format_i18n( $links ), $state['finished'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $state['finished'] ) : '-' ) ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hiperlink_seo_links_rebuild"><input type="hidden" name="back" value="' . esc_attr( $tab ) . '">';
        wp_nonce_field( 'hiperlink_seo_links_rebuild', 'hl_links_nonce' );
        submit_button( __( 'Rebuild the index', 'hiperlink-seo' ), 'secondary small', 'submit', false, array( 'id' => 'hl-links-rebuild' ) );
        echo '</form>';
    }
    echo '</div>';
}

add_action( 'admin_init', __NAMESPACE__ . '\install' );

/* WP-CLI: wp hiperlink-seo links index [--reset], wp hiperlink-seo links status. */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    add_action( 'init', __NAMESPACE__ . '\install' );
    \WP_CLI::add_command(
        'hiperlink-seo links',
        new class() {
            /**
             * Indexes the links of all published content.
             *
             * ## OPTIONS
             *
             * [--reset]
             * : Start again from the first post.
             */
            public function index( $args, $assoc ) {
                install();
                $state = state();
                if ( ! empty( $assoc['reset'] ) || ! $state['running'] ) {
                    start();
                }
                do {
                    $state = batch();
                    \WP_CLI::log( sprintf( '%d / %d', min( $state['done'], $state['total'] ), $state['total'] ) );
                } while ( $state['running'] );
                \WP_CLI::success( 'Link index complete.' );
            }

            /** Shows how far the link index is. */
            public function status() {
                $p = progress( state() );
                \WP_CLI::log( sprintf( '%s: %d / %d (%d%%)', $p['running'] ? 'running' : 'complete', $p['done'], $p['total'], $p['percent'] ) );
            }
        }
    );
}
