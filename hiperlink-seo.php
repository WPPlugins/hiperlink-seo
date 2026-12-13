<?php
/**
 * Plugin Name:       Hiperlink SEO
 * Description:       Technical SEO in modules you can turn on and off: titles, meta descriptions, robots, canonical links, sitemaps, Open Graph, schema, local business data and breadcrumbs with an import from Yoast SEO and Rank Math, bulk editing of titles, redirects and a 404 log, internal links and orphan pages, a broken link checker, hreflang for Polylang and IndexNow. No outside requests unless you turn on IndexNow or checks of links to other sites.
 * Version:           1.0.19
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Hiperlink Digital
 * Author URI:        https://hiperlink.digital/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hiperlink-seo
 */

namespace Hiperlink\SEO;

defined( 'ABSPATH' ) || exit;

const MODULES_OPTION = 'hiperlink_seo_modules';
const PAGE           = 'hiperlink-seo';

/*
 * Modules live in modules/<id>/. meta.php returns the module's default state, order and a 'text' function giving its
 * label and description (called only when the settings page renders, so nothing is translated before init) and
 * whether it has work on visitors' page views (front, default true: false skips loading it there);
 * module.php is loaded only when the module is on. A module adds its own settings tab with register_tab().
 * Options of a module start with hiperlink_seo_<id>. Helpers shared by modules are in includes/; a module loads
 * the ones it uses (includes/indexable.php: hreflang-check, indexnow, internal-links), so a page view loads only those.
 */

/*
 * Quiet mode (the shared contract of the Hiperlink plugins, javni-dodaci/README.md): with HIPERLINK_QUIET, the
 * hiperlink_quiet filter or the option Hiperlink Security's "Hide footprints" sets, nothing visitors can see names
 * this plugin. Only the maintenance preview link (a cookie and a parameter) and the REST route of the editor's link
 * suggestions could; the other modules leave no name in pages or headers.
 */

/** Quiet mode: the constant, then the filter, then the option Hiperlink Security sets. Never a database query. */
function quiet() {
    if ( defined( 'HIPERLINK_QUIET' ) ) {
        return (bool) HIPERLINK_QUIET;
    }
    $all = wp_load_alloptions();
    $on  = ! empty( $all['hiperlink_quiet'] );
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the filter all Hiperlink plugins share (quiet mode contract).
    return did_action( 'plugins_loaded' ) ? (bool) apply_filters( 'hiperlink_quiet', $on ) : $on;
}

/** A public name in quiet mode: 6 characters, a letter (a-p) first, then hex; the same on every request, different on every site. */
function quiet_name( $purpose ) {
    $h = hash_hmac( 'sha256', 'hiperlink-quiet|' . $purpose, wp_salt( 'auth' ) );
    return chr( 97 + hexdec( $h[0] ) ) . substr( $h, 1, 5 );
}

/** All modules with their meta, sorted by order: id => array( text, default, order ). */
function modules() {
    static $modules = null;
    if ( null === $modules ) {
        $modules = array();
        foreach ( glob( __DIR__ . '/modules/*/meta.php' ) ?: array() as $file ) {
            $id   = basename( dirname( $file ) );
            $meta = require $file;
            if ( preg_match( '/^[a-z0-9-]+$/', $id ) && is_array( $meta ) ) {
                $modules[ $id ] = array_merge( array( 'text' => null, 'default' => false, 'order' => 50, 'front' => true ), $meta );
            }
        }
        uasort( $modules, static function ( $a, $b ) {
            return $a['order'] <=> $b['order'];
        } );
    }
    return $modules;
}

/**
 * Whether a module is on: the saved choice, or the module's default when nothing is saved for it (new modules). A
 * module that needs another plugin (meta 'needs') is never on while that plugin is not active.
 */
function module_enabled( $id ) {
    $saved   = get_option( MODULES_OPTION, null );
    $modules = modules();
    if ( ! isset( $modules[ $id ] ) || ! needs_met( $id ) ) {
        return false;
    }
    return is_array( $saved ) && isset( $saved[ $id ] ) ? ! empty( $saved[ $id ] ) : (bool) $modules[ $id ]['default'];
}

