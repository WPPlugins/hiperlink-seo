<?php
/** IndexNow module: off by default, because it sends page addresses to an outside service (api.indexnow.org). */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 40,
    'advanced' => true, // under Advanced on the Modules screen
    'text'    => static function () {
        return array(
            __( 'IndexNow', 'hiperlink-seo' ),
            __( 'Tells Bing and other search engines at once when a page is published, changed or removed (contacts api.indexnow.org).', 'hiperlink-seo' ),
        );
    },
);
