<?php
/**
 * Social module: Open Graph and Twitter tags in <head>. Titles and descriptions come from the post's own social
 * fields, then from the meta module's title and description (also when that module is off), then from the excerpt.
 */

namespace Hiperlink\SEO\Social;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/seo.php';

const OPTION = 'hiperlink_seo_social';

function settings() {
    $saved = get_option( OPTION, array() );
    return array_replace(
        array(
            'site_name' => '',
            // The featured image shared at full size (Rank Math) instead of Yoast SEO's choice of size (share_size()).
            'image_full' => 0,
            'image'     => '',
            'image_w'   => 0,
            'image_h'   => 0,
            'facebook'  => '',
            'fb_app_id' => '',
            'twitter'   => '',
            'card'      => 'summary_large_image',
            'home_title'       => '',
            'home_description' => '',
            'first_page'       => 0,
            'archive_type'     => 'website',
        ),
        is_array( $saved ) ? $saved : array()
    );
}

/** The tags of the current request: list of array( attribute, name, content ). */
function tags() {
    list( $kind, $object ) = Suite\current();
    if ( 'other' === $kind ) {
        return array();
    }
    if ( '404' === $kind ) {
        // A shared broken link still shows the site's name, as Yoast SEO and Rank Math do.
        $title = Suite\title();
        return array(
            array( 'property', 'og:locale', og_locale() ),
            array( 'property', 'og:title', '' !== $title ? $title : Suite\plain( wp_get_document_title() ) ),
            array( 'property', 'og:site_name', Suite\site_name() ),
        );
    }
    $s     = settings();
    $post  = 'singular' === $kind ? $object : null;
    $term  = 'term' === $kind ? $object : null;
    $own   = static function ( $key ) use ( $post, $term ) {
        if ( $post ) {
            return Suite\value( 'post', $post->ID, $key );
        }
        return $term ? Suite\value( 'term', $term->term_id, $key ) : '';
    };
    // A static front page is shared as the page it is (its own social title, else its SEO title), as Yoast SEO does.
    $front = is_front_page() && ! $post;
    $title = $own( 'og_title' );
    if ( '' === $title && $front && '' !== $s['home_title'] ) {
        // Yoast SEO's home page title for social sharing (%sitename% by default), carried over by the import.
        $title = $s['home_title'];
    }
    if ( '' === $title ) {
        $title = Suite\title();
    }
    if ( '' === $title ) {
        $title = Suite\plain( wp_get_document_title() );
    } else {
        $title = Suite\render( $title, $object );
    }
    $description = $own( 'og_description' );
    if ( '' === $description && $front && '' !== $s['home_description'] ) {
        $description = $s['home_description'];
    }
    $description = '' !== $description ? Suite\render( $description, $object ) : Suite\description();
    if ( '' === $description && $post ) {
        // Without a meta description a shared post gets WordPress's own excerpt, as with Yoast SEO.
        $description = social_excerpt( $post );
    }
    $url = Suite\canonical();
    if ( 'search' === $kind ) {
        $url = get_search_link();
    } elseif ( ! empty( $s['first_page'] ) && Suite\page_number() > 1 && '' !== Suite\archive_base() ) {
        // A later page of an archive shared as its first page, as Yoast SEO does (Rank Math shares the page itself).
        $url = Suite\archive_base();
    } elseif ( '' === $url ) {
        $url = $post ? (string) get_permalink( $post ) : home_url( add_query_arg( array() ) );
    }
    // The posts page is a list, like the home page.
    $is_article = $post && ! is_front_page() && ! is_home();
    $tags       = array( array( 'property', 'og:locale', og_locale() ) );
    foreach ( alternate_locales( $kind, $object ) as $alternate ) {
        $tags[] = array( 'property', 'og:locale:alternate', $alternate );
    }
    $tags = array_merge(
        $tags,
        array(
            // After an import from Yoast SEO categories, tags and search are "article" too, as Yoast SEO printed them.
            array( 'property', 'og:type', $is_article || ( 'article' === $s['archive_type'] && in_array( $kind, array( 'term', 'search' ), true ) ) ? 'article' : 'website' ),
            array( 'property', 'og:title', $title ),
            array( 'property', 'og:description', $description ),
            array( 'property', 'og:url', $url ),
            array( 'property', 'og:site_name', Suite\site_name() ),
        )
    );
    // Dates and the section belong to articles: posts and other post types without parents, not pages.
    if ( $is_article && ! is_post_type_hierarchical( $post->post_type ) && 'attachment' !== $post->post_type ) {
        if ( '' !== $s['facebook'] ) {
            $tags[] = array( 'property', 'article:publisher', $s['facebook'] );
        }
        $section = Suite\var_value( 'primary_category', $post );
        if ( '' !== $section ) {
            $tags[] = array( 'property', 'article:section', $section );
        }
        $post_tags = 'post' === $post->post_type ? get_the_tags( $post ) : false;
        foreach ( is_array( $post_tags ) ? $post_tags : array() as $post_tag ) {
            $tags[] = array( 'property', 'article:tag', Suite\plain( $post_tag->name ) );
        }
        $tags[] = array( 'property', 'article:published_time', (string) get_post_time( 'c', true, $post ) );
    }
    // The date of the last change when the post or page was changed after it was published, as Yoast SEO prints it
    // (also for a static front page).
    if ( ( $is_article || ( $post && is_front_page() ) ) && 'attachment' !== $post->post_type && strtotime( (string) $post->post_modified_gmt ) > strtotime( (string) $post->post_date_gmt ) ) {
        $tags[] = array( 'property', 'article:modified_time', (string) get_post_modified_time( 'c', true, $post ) );
    }
    if ( '' !== $s['fb_app_id'] ) {
        $tags[] = array( 'property', 'fb:app_id', $s['fb_app_id'] );
    }
    $image = image( $own, $post );
    if ( $image ) {
        $tags[] = array( 'property', 'og:image', $image[0] );
        if ( 0 === strpos( $image[0], 'https://' ) ) {
            $tags[] = array( 'property', 'og:image:secure_url', $image[0] );
        }
        if ( $image[1] && $image[2] ) {
            $tags[] = array( 'property', 'og:image:width', (string) $image[1] );
            $tags[] = array( 'property', 'og:image:height', (string) $image[2] );
        }
        $type = wp_check_filetype( (string) wp_parse_url( $image[0], PHP_URL_PATH ) );
        if ( ! empty( $type['type'] ) ) {
            $tags[] = array( 'property', 'og:image:type', $type['type'] );
        }
        // The image's alt text, else the title of the post shared (the site's name for the default image), as Rank Math.
        $alt = (string) ( $image[3] ?? '' );
        if ( '' === $alt ) {
            $alt = $post && $image[0] !== settings()['image'] ? Suite\plain( get_the_title( $post ) ) : Suite\site_name();
        }
        $tags[] = array( 'property', 'og:image:alt', $alt );
    }
    $tags[] = array( 'name', 'twitter:card', $s['card'] );
    $twitter_title       = $own( 'twitter_title' );
    $twitter_description = $own( 'twitter_description' );
    $tags[]              = array( 'name', 'twitter:title', '' !== $twitter_title ? Suite\render( $twitter_title, $object ) : $title );
    if ( '' !== $twitter_description || '' !== $description ) {
        $tags[] = array( 'name', 'twitter:description', '' !== $twitter_description ? Suite\render( $twitter_description, $object ) : $description );
    }
    if ( '' !== $s['twitter'] ) {
        $tags[] = array( 'name', 'twitter:site', '@' . ltrim( $s['twitter'], '@' ) );
    }
    if ( $image ) {
        $tags[] = array( 'name', 'twitter:image', $image[0] );
    }
    // The lines X and Slack show under a shared link, as Yoast SEO prints them: author and reading time for articles,
    // the reading time alone for pages.
    if ( $is_article && 'attachment' !== $post->post_type ) {
        $minutes = reading_minutes( $post );
        $n       = 1;
        // "Written by" for posts only, as Yoast SEO prints it.
        $author  = 'post' === $post->post_type ? get_userdata( (int) $post->post_author ) : null;
        if ( $author ) {
            $tags[] = array( 'name', 'twitter:label1', __( 'Written by', 'hiperlink-seo' ) );
            $tags[] = array( 'name', 'twitter:data1', Suite\plain( $author->display_name ) );
            $n      = 2;
        }
        if ( $minutes > 0 ) {
            $tags[] = array( 'name', 'twitter:label' . $n, __( 'Est. reading time', 'hiperlink-seo' ) );
            /* translators: %s: number of minutes */
            $tags[] = array( 'name', 'twitter:data' . $n, sprintf( _n( '%s minute', '%s minutes', $minutes, 'hiperlink-seo' ), number_format_i18n( $minutes ) ) );
        }
    }
    return array_filter( (array) apply_filters( 'hiperlink_seo_social_tags', $tags, $kind, $object ), static function ( $tag ) {
        return is_array( $tag ) && isset( $tag[2] ) && '' !== (string) $tag[2];
    } );
}

