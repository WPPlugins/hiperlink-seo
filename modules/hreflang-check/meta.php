<?php
/** Hreflang check module: on by default where Polylang is active (needs); without it the module stays off and greyed out. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 15,
    'advanced' => true, // under Advanced on the Modules screen
    'needs'   => 'polylang',
    'text'    => static function () {
        return array(
            __( 'Hreflang check', 'hiperlink-seo' ),
            __( 'Leaves translations that search engines should not index out of hreflang, and lists pages missing a translation.', 'hiperlink-seo' ),
        );
    },
);
