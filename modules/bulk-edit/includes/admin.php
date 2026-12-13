<?php
/**
 * Bulk editing module, dashboard only: the tab with the table of titles and descriptions, and the forms that save the
 * table, export the CSV file and import it (admin-post.php, each with its own nonce).
 */

namespace Hiperlink\SEO\BulkEdit;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

/** Largest CSV file the import reads (bytes). */
const MAX_FILE = 4194304;

/** Names of the problems, for the filter and the marks under a field. */
function problem_labels() {
    return array(
        'title_missing'  => __( 'No title', 'hiperlink-seo' ),
        'title_long'     => __( 'Title too long', 'hiperlink-seo' ),
        'title_repeated' => __( 'Title repeated', 'hiperlink-seo' ),
        'desc_missing'   => __( 'No description', 'hiperlink-seo' ),
        'desc_long'      => __( 'Description too long', 'hiperlink-seo' ),
        'desc_short'     => __( 'Description too short', 'hiperlink-seo' ),
        'desc_repeated'  => __( 'Description repeated', 'hiperlink-seo' ),
    );
}

/** The list the request asks for: source, problem and search, from the address (only chooses what is shown). */
function request_view() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only choose which rows are shown.
    $sources = sources();
    $source  = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
    if ( ! isset( $sources[ $source ] ) ) {
        $source = isset( $sources['pt:page'] ) ? 'pt:page' : (string) key( $sources );
    }
    $show = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : '';
    if ( '' !== $show && 'any' !== $show && ! isset( problem_labels()[ $show ] ) ) {
        $show = '';
    }
    $search = isset( $_GET['find'] ) ? sanitize_text_field( wp_unslash( $_GET['find'] ) ) : '';
    $page   = isset( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1;
    // phpcs:enable
    return compact( 'source', 'show', 'search', 'page' );
}

function view_url( $view, $changes = array() ) {
    $view = array_merge( $view, $changes );
    $args = array(
        'source' => $view['source'],
        'show'   => $view['show'],
        'find'   => $view['search'],
        'pg'     => $view['page'] > 1 ? $view['page'] : '',
    );
    return add_query_arg( array_map( 'rawurlencode', array_filter( $args, 'strlen' ) ), \Hiperlink\SEO\tab_url( 'bulk-edit' ) );
}

/** The notice after a save or an import (kept for this user for a minute). */
function result_notice() {
    $key    = 'hiperlink_seo_bulk_' . get_current_user_id();
    $result = get_transient( $key );
    if ( ! is_array( $result ) ) {
        return;
    }
    delete_transient( $key );
    if ( ! empty( $result['error'] ) ) {
        echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $result['error'] ) . '</p></div>';
        return;
    }
    $parts = array(
        /* translators: %d: number of values saved */
        sprintf( _n( '%d value saved.', '%d values saved.', (int) $result['saved'], 'hiperlink-seo' ), (int) $result['saved'] ),
    );
    if ( ! empty( $result['skipped'] ) ) {
        /* translators: %d: number of rows */
        $parts[] = sprintf( _n( '%d row was skipped: it is not a post or term you may edit.', '%d rows were skipped: they are not posts or terms you may edit.', (int) $result['skipped'], 'hiperlink-seo' ), (int) $result['skipped'] );
    }
    if ( ! empty( $result['changed'] ) ) {
        /* translators: %d: number of values */
        $parts[] = sprintf( _n( '%d value was not saved, because someone changed it after this page was opened. Check it and save again.', '%d values were not saved, because someone changed them after this page was opened. Check them and save again.', (int) $result['changed'], 'hiperlink-seo' ), (int) $result['changed'] );
    }
    $type = empty( $result['skipped'] ) && empty( $result['changed'] ) ? 'success' : 'warning';
    echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( implode( ' ', $parts ) ) . '</p></div>';
}

function remember( $result ) {
    set_transient( 'hiperlink_seo_bulk_' . get_current_user_id(), $result, MINUTE_IN_SECONDS );
}

/** A length under a field: "57 characters" in red over the limit. */
function print_length_mark( $text, $max, $id ) {
    $n = mb_strlen( $text );
    /* translators: 1: characters, 2: recommended maximum */
    $label = sprintf( __( '%1$d of about %2$d characters', 'hiperlink-seo' ), $n, $max );
    echo '<span class="hl-bulk-len" id="' . esc_attr( $id ) . '" data-max="' . esc_attr( (string) $max ) . '"' . ( $n > $max ? ' style="color:#b32d2e"' : '' ) . '>' . esc_html( $label ) . '</span>';
}

