<?php
/**
 * Deleting the plugin removes the module choice, each module's option, the link index shared by the link modules and
 * whatever a module's own uninstall.php removes.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Removes the plugin's data from the current site. */
function hiperlink_seo_uninstall_site() {
    global $wpdb;
    delete_option( 'hiperlink_seo_modules' );
    foreach ( glob( __DIR__ . '/modules/*/meta.php' ) ?: array() as $meta ) {
        $dir = dirname( $meta );
        delete_option( 'hiperlink_seo_' . basename( $dir ) );
        if ( is_readable( $dir . '/uninstall.php' ) ) {
            include $dir . '/uninstall.php';
        }
    }
    foreach ( array( 'hiperlink_seo_links', 'hiperlink_seo_link_status' ) as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own tables, removed with it.
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
    }
    delete_option( 'hiperlink_seo_links_db' );
    delete_option( 'hiperlink_seo_links_index' );
    delete_option( 'hiperlink_seo_links_lock' );
    delete_transient( 'hiperlink_seo_link_check_count' );
    // Short-lived notes (per-user notices, bulk edits, previews, imports) would expire by themselves; remove them now.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own transients.
    $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_hiperlink_seo_' ) . '%', $wpdb->esc_like( '_transient_timeout_hiperlink_seo_' ) . '%' ) );
    foreach ( array( 'hiperlink_seo_links_batch', 'hiperlink_seo_link_check_batch' ) as $hook ) {
        wp_clear_scheduled_hook( $hook );
    }
}

// On a network every site has its own options and tables.
if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $hiperlink_seo_site ) {
        switch_to_blog( (int) $hiperlink_seo_site );
        hiperlink_seo_uninstall_site();
        restore_current_blog();
    }
} else {
    hiperlink_seo_uninstall_site();
}
