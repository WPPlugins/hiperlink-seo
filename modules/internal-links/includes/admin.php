<?php
/**
 * Internal links module, dashboard only: the Settings > SEO > Internal links tab (orphan pages, link counts,
 * auto-linking), the suggestions box of the classic editor and the block editor panel's script.
 */

namespace Hiperlink\SEO\InternalLinks;

use Hiperlink\SEO\Links;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/includes/indexable.php';

const PER_PAGE = 25;
// Pages without links from content: at most this many of the newest are checked, 100 to a page of the list.
const ORPHAN_LIMIT = 500;
const ORPHAN_PAGE  = 100;

/** Rules typed as "phrase | URL" lines become rows array( phrase, URL, language of the target ), resolved once here. */
function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    // Settings written by save_settings() (the Internal Link Juicer import, moving old rules) have their rules saved
    // already: only the switches are checked. Without this the import from the dashboard saved no rules.
    if ( ! isset( $input['rules_text'] ) && array_key_exists( 'count', $input ) && ! array_key_exists( 'rules', $input ) ) {
        return array(
            'auto'       => empty( $input['auto'] ) ? 0 : 1,
            'max'        => max( 0, (int) ( $input['max'] ?? 3 ) ),
            'per_target' => min( 10, max( 1, (int) ( $input['per_target'] ?? 1 ) ) ),
            'count'      => max( 0, (int) $input['count'] ),
        );
    }
    $rules = array();
    $lines = preg_split( '/\r\n|\n|\r/', isset( $input['rules_text'] ) ? (string) $input['rules_text'] : '' );
    foreach ( $lines as $line ) {
        $cells = array_map( 'trim', explode( '|', $line, 2 ) );
        if ( 2 !== count( $cells ) || '' === $cells[0] || '' === $cells[1] ) {
            continue;
        }
        $url = '/' === $cells[1][0] && 0 !== strpos( $cells[1], '//' ) ? home_url( $cells[1] ) : $cells[1];
        $url = esc_url_raw( $url, array( 'http', 'https' ) );
        if ( '' === $url ) {
            continue;
        }
        $lang = '';
        if ( function_exists( 'pll_get_post_language' ) && Links\is_internal( $url ) ) {
            $target = url_to_postid( $url );
            $lang   = $target ? (string) pll_get_post_language( $target ) : '';
        }
        $rules[] = array( sanitize_text_field( $cells[0] ), $url, $lang );
        if ( count( $rules ) >= MAX_RULE ) {
            break;
        }
    }
    // The rules go to their own option (with the matcher compiled, so visitors' pages compile nothing); this option
    // keeps the switches and the count.
    return save_settings(
        array(
            'auto'       => empty( $input['auto'] ) ? 0 : 1,
            'rules'      => $rules,
            'max'        => min( 10, max( 0, isset( $input['max'] ) ? (int) $input['max'] : 3 ) ),
            'per_target' => min( 10, max( 1, isset( $input['per_target'] ) ? (int) $input['per_target'] : 1 ) ),
        )
    );
}