/** The image: the post's own, its featured image, the first image in the content, then the default. */
function image( $own, $post ) {
    $url = $own( 'og_image' );
    if ( '' !== $url ) {
        $id = $post ? (int) Suite\value( 'post', $post->ID, 'og_image_id' ) : 0;
        if ( $id ) {
            $src = wp_get_attachment_image_src( $id, 'full' );
            if ( is_array( $src ) && $src[0] === $url ) {
                return array( $url, (int) $src[1], (int) $src[2] );
            }
        }
        return array( $url, 0, 0 );
    }
    if ( $post ) {
        $image = Suite\post_image( $post );
        if ( $image ) {
            return empty( settings()['image_full'] ) ? share_size( $post, $image ) : $image;
        }
        // A static front page shares the site's default image before an image of its content, as Rank Math does
        // (the first image of a home page is often an illustration, not the site's picture; hiperlink.digital).
        $image = is_front_page() && '' !== settings()['image'] ? array() : Suite\content_image( $post );
        if ( $image ) {
            return $image;
        }
    }
    $s = settings();
    return '' !== $s['image'] ? array( $s['image'], (int) $s['image_w'], (int) $s['image_h'] ) : array();
}

/**
 * The featured image in the size Yoast SEO shares (Image_Helper::get_best_attachment_variation()): the first of full,
 * large and medium_large that is 200 to 2000 pixels on each side and at most 2 MB, else the full image. A large upload
 * (a 2560 pixel "-scaled" copy) is then shared as "large" (visitprimosten.com: 830 x 1024).
 */
