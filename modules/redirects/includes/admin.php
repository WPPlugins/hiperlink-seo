<?php
/**
 * Redirects module: the Settings > SEO > Redirects tab and its actions (admin-post.php, with a nonce each).
 */

namespace Hiperlink\SEO\Redirects;

defined( 'ABSPATH' ) || exit;

const ACTION    = 'hiperlink_seo_redirects';
const SHOW_ROWS = 100;

function sanitize_settings( $input ) {
    $input = is_array( $input ) ? $input : array();
    $size  = isset( $input['log_size'] ) ? (int) $input['log_size'] : 500;
    return array(
        'auto'     => empty( $input['auto'] ) ? 0 : 1,
        'log'      => empty( $input['log'] ) ? 0 : 1,
        'query'    => empty( $input['query'] ) ? 0 : 1,
        'log_size' => min( 5000, max( 50, $size ) ),
    );
}

function register_settings() {
    register_setting( 'hiperlink_seo_redirects', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Redirects\sanitize_settings' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** Other redirect managers that would answer the same addresses. */
function conflicts() {
    $found = array();
    if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'redirections' ) ) {
        $found[] = __( 'the Redirections module of Rank Math', 'hiperlink-seo' );
    }
    if ( defined( 'REDIRECTION_VERSION' ) ) {
        $found[] = __( 'the Redirection plugin', 'hiperlink-seo' );
    }
    if ( defined( 'WPSEO_PREMIUM_VERSION' ) ) {
        $found[] = __( 'the redirect manager of Yoast SEO Premium', 'hiperlink-seo' );
    }
    return $found;
}

function tab_url( $args = array() ) {
    return add_query_arg( $args, \Hiperlink\SEO\tab_url( 'redirects' ) );
}

function back( $args ) {
    wp_safe_redirect( tab_url( $args ) );
    exit;
}

/**
 * The body of a text download (server rules or CSV, sent with a text/plain or text/csv type and as an attachment, not
 * HTML), written to the response as a stream. CSV cells are neutralised in csv_cell().
 */
/**
 * A regular expression from the redirect form (the filter_var() FILTER_CALLBACK in handle()): without control characters
 * (tab, newline, NUL and the rest of 0x00-0x1F, 0x7F) and invalid UTF-8. <, > and % stay: (?<name>...), (?<=...)
 * and %XX octets are part of patterns.
 */
function sanitize_pattern( $value ) {
    return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $value ) ) );
}

/** A path or address from the redirect form: as sanitize_pattern(), and without tags. %XX octets stay (/caf%C3%A9/). */
function sanitize_path( $value ) {
    return sanitize_pattern( wp_strip_all_tags( (string) $value ) );
}

