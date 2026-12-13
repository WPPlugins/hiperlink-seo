<?php
/** Meta module: off by default, so sites that use Rank Math or Yoast SEO keep their output until they switch. */
defined( 'ABSPATH' ) || exit;

return array(
    'default'  => false,
    'order'    => 2,
    'replaces' => true,
    'text'     => static function () {
        return array(
            __( 'Titles and meta', 'hiperlink-seo' ),
            __( 'SEO titles, meta descriptions, robots and canonical links for every page, with templates.', 'hiperlink-seo' ),
        );
    },
);
