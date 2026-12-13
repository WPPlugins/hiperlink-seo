<?php
/**
 * Schema module: one JSON-LD @graph in <head> with WebSite, Organization or Person, WebPage (or CollectionPage,
 * SearchResultsPage, ProfilePage), an article type for posts and BreadcrumbList. Pieces refer to each other by @id.
 * The hiperlink_seo_schema_graph filter changes or empties the graph (a theme that prints its own, say).
 */

namespace Hiperlink\SEO\Schema;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/trail.php';

const OPTION = 'hiperlink_seo_schema';

function settings() {
    $saved = get_option( OPTION, array() );
    return array_replace(
        array(
            'type'     => 'Organization',
            'name'     => '',
            'logo'     => '',
            'logo_w'   => 0,
            'logo_h'   => 0,
            'same_as'  => '',
            'articles' => array( 'post' => 'Article' ),
            'search'   => 1,
            'crumbs'        => 1,
            'home_crumb'    => 0,
            'archive_image' => 0,
            'video'         => 1,
        ),
        is_array( $saved ) ? $saved : array()
    );
}

/** Article types a post type can have ('' for none). */
function article_types() {
    return array( '', 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );
}

/** The current language as a BCP 47 code (hr, en-US). */
function language() {
    return str_replace( '_', '-', get_bloginfo( 'language' ) ? get_bloginfo( 'language' ) : get_locale() );
}

function home() {
    return home_url( '/' );
}

