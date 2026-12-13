<?php
/**
 * Import from Yoast SEO and Rank Math: their post and term meta into ours (title, description, focus keyword, robots,
 * canonical, primary terms, Open Graph, Twitter, breadcrumb title) and their settings into the options of the suite.
 * Reads their data from the database, so it works with the other plugin active or deactivated, and never changes or
 * deletes it: going back is turning the other plugin on again. Values we already have are kept unless $overwrite.
 */

namespace Hiperlink\SEO\Import;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/includes/trail.php';

const BATCH = 200;

function sources() {
    return array(
        'yoast'     => 'Yoast SEO',
        'rank-math' => 'Rank Math',
    );
}

/** The LIKE pattern of a source's post and term meta keys. */
function meta_like( $source ) {
    global $wpdb;
    return 'yoast' === $source ? $wpdb->esc_like( '_yoast_wpseo_' ) . '%' : $wpdb->esc_like( 'rank_math_' ) . '%';
}

/** How many posts have meta of the source. */
function count_posts( $source ) {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", meta_like( $source ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- import, dashboard or WP-CLI only.
}

/** IDs of posts with meta of the source, in ID order. */
function post_ids( $source, $offset, $limit ) {
    global $wpdb;
    return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY post_id LIMIT %d OFFSET %d", meta_like( $source ), $limit, $offset ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- import, dashboard or WP-CLI only.
}

/** Whether a source left any data on this site. */
function has_data( $source ) {
    if ( 'yoast' === $source ) {
        return false !== get_option( 'wpseo_titles', false ) || count_posts( $source ) > 0;
    }
    return false !== get_option( 'rank-math-options-titles', false ) || count_posts( $source ) > 0; // wporg-ok: prefix Rank Math's settings, read only to find what can be imported.
}

/** The source to offer first: the active plugin, else the one with data. */
function guess() {
    $other = Suite\other_seo();
    if ( 0 === strpos( $other, 'Yoast' ) ) {
        return 'yoast';
    }
    if ( 'Rank Math' === $other ) {
        return 'rank-math';
    }
    foreach ( array_keys( sources() ) as $source ) {
        if ( has_data( $source ) ) {
            return $source;
        }
    }
    return 'yoast';
}

/* Template variables. */

/**
 * A Yoast SEO or Rank Math template in our variables. Returns array( template, unknown variables ). Unknown
 * variables are left out of the template (they would print nothing anyway) and reported in the preview.
 */
function convert( $template, $source ) {
    $template = (string) $template;
    $unknown  = array();
    $known    = array_keys( Suite\variables() );
    if ( 'yoast' === $source ) {
        $map      = array(
            'term_title'           => 'term',
            'category_title'       => 'term',
            'tag_title'            => 'term',
            'category_description' => 'term_description',
            'tag_description'      => 'term_description',
            'searchphrase'         => 'search_query',
            'post_content'         => 'excerpt',
            'author_first_name'    => 'name',
            'author_last_name'     => 'name',
            'pagenumber'           => 'page',
            'currenttime'          => 'currentdate',
        );
        $template = preg_replace_callback(
            '/%%([a-z0-9_]+)%%/i',
            static function ( $m ) use ( $map, $known, &$unknown ) {
                $name = strtolower( $m[1] );
                if ( 0 === strpos( $name, 'cf_' ) ) {
                    return '%customfield(' . substr( $m[1], 3 ) . ')%';
                }
                if ( 0 === strpos( $name, 'ct_' ) ) {
                    return '%customterm(' . substr( $m[1], 3 ) . ')%';
                }
                $name = $map[ $name ] ?? $name;
                if ( in_array( $name, $known, true ) ) {
                    return '%' . $name . '%';
                }
                $unknown[] = $m[0];
                return '';
            },
            $template
        );
    } else {
        $map      = array(
            'seo_title'       => 'title',
            'seo_description' => 'excerpt',
            'org_name'        => 'sitename',
            'post_author'     => 'name',
            'pagenumber'      => 'page',
            'pagetotal'       => '',
            'search_query'    => 'search_query',
            'currenttime'     => 'currentdate',
            'parent_title'    => '',
        );
        $template = preg_replace_callback(
            '/%([a-z][a-z0-9_]*)(?:\(([^)%]*)\))?%/i',
            static function ( $m ) use ( $map, $known, &$unknown ) {
                $name = strtolower( $m[1] );
                if ( in_array( $name, array( 'customfield', 'customterm' ), true ) && ! empty( $m[2] ) ) {
                    return '%' . $name . '(' . $m[2] . ')%';
                }
                $name = array_key_exists( $name, $map ) ? $map[ $name ] : $name;
                if ( '' !== $name && in_array( $name, $known, true ) ) {
                    // %date(Y)% and similar keep only the variable: the date format is the site's.
                    return '%' . $name . '%';
                }
                $unknown[] = $m[0];
                return '';
            },
            $template
        );
    }
    return array( trim( preg_replace( '/\s{2,}/', ' ', (string) $template ) ), array_values( array_unique( $unknown ) ) );
}

/* Posts and terms. */

/**
 * Our values for one post or term from the source's meta: key => value. $meta is get_post_meta( $id ) or
 * get_term_meta( $id ) (arrays of values), or for Yoast terms the option's array (single values).
 */