function register_settings() {
    register_setting( 'hiperlink_seo_internal-links', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\InternalLinks\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** Rules saved by 1.0.16 and older (in the autoloaded option) move to their own option on the first dashboard visit. */
function move_rules() {
    $saved = get_option( OPTION, array() );
    if ( is_array( $saved ) && array_key_exists( 'rules', $saved ) ) {
        update_option( OPTION, save_settings( $saved ), true );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\move_rules', 5 );

/* Report queries over the link index. */

function type_placeholders( array $types ) {
    return implode( ',', array_fill( 0, count( $types ), '%s' ) );
}

/** Posts that menus link to (menu items pointing at a post). */
function menu_targets() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of menu items for the report.
    return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT m.meta_value FROM %i m INNER JOIN %i t ON t.post_id = m.post_id AND t.meta_key = '_menu_item_type' AND t.meta_value = 'post_type' INNER JOIN %i p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_menu_item_object_id'", $wpdb->postmeta, $wpdb->postmeta, $wpdb->posts ) ) );
}

/**
 * Orphan pages: published, indexable, not the home page or the posts page, and no published post links to them
 * (directly or through a redirect). With $menus, a link in a menu counts as a link. At most 500, newest first.
 */
/**
 * Published pages that no published content links to, newest first. Only the ORPHAN_LIMIT newest candidates are read,
 * and $more says that there were more.
 */
function orphans( $menus = true, &$more = null ) {
    global $wpdb;
    $more = false;
    $types = Links\post_types();
    if ( ! $types || ! Links\installed() ) {
        return array();
    }
    $in = type_placeholders( $types );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s placeholder per post type, values passed as an array.
    $ids     = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p WHERE p.post_status = 'publish' AND p.post_type IN ($in) AND NOT EXISTS ( SELECT 1 FROM %i l INNER JOIN %i s ON s.ID = l.source_id AND s.post_status = 'publish' WHERE l.target_id = p.ID AND l.target_type IN ('post', 'redirect') AND l.source_id <> p.ID ) ORDER BY p.post_date DESC, p.ID DESC LIMIT %d", array_merge( array( $wpdb->posts ), $types, array( Links\table(), $wpdb->posts, ORPHAN_LIMIT + 1 ) ) ) );
    if ( count( (array) $ids ) > ORPHAN_LIMIT ) {
        $more = true;
        $ids  = array_slice( (array) $ids, 0, ORPHAN_LIMIT );
    }
    // One query for the posts and their meta, instead of one or more per post below.
    _prime_post_caches( array_map( 'intval', (array) $ids ), false, true );
    // Pages nobody needs to link to: the home pages, the privacy policy and WooCommerce's cart, checkout and account.
    $skip = array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ), (int) get_option( 'wp_page_for_privacy_policy' ) ); // wporg-ok: prefix WordPress core option (Settings > Privacy), read only.
    if ( function_exists( 'wc_get_page_id' ) ) {
        foreach ( array( 'cart', 'checkout', 'myaccount', 'terms' ) as $page ) {
            $skip[] = (int) wc_get_page_id( $page );
        }
    }
    $skip = array_values( array_filter( $skip, static fn( $id ) => $id > 0 ) );
    // Home pages and pages for posts in every language are reached from the site's address and menus.
    if ( function_exists( 'pll_get_post_translations' ) ) {
        foreach ( $skip as $id ) {
            $skip = array_merge( $skip, array_map( 'intval', array_values( (array) pll_get_post_translations( $id ) ) ) );
        }
    }
    $in_menu = $menus ? menu_targets() : array();
    $out     = array();
    foreach ( array_map( 'intval', (array) $ids ) as $id ) {
        if ( ! in_array( $id, $skip, true ) && ! in_array( $id, $in_menu, true ) && '' === \Hiperlink\SEO\object_problem( 'post', $id ) ) {
            $out[] = $id;
        }
    }
    return $out;
}

/** One page of published posts with their incoming, outgoing internal and external link counts. */
function counts( $order, $page ) {
    global $wpdb;
    $types = Links\post_types();
    if ( ! $types || ! Links\installed() ) {
        return array( array(), 0 );
    }
    $in    = type_placeholders( $types );
    $sorts = array(
        'in'  => 'incoming ASC, p.post_date DESC',
        'out' => 'outgoing ASC, p.post_date DESC',
        ''    => 'p.post_date DESC',
    );
    $sort  = $sorts[ $order ] ?? $sorts[''];
    $links = Links\table();
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s placeholder per post type, values passed as an array; $sort is one of the fixed values above.
    $rows  = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT p.ID, COALESCE(i.n, 0) AS incoming, COALESCE(o.n, 0) AS outgoing, COALESCE(o.e, 0) AS external FROM %i p
            LEFT JOIN ( SELECT l.target_id, COUNT(*) AS n FROM %i l INNER JOIN %i s ON s.ID = l.source_id AND s.post_status = 'publish' WHERE l.target_id > 0 AND l.target_type IN ('post', 'redirect') AND l.source_id <> l.target_id GROUP BY l.target_id ) i ON i.target_id = p.ID
            LEFT JOIN ( SELECT source_id, SUM(CASE WHEN external = 0 THEN 1 ELSE 0 END) AS n, SUM(CASE WHEN external = 1 THEN 1 ELSE 0 END) AS e FROM %i GROUP BY source_id ) o ON o.source_id = p.ID
            WHERE p.post_status = 'publish' AND p.post_type IN ($in) ORDER BY $sort LIMIT %d OFFSET %d",
            array_merge( array( $wpdb->posts, $links, $wpdb->posts, $links ), $types, array( PER_PAGE, max( 0, $page - 1 ) * PER_PAGE ) )
        )
    );
    $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_status = 'publish' AND post_type IN ($in)", array_merge( array( $wpdb->posts ), $types ) ) );
    // phpcs:enable
    return array( (array) $rows, $total );
}

