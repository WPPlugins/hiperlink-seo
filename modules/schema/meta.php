<?php
/** Schema module: off by default. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 4,
    'replaces' => true,
    'text'     => static function () {
        return array(
            __( 'Schema', 'hiperlink-seo' ),
            __( 'Structured data (JSON-LD) about your site, organisation and pages for search engines.', 'hiperlink-seo' ),
        );
    },
);
