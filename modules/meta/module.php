<?php
/**
 * Meta module: the page title, meta description, robots, canonical and verification tags of every page, the robots.txt
 * addition, author and date archives turned off, /category/ left out of category links and the primary category in
 * %category% permalinks. Nothing is printed while another SEO plugin is active (Suite\other_seo()); the settings tab and
 * the editor fields are in includes/.
 */

namespace Hiperlink\SEO\Meta;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/seo.php';

/** Our title replaces the theme's and WordPress's (themes with title-tag support, and wp_title() in older themes). */
function document_title( $title ) {
    $ours = Suite\title();
    return '' !== $ours ? esc_html( $ours ) : $title;
}

function wp_title_filter( $title ) {
    $ours = Suite\title();
    return '' !== $ours ? esc_html( $ours ) : $title;
}

/** Robots: WordPress's list (it keeps noindex for sites hidden from search engines) with our choices merged in. */
function wp_robots( $robots ) {
    if ( ! get_option( 'blog_public' ) || is_admin() ) {
        return $robots;
    }
    $ours = Suite\robots();
    if ( ! empty( $ours['noindex'] ) || ! empty( $robots['noindex'] ) ) {
        // Preview sizes mean nothing for a page that is not indexed (Rank Math and Yoast SEO leave them out too).
        unset( $robots['index'], $ours['index'], $ours['max-snippet'], $ours['max-video-preview'], $robots['max-image-preview'] );
        $robots['noindex'] = true;
    }
    if ( ! empty( $ours['nofollow'] ) || ! empty( $robots['nofollow'] ) ) {
        unset( $robots['follow'], $ours['follow'] );
        $robots['nofollow'] = true;
    }
    return array_merge( $ours, $robots );
}

/** Description, canonical and verification codes, early in <head>. */
function head() {
    $description = Suite\description();
    if ( '' !== $description ) {
        echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
    }
    $canonical = Suite\canonical();
    if ( '' !== $canonical ) {
        echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
    }
    if ( ! Suite\is_noindex() ) {
        list( $prev, $next ) = Suite\adjacent_pages();
        if ( '' !== $prev ) {
            echo '<link rel="prev" href="' . esc_url( $prev ) . '" />' . "\n";
        }
        if ( '' !== $next ) {
            echo '<link rel="next" href="' . esc_url( $next ) . '" />' . "\n";
        }
    }
    if ( is_front_page() ) {
        $names  = array(
            'google'    => 'google-site-verification',
            'bing'      => 'msvalidate.01',
            'yandex'    => 'yandex-verification',
            'baidu'     => 'baidu-site-verification',
            'pinterest' => 'p:domain_verify',
            'norton'    => 'norton-safeweb-site-verification',
        );
        $verify = (array) Suite\settings()['verify'];
        foreach ( $names as $key => $name ) {
            if ( ! empty( $verify[ $key ] ) ) {
                echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( (string) $verify[ $key ] ) . '" />' . "\n";
            }
        }
    }
}

/** WordPress's canonical (singular pages only) gives way to ours, which covers every kind of page. */
function take_over_canonical() {
    remove_action( 'wp_head', 'rel_canonical' );
}

/**
 * The saved text and WordPress's virtual robots.txt (a robots.txt file in the site root wins over both): a text with a
 * User-agent line replaces WordPress's rules (as Rank Math's robots.txt editor did), keeping WordPress's Sitemap line
 * when the text has none; other lines are added at the end.
 */
function robots_txt( $output, $public ) {
    $extra = trim( str_replace( "\r", '', (string) Suite\settings()['robots_txt'] ) );
    if ( '' === $extra || ! $public ) {
        return $output;
    }
    if ( ! preg_match( '/^\s*user-agent\s*:/im', $extra ) ) {
        return rtrim( (string) $output ) . "\n\n" . $extra . "\n";
    }
    if ( ! preg_match( '/^\s*sitemap\s*:/im', $extra ) && preg_match_all( '/^\s*sitemap\s*:.*$/im', (string) $output, $m ) ) {
        $extra .= "\n\n" . implode( "\n", array_map( 'trim', $m[0] ) );
    }
    return $extra . "\n";
}