/** The plugins a module may need: key => array( plugin files that count, name shown in the "Needs" badge ). */
function dependencies() {
    return array(
        'polylang'  => array( array( 'polylang/polylang.php', 'polylang-pro/polylang.php' ), 'Polylang' ),
        'rank-math' => array( array( 'seo-by-rank-math/rank-math.php' ), 'Rank Math' ),
    );
}

/**
 * Whether the plugin a module needs is active. It is read from the active plugins, because this plugin loads before
 * Polylang and Rank Math (by name), when their functions do not exist yet.
 */
function needs_met( $id ) {
    $needs = (string) ( modules()[ $id ]['needs'] ?? '' );
    if ( '' === $needs ) {
        return true;
    }
    // Both options are autoloaded (or in the network's cache), so this reads no database.
    $active = (array) get_option( 'active_plugins', array() );
    if ( is_multisite() ) {
        $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
    }
    $files = dependencies()[ $needs ][0] ?? array();
    return (bool) array_intersect( $files, $active );
}

/**
 * Options read on front-end requests exist and are autoloaded, so WordPress does not ask the database for a missing
 * option on every page. Runs on activation and in the dashboard (for sites updated without reactivation).
 */
function ensure_options() {
    foreach ( autoload_options() as $name => $value ) {
        if ( null === get_option( $name, null ) ) {
            add_option( $name, $value, '', true );
        } elseif ( ! array_key_exists( $name, wp_load_alloptions() ) && function_exists( 'wp_set_option_autoload' ) ) {
            // Saved earlier without autoload (by WP-CLI, say): read with the other options from now on.
            wp_set_option_autoload( $name, true );
        }
    }
}

