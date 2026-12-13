<?php
/** Social module: off by default. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 3,
    'advanced' => true, // under Advanced on the Modules screen
    'replaces' => true,
    'text'     => static function () {
        return array(
            __( 'Social sharing', 'hiperlink-seo' ),
            __( 'Open Graph and Twitter tags, so a shared link shows the right title and image.', 'hiperlink-seo' ),
        );
    },
);
