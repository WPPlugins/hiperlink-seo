<?php
/** Internal links module: off by default, because it builds the link index in the background when turned on. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 32,
    'text'    => static function () {
        return array(
            __( 'Internal links', 'hiperlink-seo' ),
            __( 'Finds pages that no content links to and suggests related posts to link while you write.', 'hiperlink-seo' ),
        );
    },
);
