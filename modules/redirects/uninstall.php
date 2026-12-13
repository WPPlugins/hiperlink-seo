<?php
/** Included by the plugin's uninstall.php: drops the redirect and 404 tables; the main file deletes hiperlink_seo_redirects. */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
foreach ( array( 'hiperlink_seo_redirects', 'hiperlink_seo_404' ) as $hiperlink_seo_table ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own tables, removed with it.
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $hiperlink_seo_table ) );
}
delete_option( 'hiperlink_seo_redirects_map' );
delete_option( 'hiperlink_seo_redirects_db' );
delete_option( 'hiperlink_seo_redirect_shadow' );
