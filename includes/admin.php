<?php
/**
 * Hiperlink SEO, dashboard and WP-CLI only: the Settings > SEO page with the module list and the tabs of the modules.
 */

namespace Hiperlink\SEO;

defined( 'ABSPATH' ) || exit;

// The shared look of Hiperlink plugins' settings pages (hl-admin, javni-dodaci/brand/admin-ui/).
require_once __DIR__ . '/hl-admin/ui.php';

/* Settings > SEO: the list of modules and a tab for each module that is on. */

/**
 * The module choices from the form. A greyed-out module (its plugin is missing) keeps what was saved before, or
 * nothing, so it gets its default once that plugin is active.
 */
function sanitize_modules( $input ) {
    $old   = get_option( MODULES_OPTION, array() );
    $clean = array();
    foreach ( array_keys( modules() ) as $id ) {
        if ( ! needs_met( $id ) ) {
            if ( is_array( $old ) && isset( $old[ $id ] ) ) {
                $clean[ $id ] = $old[ $id ] ? 1 : 0;
            }
            continue;
        }
        $clean[ $id ] = is_array( $input ) && ! empty( $input[ $id ] ) ? 1 : 0;
    }
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_seo_modules', MODULES_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\sanitize_modules' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function add_page() {
    add_options_page( __( 'Hiperlink SEO', 'hiperlink-seo' ), __( 'SEO', 'hiperlink-seo' ), 'manage_options', PAGE, __NAMESPACE__ . '\render_page' );
}
add_action( 'admin_menu', __NAMESPACE__ . '\add_page' );

/** At most this many tabs side by side (hl-admin); the tabs of further modules are in a "More" list after them. */
const TAB_LIMIT = 5;

/** The modules shown first on the Modules screen, in this order; the others follow in module order. */
const FIRST_MODULES = array( 'redirects', 'link-check', 'internal-links', 'meta', 'schema', 'sitemaps' );

function render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $tabs = tabs();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which tab to show.
    $current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
    if ( '' !== $current && ! isset( $tabs[ $current ] ) ) {
        $current = '';
    }
    echo '<div class="wrap hl-admin">';
    UI\page_header(
        array(
            'title'   => get_admin_page_title(),
            'version' => version(),
            'links'   => array(
                array( 'https://hiperlink.digital/plugins/', __( 'Help', 'hiperlink-seo' ) ),
                array( 'https://hiperlink.digital/', 'Hiperlink Digital' ),
            ),
            'new_tab' => __( '(opens in a new tab)', 'hiperlink-seo' ),
        )
    );
    if ( '' === $current ) {
        UI\status_card( status_card_args() );
    }
    tab_nav( $tabs, $current );
    if ( '' !== $current ) {
        call_user_func( $tabs[ $current ] );
        echo '</div>';
        return;
    }
    turned_on_notice();
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_modules' );
    UI\modules(
        array(
            'title'     => __( 'Modules', 'hiperlink-seo' ),
            'note'      => __( 'Each module works on its own and can be switched off. Only the preview link of Maintenance mode sets a cookie, and the two modules that contact an outside service say so.', 'hiperlink-seo' ),
            'prefix'    => 'hiperlink-seo-module',
            'rows'      => module_rows(),
            'advanced'  => __( 'Advanced', 'hiperlink-seo' ),
            'save'      => __( 'Save changes', 'hiperlink-seo' ),
            'save_note' => __( 'Changes apply as soon as you save.', 'hiperlink-seo' ),
        )
    );
    echo '</form></div>';
}

/** The plugin's version, from its header. */
function version() {
    static $version = null;
    if ( null === $version ) {
        $data    = get_file_data( dirname( __DIR__ ) . '/hiperlink-seo.php', array( 'Version' => 'Version' ) );
        $version = (string) ( $data['Version'] ?? '' );
    }
    return $version;
}

/**
 * The tabs: Modules and the tabs of the modules that are on, at most TAB_LIMIT side by side. The rest are in a list
 * with a Show button (no script needed); the tab open from that list takes the last place, so it is always visible.
 */
function tab_nav( array $tabs, $current ) {
    // The same order as the module list: FIRST_MODULES first.
    $ids   = array_keys( $tabs );
    $ids   = array_merge( array_values( array_intersect( FIRST_MODULES, $ids ) ), array_values( array_diff( $ids, FIRST_MODULES ) ) );
    $names = array();
    foreach ( $ids as $id ) {
        $names[ $id ] = module_text( $id )[0];
    }
    $shown = array_slice( $names, 0, TAB_LIMIT - 1, true );
    $more  = array_diff_key( $names, $shown );
    if ( isset( $more[ $current ] ) ) {
        $shown = array_slice( $names, 0, TAB_LIMIT - 2, true ) + array( $current => $names[ $current ] );
        $more  = array_diff_key( $names, $shown );
    }
    $shown = array( '' => __( 'Modules', 'hiperlink-seo' ) ) + $shown;
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'SEO sections', 'hiperlink-seo' ) . '">';
    foreach ( $shown as $id => $name ) {
        echo '<a href="' . esc_url( tab_url( (string) $id ) ) . '" class="nav-tab' . ( $current === (string) $id ? ' nav-tab-active' : '' ) . '"' . ( $current === (string) $id ? ' aria-current="page"' : '' ) . '>' . esc_html( $name ) . '</a>';
    }
    echo '</nav>';
    if ( ! $more ) {
        return;
    }
    echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" class="hl-more-tabs"><input type="hidden" name="page" value="' . esc_attr( PAGE ) . '"><label for="hiperlink-seo-more">' . esc_html__( 'More sections', 'hiperlink-seo' ) . '</label> <select id="hiperlink-seo-more" name="tab">';
    foreach ( $more as $id => $name ) {
        echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( $name ) . '</option>';
    }
    echo '</select> <button type="submit" class="button">' . esc_html__( 'Show', 'hiperlink-seo' ) . '</button></form>';
}

