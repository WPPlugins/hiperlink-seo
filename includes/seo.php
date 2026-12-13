<?php
/**
 * The SEO suite's shared core (modules meta, social, schema, sitemaps, breadcrumbs and seo-import): the stored values of
 * posts and terms, the settings of the meta module, template variables, and the title, description, robots and
 * canonical of the current request. Loaded by those modules only.
 */

namespace Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

const META_OPTION = 'hiperlink_seo_meta';
const PREFIX      = '_hiperlink_seo_';

/** The fields a post or term can have, saved as post or term meta PREFIX . key. */
function fields() {
    return array( 'title', 'description', 'focus', 'robots', 'canonical', 'og_title', 'og_description', 'og_image', 'og_image_id', 'twitter_title', 'twitter_description', 'breadcrumb' );
}

/** A stored value of a post ('post') or term ('term'); '' when there is none. Post meta of queried posts is cached. */
function value( $type, $id, $key ) {
    $id = (int) $id;
    if ( $id <= 0 ) {
        return '';
    }
    $value = 'term' === $type ? get_term_meta( $id, PREFIX . $key, true ) : get_post_meta( $id, PREFIX . $key, true );
    return is_scalar( $value ) ? trim( (string) $value ) : '';
}

/** The primary term of a post in a taxonomy (0 when none is chosen or it is no longer one of the post's terms). */
function primary_term( $post_id, $taxonomy = 'category' ) {
    $id = (int) get_post_meta( (int) $post_id, PREFIX . 'primary_' . $taxonomy, true );
    if ( $id <= 0 ) {
        return 0;
    }
    // No primary term while the post type's primary taxonomy is off (Rank Math's "Primary Taxonomy: None", imported as
    // "0"): the permalink and the trail then use the category WordPress picks, as Rank Math does (bigfoto.com).
    $crumbs = get_option( 'hiperlink_seo_breadcrumbs' );
    $chosen = is_array( $crumbs ) && isset( $crumbs['taxonomy'][ (string) get_post_type( (int) $post_id ) ] ) ? (string) $crumbs['taxonomy'][ (string) get_post_type( (int) $post_id ) ] : '';
    if ( in_array( $chosen, array( '0', 'off' ), true ) ) {
        return 0;
    }
    $terms = get_the_terms( (int) $post_id, $taxonomy );
    if ( is_array( $terms ) ) {
        foreach ( $terms as $term ) {
            if ( (int) $term->term_id === $id ) {
                return $id;
            }
        }
    }
    return 0;
}

/**
 * Another SEO plugin whose output ours would duplicate, by name; '' when none is active. Read from the active plugins
 * (both options are autoloaded), because this plugin loads before most of them.
 */
function other_seo( $fresh = false ) {
    static $name = null;
    if ( null !== $name && ! $fresh ) {
        return $name;
    }
    $plugins = array(
        'wordpress-seo/wp-seo.php'                     => 'Yoast SEO',
        'wordpress-seo-premium/wp-seo-premium.php'     => 'Yoast SEO Premium',
        'seo-by-rank-math/rank-math.php'               => 'Rank Math',
        'all-in-one-seo-pack/all_in_one_seo_pack.php'  => 'All in One SEO',
        'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO',
        'wp-seopress/seopress.php'                     => 'SEOPress',
        'autodescription/autodescription.php'          => 'The SEO Framework',
        'slim-seo/slim-seo.php'                        => 'Slim SEO',
        'squirrly-seo/squirrly.php'                    => 'Squirrly SEO',
    );
    $active = (array) get_option( 'active_plugins', array() );
    if ( is_multisite() ) {
        $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
    }
    $name = '';
    // Only a plugin that is still installed: a stale entry of a deleted one stays in the list (kakosepise.mojblog.hr).
    // The plugins folder is the one this plugin is in.
    $folder = dirname( __DIR__, 2 );
    foreach ( $plugins as $file => $label ) {
        if ( in_array( $file, $active, true ) && is_file( $folder . '/' . $file ) ) {
            $name = $label;
            break;
        }
    }
    $name = (string) apply_filters( 'hiperlink_seo_other_seo_plugin', $name );
    return $name;
}

/* Settings of the meta module. */

/** The meta module's settings with defaults for whatever is not saved. */
function settings() {
    $saved = get_option( META_OPTION, array() );
    return array_replace( defaults(), is_array( $saved ) ? $saved : array() );
}