function download_body( $text ) {
    $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the response body, not a file.
    fwrite( $out, (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- see above.
    fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
}

/** One handler for every button and form of the tab. */
function handle() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( ACTION );
    install();
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above with check_admin_referer().
    $do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
    switch ( $do ) {
        case 'add':
            $regex = ! empty( $_POST['regex'] );
            // A regular expression keeps <, > and %, and a path or address keeps its %XX octets (/caf%C3%A9/):
            // sanitize_text_field() would silently remove them. sanitize_pattern() and sanitize_path() take control
            // characters and invalid UTF-8 from both, and tags from a path or address. save_rule() then refuses
            // patterns that do not compile or are slow, and sources and targets that are not a path or an address
            // (clean_target() keeps only a path or an http(s) address).
            $source = isset( $_POST['source'] ) && is_string( $_POST['source'] ) ? (string) filter_var( wp_unslash( $_POST['source'] ), FILTER_CALLBACK, array( 'options' => $regex ? __NAMESPACE__ . '\sanitize_pattern' : __NAMESPACE__ . '\sanitize_path' ) ) : '';
            $target = isset( $_POST['target'] ) ? trim( wp_check_invalid_utf8( wp_strip_all_tags( wp_unslash( $_POST['target'] ) ) ) ) : '';
            $code   = isset( $_POST['code'] ) ? (int) $_POST['code'] : 301;
            $old    = isset( $_POST['id'] ) ? get_rule( (int) $_POST['id'] ) : null;
            // An edited rule keeps how it treats the query string and spelling, and its origin, while its source stays.
            $same   = $old && (string) $old->source . ( '' !== (string) $old->source_query ? '?' . $old->source_query : '' ) === $source && (bool) $old->regex === $regex;
            $more   = $same ? array( 'query' => (string) $old->query_mode, 'path' => (int) $old->path_flags ) : array();
            $id     = save_rule( $source, $target, $code, $regex, $same ? (string) $old->origin : 'manual', false, $more );
            if ( is_wp_error( $id ) ) {
                back( array( 'msg' => 'error', 'error' => $id->get_error_code(), 'source' => rawurlencode( $source ) ) + ( $old ? array( 'edit' => (int) $old->id ) : array() ) );
            }
            if ( $old && (int) $old->id !== (int) $id ) {
                // The source changed: the rule now lives in a new row.
                delete_rule( (int) $old->id );
            }
            if ( $old ) {
                back( array( 'msg' => 'edited' ) );
            }
            if ( ! empty( $_POST['from_log'] ) ) {
                delete_logged( sanitize_key( wp_unslash( $_POST['from_log'] ) ) );
            }
            back( array( 'msg' => 'added' ) );
            break;
        case 'delete':
            delete_rule( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 );
            back( array( 'msg' => 'deleted' ) );
            break;
        case 'import-redirection':
            list( $done, $skipped ) = import_redirection();
            back( array( 'msg' => 'imported', 'done' => $done, 'skipped' => $skipped ) );
            break;
        case 'import-rank-math':
            list( $done, $skipped ) = import_rank_math( ! empty( $_POST['anyway'] ) );
            back( array( 'msg' => 'imported', 'done' => $done, 'skipped' => $skipped ) );
            break;
        case 'import-csv':
            // Only the temporary path (checked with is_uploaded_file()) and the size are used. $_FILES is not slashed
            // by WordPress, so it is not unslashed (that would break a Windows path).
            $file = isset( $_FILES['csv']['tmp_name'] ) && is_string( $_FILES['csv']['tmp_name'] ) ? sanitize_text_field( $_FILES['csv']['tmp_name'] ) : '';
            $size = isset( $_FILES['csv']['size'] ) ? absint( $_FILES['csv']['size'] ) : 0;
            if ( '' === $file || ! is_uploaded_file( $file ) || $size > MB_IN_BYTES ) {
                back( array( 'msg' => 'error', 'error' => 'csv' ) );
            }
            list( $done, $skipped, $left ) = import_rows( parse_csv( (string) file_get_contents( $file ) ), 'csv', ! empty( $_POST['external'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- an uploaded file in PHP's temporary folder.
            back( array( 'msg' => 'imported-csv', 'done' => $done, 'skipped' => $skipped, 'left' => $left ) );
            break;
        case 'export-htaccess':
        case 'export-nginx':
            nocache_headers();
            header( 'Content-Type: text/plain; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="redirects-' . ( 'export-nginx' === $do ? 'nginx.conf' : 'htaccess.txt' ) . '"' );
            download_body( 'export-nginx' === $do ? build_nginx( rules() ) : build_htaccess( rules() ) );
            exit;
        case 'export-csv':
            nocache_headers();
            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
            download_body( build_csv( rules() ) );
            exit;
        case 'delete-404':
            delete_logged( isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '' );
            back( array( 'msg' => 'log-deleted', 'view' => 'log' ) );
            break;
        case 'clear-404':
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', log_table() ) );
            back( array( 'msg' => 'log-cleared', 'view' => 'log' ) );
            break;
    }
    // phpcs:enable
    back( array() );
}
add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\handle' );

function delete_logged( $key ) {
    global $wpdb;
    if ( preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        $wpdb->delete( log_table(), array( 'path_key' => $key ) );
    }
}

/** A page of the 404 log, newest first, with $order 'hits' the most asked for first, with 'bots' the most crawled. */
function logged( $limit = SHOW_ROWS, $offset = 0, $order = '' ) {
    global $wpdb;
    if ( (int) get_option( DB_OPTION, 0 ) < DB_VERSION ) {
        return array();
    }
    if ( 'bots' === $order ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY bots DESC, hits DESC, last_seen DESC, path_key ASC LIMIT %d OFFSET %d', log_table(), $limit, $offset ) );
    }
    if ( 'hits' === $order ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC, last_seen DESC, path_key ASC LIMIT %d OFFSET %d', log_table(), $limit, $offset ) );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY last_seen DESC, path_key ASC LIMIT %d OFFSET %d', log_table(), $limit, $offset ) );
}

function count_logged() {
    global $wpdb;
    if ( (int) get_option( DB_OPTION, 0 ) < DB_VERSION ) {
        return 0;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables (or, for imports, the other plugin's), with prepared queries.
    return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', log_table() ) );
}

/**
 * The page of a list asked for (?paged=), from 1. With the list's $total, a page past the end is the last page, so an
 * old link or a list that got shorter does not show an empty list that says there is nothing.
 */
function current_page( $total = null ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging only.
    $page = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
    return null === $total ? $page : min( $page, max( 1, (int) ceil( (int) $total / SHOW_ROWS ) ) );
}

/** Links to the pages of a long list, SHOW_ROWS a page. */
function pager( $total, $args ) {
    $pages = (int) ceil( $total / SHOW_ROWS );
    if ( $pages < 2 ) {
        return;
    }
    $links = paginate_links(
        array(
            'base'      => add_query_arg( 'paged', '%#%', tab_url( $args ) ),
            'format'    => '',
            'current'   => min( current_page(), $pages ),
            'total'     => $pages,
            'mid_size'  => 2,
            'prev_text' => __( 'Previous page', 'hiperlink-seo' ),
            'next_text' => __( 'Next page', 'hiperlink-seo' ),
        )
    );
    echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Pages of the list', 'hiperlink-seo' ) . '"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></nav>';
}

/* The tab. */

/** A form posting one action with a nonce; $fields are hidden inputs. */
function button( $do, $label, $fields = array(), $class = 'secondary', $aria = '', $confirm = '' ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
    echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
    foreach ( $fields as $name => $value ) {
        echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
    }
    echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( ACTION ) ) . '">';
    // A plain button: many sit on one page, so none takes the shared id="submit"; $aria names what a row button acts on.
    $classes = 'button' . ( false !== strpos( $class, 'small' ) ? ' button-small' : '' ) . ( false !== strpos( $class, 'link-delete' ) ? ' button-link-delete' : '' );
    // A button that deletes asks once ($confirm is the question).
    echo '<button type="submit" class="' . esc_attr( $classes ) . '"' . ( '' !== $aria ? ' aria-label="' . esc_attr( $aria ) . '"' : '' ) . ( '' !== $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '" onclick="return window.confirm(this.dataset.confirm)"' : '' ) . '>' . esc_html( $label ) . '</button>';
    echo '</form>';
}

function code_label( $code ) {
    $labels = array(
        301 => __( 'Permanent (301)', 'hiperlink-seo' ),
        302 => __( 'Temporary (302)', 'hiperlink-seo' ),
        307 => __( 'Temporary, same request method (307)', 'hiperlink-seo' ),
        410 => __( 'Deleted for good (410)', 'hiperlink-seo' ),
    );
    return $labels[ (int) $code ] ?? (string) $code;
}

/** How a rule treats the query string, shown under its source; nothing for the usual rule. */
function query_label( $mode, $query ) {
    $labels = array(
        'exact'  => '' === $query ? __( 'only without a query string', 'hiperlink-seo' ) : __( 'only this query string', 'hiperlink-seo' ),
        'ignore' => __( 'any query string, not passed on', 'hiperlink-seo' ),
        'pass'   => __( 'any query string, passed on', 'hiperlink-seo' ),
    );
    return isset( $labels[ $mode ] ) ? '<br><small>' . esc_html( $labels[ $mode ] ) . '</small>' : '';
}

/** Path flags shown under a source: the case or trailing slash it must be written with. */
function path_label( $flags ) {
    $labels = array(
        PATH_CASE              => __( 'same case only', 'hiperlink-seo' ),
        PATH_SLASH             => __( 'same trailing slash only', 'hiperlink-seo' ),
        PATH_CASE | PATH_SLASH => __( 'same case and trailing slash only', 'hiperlink-seo' ),
    );
    return isset( $labels[ (int) $flags ] ) ? '<br><small>' . esc_html( $labels[ (int) $flags ] ) . '</small>' : '';
}

function origin_label( $origin ) {
    $labels = array(
        'manual'      => __( 'added by hand', 'hiperlink-seo' ),
        'auto'        => __( 'address changed', 'hiperlink-seo' ),
        'redirection' => __( 'Redirection', 'hiperlink-seo' ),
        'rank-math'   => __( 'Rank Math', 'hiperlink-seo' ),
        'csv'         => __( 'CSV', 'hiperlink-seo' ),
        '404'         => __( '404 log', 'hiperlink-seo' ),
    );
    return $labels[ $origin ] ?? $origin;
}

function when( $datetime ) {
    return $datetime ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $datetime . ' UTC' ) ) : '';
}

function notice() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows the result of the redirect after an action.
    $msg = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : '';
    if ( '' === $msg ) {
        return;
    }
    $errors = array(
        'regex'   => __( 'The regular expression is not valid.', 'hiperlink-seo' ),
        'slow'    => __( 'This regular expression takes too long on long addresses. Start it with ^ and make it more specific, for example ^/blog/(.*)$ instead of (.*)(.*).', 'hiperlink-seo' ),
        'capture' => __( 'In the target of a regular expression, $1 and the like can fill in the path, not the site address, so visitors cannot choose where they are sent.', 'hiperlink-seo' ),
        'long'    => __( 'The source can be at most 255 characters long.', 'hiperlink-seo' ),
        'source'  => __( 'The source must be a path on this site, such as /old-page/.', 'hiperlink-seo' ),
        'target'  => __( 'The target must be a path on this site or a full http(s) address.', 'hiperlink-seo' ),
        'loop'    => __( 'This redirect would lead back to its own address.', 'hiperlink-seo' ),
        'csv'     => __( 'Choose a CSV file of at most 1 MB.', 'hiperlink-seo' ),
    );
    $error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
    $done  = isset( $_GET['done'] ) ? (int) $_GET['done'] : 0;
    $skip  = isset( $_GET['skipped'] ) ? (int) $_GET['skipped'] : 0;
    $left  = isset( $_GET['left'] ) ? (int) $_GET['left'] : 0;
    // phpcs:enable
    if ( 'imported-csv' === $msg && $left > 0 ) {
        /* translators: %s: number of redirects in the file that lead to other sites */
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( _n( '%s redirect in the file leads to another site and was not imported. Check the file, then import it again with "Also import redirects to other sites" ticked if it should be.', '%s redirects in the file lead to other sites and were not imported. Check the file, then import it again with "Also import redirects to other sites" ticked if they should be.', $left, 'hiperlink-seo' ), number_format_i18n( $left ) ) ) . '</p></div>';
    }
    $texts = array(
        'added'       => __( 'The redirect is saved.', 'hiperlink-seo' ),
        'edited'      => __( 'The changes to the redirect are saved.', 'hiperlink-seo' ),
        'deleted'     => __( 'The redirect is deleted.', 'hiperlink-seo' ),
        'log-deleted' => __( 'The address is removed from the 404 log.', 'hiperlink-seo' ),
        'log-cleared' => __( 'The 404 log is empty.', 'hiperlink-seo' ),
        /* translators: 1: number of redirects imported, 2: number of rows skipped */
        'imported'    => sprintf( __( 'Imported %1$s redirects; %2$s skipped (conditions, other kinds, invalid rows or the same source twice). Each keeps its own target, query string handling and hit count, as in the other plugin.', 'hiperlink-seo' ), number_format_i18n( $done ), number_format_i18n( $skip ) ),
        /* translators: 1: number of redirects imported, 2: number of rows skipped */
        'imported-csv' => sprintf( __( 'Imported %1$s redirects from the file; %2$s skipped (invalid rows or the same source twice).', 'hiperlink-seo' ), number_format_i18n( $done ), number_format_i18n( $skip ) ),
        'error'       => $errors[ $error ] ?? __( 'Nothing was saved.', 'hiperlink-seo' ),
    );
    echo '<div class="notice ' . ( 'error' === $msg ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $texts[ $msg ] ?? '' ) . '</p></div>';
}