function map_meta( $source, $meta, &$unknown = array() ) {
    $one = static function ( $key ) use ( $meta ) {
        if ( ! isset( $meta[ $key ] ) ) {
            return '';
        }
        $value = is_array( $meta[ $key ] ) && array_key_exists( 0, $meta[ $key ] ) ? $meta[ $key ][0] : $meta[ $key ];
        return is_scalar( $value ) ? trim( (string) $value ) : $value;
    };
    $text = static function ( $value ) use ( $source, &$unknown ) {
        if ( ! is_string( $value ) || '' === $value ) {
            return '';
        }
        list( $converted, $found ) = convert( $value, $source );
        $unknown                   = array_merge( $unknown, $found );
        return $converted;
    };
    $out = array();
    if ( 'yoast' === $source ) {
        // A term's values (from wpseo_taxonomy_meta) have keys without the leading underscore; any of them marks a term,
        // also one with only a social description (free-pictures-photos.com, Flowers).
        $term                  = (bool) preg_grep( '/^wpseo_/', array_map( 'strval', array_keys( $meta ) ) );
        $k                     = static function ( $post_key, $term_key ) use ( $term ) {
            return $term ? $term_key : $post_key;
        };
        $out['title']          = $text( $one( $k( '_yoast_wpseo_title', 'wpseo_title' ) ) );
        $out['description']    = $text( $one( $k( '_yoast_wpseo_metadesc', 'wpseo_desc' ) ) );
        $out['focus']          = sanitize_text_field( (string) $one( $k( '_yoast_wpseo_focuskw', 'wpseo_focuskw' ) ) );
        $out['canonical']      = esc_url_raw( (string) $one( $k( '_yoast_wpseo_canonical', 'wpseo_canonical' ) ) );
        $out['og_title']       = $text( $one( $k( '_yoast_wpseo_opengraph-title', 'wpseo_opengraph-title' ) ) );
        $out['og_description'] = $text( $one( $k( '_yoast_wpseo_opengraph-description', 'wpseo_opengraph-description' ) ) );
        $out['og_image']       = esc_url_raw( (string) $one( $k( '_yoast_wpseo_opengraph-image', 'wpseo_opengraph-image' ) ) );
        $out['og_image_id']    = (string) absint( $one( $k( '_yoast_wpseo_opengraph-image-id', 'wpseo_opengraph-image-id' ) ) );
        $out['twitter_title']  = $text( $one( $k( '_yoast_wpseo_twitter-title', 'wpseo_twitter-title' ) ) );
        $out['twitter_description'] = $text( $one( $k( '_yoast_wpseo_twitter-description', 'wpseo_twitter-description' ) ) );
        $out['breadcrumb']     = sanitize_text_field( (string) $one( $k( '_yoast_wpseo_bctitle', 'wpseo_bctitle' ) ) );
        // Yoast SEO's reading time, counted in the editor; X and Slack show the same minutes after the switch.
        $minutes               = absint( $one( '_yoast_wpseo_estimated-reading-time-minutes' ) );
        $out['reading']        = $minutes ? (string) $minutes : '';
        $robots                = array();
        if ( $term ) {
            $noindex = (string) $one( 'wpseo_noindex' );
            if ( in_array( $noindex, array( 'index', 'noindex' ), true ) ) {
                $robots[] = $noindex;
            }
        } else {
            $noindex = (string) $one( '_yoast_wpseo_meta-robots-noindex' );
            if ( '1' === $noindex ) {
                $robots[] = 'noindex';
            } elseif ( '2' === $noindex ) {
                $robots[] = 'index';
            }
            if ( '1' === (string) $one( '_yoast_wpseo_meta-robots-nofollow' ) ) {
                $robots[] = 'nofollow';
            }
            foreach ( explode( ',', (string) $one( '_yoast_wpseo_meta-robots-adv' ) ) as $adv ) {
                $adv = trim( $adv );
                if ( in_array( $adv, array( 'noarchive', 'nosnippet', 'noimageindex' ), true ) ) {
                    $robots[] = $adv;
                }
            }
        }
        $out['robots'] = implode( ',', $robots );
        if ( ! $term ) {
            foreach ( $meta as $key => $value ) {
                if ( preg_match( '/^_yoast_wpseo_primary_([a-z0-9_-]+)$/', (string) $key, $m ) ) {
                    $out[ 'primary_' . $m[1] ] = (string) absint( $one( $key ) );
                }
            }
        }
    } else {
        $out['title']               = $text( $one( 'rank_math_title' ) );
        $out['description']         = $text( $one( 'rank_math_description' ) );
        $out['focus']               = sanitize_text_field( (string) $one( 'rank_math_focus_keyword' ) );
        $out['canonical']           = esc_url_raw( (string) $one( 'rank_math_canonical_url' ) );
        $out['og_title']            = $text( $one( 'rank_math_facebook_title' ) );
        $out['og_description']      = $text( $one( 'rank_math_facebook_description' ) );
        $out['og_image']            = esc_url_raw( (string) $one( 'rank_math_facebook_image' ) );
        $out['og_image_id']         = (string) absint( $one( 'rank_math_facebook_image_id' ) );
        $use_facebook               = (string) $one( 'rank_math_twitter_use_facebook' );
        $out['twitter_title']       = 'off' === $use_facebook ? $text( $one( 'rank_math_twitter_title' ) ) : '';
        $out['twitter_description'] = 'off' === $use_facebook ? $text( $one( 'rank_math_twitter_description' ) ) : '';
        $out['breadcrumb']          = sanitize_text_field( (string) $one( 'rank_math_breadcrumb_title' ) );
        $robots                     = maybe_unserialize( $one( 'rank_math_robots' ) );
        $out['robots']              = implode( ',', Suite\robots_list( is_array( $robots ) ? implode( ',', $robots ) : (string) $robots ) );
        foreach ( $meta as $key => $value ) {
            if ( preg_match( '/^rank_math_primary_([a-z0-9_-]+)$/', (string) $key, $m ) ) {
                $out[ 'primary_' . $m[1] ] = (string) absint( $one( $key ) );
            }
        }
    }
    if ( '0' === ( $out['og_image_id'] ?? '' ) ) {
        $out['og_image_id'] = '';
    }
    foreach ( $out as $key => $value ) {
        if ( 0 === strpos( $key, 'primary_' ) && '0' === $value ) {
            $out[ $key ] = '';
        }
    }
    return array_filter( $out, static function ( $value ) {
        return '' !== $value;
    } );
}

