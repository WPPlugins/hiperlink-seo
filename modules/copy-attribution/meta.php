<?php
/** Copy attribution module: off by default; a small script on published posts and pages, nothing else. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 38,
    'advanced' => true, // under Advanced on the Modules screen
    'text'    => static function () {
        return array(
            __( 'Source when copying', 'hiperlink-seo' ),
            __( 'Adds "Source:" and the page address to longer text that visitors copy.', 'hiperlink-seo' ),
        );
    },
);