function share_size( $post, array $image ) {
    $id   = 'attachment' === $post->post_type ? (int) $post->ID : (int) get_post_thumbnail_id( $post );
    $meta = $id ? wp_get_attachment_metadata( $id ) : false;
    foreach ( array( 'full', 'large', 'medium_large' ) as $size ) {
        $src = wp_get_attachment_image_src( $id, $size );
        if ( ! is_array( $src ) || empty( $src[0] ) || ( 'full' !== $size && empty( $src[3] ) ) ) {
            continue;
        }
        $bytes = (int) ( 'full' === $size ? ( $meta['filesize'] ?? 0 ) : ( $meta['sizes'][ $size ]['filesize'] ?? 0 ) );
        if ( $src[1] >= 200 && $src[2] >= 200 && $src[1] <= 2000 && $src[2] <= 2000 && $bytes <= 2 * MB_IN_BYTES ) {
            return array( (string) $src[0], (int) $src[1], (int) $src[2], $image[3] ?? '' );
        }
    }
    return $image;
}

function head() {
    foreach ( tags() as $tag ) {
        $is_url = in_array( $tag[1], array( 'og:url', 'og:image', 'og:image:secure_url', 'twitter:image', 'article:publisher' ), true );
        echo '<meta ' . ( 'name' === $tag[0] ? 'name' : 'property' ) . '="' . esc_attr( $tag[1] ) . '" content="' . ( $is_url ? esc_url( $tag[2] ) : esc_attr( $tag[2] ) ) . '" />' . "\n";
    }
}

if ( '' === Suite\other_seo() ) {
    add_action( 'wp_head', __NAMESPACE__ . '\head', 5 );
}

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
    if ( '' === Suite\other_seo() ) {
        require_once dirname( __DIR__ ) . '/meta/includes/editor.php';
    }
}