/** The options visitors' requests read, with the value a missing one starts with. */
function autoload_options() {
    return (array) apply_filters( 'hiperlink_seo_autoload_options', array( MODULES_OPTION => array(), 'hiperlink_seo_x-default' => '' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\ensure_options' );

/** Activated for a whole network, every site gets the options, not only the one whose dashboard is open. */
function activate( $network_wide = false ) {
    if ( ! is_multisite() || ! $network_wide ) {
        ensure_options();
        return;
    }
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site ) {
        switch_to_blog( (int) $site );
        ensure_options();
        restore_current_blog();
    }
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );

/** A site added to a network where the plugin is network-active. */
function new_site( $site ) {
    if ( ! isset( get_site_option( 'active_sitewide_plugins', array() )[ plugin_basename( __FILE__ ) ] ) ) {
        return;
    }
    switch_to_blog( (int) $site->blog_id );
    ensure_options();
    restore_current_blog();
}
add_action( 'wp_initialize_site', __NAMESPACE__ . '\new_site', 200 );

/**
 * A site whose options are missing or not autoloaded (a network site whose dashboard nobody opened, a site installed
 * or updated with WP-CLI, a module turned on there) gets them on its first page view: the check reads only the
 * autoloaded options already in memory, so a page view where everything is in place makes no query for it.
 */
function ensure_options_front() {
    if ( ! back_end() && array_diff_key( autoload_options(), wp_load_alloptions() ) ) {
        ensure_options();
    }
}
add_action( 'wp_loaded', __NAMESPACE__ . '\ensure_options_front' );

/** Background jobs of the modules end with the plugin. */
function deactivate() {
    foreach ( array( 'hiperlink_seo_links_batch', 'hiperlink_seo_link_check_batch' ) as $hook ) {
        wp_clear_scheduled_hook( $hook );
    }
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\deactivate' );

/** The link index is shared by the modules that read links. */
function links_needed() {
    return module_enabled( 'internal-links' ) || module_enabled( 'link-check' );
}

/** Settings tabs of the modules that are on, in module order: id => render callback. */
function tabs( $add = null ) {
    static $tabs = array();
    if ( is_array( $add ) ) {
        $tabs[ $add[0] ] = $add[1];
    }
    return array_replace( array_intersect_key( modules(), $tabs ), $tabs );
}

/** Called by a module to show its settings under Settings > SEO; the tab has the module's name. */
function register_tab( $id, $render ) {
    tabs( array( $id, $render ) );
}

/** A module's name and one-sentence description, the same on the module list, its tab and in notices. */
function module_text( $id ) {
    $module = modules()[ $id ] ?? array();
    return isset( $module['text'] ) && is_callable( $module['text'] ) ? call_user_func( $module['text'] ) : array( $id, '' );
}

/** URL of a tab on the settings page. */
function tab_url( $tab = '' ) {
    return admin_url( 'options-general.php?page=' . PAGE . ( $tab ? '&tab=' . $tab : '' ) );
}

/** Requests that are not a visitor's page view: the dashboard (and its AJAX), WP-Cron and WP-CLI. */
function back_end() {
    return is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
}

function load_links() {
    require_once __DIR__ . '/includes/links.php';
}

/**
 * The tables of the modules that are on, made when the module list changes (also through WP-CLI or another plugin),
 * so a module turned on without a dashboard visit works from the next request. Each install returns at once when its
 * tables are there.
 */
function install_tables() {
    if ( links_needed() ) {
        load_links();
        Links\install();
    }
    if ( module_enabled( 'redirects' ) ) {
        require_once __DIR__ . '/modules/redirects/includes/store.php';
        require_once __DIR__ . '/modules/redirects/includes/save.php';
        Redirects\install();
    }
}
add_action( 'update_option_' . MODULES_OPTION, __NAMESPACE__ . '\install_tables', 20, 0 );
add_action( 'add_option_' . MODULES_OPTION, __NAMESPACE__ . '\install_tables', 20, 0 );

/*
 * The link index is loaded in the back end and for the REST API (the block editor saves there); for a post or term saved
 * anywhere else, these hooks load it at that moment, so a visitor's page view never compiles it.
 */
if ( links_needed() ) {
    if ( back_end() ) {
        load_links();
    }
    add_action( 'rest_api_init', __NAMESPACE__ . '\load_links', 1 );
    add_action( 'wp_after_insert_post', static function ( $id, $post ) {
        load_links();
        Links\on_save( $id, $post );
    }, 20, 2 );
    add_action( 'post_updated', static function ( $id, $after, $before ) {
        load_links();
        Links\on_moved( $id, $after, $before );
    }, 10, 3 );
    add_action( 'deleted_post', static function ( $id ) {
        load_links();
        Links\delete_post_links( $id );
    } );
    add_action( 'edit_terms', static function ( $id, $taxonomy ) {
        load_links();
        Links\term_before( $id, $taxonomy );
    }, 10, 2 );
    add_action( 'edited_term', static function ( $id, $tt_id, $taxonomy ) {
        load_links();
        Links\term_after( $id, $tt_id, $taxonomy );
    }, 10, 3 );
}

/**
 * Whether another SEO plugin (Rank Math, Yoast SEO …) is active. The modules of the SEO suite (meta 'replaces') print
 * nothing then, so they are not loaded for visitors at all.
 */
function other_seo_active() {
    require_once __DIR__ . '/includes/seo.php';
    return '' !== Suite\other_seo();
}

// A module whose meta says 'front' => false has nothing to do for visitors and is not loaded for them, and a module
// that replaces another SEO plugin's output is not loaded for them while that plugin is active.
foreach ( array_keys( modules() ) as $hiperlink_seo_id ) {
    if ( module_enabled( $hiperlink_seo_id ) && ( back_end() || ( ! empty( modules()[ $hiperlink_seo_id ]['front'] ) && ! ( ! empty( modules()[ $hiperlink_seo_id ]['replaces'] ) && other_seo_active() ) ) ) ) {
        require __DIR__ . '/modules/' . $hiperlink_seo_id . '/module.php';
    }
}
unset( $hiperlink_seo_id );

// Translations come from translate.wordpress.org; WordPress loads them by itself.
if ( is_readable( __DIR__ . '/languages/load.php' ) ) {
    // Present only in the plugin's own git copy (not in the WordPress.org zip), for the sites it is deployed to from there.
    require __DIR__ . '/languages/load.php';
}

// The settings page is needed only in the dashboard (and by WP-CLI for its option).
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
    require_once __DIR__ . '/includes/admin.php';
}
