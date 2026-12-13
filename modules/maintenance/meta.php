<?php
/** Maintenance module: off by default; turned on, it still does nothing until a mode is chosen on its tab. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 36,
    'advanced' => true, // under Advanced on the Modules screen
    'text'    => static function () {
        return array(
            __( 'Maintenance mode', 'hiperlink-seo' ),
            __( 'Shows visitors a simple page while you work on the site or before it is launched.', 'hiperlink-seo' ),
        );
    },
);
