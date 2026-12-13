<?php
/** Sitemap refresh module: on by default where Rank Math is active (needs); without it the module stays off and greyed out. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 20,
    'advanced' => true, // under Advanced on the Modules screen
    'needs'   => 'rank-math',
    'text'    => static function () {
        return array(
            __( 'Sitemap refresh', 'hiperlink-seo' ),
            __( 'Keeps the Rank Math sitemap up to date when content changes outside the dashboard.', 'hiperlink-seo' ),
        );
    },
);