function defaults() {
    return array(
        'sep'                 => '-',
        'home_title'          => '%sitename% %page% %sep% %sitedesc%',
        'home_description'    => '',
        'pt'                  => array(),
        'tax'                 => array(),
        'author_title'        => '%name% %page% %sep% %sitename%',
        'author_description'  => '%user_description%',
        'author_noindex'      => 0,
        'author_disabled'     => 0,
        'date_title'          => '%archive_title% %page% %sep% %sitename%',
        'date_noindex'        => 0,
        'date_disabled'       => 0,
        'search_title'        => '%search_query% %page% %sep% %sitename%',
        'notfound_title'      => '',
        'noindex_empty_terms' => 0,
        'noindex_paged'       => 0,
        // Thin pages: each rule hides pages with little of their own from search engines; all off until chosen.
        'thin_terms'          => 0,
        'thin_terms_min'      => 2,
        'thin_author'         => 0,
        'thin_attachments'    => 0,
        'thin_posts'          => 0,
        'thin_words_min'      => 50,
        'external_new_tab'    => 0,
        'strip_category_base' => 0,
        // %excerpt% without a written excerpt: 0 = the start of the whole text (Yoast SEO), 1 = the first paragraph (Rank Math).
        'excerpt_paragraph'   => 0,
        'verify'              => array(),
        'robots_txt'          => '',
    );
}

/** A setting of a post type: title, description, noindex, archive_title, archive_description. */
function pt_setting( $post_type, $key ) {
    $all = settings()['pt'];
    $own = is_array( $all ) && isset( $all[ $post_type ] ) && is_array( $all[ $post_type ] ) ? $all[ $post_type ] : array();
    if ( array_key_exists( $key, $own ) ) {
        return $own[ $key ];
    }
    $defaults = array(
        'title'               => '%title% %page% %sep% %sitename%',
        'description'         => '%excerpt%',
        'noindex'             => 'attachment' === $post_type ? 1 : 0,
        'archive_title'       => '%pt_plural% %page% %sep% %sitename%',
        'archive_description' => '',
    );
    return $defaults[ $key ] ?? '';
}

/** A setting of a taxonomy: title, description, noindex. post_format archives are noindex by default. */
function tax_setting( $taxonomy, $key ) {
    $all = settings()['tax'];
    $own = is_array( $all ) && isset( $all[ $taxonomy ] ) && is_array( $all[ $taxonomy ] ) ? $all[ $taxonomy ] : array();
    if ( array_key_exists( $key, $own ) ) {
        return $own[ $key ];
    }
    $defaults = array(
        'title'       => '%term% %page% %sep% %sitename%',
        'description' => '%term_description%',
        'noindex'     => 'post_format' === $taxonomy ? 1 : 0,
    );
    return $defaults[ $key ] ?? '';
}

/*
 * Thin pages (Titles and meta > Thin pages): pages with little of their own, hidden from search engines by a rule each.
 * A page's own robots "index" still wins, and the front page and the posts page are pages, which no rule touches.
 */

/** The fewest posts a term needs to be indexed: from "Terms with few posts", else 1 with "Empty archives", else 0. */
function term_min_posts() {
    $s = settings();
    if ( ! empty( $s['thin_terms'] ) ) {
        return max( 1, (int) $s['thin_terms_min'] );
    }
    return empty( $s['noindex_empty_terms'] ) ? 0 : 1;
}

/** Whether a term has fewer posts than term_min_posts(). */
function thin_term( $term ) {
    return (int) $term->count < term_min_posts();
}

/** Whether a term is hidden by the settings: its taxonomy is, or it is thin. */
function term_default_noindex( $term ) {
    return (bool) tax_setting( $term->taxonomy, 'noindex' ) || thin_term( $term );
}

/** Whether a post is hidden by the settings: its post type is, or it is thin. */
function post_default_noindex( $post ) {
    return (bool) pt_setting( $post->post_type, 'noindex' ) || thin_post( $post );
}

/** Whether posts on the site have one author at most, so the author archive repeats the list of posts. */
function single_author() {
    static $single = null;
    if ( null === $single ) {
        $single = count( get_users( array( 'has_published_posts' => array( 'post' ), 'number' => 2, 'fields' => 'ID' ) ) ) <= 1;
    }
    return $single;
}

