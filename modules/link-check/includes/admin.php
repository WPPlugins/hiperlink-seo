<?php
/**
 * Link check module, dashboard only: the Settings > SEO > Broken links tab and one dashboard widget.
 */

namespace Hiperlink\SEO\LinkCheck;

use Hiperlink\SEO\Links;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    $hosts = array();
    // The form sends text; on the first save WordPress runs this twice, the second time with the list made here.
    $given = isset( $input['file_hosts'] ) ? $input['file_hosts'] : '';
    $given = is_array( $given ) ? implode( ' ', array_map( 'strval', $given ) ) : (string) $given;
    foreach ( preg_split( '/[\s,]+/', $given ) as $host ) {
        // A host or a full address; only the host is kept.
        $host = strtolower( (string) ( wp_parse_url( false === strpos( $host, '//' ) ? '//' . $host : $host, PHP_URL_HOST ) ?? '' ) );
        if ( preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $host ) ) {
            $hosts[] = $host;
        }
    }
    return array(
        'external'   => empty( $input['external'] ) ? 0 : 1,
        'file_hosts' => array_slice( array_values( array_unique( $hosts ) ), 0, 20 ),
    );
}

/** New file hosts change how existing links are counted, so the index is built again. */
function file_hosts_changed( $old, $new ) {
    if ( ( $old['file_hosts'] ?? array() ) !== ( $new['file_hosts'] ?? array() ) ) {
        Links\start();
    }
}
add_action( 'update_option_' . OPTION, __NAMESPACE__ . '\file_hosts_changed', 10, 2 );

