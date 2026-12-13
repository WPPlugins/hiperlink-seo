<?php
/** Import module: the Import tab and the WP-CLI command (wp hiperlink-seo import). Dashboard and WP-CLI only. */

namespace Hiperlink\SEO\Import;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/import.php';

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once __DIR__ . '/includes/cli.php';
}