/* The tab. */

function tab_url( $args = array() ) {
    return add_query_arg( $args, \Hiperlink\SEO\tab_url( 'internal-links' ) );
}

function title_link( $id ) {
    $title = get_the_title( $id );
    $title = '' !== $title ? $title : '#' . $id;
    $edit  = get_edit_post_link( $id );
    return $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
}

/** The tags title_link() makes, for wp_kses() when it is printed. */
function link_html() {
    return array( 'a' => array( 'href' => true ) );
}

function language_name( $id ) {
    return function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id, 'name' ) : '';
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Links\install();
    Links\render_status( 'internal-links' );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the view.
    $view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
    $views = array(
        ''         => __( 'Not linked from content', 'hiperlink-seo' ),
        'counts'   => __( 'Link counts', 'hiperlink-seo' ),
        'settings' => __( 'Auto-linking', 'hiperlink-seo' ),
    );
    $view = isset( $views[ $view ] ) ? $view : '';
    $last = array_key_last( $views );
    echo '<ul class="subsubsub">';
    foreach ( $views as $id => $label ) {
        echo '<li><a href="' . esc_url( tab_url( $id ? array( 'view' => $id ) : array() ) ) . '"' . ( $view === $id ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>' . ( $last !== $id ? ' | ' : '' ) . '</li>';
    }
    echo '</ul><div class="clear"></div>';
    if ( 'counts' === $view ) {
        view_counts();
    } elseif ( 'settings' === $view ) {
        view_settings();
    } else {
        view_orphans();
    }
}

