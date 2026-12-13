<?php
/** Local business module: off by default; adds to the Schema module's structured data. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 8,
    'advanced' => true, // under Advanced on the Modules screen
    'replaces' => true,
    'text'     => static function () {
        return array(
            __( 'Local business', 'hiperlink-seo' ),
            __( 'Your address, phone and opening hours in the structured data, for search and maps.', 'hiperlink-seo' ),
        );
    },
);