function register_settings() {
    register_setting( 'hiperlink_seo_link-check', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\LinkCheck\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function problem_label( $problem ) {
    $labels = array(
        'missing'      => __( 'page not found', 'hiperlink-seo' ),
        'missing-file' => __( 'file not found', 'hiperlink-seo' ),
        'deleted'      => __( 'the page was deleted', 'hiperlink-seo' ),
        'trash'        => __( 'the page is in the trash', 'hiperlink-seo' ),
        'unpublished'  => __( 'the page is not published', 'hiperlink-seo' ),
        'redirect'     => __( 'goes through a redirect', 'hiperlink-seo' ),
    );
    return $labels[ $problem ] ?? $problem;
}

/** The redirects module can take a broken address: a link to its form with the source filled in. */
function redirect_url( $url ) {
    if ( ! \Hiperlink\SEO\module_enabled( 'redirects' ) ) {
        return '';
    }
    return add_query_arg( array( 'source' => rawurlencode( Links\path_of( $url ) ) ), \Hiperlink\SEO\tab_url( 'redirects' ) );
}

function handle_check_now() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( 'hiperlink_seo_link_check_now', 'hl_check_nonce' );
    if ( settings()['external'] ) {
        wp_clear_scheduled_hook( CRON );
        wp_schedule_single_event( time(), CRON );
        spawn_cron();
    }
    wp_safe_redirect( add_query_arg( 'view', 'external', \Hiperlink\SEO\tab_url( 'link-check' ) ) );
    exit;
}
add_action( 'admin_post_hiperlink_seo_link_check_now', __NAMESPACE__ . '\handle_check_now' );

function tab_url( $args = array() ) {
    return add_query_arg( $args, \Hiperlink\SEO\tab_url( 'link-check' ) );
}

function post_link( $id ) {
    $title = get_the_title( $id );
    $title = '' !== $title ? $title : '#' . $id;
    $edit  = get_edit_post_link( $id );
    return $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
}

/** The tags post_link() and the "How to fix it" cell make, for wp_kses() when they are printed. */
function link_html() {
    return array(
        'a'     => array(
            'href'  => true,
            'class' => true,
        ),
        'small' => array(),
    );
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Links\install();
    Links\render_status( 'link-check' );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the view.
    $view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
    $views = array( '' => __( 'Internal links', 'hiperlink-seo' ), 'external' => __( 'Links to other sites', 'hiperlink-seo' ) );
    $last  = array_key_last( $views );
    echo '<ul class="subsubsub">';
    foreach ( $views as $id => $label ) {
        echo '<li><a href="' . esc_url( tab_url( $id ? array( 'view' => $id ) : array() ) ) . '"' . ( $view === $id ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>' . ( $last !== $id ? ' | ' : '' ) . '</li>';
    }
    echo '</ul><div class="clear"></div>';
    'external' === $view ? view_external() : view_internal();
}

/** True when the link index has every published post (built, not rebuilding). */
function index_complete() {
    $state = Links\state();
    return ! $state['running'] && ! empty( $state['finished'] );
}

function view_internal() {
    echo '<p>' . esc_html__( 'Links in published content that point at pages of this site that do not work as they should. They are found from the link index, without loading any page.', 'hiperlink-seo' ) . '</p>';
    // Until the index has every post, a link can be missing from it: "none" is said only for a complete index.
    if ( ! index_complete() ) {
        echo '<p>' . esc_html( Links\state()['running'] ? __( 'Broken links are listed when the link index is complete. This tab reloads by itself then.', 'hiperlink-seo' ) : __( 'Broken links are listed when the link index is complete.', 'hiperlink-seo' ) ) . '</p>';
        return;
    }
    $total = count_findings();
    if ( ! $total ) {
        echo '<p><strong>' . esc_html__( 'No broken internal links.', 'hiperlink-seo' ) . '</strong></p>';
        return;
    }
    /* translators: %s: number of broken links */
    echo '<h2>' . esc_html( sprintf( _n( '%s link to fix', '%s links to fix', $total, 'hiperlink-seo' ), number_format_i18n( $total ) ) ) . '</h2>';
    // 100 a page, read from the database a page at a time: a site with thousands of findings still gets a light page.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging only.
    $page  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
    $pages = (int) ceil( $total / 100 );
    $rows  = findings( 100, ( min( $page, $pages ) - 1 ) * 100 );
    // The posts the links are in, with one query instead of one or more per row.
    _prime_post_caches( array_unique( array_map( static fn( $row ) => (int) $row->source_id, $rows ) ), false, false );
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Found in', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Link', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Problem', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'How to fix it', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    foreach ( $rows as $row ) {
        $fix   = array();
        $edit  = get_edit_post_link( (int) $row->source_id );
        $fix[] = $edit ? '<a class="button button-small" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit the post', 'hiperlink-seo' ) . '</a>' : '';
        if ( 'redirect' === $row->problem && '' !== $row->final ) {
            /* translators: %s: the address the link should point at */
            $fix[] = '<small>' . esc_html( sprintf( __( 'Link to %s directly.', 'hiperlink-seo' ), $row->final ) ) . '</small>';
        } elseif ( 'redirect' !== $row->problem && redirect_url( $row->url ) ) {
            $fix[] = '<a class="button button-small" href="' . esc_url( redirect_url( $row->url ) ) . '">' . esc_html__( 'Create a redirect', 'hiperlink-seo' ) . '</a>';
        }
        echo '<tr><td>' . wp_kses( post_link( (int) $row->source_id ), link_html() ) . '</td><td><code>' . esc_html( $row->url ) . '</code>' . ( '' !== $row->anchor ? '<br><small>' . esc_html( $row->anchor ) . '</small>' : '' ) . '</td><td>' . esc_html( problem_label( $row->problem ) ) . '</td><td>' . wp_kses( implode( ' ', array_filter( $fix ) ), link_html() ) . '</td></tr>';
    }
    echo '</tbody></table>';
    if ( $pages > 1 ) {
        $links = paginate_links(
            array(
                'base'      => add_query_arg( 'paged', '%#%', tab_url() ),
                'format'    => '',
                'current'   => min( $page, $pages ),
                'total'     => $pages,
                'mid_size'  => 2,
                'prev_text' => __( 'Previous page', 'hiperlink-seo' ),
                'next_text' => __( 'Next page', 'hiperlink-seo' ),
            )
        );
        echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Pages of the list', 'hiperlink-seo' ) . '"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></nav>';
    }
}