/** Whether author archives are hidden: "Hide from search engines", or the single-author rule on such a site. */
function author_noindex() {
    $s = settings();
    return ! empty( $s['author_noindex'] ) || ( ! empty( $s['thin_author'] ) && single_author() );
}

/** Words of visible text in a post: runs of letters and digits, without markup and shortcodes. */
function word_count( $post ) {
    return (int) preg_match_all( '/[\p{L}\p{N}]+/u', plain( (string) $post->post_content ) );
}

/** The fewest words a post needs under "Posts with little text". */
function words_min() {
    return max( 1, (int) settings()['thin_words_min'] );
}

/** Whether a post is thin: an attachment page under its rule, or a post (not a page or product) with too few words. */
function thin_post( $post ) {
    $s = settings();
    if ( 'attachment' === $post->post_type ) {
        return ! empty( $s['thin_attachments'] );
    }
    return 'post' === $post->post_type && ! empty( $s['thin_posts'] ) && word_count( $post ) < words_min();
}

/**
 * IDs of published posts with fewer than words_min() words, for the sitemap and the count on the settings screen. Read
 * 200 at a time (a post over 20,000 characters is not short) and kept for twelve hours, until a post is saved.
 */
function short_posts() {
    $key = 'hiperlink_seo_short_posts_' . words_min();
    $ids = get_transient( $key );
    if ( is_array( $ids ) ) {
        return $ids;
    }
    global $wpdb;
    $ids  = array();
    $last = 0;
    do {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read in batches and cached in a transient just below.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND ID > %d AND CHAR_LENGTH(post_content) < 20000 ORDER BY ID LIMIT 200", $last ) );
        foreach ( $rows as $row ) {
            $last = (int) $row->ID;
            if ( word_count( $row ) < words_min() ) {
                $ids[] = $last;
            }
        }
    } while ( 200 === count( $rows ) );
    set_transient( $key, $ids, 12 * HOUR_IN_SECONDS );
    return $ids;
}

/** The list of short posts is made again after a post is saved. */
function forget_short_posts() {
    delete_transient( 'hiperlink_seo_short_posts_' . words_min() );
}
add_action( 'save_post_post', __NAMESPACE__ . '\forget_short_posts' );

/* Template variables: %title%, %sep%, %sitename% … (Rank Math's names; Yoast's %%var%% are converted on import). */

/**
 * What the current request shows: array( kind, object ). Kinds: front (latest posts on the front page), singular,
 * term, author, date, post_type_archive, search, 404, other. A static front page and the posts page are singular.
 */
function current() {
    if ( is_404() ) {
        return array( '404', null );
    }
    if ( is_search() ) {
        return array( 'search', null );
    }
    if ( is_front_page() && is_home() ) {
        return array( 'front', null );
    }
    if ( is_home() ) {
        $page = (int) get_option( 'page_for_posts' );
        return $page ? array( 'singular', get_post( $page ) ) : array( 'front', null );
    }
    if ( is_singular() ) {
        return array( 'singular', get_queried_object() );
    }
    if ( is_category() || is_tag() || is_tax() ) {
        $term = get_queried_object();
        return $term instanceof \WP_Term ? array( 'term', $term ) : array( 'other', null );
    }
    if ( is_author() ) {
        $user = get_queried_object();
        return $user instanceof \WP_User ? array( 'author', $user ) : array( 'other', null );
    }
    if ( is_date() ) {
        return array( 'date', null );
    }
    if ( is_post_type_archive() ) {
        $type = get_queried_object();
        return $type instanceof \WP_Post_Type ? array( 'post_type_archive', $type ) : array( 'other', null );
    }
    return array( 'other', null );
}

/** The page number of a paged archive or of a post split with <!--nextpage--> (1 on the first page). */
function page_number() {
    $paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
    return max( 1, $paged );
}

/** How many pages the current archive or split post has. */
function page_count() {
    global $wp_query, $numpages;
    if ( is_singular() ) {
        return max( 1, (int) $numpages, substr_count( (string) get_post_field( 'post_content', get_queried_object_id() ), '<!--nextpage-->' ) + 1 );
    }
    return max( 1, isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 1 );
}