/**
 * The modules as rows for the switches: FIRST_MODULES first, the rest (meta 'advanced') under Advanced. A module that
 * is on links to its tab; one that needs a missing plugin has no switch; one of the SEO suite that another SEO plugin
 * pauses says so.
 */
function module_rows() {
    $rows  = array();
    $tabs  = tabs();
    $other = other_seo_name();
    $ids   = array_keys( modules() );
    $ids   = array_merge( array_values( array_intersect( FIRST_MODULES, $ids ) ), array_values( array_diff( $ids, FIRST_MODULES ) ) );
    foreach ( $ids as $id ) {
        $module                      = modules()[ $id ];
        list( $label, $description ) = module_text( $id );
        $on                          = module_enabled( $id );
        $needs                       = needs_met( $id ) ? '' : (string) ( $module['needs'] ?? '' );
        $badge                       = null;
        if ( $on && '' !== $other && ! empty( $module['replaces'] ) ) {
            /* translators: %s: another SEO plugin, such as Yoast SEO */
            $badge = array( 'review', sprintf( __( 'Paused while %s is active', 'hiperlink-seo' ), $other ) );
        }
        $rows[ $id ] = array(
            'name'        => $label,
            'description' => $description,
            'field'       => MODULES_OPTION . '[' . $id . ']',
            'checked'     => $on,
            'link'        => $on && '' === $needs && isset( $tabs[ $id ] ) ? array( tab_url( $id ), __( 'Settings', 'hiperlink-seo' ) ) : null,
            'badge'       => $badge,
            /* translators: %s: a plugin this module needs, such as Polylang */
            'needs'       => '' !== $needs ? sprintf( __( 'Needs %s', 'hiperlink-seo' ), dependencies()[ $needs ][1] ?? $needs ) : '',
            'advanced'    => ! empty( $module['advanced'] ),
        );
    }
    return $rows;
}

/** The name of another active SEO plugin (Yoast SEO, Rank Math …), or ''. */
function other_seo_name() {
    require_once __DIR__ . '/seo.php';
    return Suite\other_seo();
}

/**
 * The status card on the first screen: addresses that answer 404 (Redirects) and broken links (Broken links), with
 * the next step; without those modules, how to get the counts.
 */