/**
 * Write mapped values to a post or term. Returns the number of values written. A canonical equal to the object's own
 * address is dropped (it would keep the page out of the sitemap); an existing value of ours is kept unless $overwrite.
 */
function write( $type, $id, array $values, $overwrite, $dry = false ) {
    $written = 0;
    if ( isset( $values['canonical'] ) ) {
        $own = 'term' === $type ? get_term_link( (int) $id ) : get_permalink( (int) $id );
        if ( is_string( $own ) && Suite\same_url_simple( $own, $values['canonical'] ) ) {
            unset( $values['canonical'] );
        }
    }
    foreach ( $values as $key => $value ) {
        $meta_key = Suite\PREFIX . $key;
        $current  = 'term' === $type ? get_term_meta( $id, $meta_key, true ) : get_post_meta( $id, $meta_key, true );
        if ( '' !== (string) $current && ! $overwrite ) {
            continue;
        }
        if ( (string) $current === (string) $value ) {
            continue;
        }
        if ( ! $dry ) {
            if ( 'term' === $type ) {
                update_term_meta( $id, $meta_key, $value );
            } else {
                update_post_meta( $id, $meta_key, $value );
            }
        }
        ++$written;
    }
    return $written;
}

/**
 * After the switch: a script or WP-CLI command that still writes Rank Math's or Yoast SEO's post meta (a new article's SEO
 * title, say) keeps working. While neither of them is active, the fields that key feeds are copied into the post's own
 * values, taken from all of the post's meta of that plugin (Yoast's robots come from several keys).
 */
function sync_meta( $meta_id, $post_id, $meta_key, $meta_value = null ) {
    static $busy = false;
    $key    = (string) $meta_key;
    $source = 0 === strpos( $key, 'rank_math_' ) ? 'rank-math' : ( 0 === strpos( $key, '_yoast_wpseo_' ) ? 'yoast' : '' );
    if ( $busy || '' === $source || '' !== Suite\other_seo() ) {
        return;
    }
    $fields = array_keys( map_meta( $source, array( $key => array( $meta_value ) ) ) );
    if ( ! $fields ) {
        return;
    }
    $busy   = true;
    $values = array_intersect_key( map_meta( $source, (array) get_post_meta( (int) $post_id ) ), array_flip( $fields ) );
    if ( $values ) {
        write( 'post', (int) $post_id, $values, true );
    }
    $busy = false;
}
add_action( 'added_post_meta', __NAMESPACE__ . '\sync_meta', 10, 4 );
add_action( 'updated_post_meta', __NAMESPACE__ . '\sync_meta', 10, 4 );

/** One batch of posts. Returns array( posts done, values written, unknown variables, next offset or 0 when finished ). */
function import_posts( $source, $offset = 0, $overwrite = false, $dry = false, $limit = BATCH ) {
    $ids     = post_ids( $source, $offset, $limit );
    $written = 0;
    $unknown = array();
    if ( $ids ) {
        update_meta_cache( 'post', $ids );
    }
    foreach ( $ids as $id ) {
        $found    = array();
        $values   = map_meta( $source, (array) get_post_meta( $id ), $found );
        // Yoast SEO keeps the reading time it counted in its own table more often than in the post's meta.
        if ( 'yoast' === $source && ! isset( $values['reading'] ) && isset( yoast_reading_times()[ $id ] ) ) {
            $values['reading'] = (string) yoast_reading_times()[ $id ];
        }
        $unknown  = array_merge( $unknown, $found );
        $written += write( 'post', $id, $values, $overwrite, $dry );
    }
    $next = count( $ids ) === $limit ? $offset + $limit : 0;
    return array( count( $ids ), $written, array_values( array_unique( $unknown ) ), $next );
}