/** Plain text, one line. */
function plain( $text ) {
    $text = wp_strip_all_tags( strip_shortcodes( (string) $text ), true );
    $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * The site's name for sharing and for the WebSite in the structured data: the Social module's own name (Rank Math's
 * "Website Name" after an import), else the site title.
 */
function site_name() {
    $social = get_option( 'hiperlink_seo_social' );
    $name   = is_array( $social ) ? plain( (string) ( $social['site_name'] ?? '' ) ) : '';
    return '' !== $name ? $name : plain( get_bloginfo( 'name' ) );
}

/** Text cut at a word boundary to at most $max characters. */
function shorten( $text, $max = 160 ) {
    $text = plain( $text );
    if ( mb_strlen( $text ) <= $max ) {
        return $text;
    }
    $cut   = mb_substr( $text, 0, $max );
    // As Rank Math: the last space before the cut, not counting a space the cut ends on.
    $space = mb_strrpos( rtrim( $cut ), ' ' );
    return rtrim( false !== $space && $space > $max * 0.6 ? mb_substr( $cut, 0, $space ) : $cut, " \t,;:-–—" );
}

/** Excerpt of a post: its own excerpt, or the start of the content. */
function excerpt( $post, $max = 160 ) {
    $post = get_post( $post );
    if ( ! $post ) {
        return '';
    }
    if ( empty( settings()['excerpt_paragraph'] ) ) {
        // As Yoast SEO's %%excerpt%%: the written excerpt whole, else the start of the text without tags and shortcodes,
        // 156 characters counted before spaces are joined, cut back to the last space (visitprimosten.com).
        if ( '' !== trim( $post->post_excerpt ) ) {
            return plain( $post->post_excerpt );
        }
        $text = (string) preg_replace( '#(</(?:p|li|h[1-6]|div|td|th|blockquote|figcaption)>|<br\s*/?>)#i', '$1 ', strip_shortcodes( (string) $post->post_content ) );
        $text = wp_strip_all_tags( $text );
        if ( mb_strlen( $text ) > 156 ) {
            $cut   = mb_substr( $text, 0, 156 );
            $space = mb_strrpos( $cut, ' ' );
            $text  = false !== $space ? mb_substr( $cut, 0, $space ) : $cut;
        }
        return plain( $text );
    }
    if ( '' !== trim( $post->post_excerpt ) ) {
        return shorten( $post->post_excerpt, $max );
    }
    // Without an excerpt: the first paragraph of the content (headings are not paragraphs), as Rank Math does; a
    // paragraph longer than $max characters is cut at a word.
    // Paragraphs as WordPress shows them: content saved without <p> (classic editor) gets them from wpautop(). A line
    // break or the end of a block counts as a space, so joined lines do not run together.
    $content = wpautop( excerpt_remove_blocks( (string) $post->post_content ) );
    $content = (string) preg_replace( '#(</(?:li|h[1-6]|div|td|th|blockquote|figcaption)>|<br\s*/?>)#i', '$1 ', $content );
    if ( preg_match_all( '#<p[\s>].*?</p>#is', $content, $m ) ) {
        foreach ( $m[0] as $paragraph ) {
            $text = plain( $paragraph );
            if ( '' !== $text ) {
                return shorten( $text, $max );
            }
        }
    }
    return shorten( $content, $max );
}

/** The values of the variables for an object (a post, term, user or post type) in the current request. */
function var_value( $name, $object, $arg = '' ) {
    $post = $object instanceof \WP_Post ? $object : null;
    $term = $object instanceof \WP_Term ? $object : null;
    $user = $object instanceof \WP_User ? $object : ( $post ? get_userdata( (int) $post->post_author ) : null );
    $date = (string) get_option( 'date_format' );
    switch ( $name ) {
        case 'title':
            if ( $post ) {
                return plain( $post->post_title );
            }
            if ( $term ) {
                return plain( $term->name );
            }
            if ( $object instanceof \WP_Post_Type ) {
                return plain( $object->labels->name );
            }
            return $user ? plain( $user->display_name ) : '';
        case 'sitename':
            return plain( get_bloginfo( 'name' ) );
        case 'sitedesc':
            return plain( get_bloginfo( 'description' ) );
        case 'sep':
            return (string) settings()['sep'];
        case 'page':
            $count = page_count();
            $page  = page_number();
            // A page number on a post that is not split (/page/2/ on a static front page) is not a later page.
            if ( $page < 2 || ( is_singular() && $count < 2 ) ) {
                return '';
            }
            /* translators: 1: page number, 2: number of pages */
            return sprintf( __( 'Page %1$d of %2$d', 'hiperlink-seo' ), $page, max( $page, $count ) );
        case 'excerpt':
            return $post ? excerpt( $post ) : '';
        case 'excerpt_only':
            return $post && '' !== trim( (string) $post->post_excerpt ) ? shorten( plain( $post->post_excerpt ) ) : '';
        case 'term':
            return $term ? plain( $term->name ) : '';
        case 'term_description':
            return $term ? shorten( term_description( $term ), 160 ) : '';
        case 'category':
        case 'tag':
            if ( ! $post ) {
                return 'category' === $name && $term ? plain( $term->name ) : '';
            }
            $terms = get_the_terms( $post, 'category' === $name ? 'category' : 'post_tag' );
            return is_array( $terms ) ? plain( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) : '';
        case 'primary_category':
            if ( ! $post ) {
                return $term ? plain( $term->name ) : '';
            }
            $id = primary_term( $post->ID, 'category' );
            if ( ! $id ) {
                $terms = get_the_terms( $post, 'category' );
                $id    = is_array( $terms ) && $terms ? (int) $terms[0]->term_id : 0;
            }
            $found = $id ? get_term( $id, 'category' ) : null;
            return $found instanceof \WP_Term ? plain( $found->name ) : '';
        case 'date':
            if ( $post ) {
                return (string) get_the_date( $date, $post );
            }
            return is_date() ? var_value( 'archive_title', null ) : '';
        case 'modified':
            return $post ? (string) get_the_modified_date( $date, $post ) : '';
        case 'name':
            return $user ? plain( $user->display_name ) : '';
        case 'user_description':
            return $user ? shorten( get_the_author_meta( 'description', $user->ID ), 160 ) : '';
        case 'search_query':
            return plain( get_search_query( false ) );
        case 'pt_single':
        case 'pt_plural':
            $type = $object instanceof \WP_Post_Type ? $object : ( $post ? get_post_type_object( $post->post_type ) : null );
            if ( ! $type ) {
                return '';
            }
            return plain( 'pt_single' === $name ? $type->labels->singular_name : $type->labels->name );
        case 'archive_title':
            if ( $object instanceof \WP_Post_Type ) {
                return plain( $object->labels->name );
            }
            if ( is_date() ) {
                if ( is_day() ) {
                    return (string) get_the_date( $date );
                }
                if ( is_month() ) {
                    return trim( (string) single_month_title( ' ', false ) );
                }
                return (string) get_query_var( 'year' );
            }
            return $term ? plain( $term->name ) : '';
        case 'currentyear':
            return wp_date( 'Y' );
        case 'currentmonth':
            return wp_date( 'F' );
        case 'currentday':
            return wp_date( 'j' );
        case 'currentdate':
            return wp_date( $date );
        case 'focuskw':
            $focus = $post ? value( 'post', $post->ID, 'focus' ) : ( $term ? value( 'term', $term->term_id, 'focus' ) : '' );
            return trim( (string) strtok( $focus, ',' ) );
        case 'id':
            return $post ? (string) $post->ID : ( $term ? (string) $term->term_id : '' );
        case 'customfield':
            return $post && '' !== $arg ? plain( (string) get_post_meta( $post->ID, $arg, true ) ) : '';
        case 'customterm':
            if ( ! $post || '' === $arg || ! taxonomy_exists( $arg ) ) {
                return '';
            }
            $terms = get_the_terms( $post, $arg );
            return is_array( $terms ) ? plain( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) : '';
    }
    return (string) apply_filters( 'hiperlink_seo_variable', '', $name, $object, $arg );
}

/**
 * A template with its variables replaced, then tidied: separators left at the start or end, or next to each other
 * (because a variable was empty), are removed, and spaces collapse.
 */
function render( $template, $object ) {
    $template = (string) $template;
    if ( false === strpos( $template, '%' ) ) {
        return plain( $template );
    }
    $sep  = (string) settings()['sep'];
    $mark = "\x1F";
    $text = preg_replace_callback(
        '/%([a-z][a-z0-9_]*)(?:\(([^)%]*)\))?%/',
        static function ( $m ) use ( $object, $mark ) {
            if ( 'sep' === $m[1] ) {
                return ' ' . $mark . ' ';
            }
            $value = var_value( $m[1], $object, isset( $m[2] ) ? trim( $m[2] ) : '' );
            // "Page 2 of 5" comes after a separator, as in Yoast SEO and Rank Math ("Title - Page 2 of 5 - Site").
            if ( 'page' === $m[1] && '' !== $value ) {
                return ' ' . $mark . ' ' . $value . ' ';
            }
            return ' ' . $value . ' ';
        },
        $template
    );
    $text = preg_replace( '/\s+/u', ' ', (string) $text );
    // Separators: several in a row (with only spaces between) become one; none at the start or the end.
    $text = preg_replace( '/' . $mark . '(?:\s*' . $mark . ')+/u', $mark, $text );
    $text = trim( preg_replace( '/^\s*' . $mark . '|' . $mark . '\s*$/u', '', trim( $text ) ) );
    $text = str_replace( $mark, $sep, $text );
    return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/* The current request's title, description, robots and canonical. */

/** Template and object of the current request's title or description ('title' or 'description'). */
function template_for( $what ) {
    list( $kind, $object ) = current();
    $s                     = settings();
    $own                   = '';
    $template              = '';
    switch ( $kind ) {
        case 'front':
            $template = 'title' === $what ? $s['home_title'] : $s['home_description'];
            break;
        case 'singular':
            $own      = value( 'post', $object->ID, $what );
            $template = pt_setting( $object->post_type, $what );
            break;
        case 'term':
            $own      = value( 'term', $object->term_id, $what );
            $template = tax_setting( $object->taxonomy, $what );
            break;
        case 'author':
            $template = 'title' === $what ? $s['author_title'] : $s['author_description'];
            break;
        case 'date':
            $template = 'title' === $what ? $s['date_title'] : '';
            break;
        case 'post_type_archive':
            $template = pt_setting( $object->name, 'archive_' . $what );
            break;
        case 'search':
            $template = 'title' === $what ? $s['search_title'] : '';
            break;
        case '404':
            if ( 'title' === $what ) {
                $template = '' !== $s['notfound_title'] ? $s['notfound_title'] : __( 'Page not found', 'hiperlink-seo' ) . ' %sep% %sitename%';
            }
            break;
    }
    // A post's own title may use variables too (Rank Math and Yoast allow it); a template from the settings is
    // translated with Polylang's string translations when Polylang is active.
    if ( '' !== $own ) {
        $template = $own;
    } elseif ( '' !== $template && function_exists( 'pll__' ) ) {
        $template = (string) pll__( $template );
    }
    return array( $template, $object );
}

/** The current request's title ('' leaves WordPress's own). */
function title() {
    list( $template, $object ) = template_for( 'title' );
    $title                     = '' !== $template ? render( $template, $object ) : '';
    return (string) apply_filters( 'hiperlink_seo_title', $title, current()[0], $object );
}

/** The current request's meta description ('' prints none). */
function description() {
    list( $template, $object ) = template_for( 'description' );
    $text                      = '' !== $template ? shorten( render( $template, $object ), 320 ) : '';
    return (string) apply_filters( 'hiperlink_seo_description', $text, current()[0], $object );
}

/** A stored robots value ("noindex,nofollow", "index") as a list. */
function robots_list( $value ) {
    $list = array();
    foreach ( explode( ',', strtolower( (string) $value ) ) as $item ) {
        $item = trim( $item );
        if ( in_array( $item, array( 'index', 'noindex', 'follow', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ), true ) ) {
            $list[] = $item;
        }
    }
    return array_values( array_unique( $list ) );
}

/** Whether the current request is hidden from search engines by our settings (not by WordPress's own rules). */
function is_noindex() {
    list( $kind, $object ) = current();
    $s                     = settings();
    $own                   = array();
    $default               = false;
    switch ( $kind ) {
        case 'singular':
            $own     = robots_list( value( 'post', $object->ID, 'robots' ) );
            $default = post_default_noindex( $object );
            break;
        case 'term':
            $own     = robots_list( value( 'term', $object->term_id, 'robots' ) );
            $default = term_default_noindex( $object );
            break;
        case 'author':
            $default = author_noindex();
            break;
        case 'date':
            $default = ! empty( $s['date_noindex'] );
            break;
        case 'post_type_archive':
            $default = (bool) pt_setting( $object->name, 'archive_noindex' );
            break;
        case 'search':
        case '404':
            return true;
    }
    if ( in_array( 'noindex', $own, true ) ) {
        return true;
    }
    if ( in_array( 'index', $own, true ) ) {
        return false;
    }
    if ( ! empty( $s['noindex_paged'] ) && page_number() > 1 && 'singular' !== $kind ) {
        return true;
    }
    return $default;
}

/** The robots directives our settings add for the current request (array for the wp_robots filter). */
function robots() {
    list( $kind, $object ) = current();
    $own                   = array();
    if ( 'singular' === $kind ) {
        $own = robots_list( value( 'post', $object->ID, 'robots' ) );
    } elseif ( 'term' === $kind ) {
        $own = robots_list( value( 'term', $object->term_id, 'robots' ) );
    }
    $robots = array();
    if ( is_noindex() ) {
        $robots['noindex'] = true;
    } else {
        $robots['index'] = true;
    }
    $robots[ in_array( 'nofollow', $own, true ) ? 'nofollow' : 'follow' ] = true;
    foreach ( array( 'noarchive', 'nosnippet', 'noimageindex' ) as $extra ) {
        if ( in_array( $extra, $own, true ) ) {
            $robots[ $extra ] = true;
        }
    }
    if ( empty( $robots['nosnippet'] ) && empty( $robots['noindex'] ) ) {
        $robots['max-snippet']       = '-1';
        $robots['max-video-preview'] = '-1';
    }
    return (array) apply_filters( 'hiperlink_seo_robots', $robots, $kind, $object );
}

/** A link with page $page of an archive (the base is page 1). */
function paged_url( $base, $page ) {
    global $wp_rewrite;
    if ( $page <= 1 || '' === $base ) {
        return $base;
    }
    if ( $wp_rewrite instanceof \WP_Rewrite && $wp_rewrite->using_permalinks() && false === strpos( $base, '?' ) ) {
        return user_trailingslashit( trailingslashit( $base ) . $wp_rewrite->pagination_base . '/' . $page, 'paged' );
    }
    return add_query_arg( 'paged', $page, $base );
}

/** The address of page 1 of the current archive (posts page, term, author, date, post type archive); '' when it is no archive. */
function archive_base() {
    list( $kind, $object ) = current();
    switch ( $kind ) {
        case 'front':
            return home_url( '/' );
        case 'singular':
            return (int) get_option( 'page_for_posts' ) === (int) $object->ID && is_home() ? (string) get_permalink( $object ) : '';
        case 'term':
            $link = get_term_link( $object );
            return is_wp_error( $link ) ? '' : (string) $link;
        case 'author':
            return (string) get_author_posts_url( $object->ID );
        case 'post_type_archive':
            return (string) get_post_type_archive_link( $object->name );
        case 'date':
            if ( is_day() ) {
                return (string) get_day_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ), (int) get_query_var( 'day' ) );
            }
            if ( is_month() ) {
                return (string) get_month_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ) );
            }
            return (string) get_year_link( (int) get_query_var( 'year' ) );
    }
    return '';
}