function view_orphans() {
    // Until the index has every post, any page could look like an orphan; the progress box reloads the tab when done.
    if ( Links\state()['running'] ) {
        echo '<p>' . esc_html__( 'The pages are listed when the link index is complete. This tab reloads by itself then.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    $ids = orphans( true, $more );
    // "Not linked from content", not "orphan": links that the theme prints (hubs, category pages) are not in the index.
    echo '<p>' . esc_html__( 'Published pages that search engines may index but that no other published content links to. Search engines find such pages late, and they get no link value from your content: link to each one from a related post or page. Links in menus count. Links that the theme, widgets or blocks such as Query Loop and Latest Posts print when a page is shown do not, so a page linked only from there (a category page, a hub the theme builds) is listed too. Home pages, the privacy policy and WooCommerce\'s cart, checkout, account and terms pages are left out.', 'hiperlink-seo' ) . '</p>';
    if ( ! $ids ) {
        echo '<p><strong>' . esc_html__( 'Every page is linked from the content of another page.', 'hiperlink-seo' ) . '</strong></p>';
        return;
    }
    /* translators: %s: number of pages */
    echo '<h2>' . esc_html( sprintf( _n( '%s page without links from content', '%s pages without links from content', count( $ids ), 'hiperlink-seo' ), number_format_i18n( count( $ids ) ) ) ) . '</h2>';
    if ( $more ) {
        /* translators: %s: number of pages checked */
        echo '<p>' . esc_html( sprintf( __( 'Only the %s newest published pages were checked, and there are more. Link the ones below and older pages take their place.', 'hiperlink-seo' ), number_format_i18n( ORPHAN_LIMIT ) ) ) . '</p>';
    }
    $pages = (int) ceil( count( $ids ) / ORPHAN_PAGE );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging only.
    $page  = isset( $_GET['paged'] ) ? min( $pages, max( 1, (int) $_GET['paged'] ) ) : 1;
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Type', 'hiperlink-seo' ) . '</th>' . ( function_exists( 'pll_get_post_language' ) ? '<th scope="col">' . esc_html__( 'Language', 'hiperlink-seo' ) . '</th>' : '' ) . '<th scope="col">' . esc_html__( 'Published', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    foreach ( array_slice( $ids, ( $page - 1 ) * ORPHAN_PAGE, ORPHAN_PAGE ) as $id ) {
        $type = get_post_type_object( get_post_type( $id ) );
        echo '<tr><td>' . wp_kses( title_link( $id ), link_html() ) . '</td><td>' . esc_html( $type ? $type->labels->singular_name : '' ) . '</td>' . ( function_exists( 'pll_get_post_language' ) ? '<td>' . esc_html( language_name( $id ) ) . '</td>' : '' ) . '<td>' . esc_html( get_the_date( '', $id ) ) . '</td></tr>';
    }
    echo '</tbody></table>';
    if ( $pages > 1 ) {
        $links = paginate_links(
            array(
                'base'      => add_query_arg( 'paged', '%#%', tab_url() ),
                'format'    => '',
                'current'   => $page,
                'total'     => $pages,
                'mid_size'  => 2,
                'prev_text' => __( 'Previous page', 'hiperlink-seo' ),
                'next_text' => __( 'Next page', 'hiperlink-seo' ),
            )
        );
        echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Pages of the list', 'hiperlink-seo' ) . '"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></nav>';
    }
}

function view_counts() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- sorting and paging only.
    $order = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
    $page  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
    // phpcs:enable
    list( $rows, $total ) = counts( $order, $page );
    // The posts of the page, with one query instead of one or more per row.
    _prime_post_caches( array_map( static fn( $row ) => (int) $row->ID, $rows ), false, false );
    echo '<p>' . esc_html__( 'For each published post: how many other posts link to it, and how many links it has to your own pages and to other sites. A post that few others link to is hard to find; sort by "Linked from" to see those first.', 'hiperlink-seo' ) . '</p>';
    // A column header that sorts the list; aria-sort tells screen readers which column the list is sorted by.
    $th = static function ( $key, $label, $sorted ) use ( $order ) {
        echo '<th scope="col"' . ( $order === $key ? ' aria-sort="' . esc_attr( $sorted ) . '"' : '' ) . '><a href="' . esc_url( tab_url( array( 'view' => 'counts', 'orderby' => $key ) ) ) . '">' . esc_html( $label ) . '</a></th>';
    };
    echo '<table class="widefat striped"><thead><tr>';
    $th( '', __( 'Post (newest first)', 'hiperlink-seo' ), 'descending' );
    $th( 'in', __( 'Linked from (fewest first)', 'hiperlink-seo' ), 'ascending' );
    $th( 'out', __( 'Links to your pages (fewest first)', 'hiperlink-seo' ), 'ascending' );
    echo '<th scope="col">' . esc_html__( 'Links to other sites', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    foreach ( $rows as $row ) {
        echo '<tr><td>' . wp_kses( title_link( (int) $row->ID ), link_html() ) . '</td><td>' . esc_html( number_format_i18n( (int) $row->incoming ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $row->outgoing ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $row->external ) ) . '</td></tr>';
    }
    echo '</tbody></table>';
    $pages = (int) ceil( $total / PER_PAGE );
    if ( $pages > 1 ) {
        $links = paginate_links(
            array(
                'base'      => add_query_arg( 'paged', '%#%', tab_url( array( 'view' => 'counts', 'orderby' => $order ) ) ),
                'format'    => '',
                'current'   => $page,
                'total'     => $pages,
                'mid_size'  => 2,
                'prev_text' => __( 'Previous page', 'hiperlink-seo' ),
                'next_text' => __( 'Next page', 'hiperlink-seo' ),
            )
        );
        echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Pages of the list', 'hiperlink-seo' ) . '"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></nav>';
    }
}

function view_settings() {
    $settings = settings();
    $text     = '';
    foreach ( (array) $settings['rules'] as $rule ) {
        $text .= $rule[0] . ' | ' . $rule[1] . "\n";
    }
    echo '<p>' . esc_html__( 'Turns chosen phrases into links when a post is shown, once per post and only in running text, without changing the saved post.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_internal-links' );
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row">' . esc_html__( 'Auto-linking', 'hiperlink-seo' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( OPTION . '[auto]' ) . '" value="1"' . checked( (bool) $settings['auto'], true, false ) . '> ' . esc_html__( 'Link the phrases below in posts', 'hiperlink-seo' ) . '</label></td></tr>';
    echo '<tr><th scope="row"><label for="hl-il-max">' . esc_html__( 'Links per post', 'hiperlink-seo' ) . '</label></th><td><input type="number" min="0" max="10" id="hl-il-max" class="small-text" name="' . esc_attr( OPTION . '[max]' ) . '" value="' . esc_attr( (int) $settings['max'] ) . '"><p class="description">' . esc_html__( 'At most this many automatic links in one post (1 to 10, or 0 for no limit).', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row"><label for="hl-il-per-target">' . esc_html__( 'Links to the same page', 'hiperlink-seo' ) . '</label></th><td><input type="number" min="1" max="10" id="hl-il-per-target" class="small-text" name="' . esc_attr( OPTION . '[per_target]' ) . '" value="' . esc_attr( (int) $settings['per_target'] ) . '"><p class="description">' . esc_html__( 'At most this many automatic links in one post lead to the same page, when several phrases lead there.', 'hiperlink-seo' ) . '</p></td></tr>';
    /* translators: %s: maximum number of rules */
    echo '<tr><th scope="row"><label for="hl-il-rules">' . esc_html__( 'Phrases', 'hiperlink-seo' ) . '</label></th><td><textarea id="hl-il-rules" class="large-text code" rows="12" name="' . esc_attr( OPTION . '[rules_text]' ) . '" placeholder="web design | /services/web-design/">' . esc_textarea( $text ) . '</textarea><p class="description">' . esc_html( sprintf( __( 'One per line: phrase | URL or path. Case does not matter; whole words only. At most %s lines.', 'hiperlink-seo' ), number_format_i18n( MAX_RULE ) ) ) . '</p></td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
    ilj_section();
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'internal-links', __NAMESPACE__ . '\render_tab' );
} );