function view_external() {
    global $wpdb;
    $settings = settings();
    echo '<p>' . esc_html__( 'Checking links to other sites means that your server requests each linked address itself, from its own IP address: one HEAD request per address (a GET when the site does not answer HEAD), at most one request a second to the same site, in small batches in the background, again every 7 days. Nothing is sent to us. It is off until you turn it on.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_link-check' );
    echo '<p><label><input type="checkbox" name="' . esc_attr( OPTION . '[external]' ) . '" value="1"' . checked( (bool) $settings['external'], true, false ) . '> ' . esc_html__( 'Check links to other sites', 'hiperlink-seo' ) . '</label></p>';
    echo '<p><label for="hl-lc-file-hosts">' . esc_html__( 'Hosts that serve this site\'s files', 'hiperlink-seo' ) . '</label><br><textarea id="hl-lc-file-hosts" class="regular-text code" rows="3" name="' . esc_attr( OPTION . '[file_hosts]' ) . '" aria-describedby="hl-lc-file-hosts-desc" placeholder="cdn.example.com">' . esc_textarea( implode( "\n", (array) $settings['file_hosts'] ) ) . '</textarea><br><span class="description" id="hl-lc-file-hosts-desc">' . esc_html__( 'One per line, for media on a CDN or in cloud storage (such as S3). Links to these hosts count as your own files and are never checked as links to other sites. Files missing from the uploads folder are not reported when the media library still has them.', 'hiperlink-seo' ) . '</span></p>';
    submit_button( null, 'primary', 'submit', false, array( 'id' => 'hl-lc-save' ) );
    echo '</form>';
    if ( ! $settings['external'] ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
    $total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT url_key) FROM %i WHERE external = 1', Links\table() ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
    $checked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE checked IS NOT NULL', Links\status_table() ) );
    $next    = wp_next_scheduled( CRON );
    /* translators: 1: addresses checked, 2: addresses linked, 3: date and time of the next batch */
    echo '<p>' . esc_html( sprintf( __( 'Checked %1$s of %2$s linked addresses. Next batch: %3$s.', 'hiperlink-seo' ), number_format_i18n( min( $checked, $total ) ), number_format_i18n( $total ), $next ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) : '-' ) ) . '</p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hiperlink_seo_link_check_now">';
    wp_nonce_field( 'hiperlink_seo_link_check_now', 'hl_check_nonce' );
    submit_button( __( 'Check the next batch now', 'hiperlink-seo' ), 'secondary', 'submit', false, array( 'id' => 'hl-lc-check-now' ) );
    echo '</form>';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
    $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.url, c.code, c.error, c.checked, MIN(l.source_id) AS source_id, COUNT(DISTINCT l.source_id) AS pages FROM %i c INNER JOIN %i l ON l.url_key = c.url_key WHERE c.code >= 400 OR ( c.code = 0 AND c.error <> %s ) GROUP BY c.url_key, c.url, c.code, c.error, c.checked ORDER BY c.code DESC LIMIT 300', Links\status_table(), Links\table(), '' ) );
    if ( ! $rows ) {
        echo '<p><strong>' . esc_html__( 'No broken links to other sites found so far.', 'hiperlink-seo' ) . '</strong></p>';
        return;
    }
    $states = array(
        'broken' => __( 'broken', 'hiperlink-seo' ),
        'check'  => __( 'refused; may work in a browser, check it yourself', 'hiperlink-seo' ),
    );
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Address', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Answer', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Linked from', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    foreach ( $rows as $row ) {
        $state  = external_state( (int) $row->code, (string) $row->error );
        $answer = (int) $row->code ? (string) $row->code : (string) $row->error;
        /* translators: 1: a post title linked to its editor, 2: number of other posts */
        $from = (int) $row->pages > 1 ? sprintf( __( '%1$s and %2$s more', 'hiperlink-seo' ), post_link( (int) $row->source_id ), number_format_i18n( (int) $row->pages - 1 ) ) : post_link( (int) $row->source_id );
        echo '<tr><td><code>' . esc_html( $row->url ) . '</code></td><td>' . esc_html( $answer ) . '<br><small>' . esc_html( $states[ $state ] ?? '' ) . '</small></td><td>' . wp_kses_post( $from ) . '</td></tr>';
    }
    echo '</tbody></table>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'link-check', __NAMESPACE__ . '\render_tab' );
} );

/* One dashboard widget with the counts. */

function add_widget() {
    if ( current_user_can( 'manage_options' ) ) {
        wp_add_dashboard_widget( 'hiperlink_seo_link_check', __( 'Broken links', 'hiperlink-seo' ), __NAMESPACE__ . '\render_widget' );
    }
}
add_action( 'wp_dashboard_setup', __NAMESPACE__ . '\add_widget' );

function render_widget() {
    if ( ! index_complete() ) {
        echo '<p>' . esc_html__( 'Broken links are counted when the link index is complete.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    $counts = counts();
    /* translators: %s: number of broken internal links */
    echo '<p>' . esc_html( sprintf( _n( '%s broken internal link', '%s broken internal links', $counts['internal'], 'hiperlink-seo' ), number_format_i18n( $counts['internal'] ) ) ) . '</p>';
    if ( settings()['external'] ) {
        /* translators: %s: number of broken links to other sites */
        echo '<p>' . esc_html( sprintf( _n( '%s broken link to other sites', '%s broken links to other sites', $counts['external'], 'hiperlink-seo' ), number_format_i18n( $counts['external'] ) ) ) . '</p>';
    }
    echo '<p><a href="' . esc_url( \Hiperlink\SEO\tab_url( 'link-check' ) ) . '">' . esc_html__( 'See the links', 'hiperlink-seo' ) . '</a></p>';
}
