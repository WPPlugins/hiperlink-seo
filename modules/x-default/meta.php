<?php
/** x-default module: on by default where Polylang is active (needs); without it the module stays off and greyed out. */
defined( 'ABSPATH' ) || exit;

return array(
    'default' => true,
    'order'   => 10,
    'advanced' => true, // under Advanced on the Modules screen
    'needs'   => 'polylang',
    'text'    => static function () {
        return array(
            __( 'Hreflang x-default', 'hiperlink-seo' ),
            __( 'Adds hreflang x-default to every translated page, pointing at the language you choose.', 'hiperlink-seo' ),
        );
    },
);