/** The canonical URL of the current request ('' prints none: search, 404 and pages hidden from search engines). */
function canonical() {
    list( $kind, $object ) = current();
    $own                   = '';
    if ( 'singular' === $kind ) {
        $own = value( 'post', $object->ID, 'canonical' );
    } elseif ( 'term' === $kind ) {
        $own = value( 'term', $object->term_id, 'canonical' );
    }
    if ( '' !== $own ) {
        return (string) apply_filters( 'hiperlink_seo_canonical', $own, $kind, $object );
    }
    $base = archive_base();
    if ( '' !== $base ) {
        $url = paged_url( $base, page_number() );
    } elseif ( 'singular' === $kind ) {
        // WordPress adds the page number to the address of any page asked for with one (/page/2/ on a static
        // front page gives /2/); only a post split with <!--nextpage--> has later pages.
        $url = page_count() > 1 ? (string) wp_get_canonical_url( $object ) : (string) get_permalink( $object );
        if ( '' === $url ) {
            $url = (string) get_permalink( $object );
        }
    } else {
        $url = '';
    }
    if ( '' !== $url && is_noindex() ) {
        $url = '';
    }
    return (string) apply_filters( 'hiperlink_seo_canonical', $url, $kind, $object );
}

/** rel="prev" and rel="next" of a paged archive: array( prev, next ), '' where there is none. */
function adjacent_pages() {
    $base = archive_base();
    if ( '' === $base ) {
        return array( '', '' );
    }
    $page  = page_number();
    $count = page_count();
    return array( $page > 1 ? paged_url( $base, $page - 1 ) : '', $page < $count ? paged_url( $base, $page + 1 ) : '' );
}