function status_card_args() {
    $redirects = module_enabled( 'redirects' ) && function_exists( __NAMESPACE__ . '\Redirects\count_logged' );
    $links     = module_enabled( 'link-check' ) && function_exists( __NAMESPACE__ . '\LinkCheck\counts' );
    if ( ! $redirects && ! $links ) {
        return array(
            'title' => __( 'No checks are on', 'hiperlink-seo' ),
            'text'  => __( 'Turn on Redirects and Broken links below to see here the addresses that answer 404 and the links that lead nowhere.', 'hiperlink-seo' ),
        );
    }
    // A count of 0 means "none found" only when that check ran: the 404 log is on, and the link index is complete.
    $log_on  = $redirects && ( ! function_exists( __NAMESPACE__ . '\Redirects\settings' ) || ! empty( Redirects\settings()['log'] ) );
    $state   = $links && function_exists( __NAMESPACE__ . '\Links\state' ) ? Links\state() : array( 'running' => false, 'finished' => 0 );
    $indexed = $links && ! $state['running'] && ! empty( $state['finished'] );
    $missing = $log_on ? Redirects\count_logged() : 0;
    $counts  = $indexed ? LinkCheck\counts() : array( 'internal' => 0, 'external' => 0 );
    $broken  = (int) $counts['internal'] + (int) $counts['external'];
    $badges  = array();
    $actions = array();
    if ( $redirects && ! $log_on ) {
        $badges[] = array( 'neutral', __( '404 log is off', 'hiperlink-seo' ) );
        $redirects = false;
    }
    if ( $links && ! $indexed ) {
        $badges[] = array( 'neutral', __( 'Link index is being built', 'hiperlink-seo' ) );
        $links    = false;
    }
    if ( $redirects ) {
        /* translators: %s: number of addresses that answered 404 */
        $badges[]  = array( $missing ? 'review' : 'ok', sprintf( _n( '%s address not found', '%s addresses not found', $missing, 'hiperlink-seo' ), number_format_i18n( $missing ) ) );
        $actions[] = array(
            'url'     => tab_url( 'redirects' ) . '&view=log',
            'label'   => __( 'Open the 404 log', 'hiperlink-seo' ),
            'primary' => $missing > 0,
        );
    }
    if ( $links ) {
        /* translators: %s: number of broken links */
        $badges[]  = array( $broken ? 'review' : 'ok', sprintf( _n( '%s broken link', '%s broken links', $broken, 'hiperlink-seo' ), number_format_i18n( $broken ) ) );
        $actions[] = array(
            'url'     => tab_url( 'link-check' ),
            'label'   => __( 'Open the broken links', 'hiperlink-seo' ),
            'primary' => $broken > 0 && ! $missing,
        );
    }
    if ( ! $missing && ! $broken && $redirects && $links ) {
        $title = __( 'No 404 errors or broken links', 'hiperlink-seo' );
        $text  = __( 'Visitors and search engines reach the pages your links and old addresses point to.', 'hiperlink-seo' );
    } elseif ( ! $missing && ! $broken && $redirects ) {
        $title = __( 'No 404 errors', 'hiperlink-seo' );
        $text  = $links || module_enabled( 'link-check' ) ? __( 'Broken links are counted here when the link index is complete.', 'hiperlink-seo' ) : __( 'Turn on Broken links below to count the links that lead nowhere too.', 'hiperlink-seo' );
    } elseif ( ! $missing && ! $broken && $links ) {
        $title = __( 'No broken links', 'hiperlink-seo' );
        $text  = module_enabled( 'redirects' ) ? __( 'Addresses that answer 404 are counted here when the 404 log of Redirects is on.', 'hiperlink-seo' ) : __( 'Turn on Redirects below to count the addresses that answer 404 too.', 'hiperlink-seo' );
    } elseif ( ! $missing && ! $broken ) {
        $title = __( 'Nothing checked yet', 'hiperlink-seo' );
        $text  = __( 'The counts appear here when the 404 log is on and the link index is complete.', 'hiperlink-seo' );
    } else {
        $title = __( 'Some links lead nowhere', 'hiperlink-seo' );
        $text  = __( 'Redirect the missing addresses that are still visited and fix the broken links, starting with the most used.', 'hiperlink-seo' );
    }
    return array(
        'title'   => $title,
        'text'    => $text,
        'badges'  => $badges,
        'actions' => $actions,
    );
}

/** The shared look (hl-admin) loads only on Settings > SEO. */
function page_style( $hook ) {
    if ( 'settings_page_' . PAGE === $hook ) {
        UI\enqueue( 'hiperlink-seo-hl-admin', plugins_url( 'assets/hl-admin.css', dirname( __DIR__ ) . '/hiperlink-seo.php' ) );
        wp_enqueue_style( 'hiperlink-seo-admin', plugins_url( 'assets/admin.css', dirname( __DIR__ ) . '/hiperlink-seo.php' ), array( 'hiperlink-seo-hl-admin' ), version() );
    }
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\page_style' );

/** Whether a module is on in a saved modules option (or by default). */
function enabled_in( $saved, $id ) {
    return is_array( $saved ) && isset( $saved[ $id ] ) ? ! empty( $saved[ $id ] ) : (bool) ( modules()[ $id ]['default'] ?? false );
}

/** After saving the module list, the modules just turned on are named with a link to their tab. */
function remember_turned_on( $old, $new ) {
    $on = array();
    foreach ( array_keys( modules() ) as $id ) {
        if ( needs_met( $id ) && enabled_in( $new, $id ) && ! enabled_in( $old, $id ) ) {
            $on[] = $id;
        }
    }
    if ( $on ) {
        set_transient( 'hiperlink_seo_turned_on_' . get_current_user_id(), $on, 5 * MINUTE_IN_SECONDS );
    }
}
add_action( 'update_option_' . MODULES_OPTION, __NAMESPACE__ . '\remember_turned_on', 10, 2 );

function turned_on_notice() {
    $key = 'hiperlink_seo_turned_on_' . get_current_user_id();
    $on  = get_transient( $key );
    if ( ! is_array( $on ) ) {
        return;
    }
    delete_transient( $key );
    $links = array();
    foreach ( $on as $id ) {
        if ( isset( tabs()[ $id ] ) ) {
            $links[] = '<a href="' . esc_url( tab_url( $id ) ) . '">' . esc_html( module_text( $id )[0] ) . '</a>';
        }
    }
    if ( $links ) {
        /* translators: %s: links to the modules just turned on, separated by commas */
        echo '<div class="notice notice-success inline"><p>' . wp_kses_post( sprintf( __( 'Turned on: %s. Set them up on their tabs.', 'hiperlink-seo' ), implode( ', ', $links ) ) ) . '</p></div>';
    }
}

function action_links( $links ) {
    array_unshift( $links, '<a href="' . esc_url( tab_url() ) . '">' . esc_html__( 'Settings', 'hiperlink-seo' ) . '</a>' );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/hiperlink-seo.php' ), __NAMESPACE__ . '\action_links' );