/** Author and date archives turned off answer with a 301 to the home page, as in Rank Math and Yoast SEO. */
function archives_off() {
    $s = Suite\settings();
    if ( ( is_author() && ! empty( $s['author_disabled'] ) ) || ( is_date() && ! empty( $s['date_disabled'] ) ) ) {
        wp_safe_redirect( home_url( '/' ), 301 );
        exit;
    }
}

/** A %category% permalink uses the post's primary category, as with Rank Math and Yoast SEO. */
/**
 * Links to other sites in the content open in a new tab, as Rank Math's "Open external links in new window" did:
 * target="_blank" and rel noopener, added to the existing rel. A link with a target of its own, a link to this site
 * (with or without www) and a relative link are left alone.
 */
function external_new_tab( $content ) {
    if ( false === stripos( (string) $content, '<a' ) ) {
        return $content;
    }
    $home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    $home = 0 === strpos( $home, 'www.' ) ? substr( $home, 4 ) : $home;
    return preg_replace_callback(
        '#<a\s[^>]*>#i',
        static function ( $m ) use ( $home ) {
            $tag = $m[0];
            if ( preg_match( '#\starget\s*=#i', $tag ) || ! preg_match( '#\shref\s*=\s*(["\']?)(?:https?:)?//([^/"\'?\#:\s>]+)#i', $tag, $h ) ) {
                return $tag;
            }
            $host = strtolower( $h[2] );
            $host = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
            if ( $host === $home ) {
                return $tag;
            }
            if ( preg_match( '#\srel\s*=\s*(["\'])(.*?)\1#i', $tag, $r ) ) {
                $rel = in_array( 'noopener', preg_split( '/\s+/', strtolower( $r[2] ) ), true ) ? $r[2] : trim( $r[2] . ' noopener' );
                return str_replace( $r[0], ' target="_blank" rel=' . $r[1] . $rel . $r[1], $tag );
            }
            return substr( $tag, 0, -1 ) . ' target="_blank" rel="noopener">';
        },
        (string) $content
    ) ?? $content;
}

function primary_category_link( $category, $categories, $post ) {
    $id = $post ? Suite\primary_term( $post->ID, 'category' ) : 0;
    if ( $id ) {
        $term = get_term( $id, 'category' );
        if ( $term instanceof \WP_Term ) {
            return $term;
        }
    }
    return $category;
}

if ( '' === Suite\other_seo() ) {
    add_filter( 'pre_get_document_title', __NAMESPACE__ . '\document_title', 15 );
    add_filter( 'wp_title', __NAMESPACE__ . '\wp_title_filter', 15 );
    add_filter( 'wp_robots', __NAMESPACE__ . '\wp_robots', 20 );
    add_action( 'wp_head', __NAMESPACE__ . '\head', 1 );
    add_action( 'wp', __NAMESPACE__ . '\take_over_canonical' );
    add_filter( 'robots_txt', __NAMESPACE__ . '\robots_txt', 20, 2 );
    add_action( 'template_redirect', __NAMESPACE__ . '\archives_off', 1 );
    add_filter( 'post_link_category', __NAMESPACE__ . '\primary_category_link', 10, 3 );
    if ( ! empty( Suite\settings()['strip_category_base'] ) ) {
        require_once __DIR__ . '/includes/category-base.php';
    }
}
// Not tied to another SEO plugin being active: it only changes links in the content.
if ( ! empty( Suite\settings()['external_new_tab'] ) && ! is_admin() ) {
    add_filter( 'the_content', __NAMESPACE__ . '\external_new_tab', 90 );
}

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
    if ( '' === Suite\other_seo() ) {
        require_once __DIR__ . '/includes/editor.php';
    }
}
