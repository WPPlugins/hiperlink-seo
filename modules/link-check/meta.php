<?php
/** Link check module: off by default, because it builds the link index in the background when turned on. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => false,
    'order'   => 34,
    'front'   => false,
    'text'    => static function () {
        return array(
            __( 'Broken links', 'hiperlink-seo' ),
            __( 'Finds links on your pages that lead to pages that do not exist or are not published.', 'hiperlink-seo' ),
        );
    },
);