/**
 * Why rows of the last import of this user were skipped: import_rows() keeps the list for one notice, which is shown
 * on the next view of the tab and then forgotten. It does not depend on the request.
 */
function import_reasons_notice() {
    $reasons = get_current_user_id() ? get_transient( 'hiperlink_seo_import_reasons_' . get_current_user_id() ) : false;
    if ( is_array( $reasons ) && $reasons ) {
        delete_transient( 'hiperlink_seo_import_reasons_' . get_current_user_id() );
        echo '<div class="notice notice-info"><p>' . esc_html__( 'Skipped, and why:', 'hiperlink-seo' ) . '</p><ul class="ul-disc">';
        foreach ( $reasons as $reason => $count ) {
            echo '<li>' . esc_html( $reason ) . ' (' . esc_html( number_format_i18n( (int) $count ) ) . ')</li>';
        }
        echo '</ul></div>';
    }
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    install();
    notice();
    import_reasons_notice();
    regex_overflow_notice();
    foreach ( conflicts() as $other ) {
        /* translators: %s: another redirect manager, such as "the Redirection plugin" */
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( __( 'Also active: %s. Hiperlink SEO answers first, so a source set up in both is redirected by Hiperlink SEO. Import the other rules below and turn the other redirect manager off, or keep each address in one place only.', 'hiperlink-seo' ), $other ) ) . '</p></div>';
    }
    if ( settings()['log'] && rank_math_monitor_on() ) {
        /* translators: %s: link to the Settings view of the Redirects tab */
        echo '<div class="notice notice-warning is-dismissible"><p>' . wp_kses_post( sprintf( __( 'Rank Math\'s 404 Monitor is on too, so the same 404s are logged twice. Keep one log: turn the 404 log off in %s here, or the 404 Monitor in Rank Math.', 'hiperlink-seo' ), '<a href="' . esc_url( tab_url( array( 'view' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'hiperlink-seo' ) . '</a>' ) ) . '</p></div>';
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the view.
    $view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
    $views = array(
        ''         => __( 'Redirects', 'hiperlink-seo' ),
        'log'      => __( '404 log', 'hiperlink-seo' ),
        'transfer' => __( 'Import and export', 'hiperlink-seo' ),
        'settings' => __( 'Settings', 'hiperlink-seo' ),
    );
    $view  = isset( $views[ $view ] ) ? $view : '';
    $last  = array_key_last( $views );
    echo '<ul class="subsubsub">';
    foreach ( $views as $id => $label ) {
        echo '<li><a href="' . esc_url( tab_url( $id ? array( 'view' => $id ) : array() ) ) . '"' . ( $view === $id ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>' . ( $last !== $id ? ' | ' : '' ) . '</li>';
    }
    echo '</ul><div class="clear"></div>';
    call_user_func( __NAMESPACE__ . '\view_' . ( '' === $view ? 'rules' : $view ) );
}

function view_rules() {
    // Read as the save reads it (handle()), so %XX octets survive a refill after an error; the field escapes it.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- fills the form from the 404 log link or after an error; printed with esc_attr().
    $source = isset( $_GET['source'] ) ? trim( wp_check_invalid_utf8( wp_strip_all_tags( wp_unslash( $_GET['source'] ) ) ) ) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $from = isset( $_GET['from_log'] ) ? sanitize_key( wp_unslash( $_GET['from_log'] ) ) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only fills the form with a rule to edit; saving checks the nonce.
    $edit = isset( $_GET['edit'] ) ? get_rule( (int) $_GET['edit'] ) : null;
    $code = 301;
    $was  = '';
    $regx = false;
    if ( $edit ) {
        $source = (string) $edit->source . ( '' !== (string) $edit->source_query ? '?' . $edit->source_query : '' );
        $was    = (string) $edit->target;
        $code   = (int) $edit->code;
        $regx   = (bool) $edit->regex;
    }
    echo '<h2>' . esc_html( $edit ? __( 'Edit redirect', 'hiperlink-seo' ) : __( 'Add a redirect', 'hiperlink-seo' ) ) . '</h2>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="do" value="add"><input type="hidden" name="from_log" value="' . esc_attr( $from ) . '"><input type="hidden" name="id" value="' . esc_attr( $edit ? (int) $edit->id : 0 ) . '">';
    wp_nonce_field( ACTION );
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="hl-redirect-source">' . esc_html__( 'Source', 'hiperlink-seo' ) . '</label></th><td><input type="text" class="regular-text code" id="hl-redirect-source" name="source" value="' . esc_attr( $source ) . '" placeholder="' . esc_attr__( '/old-page/', 'hiperlink-seo' ) . '" required aria-describedby="hl-redirect-source-desc">';
    echo '<p class="description" id="hl-redirect-source-desc">' . esc_html__( 'A path on this site. Case and a trailing slash do not matter. A source with a query string, such as /page/?id=5, answers only that query string; any other source answers the path with any query string.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row"><label for="hl-redirect-target">' . esc_html__( 'Target', 'hiperlink-seo' ) . '</label></th><td><input type="text" class="regular-text code" id="hl-redirect-target" name="target" value="' . esc_attr( $was ) . '" placeholder="' . esc_attr__( '/new-page/', 'hiperlink-seo' ) . '" aria-describedby="hl-redirect-target-desc">';
    echo '<p class="description" id="hl-redirect-target-desc">' . esc_html__( 'A path on this site or a full address. Leave it empty for "Deleted for good". A target that is itself redirected is followed, so there are no chains.', 'hiperlink-seo' ) . '</p></td></tr>';
    // The two types most sites need come first; the temporary ones are under "Other".
    echo '<tr><th scope="row"><label for="hl-redirect-code">' . esc_html__( 'Type', 'hiperlink-seo' ) . '</label></th><td><select id="hl-redirect-code" name="code">';
    foreach ( array( 301, 410 ) as $option ) {
        echo '<option value="' . esc_attr( $option ) . '"' . selected( $code, $option, false ) . '>' . esc_html( code_label( $option ) ) . '</option>';
    }
    echo '<optgroup label="' . esc_attr__( 'Other', 'hiperlink-seo' ) . '">';
    foreach ( array( 302, 307 ) as $option ) {
        echo '<option value="' . esc_attr( $option ) . '"' . selected( $code, $option, false ) . '>' . esc_html( code_label( $option ) ) . '</option>';
    }
    echo '</optgroup></select></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Regular expression', 'hiperlink-seo' ) . '</th><td><label><input type="checkbox" name="regex" value="1"' . checked( $regx, true, false ) . ' aria-describedby="hl-redirect-regex-desc"> ' . esc_html__( 'The source is a regular expression', 'hiperlink-seo' ) . '</label>';
    echo '<p class="description" id="hl-redirect-regex-desc">' . esc_html__( 'Matched against the path, without case, for example ^/blog/(.*)$ with the target /news/$1. Exact sources are checked first.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '</tbody></table>';
    if ( $edit ) {
        echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'hiperlink-seo' ) . '</button> <a class="button" href="' . esc_url( tab_url() ) . '">' . esc_html__( 'Cancel', 'hiperlink-seo' ) . '</a></p>';
    } else {
        submit_button( __( 'Add redirect', 'hiperlink-seo' ) );
    }
    echo '</form>';

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only filters the list.
    $search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
    $total  = count_rules( $search );
    $all    = '' === $search ? $total : count_rules();
    /* translators: %s: number of redirects */
    echo '<h2>' . esc_html( sprintf( __( 'Redirects (%s)', 'hiperlink-seo' ), number_format_i18n( $all ) ) ) . '</h2>';
    // A search box once the list has more than one page: a site with thousands of redirects finds one by its address.
    if ( $all > SHOW_ROWS || '' !== $search ) {
        echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" role="search"><input type="hidden" name="page" value="' . esc_attr( \Hiperlink\SEO\PAGE ) . '"><input type="hidden" name="tab" value="redirects">';
        echo '<p class="search-box"><label class="screen-reader-text" for="hl-redirect-search">' . esc_html__( 'Search redirects', 'hiperlink-seo' ) . '</label><input type="search" id="hl-redirect-search" name="s" value="' . esc_attr( $search ) . '"> <button type="submit" class="button">' . esc_html__( 'Search redirects', 'hiperlink-seo' ) . '</button></p></form><div class="clear"></div>';
    }
    if ( '' !== $search ) {
        /* translators: 1: number of redirects found, 2: the text searched for */
        echo '<p>' . esc_html( sprintf( _n( '%1$s redirect has "%2$s" in its source or target.', '%1$s redirects have "%2$s" in their source or target.', $total, 'hiperlink-seo' ), number_format_i18n( $total ), $search ) ) . ' <a href="' . esc_url( tab_url() ) . '">' . esc_html__( 'Show all', 'hiperlink-seo' ) . '</a></p>';
    }
    $rules = rules( SHOW_ROWS, ( current_page( $total ) - 1 ) * SHOW_ROWS, $search );
    if ( ! $rules ) {
        if ( '' === $search ) {
            echo '<p>' . esc_html__( 'None yet. Add one above, import them, or change the address of a published page: the old address then gets a 301 by itself.', 'hiperlink-seo' ) . '</p>';
        }
        return;
    }
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Source', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Target', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Type', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Added', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Used by visitors', 'hiperlink-seo' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'hiperlink-seo' ) . '</span></th></tr></thead><tbody>';
    foreach ( $rules as $rule ) {
        echo '<tr><td><code>' . esc_html( $rule->source . ( '' !== (string) $rule->source_query ? '?' . $rule->source_query : '' ) ) . '</code>' . ( $rule->regex ? ' <em>' . esc_html__( 'regex', 'hiperlink-seo' ) . '</em>' : '' ) . wp_kses_post( query_label( (string) $rule->query_mode, (string) $rule->source_query ) . path_label( (int) $rule->path_flags ) ) .'</td>';
        echo '<td>' . ( '' === $rule->target ? '&mdash;' : '<code>' . esc_html( $rule->target ) . '</code>' ) . '</td>';
        echo '<td>' . esc_html( code_label( $rule->code ) ) . '</td><td>' . esc_html( origin_label( $rule->origin ) ) . '</td>';
        /* translators: 1: number of times the redirect was used, 2: date and time of the last use */
        echo '<td>' . esc_html( $rule->hits ? sprintf( __( '%1$s, last %2$s', 'hiperlink-seo' ), number_format_i18n( (int) $rule->hits ), when( $rule->last_hit ) ) : __( 'not yet', 'hiperlink-seo' ) ) . '</td><td>';
        /* translators: %s: the source of a redirect, such as /old-page/ */
        echo '<a class="button button-small" href="' . esc_url( tab_url( array( 'edit' => (int) $rule->id ) ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Edit the redirect from %s', 'hiperlink-seo' ), $rule->source ) ) . '">' . esc_html__( 'Edit', 'hiperlink-seo' ) . '</a> ';
        /* translators: %s: the source of a redirect, such as /old-page/ */
        button( 'delete', __( 'Delete', 'hiperlink-seo' ), array( 'id' => (int) $rule->id ), 'link-delete small', sprintf( __( 'Delete the redirect from %s', 'hiperlink-seo' ), $rule->source ), __( 'Delete this redirect? This cannot be undone.', 'hiperlink-seo' ) );
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    pager( $total, '' !== $search ? array( 's' => $search ) : array() );
}

function view_log() {
    $settings = settings();
    echo '<p>' . esc_html__( 'Addresses on your site that answered "404 Not Found", grouped by path, with how often and when they were last asked for. Only the path is kept: no query strings, IP addresses, browsers or referrers. Paths that only bots ask for, such as /.env or .php files, are not logged.', 'hiperlink-seo' ) . ' ';
    /* translators: %s: number of addresses kept */
    echo esc_html( sprintf( __( 'The %s most recent addresses are kept, and addresses not seen for 90 days are removed.', 'hiperlink-seo' ), number_format_i18n( (int) $settings['log_size'] ) ) ) . '</p>';
    echo '<p>' . esc_html__( '"Search engines" counts the requests whose browser name is a search engine crawler, such as Googlebot or Bingbot. An old address they keep asking for is worth a redirect, but scanners send the same name, so read it next to the path and the count. The name is only compared, not stored.', 'hiperlink-seo' ) . '</p>';
    if ( ! $settings['log'] ) {
        /* translators: %s: link to the Settings view of the Redirects tab */
        echo '<p><strong>' . wp_kses_post( sprintf( __( 'The 404 log is turned off in %s.', 'hiperlink-seo' ), '<a href="' . esc_url( tab_url( array( 'view' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'hiperlink-seo' ) . '</a>' ) ) . '</strong></p>';
    }
    $order = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sorting only; one of two fixed values.
    $order = in_array( $order, array( 'hits', 'bots' ), true ) ? $order : '';
    $total = count_logged();
    $rows  = logged( SHOW_ROWS, ( current_page( $total ) - 1 ) * SHOW_ROWS, $order );
    if ( ! $rows ) {
        echo '<p>' . esc_html__( 'No 404s logged.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    // A column header that sorts the list (a bot asking for many paths at once fills the newest rows); aria-sort tells
    // screen readers which column the list is sorted by.
    $th = static function ( $key, $label ) use ( $order ) {
        echo '<th scope="col"' . ( $order === $key ? ' aria-sort="descending"' : '' ) . '><a href="' . esc_url( tab_url( array_filter( array( 'view' => 'log', 'orderby' => $key ) ) ) ) . '">' . esc_html( $label ) . '</a></th>';
    };
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Path', 'hiperlink-seo' ) . '</th>';
    $th( 'hits', __( 'Times (most first)', 'hiperlink-seo' ) );
    $th( 'bots', __( 'Search engines (most first)', 'hiperlink-seo' ) );
    $th( '', __( 'Last seen (newest first)', 'hiperlink-seo' ) );
    echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'hiperlink-seo' ) . '</span></th></tr></thead><tbody>';
    foreach ( $rows as $row ) {
        $redirect = tab_url( array( 'source' => rawurlencode( $row->path ), 'from_log' => $row->path_key ) );
        echo '<tr><td><code>' . esc_html( $row->path ) . '</code></td><td>' . esc_html( number_format_i18n( (int) $row->hits ) ) . '</td><td>' . esc_html( number_format_i18n( (int) ( $row->bots ?? 0 ) ) ) . '</td><td>' . esc_html( when( $row->last_seen ) ) . '</td><td>';
        /* translators: %s: a path from the 404 log */
        echo '<a class="button button-small" href="' . esc_url( $redirect ) . '" aria-label="' . esc_attr( sprintf( __( 'Redirect %s', 'hiperlink-seo' ), $row->path ) ) . '">' . esc_html__( 'Redirect this', 'hiperlink-seo' ) . '</a> ';
        /* translators: %s: a path from the 404 log */
        button( 'delete-404', __( 'Remove', 'hiperlink-seo' ), array( 'key' => $row->path_key ), 'small', sprintf( __( 'Remove %s from the 404 log', 'hiperlink-seo' ), $row->path ) );
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    pager( $total, array_filter( array( 'view' => 'log', 'orderby' => $order ) ) );
    echo '<p>';
    button( 'clear-404', __( 'Empty the 404 log', 'hiperlink-seo' ), array(), 'secondary', '', __( 'Remove every address from the 404 log? This cannot be undone.', 'hiperlink-seo' ) );
    echo '</p>';
}

function view_transfer() {
    echo '<h2>' . esc_html__( 'Import', 'hiperlink-seo' ) . '</h2>';
    echo '<p>' . esc_html__( 'Imported redirects are added to yours; a source that is already here gets the imported target. Nothing is changed in the other plugin, and it may be turned off.', 'hiperlink-seo' ) . '</p><p>';
    $any = false;
    if ( table_exists( redirection_table() ) ) {
        button( 'import-redirection', __( 'Import from Redirection', 'hiperlink-seo' ) );
        echo ' ';
        $any = true;
    }
    if ( table_exists( rank_math_table() ) ) {
        if ( rank_math_redirections_on() ) {
            button( 'import-rank-math', __( 'Import from Rank Math', 'hiperlink-seo' ) );
        } else {
            echo '</p><p>' . esc_html__( 'Rank Math has redirects saved, but its Redirections module is off, so they are not in use on your site now. Import them only if they should start working.', 'hiperlink-seo' ) . ' ';
            button( 'import-rank-math', __( 'Import them anyway', 'hiperlink-seo' ), array( 'anyway' => 1 ) );
        }
        $any = true;
    }
    if ( ! $any ) {
        echo esc_html__( 'No redirects from the Redirection plugin or Rank Math were found on this site.', 'hiperlink-seo' );
    }
    echo '</p>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="do" value="import-csv">';
    wp_nonce_field( ACTION );
    echo '<p><label for="hl-redirect-csv">' . esc_html__( 'CSV file with the columns source, target, code and regex (code and regex may be left out):', 'hiperlink-seo' ) . '</label><br><input type="file" id="hl-redirect-csv" name="csv" accept=".csv,text/csv" required></p>';
    echo '<p><label><input type="checkbox" name="external" value="1" aria-describedby="hl-redirect-external-desc"> ' . esc_html__( 'Also import redirects to other sites', 'hiperlink-seo' ) . '</label><br><span class="description" id="hl-redirect-external-desc">' . esc_html__( 'Without it, only redirects within this site are imported, so a file from someone else cannot quietly send your visitors to another site.', 'hiperlink-seo' ) . '</span></p><p>';
    submit_button( __( 'Import CSV', 'hiperlink-seo' ), 'secondary', 'submit', false, array( 'id' => 'hl-redirect-import-csv' ) );
    echo '</p></form>';

    echo '<h2>' . esc_html__( 'Export', 'hiperlink-seo' ) . '</h2><p>';
    button( 'export-csv', __( 'Download CSV', 'hiperlink-seo' ) );
    echo '</p>';
    if ( ! count_rules() ) {
        return;
    }
    echo '<details><summary><strong>' . esc_html__( 'For developers: rules for the web server', 'hiperlink-seo' ) . '</strong></summary>';
    echo '<p>' . esc_html__( 'The same redirects as rules for the web server, for sites that should answer them before WordPress loads. Copy them yourself; the plugin never writes server configuration. Remove a redirect here when you move it to the server, so it is kept in one place. Redirects that depend on the query string (all redirects imported from Redirection, which answer only the query string they were made for) are left out, because these server rules see only the path; WordPress keeps answering them.', 'hiperlink-seo' ) . '</p>';
    // Downloads, not text on the page: with thousands of redirects the rules would make the tab very heavy.
    echo '<p>' . esc_html__( 'Put the Apache rules above the WordPress rules in .htaccess, and the nginx rules inside the server block.', 'hiperlink-seo' ) . '</p><p>';
    button( 'export-htaccess', __( 'Download for Apache (.htaccess)', 'hiperlink-seo' ) );
    echo ' ';
    button( 'export-nginx', __( 'Download for nginx', 'hiperlink-seo' ) );
    echo '</p>';
    echo '</details>';
}

function view_settings() {
    $settings = settings();
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_redirects' );
    echo '<table class="form-table" role="presentation"><tbody>';
    $boxes = array(
        'auto'  => array( __( 'Automatic redirects', 'hiperlink-seo' ), __( 'When the address of a published post, page, product, category or tag changes (its slug or parent), add a 301 from the old address. Child pages keep working too. Drafts get none.', 'hiperlink-seo' ) ),
        'log'   => array( __( '404 log', 'hiperlink-seo' ), __( 'Count the addresses that answer 404 Not Found.', 'hiperlink-seo' ) ),
        'query' => array( __( 'Pass query strings', 'hiperlink-seo' ), __( 'Add the query string of the request (such as ?utm_source=) to the target, when the target has none. For redirects added here and automatic ones; imported redirects keep the setting they had in the other plugin.', 'hiperlink-seo' ) ),
    );
    foreach ( $boxes as $key => $box ) {
        echo '<tr><th scope="row">' . esc_html( $box[0] ) . '</th><td><label><input type="checkbox" name="' . esc_attr( OPTION . '[' . $key . ']' ) . '" value="1"' . checked( (bool) $settings[ $key ], true, false ) . '> ' . esc_html( $box[1] ) . '</label></td></tr>';
    }
    echo '<tr><th scope="row"><label for="hl-redirect-log-size">' . esc_html__( '404 log size', 'hiperlink-seo' ) . '</label></th><td><input type="number" min="50" max="5000" step="50" id="hl-redirect-log-size" name="' . esc_attr( OPTION . '[log_size]' ) . '" value="' . esc_attr( (int) $settings['log_size'] ) . '" class="small-text"> ' . esc_html__( 'addresses', 'hiperlink-seo' ) . '</td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'redirects', __NAMESPACE__ . '\render_tab' );
} );

/** Regular expression rules after the first MAX_REGEX are saved but never applied: the tab says so. */
function regex_overflow_notice() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one count for the tab.
    $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE regex = 1', rules_table() ) );
    if ( $count > MAX_REGEX ) {
        /* translators: 1: number of regular expression rules, 2: how many are applied */
        echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'There are %1$s regular expression rules, and only the first %2$s are applied, so every request stays fast. Replace some of them with exact rules, or combine them into fewer expressions.', 'hiperlink-seo' ), number_format_i18n( $count ), number_format_i18n( MAX_REGEX ) ) ) . '</p></div>';
    }
}