/* Editors. */

function reason_label( $reason ) {
    $labels = array(
        'keyword' => __( 'its focus keyword is in your text', 'hiperlink-seo' ),
        'title'   => __( 'its title is in your text', 'hiperlink-seo' ),
        'phrase'  => __( 'a phrase from its title is in your text', 'hiperlink-seo' ),
        'words'   => __( 'its title shares words with your text', 'hiperlink-seo' ),
    );
    return $labels[ $reason ] ?? '';
}

/** The block editor panel: a small script without a build step, loaded only in the editor of indexed post types. */
function editor_assets() {
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ! in_array( $screen->post_type, Links\post_types(), true ) ) {
        return;
    }
    wp_enqueue_script( 'hiperlink-seo-link-suggestions', plugins_url( 'assets/link-suggestions.js', dirname( __DIR__, 3 ) . '/hiperlink-seo.php' ), array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-blocks' ), (string) filemtime( dirname( __DIR__, 3 ) . '/assets/link-suggestions.js' ), true );
    $texts = array(
        'panel'   => __( 'Internal link suggestions', 'hiperlink-seo' ),
        'find'    => __( 'Find posts to link', 'hiperlink-seo' ),
        'loading' => __( 'Looking for related posts…', 'hiperlink-seo' ),
        'none'    => __( 'No related posts found. Save the post or add more text and try again.', 'hiperlink-seo' ),
        'copy'    => __( 'Copy link', 'hiperlink-seo' ),
        'copied'  => __( 'Copied', 'hiperlink-seo' ),
        'insert'  => __( 'Insert', 'hiperlink-seo' ),
        'help'    => __( 'Related published posts in this language that this post does not link to yet. Copy a link to add it to your own words, or insert it as a new paragraph below the selected block.', 'hiperlink-seo' ),
        'reasons' => array( 'keyword' => reason_label( 'keyword' ), 'title' => reason_label( 'title' ), 'phrase' => reason_label( 'phrase' ), 'words' => reason_label( 'words' ) ),
    );
    wp_add_inline_script( 'hiperlink-seo-link-suggestions', 'window.hiperlinkSeoLinks = ' . wp_json_encode( $texts ) . ';', 'before' );
}
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\editor_assets' );

/** The classic editor gets the same suggestions in a box, from the saved post, without a script. */
function add_box() {
    foreach ( Links\post_types() as $type ) {
        add_meta_box( 'hiperlink-seo-link-suggestions', __( 'Internal link suggestions', 'hiperlink-seo' ), __NAMESPACE__ . '\render_box', $type, 'side', 'low', array( '__back_compat_meta_box' => true ) );
    }
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\add_box' );

function render_box( $post ) {
    if ( 'auto-draft' === $post->post_status ) {
        echo '<p>' . esc_html__( 'Save the post to see suggestions.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    $found = suggestions( $post->ID );
    if ( ! $found ) {
        echo '<p>' . esc_html__( 'No related posts found. Save the post or add more text and try again.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    echo '<ul>';
    foreach ( $found as $s ) {
        echo '<li><a href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $s['title'] ) . '</a><br><small>' . esc_html( reason_label( $s['reason'] ) ) . '</small><br><input type="text" class="widefat code" readonly value="' . esc_attr( $s['url'] ) . '" onfocus="this.select()" aria-label="' . esc_attr( $s['title'] ) . '"></li>';
    }
    echo '</ul>';
}