/** Prints attributes of a field, each value escaped as it is printed. */
function print_attrs( array $attrs ) {
    foreach ( $attrs as $name => $value ) {
        echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
    }
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Suite\other_seo_notice();
    if ( '' === Suite\other_seo() && ! \Hiperlink\SEO\module_enabled( 'meta' ) ) {
        echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( sprintf(
            /* translators: %s: link to the module list */
            __( 'Titles and descriptions saved here are printed by the Titles and meta module, which is off. Turn it on in the <a href="%s">module list</a>.', 'hiperlink-seo' ),
            esc_url( \Hiperlink\SEO\tab_url() )
        ) ) . '</p></div>';
    }
    result_notice();
    $view    = request_view();
    $sources = sources();
    if ( ! $sources ) {
        return;
    }
    list( $items, $more ) = items( $view['source'] );
    $problems             = problems( $items );
    $rows                 = filter( $items, $problems, $view['show'], $view['search'] );
    $labels               = problem_labels();

    echo '<p>' . esc_html__( 'An empty field uses the template of the Titles and meta tab; the grey text in it is what search engines get then. Search results show about 60 characters of a title and 160 of a description.', 'hiperlink-seo' ) . '</p>';

    // The choice of list: a GET form on the settings page.
    echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin:12px 0">';
    echo '<input type="hidden" name="page" value="' . esc_attr( \Hiperlink\SEO\PAGE ) . '"><input type="hidden" name="tab" value="bulk-edit">';
    echo '<p style="margin:0"><label for="hl-bulk-source">' . esc_html__( 'List', 'hiperlink-seo' ) . '</label><br><select id="hl-bulk-source" name="source">';
    foreach ( $sources as $value => $label ) {
        echo '<option value="' . esc_attr( $value ) . '"' . selected( $view['source'], $value, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select></p><p style="margin:0"><label for="hl-bulk-show">' . esc_html__( 'Show', 'hiperlink-seo' ) . '</label><br><select id="hl-bulk-show" name="show">';
    echo '<option value="">' . esc_html__( 'All', 'hiperlink-seo' ) . '</option><option value="any"' . selected( $view['show'], 'any', false ) . '>' . esc_html__( 'With a problem', 'hiperlink-seo' ) . '</option>';
    foreach ( $labels as $value => $label ) {
        echo '<option value="' . esc_attr( $value ) . '"' . selected( $view['show'], $value, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select></p><p style="margin:0"><label for="hl-bulk-find">' . esc_html__( 'Search', 'hiperlink-seo' ) . '</label><br><input type="search" id="hl-bulk-find" name="find" value="' . esc_attr( $view['search'] ) . '"></p>';
    echo '<p style="margin:0"><button type="submit" class="button">' . esc_html__( 'Show', 'hiperlink-seo' ) . '</button></p></form>';

    // Counts of the problems, each a link to its rows.
    $counts = array_fill_keys( array_keys( $labels ), 0 );
    foreach ( $problems as $list ) {
        foreach ( $list as $problem ) {
            ++$counts[ $problem ];
        }
    }
    $links = array();
    foreach ( array_filter( $counts ) as $problem => $count ) {
        $links[] = '<a href="' . esc_url( view_url( $view, array( 'show' => $problem, 'page' => 1 ) ) ) . '">' . esc_html( $labels[ $problem ] ) . '</a>: ' . (int) $count;
    }
    /* translators: %d: number of posts or terms */
    $checked = sprintf( _n( '%d item checked.', '%d items checked.', count( $items ), 'hiperlink-seo' ), count( $items ) );
    echo '<p>' . esc_html( $checked ) . ' ' . ( $links ? wp_kses_post( implode( ' · ', $links ) ) : esc_html__( 'No problems found.', 'hiperlink-seo' ) ) . '</p>';
    if ( $more ) {
        /* translators: %d: number of items */
        echo '<p class="description">' . esc_html( sprintf( __( 'Only the newest %d are listed and checked here; the export has the same ones.', 'hiperlink-seo' ), LIMIT ) ) . '</p>';
    }

    $total = count( $rows );
    $pages = max( 1, (int) ceil( $total / PER_PAGE ) );
    $page  = min( $view['page'], $pages );
    $rows  = array_slice( $rows, ( $page - 1 ) * PER_PAGE, PER_PAGE );

    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="hl-bulk-form">';
    echo '<input type="hidden" name="action" value="hiperlink_seo_bulk_save"><input type="hidden" name="back" value="' . esc_attr( view_url( $view, array( 'page' => $page ) ) ) . '">';
    wp_nonce_field( 'hiperlink_seo_bulk_save', 'hiperlink_seo_bulk_nonce' );
    echo '<table class="widefat striped"><thead><tr><th scope="col" style="width:22%">' . esc_html__( 'Name', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'SEO title', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Meta description', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    if ( ! $rows ) {
        echo '<tr><td colspan="3">' . esc_html__( 'Nothing to show.', 'hiperlink-seo' ) . '</td></tr>';
    }
    foreach ( $rows as $i => $item ) {
        list( $type, $id ) = parse_key( $item['key'] );
        $edit              = 'post' === $type ? get_edit_post_link( $id ) : get_edit_term_link( $id );
        $field             = 'hl-bulk-' . $i;
        echo '<tr><td><strong>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( '' !== $item['name'] ? $item['name'] : __( '(no title)', 'hiperlink-seo' ) ) . '</a>' : esc_html( $item['name'] ) ) . '</strong>';
        if ( 'future' === $item['status'] ) {
            echo ' — ' . esc_html__( 'Scheduled', 'hiperlink-seo' );
        }
        if ( '' !== $item['url'] ) {
            echo '<br><a href="' . esc_url( $item['url'] ) . '" class="description" style="word-break:break-all">' . esc_html( (string) wp_parse_url( $item['url'], PHP_URL_PATH ) ) . '</a>';
        }
        if ( $item['hidden'] ) {
            echo '<br><span class="description">' . esc_html__( 'Hidden from search engines', 'hiperlink-seo' ) . '</span>';
        }
        echo '</td>';
        foreach ( array( 'title' => TITLE_MAX, 'description' => DESC_MAX ) as $name => $max ) {
            $id_attr = $field . '-' . $name;
            $marks   = array();
            foreach ( $problems[ $item['key'] ] ?? array() as $problem ) {
                if ( 0 === strpos( $problem, 'title' === $name ? 'title_' : 'desc_' ) ) {
                    $marks[] = $labels[ $problem ];
                }
            }
            $label = 'title' === $name
                /* translators: %s: name of a post or term */
                ? sprintf( __( 'SEO title of %s', 'hiperlink-seo' ), $item['name'] )
                /* translators: %s: name of a post or term */
                : sprintf( __( 'Meta description of %s', 'hiperlink-seo' ), $item['name'] );
            echo '<td><label class="screen-reader-text" for="' . esc_attr( $id_attr ) . '">' . esc_html( $label ) . '</label>';
            $attrs = array(
                'id'               => $id_attr,
                'class'            => 'hl-bulk-field large-text',
                'name'             => 'rows[' . $item['key'] . '][' . $name . ']',
                'placeholder'      => $item[ $name . '_shown' ],
                'data-shown'       => '' === $item[ $name ] ? $item[ $name . '_shown' ] : '',
                'aria-describedby' => $id_attr . '-len',
            );
            if ( 'title' === $name ) {
                echo '<input type="text"';
                print_attrs( $attrs );
                echo ' value="' . esc_attr( $item['title'] ) . '">';
            } else {
                echo '<textarea rows="2"';
                print_attrs( $attrs );
                echo '>' . esc_textarea( $item['description'] ) . '</textarea>';
            }
            echo '<input type="hidden" name="' . esc_attr( 'orig[' . $item['key'] . '][' . $name . ']' ) . '" value="' . esc_attr( $item[ $name ] ) . '">';
            echo '<br>';
            print_length_mark( $item[ $name . '_shown' ], $max, $id_attr . '-len' );
            if ( $marks ) {
                echo ' <strong style="color:#b32d2e">' . esc_html( implode( ', ', $marks ) ) . '</strong>';
            }
            echo '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    if ( $pages > 1 ) {
        $links = paginate_links(
            array(
                'base'      => add_query_arg( 'pg', '%#%', view_url( $view, array( 'page' => 1 ) ) ),
                'format'    => '',
                'current'   => $page,
                'total'     => $pages,
                'prev_text' => '‹',
                'next_text' => '›',
            )
        );
        echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Pages of the list', 'hiperlink-seo' ) . '"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></nav>';
    }
    if ( $rows ) {
        submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    }
    echo '</form>';

    echo '<h2>' . esc_html__( 'Edit in a spreadsheet', 'hiperlink-seo' ) . '</h2>';
    echo '<p>' . esc_html__( 'Export this list as a CSV file, change the seo_title and meta_description columns in Excel, LibreOffice or Google Sheets and import the file. Only changed values are saved, an empty cell removes the own value, and the other columns are for reading.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:16px">';
    echo '<input type="hidden" name="action" value="hiperlink_seo_bulk_export"><input type="hidden" name="source" value="' . esc_attr( $view['source'] ) . '">';
    wp_nonce_field( 'hiperlink_seo_bulk_export', 'hiperlink_seo_bulk_nonce' );
    /* translators: %s: name of the list, such as Pages */
    submit_button( sprintf( __( 'Export %s', 'hiperlink-seo' ), $sources[ $view['source'] ] ), 'secondary', 'submit', false );
    echo '</form>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" style="display:inline-block">';
    echo '<input type="hidden" name="action" value="hiperlink_seo_bulk_import"><input type="hidden" name="back" value="' . esc_attr( view_url( $view ) ) . '">';
    wp_nonce_field( 'hiperlink_seo_bulk_import', 'hiperlink_seo_bulk_nonce' );
    echo '<label for="hl-bulk-file">' . esc_html__( 'CSV file', 'hiperlink-seo' ) . '</label> <input type="file" id="hl-bulk-file" name="file" accept=".csv,text/csv" required> ';
    submit_button( __( 'Import file', 'hiperlink-seo' ), 'secondary', 'submit', false );
    echo '</form>';
}

/** Live lengths while typing, and a warning before leaving the page with unsaved changes (this tab only). */
function script( $hook ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether the script is added.
    if ( 'settings_page_' . \Hiperlink\SEO\PAGE !== $hook || ! isset( $_GET['tab'] ) || 'bulk-edit' !== $_GET['tab'] ) {
        return;
    }
    /* translators: 1: characters, 2: recommended maximum */
    $text = wp_json_encode( __( '%1$d of about %2$d characters', 'hiperlink-seo' ) );
    wp_add_inline_script( 'common', '(function(){var dirty=false;function u(f){var m=document.getElementById(f.getAttribute("aria-describedby"));if(!m)return;var v=f.value!==""?f.value:f.getAttribute("data-shown")||"",n=Array.from(v).length,x=+m.getAttribute("data-max");m.textContent=' . $text . '.replace("%1$d",n).replace("%2$d",x);m.style.color=n>x?"#b32d2e":"";}document.addEventListener("input",function(e){if(e.target.classList&&e.target.classList.contains("hl-bulk-field")){dirty=true;u(e.target);}});document.addEventListener("submit",function(e){if(e.target.id==="hl-bulk-form")dirty=false;});window.addEventListener("beforeunload",function(e){if(dirty){e.preventDefault();e.returnValue="";}});})();' );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\script' );

/** Where to go after a form: the list it came from (a page of this tab only). */
function back_url() {
    $back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers check the nonce first.
    $tab  = \Hiperlink\SEO\tab_url( 'bulk-edit' );
    return 0 === strpos( $back, $tab ) ? $back : $tab;
}

/** The forms are for administrators (the settings page); the nonce is checked before this. */
function check_capability() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), '', array( 'response' => 403 ) );
    }
}

/**
 * Saves the table: only the values changed on the page, and only when nobody saved another value for them since the
 * page was opened (the value the page showed is sent with it).
 */
function handle_save() {
    check_admin_referer( 'hiperlink_seo_bulk_save', 'hiperlink_seo_bulk_nonce' );
    check_capability();
    // Every value is plain text (clean() is sanitize_text_field()); keys are checked by parse_key() below.
    $rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? map_deep( wp_unslash( $_POST['rows'] ), 'sanitize_text_field' ) : array();
    $orig = isset( $_POST['orig'] ) && is_array( $_POST['orig'] ) ? map_deep( wp_unslash( $_POST['orig'] ), 'sanitize_text_field' ) : array();
    $result = array(
        'saved'   => 0,
        'skipped' => 0,
        'changed' => 0,
    );
    foreach ( $rows as $key => $fields ) {
        list( $type, $id ) = parse_key( (string) $key );
        if ( '' === $type || ! is_array( $fields ) ) {
            ++$result['skipped'];
            continue;
        }
        foreach ( array( 'title', 'description' ) as $field ) {
            if ( ! isset( $fields[ $field ] ) || ! is_string( $fields[ $field ] ) ) {
                continue;
            }
            $before = clean( $orig[ $key ][ $field ] ?? '' );
            $value  = clean( $fields[ $field ] );
            if ( $value === $before ) {
                continue;
            }
            if ( Suite\value( $type, $id, $field ) !== $before ) {
                ++$result['changed'];
                continue;
            }
            $done = save( (string) $key, $field, $value );
            if ( 'saved' === $done ) {
                ++$result['saved'];
            } elseif ( 'skipped' === $done ) {
                ++$result['skipped'];
            }
        }
    }
    remember( $result );
    wp_safe_redirect( back_url() );
    exit;
}
add_action( 'admin_post_hiperlink_seo_bulk_save', __NAMESPACE__ . '\handle_save' );

function handle_export() {
    check_admin_referer( 'hiperlink_seo_bulk_export', 'hiperlink_seo_bulk_nonce' );
    check_capability();
    $source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
    list( $kind, $name ) = parse_source( $source );
    if ( '' === $kind ) {
        wp_die( esc_html__( 'Choose a list first.', 'hiperlink-seo' ) );
    }
    list( $items ) = items( $source );
    $file          = sanitize_file_name( 'seo-' . $name . '-' . wp_date( 'Y-m-d' ) . '.csv' );
    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $file . '"' );
    header( 'X-Content-Type-Options: nosniff' );
    // A CSV download, not HTML: written to the response body as a stream (cells neutralised in csv_cell()).
    $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the response body, not a file.
    fwrite( $out, csv( $items, csv_separator() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- see above.
    fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
    exit;
}
add_action( 'admin_post_hiperlink_seo_bulk_export', __NAMESPACE__ . '\handle_export' );

/** Saves the values of an imported CSV file that differ from the saved ones. */
function handle_import() {
    check_admin_referer( 'hiperlink_seo_bulk_import', 'hiperlink_seo_bulk_nonce' );
    check_capability();
    // Only the temporary path and the error code are used; the path is checked with is_uploaded_file(). $_FILES is
    // not slashed by WordPress, so it is not unslashed (that would break a Windows path).
    $path  = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( $_FILES['file']['tmp_name'] ) : '';
    $error = isset( $_FILES['file']['error'] ) ? absint( $_FILES['file']['error'] ) : 0;
    if ( '' === $path || $error || ! is_uploaded_file( $path ) ) {
        remember( array( 'error' => __( 'The file did not arrive. Choose it again.', 'hiperlink-seo' ) ) );
    } elseif ( (int) filesize( $path ) > MAX_FILE ) {
        remember( array( 'error' => __( 'The file is larger than 4 MB. Export and import one list at a time.', 'hiperlink-seo' ) ) );
    } else {
        $changes = parse_csv( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local uploaded file.
        if ( is_wp_error( $changes ) ) {
            remember( array( 'error' => $changes->get_error_message() ) );
        } else {
            $result  = array(
                'saved'   => 0,
                'skipped' => 0,
            );
            $skipped = array();
            foreach ( $changes as $change ) {
                $done = save( $change[0], $change[1], $change[2] );
                if ( 'saved' === $done ) {
                    ++$result['saved'];
                } elseif ( 'skipped' === $done ) {
                    $skipped[ $change[0] ] = true;
                }
            }
            $result['skipped'] = count( $skipped );
            remember( $result );
        }
    }
    wp_safe_redirect( back_url() );
    exit;
}
add_action( 'admin_post_hiperlink_seo_bulk_import', __NAMESPACE__ . '\handle_import' );

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'bulk-edit', __NAMESPACE__ . '\render_tab' );
} );