/** The image of a post for social cards and schema: array( url, width, height ) or an empty array. */
function post_image( $post ) {
    $post = get_post( $post );
    if ( ! $post ) {
        return array();
    }
    $id = 'attachment' === $post->post_type && wp_attachment_is_image( $post ) ? $post->ID : (int) get_post_thumbnail_id( $post );
    return attachment_image( $id );
}

/** A media library image at full size: array( url, width, height, alt ) or an empty array. */
function attachment_image( $id ) {
    $src = $id ? wp_get_attachment_image_src( (int) $id, 'full' ) : false;
    if ( ! is_array( $src ) || empty( $src[0] ) ) {
        return array();
    }
    // The alt text for og:image:alt (in the cache once the theme shows the image); without one the social module uses
    // the title of the page, as Rank Math does, not the image's title (often its file name).
    $alt = plain( (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true ) );
    return array( (string) $src[0], (int) $src[1], (int) $src[2], $alt );
}

/**
 * The first image in a post's content, as Yoast SEO takes it for a post without a featured image: a media library
 * image at full size (found by its wp-image-N class, else by its address without the size suffix, also as the
 * "-scaled" copy WordPress keeps of a large upload), else array( url, 0, 0 ). An empty array without an image.
 */
function content_image( $post ) {
    $post = get_post( $post );
    if ( ! $post || ! preg_match_all( '/<img\b[^>]*>/i', (string) $post->post_content, $tags ) ) {
        return array();
    }
    // The first image that is not a tracking pixel, spacer or icon (a width or height attribute under 50 pixels).
    $tag = null;
    foreach ( $tags[0] as $one ) {
        if ( preg_match( '/\s(?:width|height)=["\']?(\d+)/i', $one, $size ) && (int) $size[1] < 50 ) {
            continue;
        }
        if ( preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $one, $src ) ) {
            $tag = array( $one );
            break;
        }
    }
    if ( null === $tag ) {
        return array();
    }
    $url = esc_url_raw( html_entity_decode( $src[1], ENT_QUOTES ) );
    if ( '' === $url ) {
        return array();
    }
    $id = preg_match( '/\bwp-image-(\d+)\b/', $tag[0], $m ) ? (int) $m[1] : 0;
    if ( ! $id || ! wp_attachment_is_image( $id ) ) {
        $id   = 0;
        $base = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', (string) strtok( $url, '?#' ) );
        foreach ( array_unique( array( $base, preg_replace( '/(?<!-scaled)(\.[a-z0-9]+)$/i', '-scaled$1', $base ) ) ) as $try ) {
            $id = (int) attachment_url_to_postid( $try );
            if ( $id ) {
                break;
            }
        }
    }
    $image = $id && wp_attachment_is_image( $id ) ? attachment_image( $id ) : array();
    return $image ? $image : array( $url, 0, 0 );
}

/**
 * The suite's options exist and are autoloaded while any of its modules is on, because the modules read each other's
 * options (the schema reads the social profiles and the breadcrumb settings, for one): a missing option would cost a
 * query on every page view.
 */
function autoload_options( $options ) {
    foreach ( array( 'meta', 'social', 'schema', 'sitemaps', 'breadcrumbs' ) as $module ) {
        if ( \Hiperlink\SEO\module_enabled( $module ) ) {
            foreach ( array( META_OPTION, 'hiperlink_seo_social', 'hiperlink_seo_schema', 'hiperlink_seo_sitemaps', 'hiperlink_seo_breadcrumbs' ) as $name ) {
                $options[ $name ] = array();
            }
            break;
        }
    }
    return $options;
}
add_filter( 'hiperlink_seo_autoload_options', __NAMESPACE__ . '\autoload_options' );

// The parts only the dashboard and WP-CLI use.
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
    require_once __DIR__ . '/seo-admin.php';
}
