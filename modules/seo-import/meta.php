<?php
/** Import module: off by default, nothing on visitors' page views. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 7,
    'advanced' => true, // under Advanced on the Modules screen
    'front'   => false,
    'text'    => static function () {
        return array(
            __( 'Import from Yoast SEO and Rank Math', 'hiperlink-seo' ),
            __( 'Copies titles, descriptions and settings from Yoast SEO or Rank Math, with a preview first.', 'hiperlink-seo' ),
        );
    },
);
