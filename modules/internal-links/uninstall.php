<?php
/** Included by the plugin's uninstall.php: the per-post auto-link settings imported from Internal Link Juicer. */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
foreach ( array( '_hiperlink_seo_il_max', '_hiperlink_seo_il_skip' ) as $hiperlink_seo_key ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own meta, removed with it.
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", $hiperlink_seo_key ) );
}
unset( $hiperlink_seo_key );
// The auto-link rules (their own option since 1.0.16, not named after the module).
delete_option( 'hiperlink_seo_internal-links_rules' );
