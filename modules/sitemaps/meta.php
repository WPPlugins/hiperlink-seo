<?php
/** Sitemaps module: off by default. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 6,
    'replaces' => true,
    'text'     => static function () {
        return array(
            __( 'Sitemaps', 'hiperlink-seo' ),
            __( 'XML sitemaps with the date of the last change, without pages hidden from search engines.', 'hiperlink-seo' ),
        );
    },
);
