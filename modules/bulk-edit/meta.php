<?php
/** Bulk editing module: off by default, dashboard only (nothing for visitors). */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 9,
    'advanced' => true, // under Advanced on the Modules screen
    'front'   => false,
    'text'    => static function () {
        return array(
            __( 'Bulk editing', 'hiperlink-seo' ),
            __( 'Edit the SEO titles and descriptions of all pages on one screen or in a spreadsheet.', 'hiperlink-seo' ),
        );
    },
);
