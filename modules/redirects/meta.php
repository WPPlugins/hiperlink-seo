<?php
/**
 * Redirects module: on by default. With no rules a request reads one autoloaded option and makes no query; it makes
 * automatic redirects and keeps the 404 log unless those are turned off on its tab.
 */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 30,
    'text'    => static function () {
        return array(
            __( 'Redirects', 'hiperlink-seo' ),
            __( 'Sends old addresses to new ones, adds one when a page\'s address changes, and lists addresses that are not found.', 'hiperlink-seo' ),
        );
    },
);