/** All terms. Returns array( terms done, values written, unknown variables ). */
function import_terms( $source, $overwrite = false, $dry = false ) {
    global $wpdb;
    $done    = 0;
    $written = 0;
    $unknown = array();
    if ( 'yoast' === $source ) {
        $all = get_option( 'wpseo_taxonomy_meta', array() );
        foreach ( is_array( $all ) ? $all : array() as $taxonomy => $terms ) {
            foreach ( is_array( $terms ) ? $terms : array() as $term_id => $meta ) {
                if ( ! is_array( $meta ) || ! term_exists( (int) $term_id ) ) {
                    continue;
                }
                $found    = array();
                $values   = map_meta( 'yoast', $meta, $found );
                $unknown  = array_merge( $unknown, $found );
                $written += write( 'term', (int) $term_id, $values, $overwrite, $dry );
                ++$done;
            }
        }
    } else {
        $ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", meta_like( 'rank-math' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- import, dashboard or WP-CLI only.
        if ( $ids ) {
            update_meta_cache( 'term', $ids );
        }
        foreach ( $ids as $id ) {
            $found    = array();
            $values   = map_meta( 'rank-math', (array) get_term_meta( $id ), $found );
            $unknown  = array_merge( $unknown, $found );
            $written += write( 'term', $id, $values, $overwrite, $dry );
            ++$done;
        }
    }
    return array( $done, $written, array_values( array_unique( $unknown ) ) );
}

/* Settings. */

/** Rank Math's "on". */
function on( $value ) {
    return 'on' === $value || true === $value || 1 === $value || '1' === $value;
}

/**
 * The options of the suite made from the source's settings: option name => value, plus 'notes' (what is not
 * carried over) and 'unknown' (template variables we do not have).
 */
