<?php
/**
 * Bulk editing module (dashboard and WP-CLI only): the SEO titles and meta descriptions of the posts of one post type
 * or the terms of one taxonomy, with what search engines get (the own value or the template of the Titles and meta
 * module), their length and the problems (too long, missing, repeated). They are edited in a table or exported to a
 * CSV file and imported back. Values are the same post and term meta as the SEO box in the editor. The tab and its
 * forms are in includes/admin.php.
 */

namespace Hiperlink\SEO\BulkEdit;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/seo.php';

/** Most items read for one list (the newest first): the checks for repeated titles compare these. */
const LIMIT = 2000;
/** Rows on one page of the table. */
const PER_PAGE = 50;
/** Lengths search results show (characters, as the counters of the SEO box). */
const TITLE_MAX = 60;
const DESC_MAX  = 160;
const DESC_MIN  = 50;
/** The CSV columns, in this order; the first one says which post or term a row is. */
const COLUMNS = array( 'object', 'url', 'name', 'seo_title', 'meta_description', 'title_shown', 'description_shown' );

/** What can be listed: 'pt:<post type>' and 'tax:<taxonomy>' => label. Public ones, without attachments. */
function sources() {
    $list = array();
    foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
        if ( 'attachment' !== $type->name ) {
            $list[ 'pt:' . $type->name ] = $type->labels->name;
        }
    }
    foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
        if ( 'post_format' !== $taxonomy->name && ! empty( $taxonomy->show_ui ) ) {
            $list[ 'tax:' . $taxonomy->name ] = $taxonomy->labels->name;
        }
    }
    return $list;
}

/** A source split into array( 'pt'|'tax', name ); array( '', '' ) when it is not one of sources(). */
function parse_source( $source ) {
    $source = (string) $source;
    if ( ! isset( sources()[ $source ] ) ) {
        return array( '', '' );
    }
    return explode( ':', $source, 2 );
}

/** The title and description search engines get for a post or term: the own value, else the template. */
function shown( $object, $own_title, $own_description ) {
    if ( $object instanceof \WP_Term ) {
        $title       = '' !== $own_title ? $own_title : (string) Suite\tax_setting( $object->taxonomy, 'title' );
        $description = '' !== $own_description ? $own_description : (string) Suite\tax_setting( $object->taxonomy, 'description' );
    } else {
        $title       = '' !== $own_title ? $own_title : (string) Suite\pt_setting( $object->post_type, 'title' );
        $description = '' !== $own_description ? $own_description : (string) Suite\pt_setting( $object->post_type, 'description' );
    }
    return array(
        '' !== $title ? Suite\render( $title, $object ) : '',
        '' !== $description ? Suite\shorten( Suite\render( $description, $object ), 320 ) : '',
    );
}

/** Whether search engines are told to leave the post or term out (its own robots, its canonical, the defaults). */
function hidden( $object ) {
    $type = $object instanceof \WP_Term ? 'term' : 'post';
    $id   = $object instanceof \WP_Term ? $object->term_id : $object->ID;
    $own  = Suite\robots_list( Suite\value( $type, $id, 'robots' ) );
    if ( in_array( 'noindex', $own, true ) ) {
        return true;
    }
    if ( in_array( 'index', $own, true ) ) {
        return false;
    }
    if ( '' !== Suite\value( $type, $id, 'canonical' ) ) {
        return true;
    }
    if ( $object instanceof \WP_Term ) {
        return Suite\term_default_noindex( $object );
    }
    return Suite\post_default_noindex( $object );
}

/** One row of the list for a post or term. */
function item( $object ) {
    $term  = $object instanceof \WP_Term;
    $type  = $term ? 'term' : 'post';
    $id    = $term ? (int) $object->term_id : (int) $object->ID;
    $title = Suite\value( $type, $id, 'title' );
    $desc  = Suite\value( $type, $id, 'description' );
    list( $shown_title, $shown_desc ) = shown( $object, $title, $desc );
    $link  = $term ? get_term_link( $object ) : get_permalink( $object );
    return array(
        'key'               => $type . ':' . $id,
        'name'              => Suite\plain( $term ? $object->name : $object->post_title ),
        'url'               => is_string( $link ) ? $link : '',
        'status'            => $term ? 'publish' : (string) $object->post_status,
        'title'             => $title,
        'description'       => $desc,
        'title_shown'       => $shown_title,
        'description_shown' => $shown_desc,
        'hidden'            => hidden( $object ),
    );
}

/**
 * The rows of a source, the newest first, at most $limit, and whether there were more. Published and scheduled posts;
 * all terms, also empty ones.
 */