/** The graph of the current request (empty on the "not found" page). */
function graph() {
    list( $kind, $object ) = Suite\current();
    if ( 'other' === $kind ) {
        return array();
    }
    $s        = settings();
    $home     = home();
    $graph    = array();
    $is_person = 'Person' === $s['type'];
    // No owner (type ''): no Organization or Person and no publisher, as Yoast SEO prints none for a person without a
    // user or a company without a name (Looka, 5 Dec 2026).
    $no_owner  = '' === $s['type'];
    $owner_id = $home . ( $is_person ? '#person' : '#organization' );
    $name     = '' !== $s['name'] ? (string) $s['name'] : Suite\plain( get_bloginfo( 'name' ) );
    $owner    = array(
        '@type' => $is_person ? 'Person' : 'Organization',
        '@id'   => $owner_id,
        'name'  => $name,
        'url'   => $home,
    );
    $logo_url = (string) $s['logo'];
    $logo_w   = (int) $s['logo_w'];
    $logo_h   = (int) $s['logo_h'];
    if ( '' === $logo_url && ! $is_person ) {
        // Without a logo of its own the organization has the site's logo (Site Identity or the theme's), as in Yoast SEO.
        $site_logo = (int) get_option( 'site_logo' ); // wporg-ok: prefix WordPress core option (the Site Logo block), read only.
        $site_logo = Suite\attachment_image( $site_logo ? $site_logo : (int) get_theme_mod( 'custom_logo' ) );
        if ( $site_logo ) {
            list( $logo_url, $logo_w, $logo_h ) = $site_logo;
        }
    }
    if ( '' !== $logo_url ) {
        $logo = array(
            '@type'      => 'ImageObject',
            '@id'        => $home . '#logo',
            'url'        => $logo_url,
            'contentUrl' => $logo_url,
            'caption'    => $name,
        );
        if ( $logo_w && $logo_h ) {
            $logo['width']  = $logo_w;
            $logo['height'] = $logo_h;
        }
        $owner[ $is_person ? 'image' : 'logo' ] = $logo;
    }
    $same = same_as();
    if ( $same ) {
        $owner['sameAs'] = $same;
    }
    if ( ! $no_owner ) {
        $graph[] = $owner;
    }
    $website = array(
        '@type'      => 'WebSite',
        '@id'        => $home . '#website',
        'url'        => $home,
        'name'       => Suite\site_name(),
        'publisher'  => array( '@id' => $owner_id ),
        'inLanguage' => language(),
    );
    if ( $no_owner ) {
        unset( $website['publisher'] );
    }
    $tagline = Suite\plain( get_bloginfo( 'description' ) );
    if ( '' !== $tagline ) {
        $website['description'] = $tagline;
    }
    if ( $s['search'] ) {
        $website['potentialAction'] = array(
            '@type'       => 'SearchAction',
            'target'      => array(
                '@type'       => 'EntryPoint',
                'urlTemplate' => add_query_arg( 's', '{search_term_string}', $home ),
            ),
            'query-input' => 'required name=search_term_string',
        );
    }
    $graph[] = $website;
    // The "not found" page: the site and its owner only, as Yoast SEO and Rank Math print it.
    if ( '404' === $kind ) {
        return (array) apply_filters( 'hiperlink_seo_schema_graph', $graph, $kind, $object );
    }

    $url = Suite\canonical();
    if ( '' === $url ) {
        $url = 'singular' === $kind ? (string) get_permalink( $object ) : ( 'search' === $kind ? get_search_link() : $home );
    }
    $page_types = array(
        'front'             => 'CollectionPage',
        'term'              => 'CollectionPage',
        'date'              => 'CollectionPage',
        'post_type_archive' => 'CollectionPage',
        'author'            => 'ProfilePage',
        'search'            => 'SearchResultsPage',
        'singular'          => 'WebPage',
    );
    $title    = Suite\title();
    $webpage  = array(
        // Search results are also a CollectionPage in Yoast SEO's graph (kept after an import from it).
        // The posts page (a static front page with the latest posts on another page) lists posts, like the home page.
        '@type'      => 'search' === $kind && ! empty( $s['archive_image'] ) ? array( 'CollectionPage', 'SearchResultsPage' ) : ( is_home() ? 'CollectionPage' : ( $page_types[ $kind ] ?? 'WebPage' ) ),
        '@id'        => $url . '#webpage',
        'url'        => $url,
        'name'       => '' !== $title ? $title : Suite\plain( wp_get_document_title() ),
        'isPartOf'   => array( '@id' => $home . '#website' ),
        'inLanguage' => language(),
    );
    if ( is_front_page() && ! $no_owner ) {
        $webpage['about'] = array( '@id' => $owner_id );
    }
    $description = Suite\description();
    if ( '' !== $description ) {
        $webpage['description'] = $description;
    }
    $image = array();
    if ( 'singular' === $kind ) {
        $webpage['datePublished'] = (string) get_post_time( 'c', true, $object );
        $webpage['dateModified']  = (string) get_post_modified_time( 'c', true, $object );
        $image                    = Suite\post_image( $object );
        if ( ! $image ) {
            // Without a featured image the first image of the content, as Yoast SEO describes the page.
            $image = Suite\content_image( $object );
        }
    } elseif ( ! empty( $s['archive_image'] ) && in_array( $kind, array( 'term', 'search' ), true ) ) {
        // The image of a category, tag or search: the featured image of the first post listed, as Yoast SEO describes it.
        foreach ( array_slice( (array) ( $GLOBALS['wp_query']->posts ?? array() ), 0, 1 ) as $listed ) {
            $image = $listed instanceof \WP_Post ? Suite\post_image( $listed ) : array();
            if ( $image ) {
                break;
            }
        }
    }
    if ( $image ) {
        $node = array(
            '@type'      => 'ImageObject',
            '@id'        => $url . '#primaryimage',
            'url'        => $image[0],
            'contentUrl' => $image[0],
        );
        if ( $image[1] > 0 && $image[2] > 0 ) {
            // An image outside the media library has no known size.
            $node['width']  = $image[1];
            $node['height'] = $image[2];
        }
        $graph[]                       = $node;
        $webpage['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
    }
    $crumbs = Suite\trail();
    // A trail of the home page alone (one item) only when chosen: Yoast SEO prints it, Rank Math does not.
    // Off after an import from Rank Math with its breadcrumbs off: Rank Math then has no BreadcrumbList either.
    $crumb_list = ! empty( $s['crumbs'] ) && ( count( $crumbs ) > 1 || ( $crumbs && ! empty( $s['home_crumb'] ) ) );
    if ( $crumb_list ) {
        $webpage['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
    }
    $article_type = 'singular' === $kind && ! is_front_page() && ! is_home() ? (string) ( $s['articles'][ $object->post_type ] ?? '' ) : '';
    $has_article  = '' !== $article_type && in_array( $article_type, article_types(), true );
    $video_nodes  = 'singular' === $kind && ! empty( $s['video'] ) ? video_nodes( $object, $url, '' !== $description ? $description : $webpage['name'] ) : array();
    $video_refs   = array();
    foreach ( $video_nodes as $node ) {
        $video_refs[] = array( '@id' => $node['@id'] );
    }
    if ( $video_refs && ! $has_article ) {
        $webpage['video'] = $video_refs;
    }
    $graph[] = $webpage;

    if ( $has_article ) {
        $author  = get_userdata( (int) $object->post_author );
        $article = array(
            '@type'            => $article_type,
            '@id'              => $url . '#article',
            'headline'         => mb_substr( Suite\plain( get_the_title( $object ) ), 0, 110 ),
            'datePublished'    => (string) get_post_time( 'c', true, $object ),
            'dateModified'     => (string) get_post_modified_time( 'c', true, $object ),
            'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
            'isPartOf'         => array( '@id' => $url . '#webpage' ),
            'publisher'        => array( '@id' => $owner_id ),
            'inLanguage'       => language(),
        );
        if ( $no_owner ) {
            unset( $article['publisher'] );
        }
        if ( $author ) {
            $person_id         = $home . '#/schema/person/' . md5( (string) $author->user_login );
            $article['author'] = array(
                '@id'  => $person_id,
                'name' => Suite\plain( $author->display_name ),
            );
            $person            = array(
                '@type' => 'Person',
                '@id'   => $person_id,
                'name'  => Suite\plain( $author->display_name ),
                'url'   => get_author_posts_url( $author->ID ),
            );
            $bio               = Suite\plain( (string) get_the_author_meta( 'description', $author->ID ) );
            if ( '' !== $bio ) {
                $person['description'] = $bio;
            }
            if ( ! empty( $author->user_url ) ) {
                $person['sameAs'] = array( esc_url_raw( $author->user_url ) );
            }
        }
        if ( '' !== $description ) {
            $article['description'] = $description;
        }
        if ( $image ) {
            $article['image'] = array( '@id' => $url . '#primaryimage' );
        }
        $section = Suite\var_value( 'primary_category', $object );
        if ( '' !== $section ) {
            $article['articleSection'] = $section;
        }
        if ( $video_refs ) {
            $article['video'] = $video_refs;
        }
        $graph[] = $article;
        if ( isset( $person ) ) {
            $graph[] = $person;
        }
    }
    foreach ( $video_nodes as $node ) {
        $graph[] = $node;
    }

    if ( $crumb_list ) {
        $items = array();
        foreach ( array_values( $crumbs ) as $i => $crumb ) {
            $item = array(
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => $crumb[0],
            );
            if ( '' !== $crumb[1] ) {
                $item['item'] = $crumb[1];
            }
            $items[] = $item;
        }
        $graph[] = array(
            '@type'           => 'BreadcrumbList',
            '@id'             => $url . '#breadcrumb',
            'itemListElement' => $items,
        );
    }
    return (array) apply_filters( 'hiperlink_seo_schema_graph', $graph, $kind, $object );
}

/**
 * IDs of the YouTube videos embedded in a post, in order, at most three: an iframe, an embed block, the [embed]
 * shortcode or an address alone on its line (WordPress embeds it). A plain link to a video is not an embedded video.
 */
function youtube_ids( $content ) {
    $content = (string) $content;
    if ( false === stripos( $content, 'youtu' ) ) {
        return array();
    }
    $found = array();
    $sources = array(
        '#<iframe\s[^>]*\bsrc\s*=\s*["\']([^"\']+)#i',
        '#<!--\s*wp:(?:core-)?embed(?:/youtube)?\s+\{[^}]*?"url"\s*:\s*"([^"]+)"#i',
        '#\[embed[^\]]*\]\s*([^\[\s]+)\s*\[/embed\]#i',
        '#(?:^|<p>)[ \t]*(https?://[^\s<>"]+)[ \t]*(?:</p>|$)#im',
    );
    foreach ( $sources as $pattern ) {
        if ( preg_match_all( $pattern, $content, $m, PREG_OFFSET_CAPTURE ) ) {
            foreach ( $m[1] as $hit ) {
                $found[ $hit[1] ] = str_replace( '\/', '/', $hit[0] );
            }
        }
    }
    ksort( $found );
    $ids = array();
    foreach ( $found as $address ) {
        if ( preg_match( '#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^"\'\s<>\#]*?&(?:amp;)?)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#i', $address, $id ) ) {
            $ids[] = $id[1];
        }
    }
    return array_slice( array_values( array_unique( $ids ) ), 0, 3 );
}

/**
 * VideoObject nodes for the YouTube videos of a post. Everything comes from the post and the video ID (YouTube's
 * thumbnail address follows from it), so the page makes no request to YouTube. A post behind a password has none.
 */
function video_nodes( $post, $url, $description ) {
    if ( ! $post instanceof \WP_Post || '' !== (string) $post->post_password ) {
        return array();
    }
    $nodes = array();
    $title = Suite\plain( get_the_title( $post ) );
    $ids   = youtube_ids( $post->post_content );
    foreach ( $ids as $i => $id ) {
        $nodes[] = array(
            '@type'        => 'VideoObject',
            '@id'          => $url . '#video' . ( $i ? '-' . ( $i + 1 ) : '' ),
            'name'         => count( $ids ) > 1 ? sprintf( '%s (%d)', $title, $i + 1 ) : $title,
            'description'  => (string) $description,
            'thumbnailUrl' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
            'uploadDate'   => (string) get_post_time( 'c', true, $post ),
            'embedUrl'     => 'https://www.youtube.com/embed/' . $id,
            'isPartOf'     => array( '@id' => $url . '#webpage' ),
        );
    }
    return (array) apply_filters( 'hiperlink_seo_schema_videos', $nodes, $post );
}

/** Profiles of the organisation or person: the saved lines, then the Facebook page and X account of the social module. */
function same_as() {
    $list = array();
    foreach ( preg_split( '/\s+/', (string) settings()['same_as'] ) as $line ) {
        $line = esc_url_raw( trim( $line ) );
        if ( '' !== $line ) {
            $list[] = $line;
        }
    }
    $social = get_option( 'hiperlink_seo_social', array() );
    if ( is_array( $social ) ) {
        if ( ! empty( $social['facebook'] ) ) {
            $list[] = (string) $social['facebook'];
        }
        if ( ! empty( $social['twitter'] ) ) {
            $list[] = 'https://x.com/' . ltrim( (string) $social['twitter'], '@' );
        }
    }
    return array_values( array_unique( $list ) );
}

function head() {
    $graph = graph();
    if ( ! $graph ) {
        return;
    }
    $json = wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array_values( $graph ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    if ( $json ) {
        // The JSON is safe inside <script>: wp_json_encode escapes "<" only with JSON_HEX_TAG, so "</" is broken up here
        // ("<\/" is the same string in JSON). WordPress prints the tag.
        wp_print_inline_script_tag( str_replace( '</', '<\/', $json ), array( 'type' => 'application/ld+json' ) );
    }
}

if ( '' === Suite\other_seo() ) {
    /*
     * Themes and plugins that print their own schema when no SEO plugin is active (they check RANK_MATH_VERSION or
     * WPSEO_VERSION) can check this constant too, so a page never gets two Article blocks.
     */
    if ( ! defined( 'HIPERLINK_SEO_SCHEMA' ) ) {
        define( 'HIPERLINK_SEO_SCHEMA', true );
    }
    add_action( 'wp_head', __NAMESPACE__ . '\head', 6 );
}

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