function settings_from( $source ) {
    $unknown = array();
    $tpl     = static function ( $value ) use ( $source, &$unknown ) {
        list( $converted, $found ) = convert( (string) $value, $source );
        $unknown                   = array_merge( $unknown, $found );
        return $converted;
    };
    $meta       = Suite\defaults();
    $social     = array();
    $schema     = array( 'articles' => array() );
    $sitemaps   = array( 'post_types' => array(), 'taxonomies' => array() );
    $crumbs     = array( 'taxonomy' => array() );
    $notes      = array();
    $attachment = null;
    $types      = get_post_types( array( 'public' => true ) );
    $taxonomies = get_taxonomies( array( 'public' => true ) );
    if ( 'yoast' === $source ) {
        $t    = (array) get_option( 'wpseo_titles', array() );
        $w    = (array) get_option( 'wpseo', array() );
        $soc  = (array) get_option( 'wpseo_social', array() );
        $g    = static function ( $key, $default = '' ) use ( $t ) {
            return array_key_exists( $key, $t ) ? $t[ $key ] : $default;
        };
        $seps = Suite\yoast_separators();
        $meta['sep']              = $seps[ (string) $g( 'separator', 'sc-dash' ) ] ?? '-';
        $meta['home_title']       = $tpl( $g( 'title-home-wpseo', '%%sitename%% %%page%% %%sep%% %%sitedesc%%' ) );
        $meta['home_description'] = $tpl( $g( 'metadesc-home-wpseo' ) );
        // With the latest posts on the front page and no description of its own, Yoast SEO describes it with the tagline.
        if ( '' === $meta['home_description'] && 'posts' === get_option( 'show_on_front' ) ) {
            $meta['home_description'] = '%sitedesc%';
        }
        foreach ( $types as $type ) {
            $meta['pt'][ $type ] = array(
                'title'               => $tpl( $g( 'title-' . $type, '%%title%% %%page%% %%sep%% %%sitename%%' ) ),
                'description'         => $tpl( $g( 'metadesc-' . $type ) ),
                'noindex'             => $g( 'noindex-' . $type ) ? 1 : 0,
                'archive_title'       => $tpl( $g( 'title-ptarchive-' . $type, '%%pt_plural%% %%page%% %%sep%% %%sitename%%' ) ),
                'archive_description' => $tpl( $g( 'metadesc-ptarchive-' . $type ) ),
                'archive_noindex'     => $g( 'noindex-ptarchive-' . $type ) ? 1 : 0,
            );
            // Yoast SEO's breadcrumbs go through a taxonomy only when one is chosen (0, the default, is none).
            if ( 'attachment' !== $type && ! is_post_type_hierarchical( $type ) ) {
                $tax                         = (string) $g( 'post_types-' . $type . '-maintax', '0' );
                $crumbs['taxonomy'][ $type ] = '0' === $tax ? '' : $tax;
            }
        }
        foreach ( $taxonomies as $taxonomy ) {
            $meta['tax'][ $taxonomy ] = array(
                'title'       => $tpl( $g( 'title-tax-' . $taxonomy, '%%term_title%% %%page%% %%sep%% %%sitename%%' ) ),
                'description' => $tpl( $g( 'metadesc-tax-' . $taxonomy ) ),
                'noindex'     => $g( 'noindex-tax-' . $taxonomy, 'post_format' === $taxonomy ) ? 1 : 0,
            );
        }
        $meta['author_title']        = $tpl( $g( 'title-author-wpseo', '%%name%%, Author at %%sitename%% %%page%%' ) );
        $meta['author_description']  = $tpl( $g( 'metadesc-author-wpseo' ) );
        $meta['author_noindex']      = $g( 'noindex-author-wpseo' ) ? 1 : 0;
        $meta['author_disabled']     = $g( 'disable-author' ) ? 1 : 0;
        $meta['date_title']          = $tpl( $g( 'title-archive-wpseo', '%%date%% %%page%% %%sep%% %%sitename%%' ) );
        $meta['date_noindex']        = $g( 'noindex-archive-wpseo', true ) ? 1 : 0;
        $meta['date_disabled']       = $g( 'disable-date' ) ? 1 : 0;
        $meta['search_title']        = $tpl( $g( 'title-search-wpseo', 'You searched for %%searchphrase%% %%page%% %%sep%% %%sitename%%' ) );
        $meta['notfound_title']      = $tpl( $g( 'title-404-wpseo', 'Page not found %%sep%% %%sitename%%' ) );
        $meta['strip_category_base'] = $g( 'stripcategorybase' ) ? 1 : 0;
        $meta['excerpt_paragraph']   = 0;
        // Yoast SEO answers robots.txt with its own block when the site has no robots.txt file; kept, so crawlers see
        // the same rules, with the sitemap at its new address (Yoast's sitemap_index.xml redirects there).
        $index              = get_sitemap_url( 'index' );
        $meta['robots_txt'] = "User-agent: *\nDisallow:" . ( $index ? "\n\nSitemap: " . $index : '' );
        $attachment                  = $g( 'disable-attachment', true ) ? 0 : 1;
        $meta['verify']              = array_filter(
            array(
                'google'    => (string) ( $w['googleverify'] ?? '' ),
                'bing'      => (string) ( $w['msverify'] ?? '' ),
                'yandex'    => (string) ( $w['yandexverify'] ?? '' ),
                'baidu'     => (string) ( $w['baiduverify'] ?? '' ),
                'pinterest' => (string) ( $soc['pinterestverify'] ?? ( $w['pinterestverify'] ?? '' ) ),
            )
        );
        $person = 'person' === ( $g( 'company_or_person', 'company' ) );
        $schema['type'] = $person ? 'Person' : 'Organization';
        if ( $person ) {
            $user           = get_userdata( (int) $g( 'company_or_person_user_id', 0 ) );
            $schema['name'] = $user ? $user->display_name : '';
            $schema['logo'] = (string) $g( 'person_logo', '' );
        } else {
            $schema['name'] = (string) $g( 'company_name', '' );
            $schema['logo'] = (string) $g( 'company_logo', '' );
        }
        // Yoast SEO prints no owner for a person without a user or a company without a name.
        if ( '' === trim( (string) $schema['name'] ) ) {
            $schema['type'] = '';
        }
        $schema['articles']   = array( 'post' => 'Article' );
        $schema['home_crumb'] = 1;
        $schema['archive_image'] = 1;
        $other              = isset( $soc['other_social_urls'] ) && is_array( $soc['other_social_urls'] ) ? $soc['other_social_urls'] : array();
        $schema['same_as']  = implode( "\n", array_filter( array_map( 'strval', $other ) ) );
        $social             = array(
            'image'     => (string) ( $soc['og_default_image'] ?? '' ),
            'facebook'  => (string) ( $soc['facebook_site'] ?? '' ),
            'fb_app_id' => (string) ( $soc['fbadminapp'] ?? '' ),
            'twitter'   => (string) ( $soc['twitter_site'] ?? '' ),
            'card'      => 'summary' === ( $soc['twitter_card_type'] ?? '' ) ? 'summary' : 'summary_large_image',
            // Yoast SEO shares the front page with its own title (the site name by default) and description.
            'home_title'       => $tpl( $g( 'open_graph_frontpage_title', '%%sitename%%' ) ),
            'home_description' => $tpl( $g( 'open_graph_frontpage_desc', '' ) ),
            'first_page'       => 1,
            'archive_type'     => 'article',
        );
        // Yoast SEO lists authors with posts while author archives are on and indexed.
        $sitemaps['users']   = empty( $meta['author_disabled'] ) && empty( $meta['author_noindex'] ) ? 1 : 0;
        $crumbs['sep']       = (string) $g( 'breadcrumbs-sep', '»' );
        $crumbs['home']      = (string) $g( 'breadcrumbs-home', '' );
        $crumbs['prefix']    = (string) $g( 'breadcrumbs-prefix', '' );
        $crumbs['blog']      = $g( 'breadcrumbs-display-blog-page', true ) ? 1 : 0;
        // Yoast SEO's wording in the trail of a search and of a date archive (its defaults when none is saved).
        $crumbs['search_prefix']  = '' !== (string) $g( 'breadcrumbs-searchprefix', '' ) ? (string) $g( 'breadcrumbs-searchprefix', '' ) : __( 'You searched for', 'hiperlink-seo' );
        $crumbs['archive_prefix'] = '' !== (string) $g( 'breadcrumbs-archiveprefix', '' ) ? (string) $g( 'breadcrumbs-archiveprefix', '' ) : __( 'Archives for', 'hiperlink-seo' );
        if ( '' !== trim( (string) $g( 'rssbefore', '' ) . (string) $g( 'rssafter', '' ) ) ) {
            $notes[] = __( 'The text Yoast SEO added to the RSS feed is not carried over.', 'hiperlink-seo' );
        }
        if ( false !== get_option( 'wpseo-premium-redirects-base', false ) ) { // wporg-ok: prefix Yoast SEO Premium's redirects, read only to say how to move them.
            $notes[] = __( 'Redirects of Yoast SEO Premium: export them as CSV there and import the file on the Redirects tab.', 'hiperlink-seo' );
        }
    } else {
        $t  = (array) get_option( 'rank-math-options-titles', array() ); // wporg-ok: prefix Rank Math's settings, read only for the import.
        $gn = (array) get_option( 'rank-math-options-general', array() ); // wporg-ok: prefix Rank Math's settings, read only for the import.
        $sm = (array) get_option( 'rank-math-options-sitemap', array() ); // wporg-ok: prefix Rank Math's settings, read only for the import.
        $g  = static function ( $key, $default = '' ) use ( $t ) {
            return array_key_exists( $key, $t ) ? $t[ $key ] : $default;
        };
        $robots_noindex = static function ( $prefix ) use ( $g ) {
            $robots = on( $g( $prefix . '_custom_robots' ) ) ? $g( $prefix . '_robots', array() ) : $g( 'robots_global', array( 'index' ) );
            return is_array( $robots ) && in_array( 'noindex', $robots, true ) ? 1 : 0;
        };
        $meta['sep']              = (string) $g( 'title_separator', '-' );
        $meta['home_title']       = $tpl( $g( 'homepage_title', '%sitename% %page% %sep% %sitedesc%' ) );
        $meta['home_description'] = $tpl( $g( 'homepage_description' ) );
        // Without a template Rank Math describes the latest posts on the front page with the tagline (perpetuum-lab).
        if ( '' === $meta['home_description'] && 'posts' === get_option( 'show_on_front' ) ) {
            $meta['home_description'] = '%sitedesc%';
        }
        foreach ( $types as $type ) {
            $meta['pt'][ $type ] = array(
                'title'               => $tpl( $g( 'pt_' . $type . '_title', '%title% %sep% %sitename%' ) ),
                // An empty template: Rank Math prints the excerpt written for the post alone (turistplus).
                'description'         => '' === trim( (string) $g( 'pt_' . $type . '_description', '%excerpt%' ) ) ? '%excerpt_only%' : $tpl( $g( 'pt_' . $type . '_description', '%excerpt%' ) ),
                'noindex'             => $robots_noindex( 'pt_' . $type ),
                'archive_title'       => $tpl( $g( 'pt_' . $type . '_archive_title', '%title% %page% %sep% %sitename%' ) ),
                'archive_description' => $tpl( $g( 'pt_' . $type . '_archive_description' ) ),
                'archive_noindex'     => 0,
            );
            $rich = (string) $g( 'pt_' . $type . '_default_rich_snippet', 'post' === $type ? 'article' : 'off' );
            if ( 'article' === $rich ) {
                $article                     = (string) $g( 'pt_' . $type . '_default_article_type', 'Article' );
                $schema['articles'][ $type ] = in_array( $article, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ? $article : 'Article';
            }
            if ( 'attachment' !== $type ) {
                $sitemaps['post_types'][ $type ] = on( $sm[ 'pt_' . $type . '_sitemap' ] ?? ( in_array( $type, array( 'post', 'page' ), true ) ? 'on' : 'off' ) ) ? 1 : 0;
            }
            $tax = (string) $g( 'pt_' . $type . '_primary_taxonomy', '' );
            if ( '' !== $tax ) {
                // "off" and "0" are Rank Math's "Primary Taxonomy: None" (cool.hr): no category in the trail.
                $crumbs['taxonomy'][ $type ] = 'off' === $tax ? '0' : $tax;
            }
        }
        foreach ( $taxonomies as $taxonomy ) {
            $meta['tax'][ $taxonomy ] = array(
                'title'       => $tpl( $g( 'tax_' . $taxonomy . '_title', '%term% %sep% %sitename%' ) ),
                'description' => $tpl( $g( 'tax_' . $taxonomy . '_description', '%term_description%' ) ),
                'noindex'     => 'post_format' === $taxonomy ? 1 : $robots_noindex( 'tax_' . $taxonomy ),
            );
            if ( 'post_format' !== $taxonomy ) {
                $sitemaps['taxonomies'][ $taxonomy ] = on( $sm[ 'tax_' . $taxonomy . '_sitemap' ] ?? ( 'category' === $taxonomy ? 'on' : 'off' ) ) ? 1 : 0;
            }
        }
        $meta['author_title']        = $tpl( $g( 'author_archive_title', '%name% %sep% %sitename% %page%' ) );
        $meta['author_description']  = $tpl( $g( 'author_archive_description', '%user_description%' ) );
        $meta['author_noindex']      = $robots_noindex( 'author' );
        $meta['author_disabled']     = on( $g( 'disable_author_archives' ) ) ? 1 : 0;
        $meta['date_title']          = $tpl( $g( 'date_archive_title', '%date% %page% %sep% %sitename%' ) );
        $meta['date_noindex']        = is_array( $g( 'date_archive_robots' ) ) && in_array( 'noindex', $g( 'date_archive_robots' ), true ) ? 1 : 0;
        $meta['date_disabled']       = on( $g( 'disable_date_archives' ) ) ? 1 : 0;
        $meta['search_title']        = $tpl( $g( 'search_title', '%search_query% %page% %sep% %sitename%' ) );
        $meta['notfound_title']      = $tpl( $g( '404_title', 'Page Not Found %sep% %sitename%' ) );
        $meta['noindex_empty_terms'] = on( $g( 'noindex_empty_taxonomies', 'on' ) ) ? 1 : 0;
        $meta['noindex_paged']       = on( $g( 'noindex_archive_subpages' ) ) ? 1 : 0;
        $meta['strip_category_base'] = on( $gn['strip_category_base'] ?? '' ) ? 1 : 0;
        $meta['excerpt_paragraph']   = 1;
        $meta['external_new_tab']    = on( $gn['new_window_external_links'] ?? 'on' ) ? 1 : 0;
        $attachment                 = on( $gn['attachment_redirect_urls'] ?? 'on' ) ? 0 : 1;
        $meta['verify']              = array_filter(
            array(
                'google'    => (string) ( $gn['google_verify'] ?? '' ),
                'bing'      => (string) ( $gn['bing_verify'] ?? '' ),
                'yandex'    => (string) ( $gn['yandex_verify'] ?? '' ),
                'baidu'     => (string) ( $gn['baidu_verify'] ?? '' ),
                'pinterest' => (string) ( $gn['pinterest_verify'] ?? '' ),
                'norton'    => (string) ( $gn['norton_verify'] ?? '' ),
            )
        );
        $meta['robots_txt'] = robots_txt_from_rank_math( (string) ( $gn['robots_txt_content'] ?? '' ) );
        $person             = 'person' === $g( 'knowledgegraph_type', 'company' );
        $schema['type']     = $person ? 'Person' : 'Organization';
        $schema['name']     = (string) $g( 'knowledgegraph_name', '' );
        $schema['logo']     = (string) $g( 'knowledgegraph_logo', '' );
        $schema['same_as']  = (string) $g( 'social_additional_profiles', '' );
        $website            = Suite\plain( (string) $g( 'website_name', '' ) );
        $social             = array(
            // Rank Math's "Website Name" (og:site_name and the WebSite name), kept only when it is not the site title.
            'site_name' => $website !== Suite\plain( get_bloginfo( 'name' ) ) ? $website : '',
            'image_full' => 1,
            'image'     => (string) $g( 'open_graph_image', '' ),
            'facebook'  => (string) $g( 'social_url_facebook', '' ),
            'fb_app_id' => (string) $g( 'facebook_app_id', '' ),
            'twitter'   => (string) $g( 'twitter_author_names', '' ),
            'card'      => 'summary_card' === $g( 'twitter_card_type', '' ) ? 'summary' : 'summary_large_image',
        );
        $sitemaps['users']   = on( $sm['authors_sitemap'] ?? 'off' ) ? 1 : 0;
        $sitemaps['skip_posts'] = (string) ( $sm['exclude_posts'] ?? '' );
        $crumbs['sep']       = (string) ( $gn['breadcrumbs_separator'] ?? '-' );
        $crumbs['home']      = (string) ( $gn['breadcrumbs_home_label'] ?? '' );
        $crumbs['prefix']    = (string) ( $gn['breadcrumbs_prefix'] ?? '' );
        $crumbs['show_home'] = on( $gn['breadcrumbs_home'] ?? 'on' ) ? 1 : 0;
        $crumbs['blog']      = on( $gn['breadcrumbs_blog_page'] ?? 'off' ) ? 1 : 0;
        $crumbs['show_current'] = on( $gn['breadcrumbs_remove_post_title'] ?? 'off' ) ? 0 : 1;
        // Rank Math describes the trail in its schema only while its breadcrumbs are on.
        $schema['crumbs']    = on( $gn['breadcrumbs'] ?? 'off' ) ? 1 : 0;
        $unsupported         = array(
            'nofollow_external_links'   => __( 'nofollow on links to other sites', 'hiperlink-seo' ),
            'add_img_alt'               => __( 'automatic image alt text', 'hiperlink-seo' ),
            'add_img_title'             => __( 'automatic image titles', 'hiperlink-seo' ),
        );
        foreach ( $unsupported as $key => $label ) {
            if ( on( $gn[ $key ] ?? '' ) ) {
                /* translators: %s: a Rank Math feature, such as "automatic image alt text" */
                $notes[] = sprintf( __( 'Rank Math\'s %s is not carried over.', 'hiperlink-seo' ), $label );
            }
        }
        if ( '' !== trim( (string) ( $gn['rss_before_content'] ?? '' ) . (string) ( $gn['rss_after_content'] ?? '' ) ) ) {
            $notes[] = __( 'The text Rank Math added to the RSS feed is not carried over.', 'hiperlink-seo' );
        }
    }
    if ( null !== $attachment ) {
        $meta['_attachment_pages'] = $attachment;
    }
    return array(
        'meta'        => $meta,
        'social'      => $social,
        'schema'      => $schema,
        'sitemaps'    => $sitemaps,
        'breadcrumbs' => $crumbs,
        'notes'       => $notes,
        'unknown'     => array_values( array_unique( $unknown ) ),
    );
}

/**
 * Rank Math's robots.txt replaces WordPress's whole file. Ours is kept as is (a text with User-agent lines replaces
 * WordPress's file, see the meta module), with Rank Math's sitemap address changed to WordPress's (get_sitemap_url()).
 * Left as it is when WordPress makes no sitemaps.
 */
function robots_txt_from_rank_math( $text ) {
    $text = trim( str_replace( "\r", '', $text ) );
    if ( '' === $text ) {
        return '';
    }
    $index = get_sitemap_url( 'index' );
    if ( ! $index ) {
        return $text;
    }
    return preg_replace_callback(
        '#^(\s*Sitemap:\s*)\S*?/sitemap_index\.xml\s*$#im',
        function ( $m ) use ( $index ) {
            return $m[1] . $index;
        },
        $text
    );
}

/**
 * Save the settings. An option of ours that is already saved is kept unless $overwrite. Returns the names of the
 * options written.
 */
function import_settings( $source, $overwrite = false, $dry = false ) {
    $from    = settings_from( $source );
    $options = array(
        Suite\META_OPTION         => $from['meta'],
        'hiperlink_seo_social'    => $from['social'],
        'hiperlink_seo_schema'    => $from['schema'],
        'hiperlink_seo_sitemaps'  => $from['sitemaps'],
        Suite\BREADCRUMBS_OPTION  => $from['breadcrumbs'],
    );
    $written = array();
    foreach ( $options as $name => $value ) {
        // An option the plugin made empty (so visitors' pages need no query for it) does not count as saved. A saved
        // option keeps every value it has and only gains settings it lacks (added by a later version of this plugin),
        // so importing again after an update fills them without undoing changes made here.
        $saved = get_option( $name, array() );
        $fill  = ! $overwrite && is_array( $saved ) && ! empty( $saved );
        if ( $fill ) {
            $robots = Suite\META_OPTION === $name && '' === (string) ( $saved['robots_txt'] ?? '' ) ? (string) ( $value['robots_txt'] ?? '' ) : '';
            $value  = array_diff_key( $value, $saved );
            // An empty robots.txt text is the default, not a choice: the imported text fills it.
            if ( '' !== $robots ) {
                $value['robots_txt'] = $robots;
            }
            if ( ! $value ) {
                continue;
            }
        }
        if ( Suite\META_OPTION === $name && array_key_exists( '_attachment_pages', $value ) ) {
            if ( ! $dry && null !== get_option( 'wp_attachment_pages_enabled', null ) ) { // wporg-ok: prefix WordPress core option (attachment pages, WordPress 6.4+); the import sets it only when the user imports the other plugin's attachment setting.
                update_option( 'wp_attachment_pages_enabled', (string) (int) $value['_attachment_pages'] );
            }
            unset( $value['_attachment_pages'] );
        }
        foreach ( array( 'image' => 'hiperlink_seo_social', 'logo' => 'hiperlink_seo_schema' ) as $key => $option ) {
            if ( $option === $name && ! empty( $value[ $key ] ) ) {
                $sized               = Suite\image_with_size( $value[ $key ] );
                $value[ $key ]       = $sized[0];
                $value[ $key . '_w' ] = $sized[1];
                $value[ $key . '_h' ] = $sized[2];
            }
        }
        if ( ! $dry ) {
            if ( $fill ) {
                update_option( $name, array_merge( $saved, $value ), true );
            } elseif ( null === get_option( $name, null ) ) {
                add_option( $name, $value, '', true );
            } else {
                update_option( $name, $value, true );
            }
        }
        $written[] = $name;
    }
    if ( ! $dry && ! empty( $from['meta']['strip_category_base'] ) ) {
        delete_option( 'rewrite_rules' );
    }
    return $written;
}

/** Preview: counts, examples and notes, without writing anything. */
function preview( $source ) {
    $posts   = count_posts( $source );
    $sample  = array();
    $unknown = array();
    foreach ( post_ids( $source, 0, 400 ) as $id ) {
        $found   = array();
        $values  = map_meta( $source, (array) get_post_meta( $id ), $found );
        $unknown = array_merge( $unknown, $found );
        if ( count( $sample ) < 8 && ( isset( $values['title'] ) || isset( $values['description'] ) || isset( $values['robots'] ) ) ) {
            $sample[] = array( $id, $values );
        }
    }
    $terms    = import_terms( $source, false, true );
    $settings = settings_from( $source );
    return array(
        'posts'    => $posts,
        'terms'    => $terms[0],
        'sample'   => $sample,
        'settings' => $settings,
        'unknown'  => array_values( array_unique( array_merge( $unknown, $terms[2], $settings['unknown'] ) ) ),
    );
}

/** Reading times Yoast SEO keeps in its indexable table: post ID => minutes (empty without that table). */
function yoast_reading_times() {
    static $times = null;
    if ( null !== $times ) {
        return $times;
    }
    global $wpdb;
    $times = array();
    $table = $wpdb->prefix . 'yoast_indexable';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the import reads Yoast SEO's table once.
    if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
        return $times;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the import reads Yoast SEO's table once.
    foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, estimated_reading_time_minutes AS m FROM %i WHERE object_type = %s AND estimated_reading_time_minutes > 0', $table, 'post' ) ) as $row ) {
        $times[ (int) $row->object_id ] = (int) $row->m;
    }
    return $times;
}
