<?php
/**
 * Deleting the plugin: the SEO values of posts and terms the suite saved (titles, descriptions, robots, canonical,
 * social fields, primary terms), all with the meta key prefix _hiperlink_seo_. Included by the plugin's uninstall.php
 * for each site; the data of Yoast SEO and Rank Math, which the import only read, stays.
 */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$hiperlink_seo_like = $wpdb->esc_like( '_hiperlink_seo_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own meta, removed with it.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $hiperlink_seo_like ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own meta, removed with it.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $hiperlink_seo_like ) );
unset( $hiperlink_seo_like );
delete_option( 'hiperlink_seo_sitemap_rules' );
delete_transient( 'hiperlink_seo_sitemap_exclude_post' );
delete_transient( 'hiperlink_seo_sitemap_exclude_term' );
if ( function_exists( 'wp_cache_flush' ) ) {
    wp_cache_flush();
}