function items( $source, $limit = LIMIT ) {
    list( $kind, $name ) = parse_source( $source );
    $objects             = array();
    if ( 'pt' === $kind ) {
        $objects = get_posts(
            array(
                'post_type'        => $name,
                'post_status'      => array( 'publish', 'future' ),
                'posts_per_page'   => $limit + 1,
                'orderby'          => 'date',
                'order'            => 'DESC',
                'suppress_filters' => false,
            )
        );
    } elseif ( 'tax' === $kind ) {
        $objects = get_terms(
            array(
                'taxonomy'   => $name,
                'hide_empty' => false,
                'number'     => $limit + 1,
                'orderby'    => 'name',
            )
        );
    }
    if ( ! is_array( $objects ) ) {
        return array( array(), false );
    }
    $more = count( $objects ) > $limit;
    return array( array_map( __NAMESPACE__ . '\item', array_slice( $objects, 0, $limit ) ), $more );
}

/**
 * The problems of each row: key => list of title_long, title_missing, title_repeated, desc_missing, desc_long,
 * desc_short, desc_repeated. Rows hidden from search engines have none (their snippet is never shown), and only
 * published rows count as repeats.
 */
function problems( $items ) {
    $seen = array(
        'title'       => array(),
        'description' => array(),
    );
    foreach ( $items as $item ) {
        if ( $item['hidden'] || 'publish' !== $item['status'] ) {
            continue;
        }
        foreach ( array( 'title', 'description' ) as $field ) {
            $text = mb_strtolower( $item[ $field . '_shown' ] );
            if ( '' !== $text ) {
                $seen[ $field ][ $text ] = ( $seen[ $field ][ $text ] ?? 0 ) + 1;
            }
        }
    }
    $out = array();
    foreach ( $items as $item ) {
        $list = array();
        if ( ! $item['hidden'] ) {
            $title = $item['title_shown'];
            $desc  = $item['description_shown'];
            if ( '' === $title ) {
                $list[] = 'title_missing';
            } elseif ( mb_strlen( $title ) > TITLE_MAX ) {
                $list[] = 'title_long';
            }
            if ( '' === $desc ) {
                $list[] = 'desc_missing';
            } elseif ( mb_strlen( $desc ) > DESC_MAX ) {
                $list[] = 'desc_long';
            } elseif ( mb_strlen( $desc ) < DESC_MIN ) {
                $list[] = 'desc_short';
            }
            if ( 'publish' === $item['status'] && '' !== $title && $seen['title'][ mb_strtolower( $title ) ] > 1 ) {
                $list[] = 'title_repeated';
            }
            if ( 'publish' === $item['status'] && '' !== $desc && $seen['description'][ mb_strtolower( $desc ) ] > 1 ) {
                $list[] = 'desc_repeated';
            }
        }
        $out[ $item['key'] ] = $list;
    }
    return $out;
}

/** The rows that have a problem ('' or 'all' for every row, 'any' for rows with one) and whose name or values have $search. */
function filter( $items, $problems, $show, $search = '' ) {
    $search = mb_strtolower( trim( (string) $search ) );
    return array_values(
        array_filter(
            $items,
            static function ( $item ) use ( $problems, $show, $search ) {
                $list = $problems[ $item['key'] ] ?? array();
                if ( 'any' === $show && ! $list ) {
                    return false;
                }
                if ( '' !== $show && 'all' !== $show && 'any' !== $show && ! in_array( $show, $list, true ) ) {
                    return false;
                }
                if ( '' === $search ) {
                    return true;
                }
                foreach ( array( 'name', 'title_shown', 'description_shown', 'url' ) as $field ) {
                    if ( false !== mb_strpos( mb_strtolower( $item[ $field ] ), $search ) ) {
                        return true;
                    }
                }
                return false;
            }
        )
    );
}

/** A row key ("post:12", "term:5") as array( type, id ); array( '', 0 ) when it is not one. */
function parse_key( $key ) {
    if ( ! is_string( $key ) || ! preg_match( '/^(post|term):([1-9]\d*)$/', $key, $m ) ) {
        return array( '', 0 );
    }
    return array( $m[1], (int) $m[2] );
}

/** A title or description as saved: one line of plain text (the same as the SEO box saves). */
function clean( $value ) {
    return sanitize_text_field( (string) $value );
}

/**
 * Saves the own title or description of a post or term ('' deletes it). Returns 'saved', 'same' or 'skipped' (the
 * key is not a post or term this user may edit, or the post is in the bin).
 */
function save( $key, $field, $value ) {
    list( $type, $id ) = parse_key( $key );
    if ( '' === $type || ! in_array( $field, array( 'title', 'description' ), true ) ) {
        return 'skipped';
    }
    if ( 'post' === $type ) {
        $post = get_post( $id );
        if ( ! $post || 'trash' === $post->post_status || 'revision' === $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
            return 'skipped';
        }
    } elseif ( ! get_term( $id ) instanceof \WP_Term || ! current_user_can( 'edit_term', $id ) ) {
        return 'skipped';
    }
    $value = clean( $value );
    if ( Suite\value( $type, $id, $field ) === $value ) {
        return 'same';
    }
    if ( '' === $value ) {
        'post' === $type ? delete_post_meta( $id, Suite\PREFIX . $field ) : delete_term_meta( $id, Suite\PREFIX . $field );
    } else {
        'post' === $type ? update_post_meta( $id, Suite\PREFIX . $field, $value ) : update_term_meta( $id, Suite\PREFIX . $field, $value );
    }
    return 'saved';
}

