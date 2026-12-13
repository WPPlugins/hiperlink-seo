<?php
/** Breadcrumbs module: off by default. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 5,
    'advanced' => true, // under Advanced on the Modules screen
    'text'    => static function () {
        return array(
            __( 'Breadcrumbs', 'hiperlink-seo' ),
            __( 'A breadcrumb trail for your theme: the Breadcrumbs block, the [hiperlink_breadcrumbs] shortcode or the hiperlink_seo_breadcrumbs() function.', 'hiperlink-seo' ),
        );
    },
);