/**
 * og:locale in Facebook's form (hr_HR): WordPress's locale, and for a language without a region (hr, de) the usual
 * one, as Rank Math and Yoast SEO do.
 */
function og_locale( $locale = null ) {
    $locale = str_replace( '-', '_', (string) ( null === $locale ? get_locale() : $locale ) );
    if ( false !== strpos( $locale, '_' ) ) {
        return $locale;
    }
    $regions = array(
        'en' => 'en_US',
        'sr' => 'sr_RS',
        'sl' => 'sl_SI',
        'bs' => 'bs_BA',
        'cs' => 'cs_CZ',
        'da' => 'da_DK',
        'el' => 'el_GR',
        'et' => 'et_EE',
        'ja' => 'ja_JP',
        'ko' => 'ko_KR',
        'uk' => 'uk_UA',
        'sq' => 'sq_AL',
        'vi' => 'vi_VN',
        'zh' => 'zh_CN',
    );
    $lang = strtolower( $locale );
    return $regions[ $lang ] ?? $lang . '_' . strtoupper( $lang );
}

/**
 * With Polylang: the locales of the page's published translations (og:locale:alternate), as Rank Math and Yoast SEO
 * print them; on the home page and archives without translations, the other languages of the site.
 */
function alternate_locales( $kind, $object ) {
    if ( ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_current_language' ) ) {
        return array();
    }
    $current = (string) pll_current_language( 'locale' );
    $locales = array();
    if ( 'singular' === $kind && function_exists( 'pll_get_post_translations' ) ) {
        foreach ( (array) pll_get_post_translations( $object->ID ) as $id ) {
            if ( (int) $id !== (int) $object->ID && 'publish' === get_post_status( (int) $id ) && function_exists( 'pll_get_post_language' ) ) {
                $locales[] = (string) pll_get_post_language( (int) $id, 'locale' );
            }
        }
    } elseif ( 'term' === $kind && function_exists( 'pll_get_term_translations' ) ) {
        foreach ( (array) pll_get_term_translations( $object->term_id ) as $id ) {
            if ( (int) $id !== (int) $object->term_id && function_exists( 'pll_get_term_language' ) ) {
                $locales[] = (string) pll_get_term_language( (int) $id, 'locale' );
            }
        }
    } elseif ( in_array( $kind, array( 'front', 'search' ), true ) ) {
        $locales = (array) pll_languages_list( array( 'fields' => 'locale' ) );
    }
    $out = array();
    foreach ( array_unique( array_filter( $locales ) ) as $locale ) {
        if ( $locale !== $current ) {
            $out[] = og_locale( $locale );
        }
    }
    return $out;
}

/**
 * Reading time in whole minutes, as Yoast SEO prints it: the minutes Yoast SEO counted in the editor (imported), else
 * its own estimate, str_word_count() of the text without tags at 200 words a minute, rounded. 0 prints no label.
 */
function reading_minutes( $post ) {
    $stored = (int) Suite\value( 'post', $post->ID, 'reading' );
    if ( $stored > 0 ) {
        return $stored;
    }
    $words = str_word_count( wp_strip_all_tags( (string) $post->post_content ) );
    return (int) round( $words / max( 1, (int) apply_filters( 'hiperlink_seo_words_per_minute', 200 ) ) );
}

/**
 * The description of a shared post without a meta description: its own excerpt, else WordPress's automatic one (55
 * words and " […]", with the theme's excerpt_length and excerpt_more filters), as Yoast SEO shares it.
 */
function social_excerpt( $post ) {
    if ( '' !== trim( (string) $post->post_excerpt ) ) {
        return Suite\plain( $post->post_excerpt );
    }
    $text = wp_strip_all_tags( excerpt_remove_blocks( strip_shortcodes( (string) $post->post_content ) ) );
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own excerpt filters.
    $more = (string) apply_filters( 'excerpt_more', ' [&hellip;]' );
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own excerpt filters.
    return Suite\plain( wp_trim_words( $text, (int) apply_filters( 'excerpt_length', 55 ), ( ' ' === substr( $more, 0, 1 ) ? ' ' : '' ) . wp_strip_all_tags( $more ) ) );
}