/* CSV: one row per post or term, in the columns of COLUMNS. */

/** The separator a spreadsheet in the site's language expects: ";" where the decimal mark is a comma (Croatian Excel). */
function csv_separator() {
    global $wp_locale;
    $decimal = isset( $wp_locale->number_format['decimal_point'] ) ? (string) $wp_locale->number_format['decimal_point'] : '.';
    return ',' === $decimal ? ';' : ',';
}

/**
 * A cell that a spreadsheet would run as a formula (it starts with = + - @, a tab or a return) gets an apostrophe in
 * front, which spreadsheets hide; the import takes it off again.
 */
function csv_cell( $value ) {
    $value = (string) $value;
    return '' !== $value && ( false !== strpos( '=+-@', $value[0] ) || "\t" === $value[0] || "\r" === $value[0] ) ? "'" . $value : $value;
}

function csv_uncell( $value ) {
    $value = (string) $value;
    return strlen( $value ) > 1 && "'" === $value[0] && ( false !== strpos( '=+-@', $value[1] ) || "\t" === $value[1] || "\r" === $value[1] ) ? substr( $value, 1 ) : $value;
}

/** One CSV line (RFC 4180: cells with the separator, a quote or a line break are quoted). */
function csv_line( $cells, $separator ) {
    $out = array();
    foreach ( $cells as $cell ) {
        $cell  = csv_cell( $cell );
        $out[] = preg_match( '/[' . preg_quote( $separator, '/' ) . '"\r\n]/', $cell ) ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
    }
    return implode( $separator, $out ) . "\r\n";
}

/**
 * The whole export of a list of rows. It starts with a byte order mark, so Excel opens the UTF-8 text with the
 * letters č, ć, ž, š and đ.
 */
function csv( $items, $separator = ',' ) {
    $out = "\xEF\xBB\xBF" . csv_line( COLUMNS, $separator );
    foreach ( $items as $item ) {
        $out .= csv_line( array( $item['key'], $item['url'], $item['name'], $item['title'], $item['description'], $item['title_shown'], $item['description_shown'] ), $separator );
    }
    return $out;
}

/**
 * The values of a CSV file to save: list of array( key, field, value ). The separator is found in the header line
 * (comma or semicolon), the header must have the object column and a title or description column, and a cell that
 * is missing from a row changes nothing. Returns a WP_Error when the file is not such a CSV file.
 */
function parse_csv( $text, $max_rows = 10000 ) {
    $text = (string) $text;
    if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
        $text = substr( $text, 3 );
    }
    if ( ! preg_match( '//u', $text ) ) {
        // Saved by a spreadsheet in Windows-1250 (Central European), the default of older Excel in Croatian.
        // mbstring has no Windows-1250; iconv has (when PHP has iconv, as almost every host does).
        $converted = function_exists( 'iconv' ) ? @iconv( 'Windows-1250', 'UTF-8', $text ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a text that is not Windows-1250 either is reported below.
        if ( ! is_string( $converted ) || ! preg_match( '//u', $converted ) ) {
            return new \WP_Error( 'encoding', __( 'The file is not text in UTF-8.', 'hiperlink-seo' ) );
        }
        $text = $converted;
    }
    $first     = (string) strtok( $text, "\n" );
    $separator = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';
    $handle    = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- an in-memory stream for fgetcsv.
    fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- see above.
    rewind( $handle );
    $header = fgetcsv( $handle, 0, $separator, '"', '' );
    $header = is_array( $header ) ? array_map( static function ( $cell ) {
        return strtolower( trim( (string) $cell ) );
    }, $header ) : array();
    $column = array_flip( $header );
    if ( ! isset( $column['object'] ) || ! ( isset( $column['seo_title'] ) || isset( $column['meta_description'] ) ) ) {
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
        return new \WP_Error( 'columns', __( 'The file has no object column with a seo_title or meta_description column. Start from an exported file.', 'hiperlink-seo' ) );
    }
    $changes = array();
    $rows    = 0;
    while ( ( $row = fgetcsv( $handle, 0, $separator, '"', '' ) ) !== false && $rows < $max_rows ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- reading line by line.
        if ( array( null ) === $row ) {
            continue;
        }
        ++$rows;
        $key = trim( (string) ( $row[ $column['object'] ] ?? '' ) );
        foreach ( array( 'seo_title' => 'title', 'meta_description' => 'description' ) as $name => $field ) {
            if ( isset( $column[ $name ] ) && array_key_exists( $column[ $name ], $row ) ) {
                $changes[] = array( $key, $field, csv_uncell( (string) $row[ $column[ $name ] ] ) );
            }
        }
    }
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
    return $changes;
}

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
