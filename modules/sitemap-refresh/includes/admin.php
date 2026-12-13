<?php
/**
 * Sitemap refresh module, dashboard only: the tab with the last refresh and the button that clears the whole cache.
 */

namespace Hiperlink\SEO\SitemapRefresh;

defined( 'ABSPATH' ) || exit;

function handle_clear() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( ACTION );
    $done = supported();
    if ( $done ) {
        \RankMath\Sitemap\Cache::invalidate_storage();
        update_option( OPTION, array( 'time' => time(), 'types' => array( '*' ), 'context' => 'manual' ), false );
    }
    wp_safe_redirect( add_query_arg( 'cleared', $done ? '1' : '0', \Hiperlink\SEO\tab_url( 'sitemap-refresh' ) ) );
    exit;
}
add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\handle_clear' );

function context_label( $context ) {
    $labels = array(
        'wp-cli' => __( 'WP-CLI', 'hiperlink-seo' ),
        'cron'   => __( 'WP-Cron', 'hiperlink-seo' ),
        'rest'   => __( 'REST API', 'hiperlink-seo' ),
        'admin'  => __( 'dashboard', 'hiperlink-seo' ),
        'front'  => __( 'front end', 'hiperlink-seo' ),
        'manual' => __( 'the button on this tab', 'hiperlink-seo' ),
    );
    return $labels[ $context ] ?? $context;
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result of the redirect after the button.
    if ( isset( $_GET['cleared'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $ok = '1' === sanitize_key( wp_unslash( $_GET['cleared'] ) );
        echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $ok ? __( 'The sitemap cache is cleared. Rank Math builds each sitemap again when it is next requested.', 'hiperlink-seo' ) : __( 'Rank Math is not active, so there was nothing to clear.', 'hiperlink-seo' ) ) . '</p></div>';
    }
    if ( ! supported() ) {
        echo '<p>' . esc_html__( 'Rank Math is not active, so this module has nothing to do. Yoast SEO keeps no sitemap cache by default and WordPress builds its own sitemaps on every request, so they need no refresh.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    echo '<p>' . esc_html__( 'Rank Math saves each sitemap and clears it only after changes made in the dashboard. This module also clears it after changes made through the REST API, WP-CLI, a server cron or a front-end form, so new pages appear in the sitemap and lastmod dates stay right.', 'hiperlink-seo' ) . '</p>';
    if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && ! \RankMath\Helper::is_module_active( 'sitemap' ) ) {
        echo '<p><strong>' . esc_html__( 'The Sitemap module of Rank Math is off, so there are no Rank Math sitemaps to refresh.', 'hiperlink-seo' ) . '</strong></p>';
    }
    $last = get_option( OPTION, array() );
    echo '<h2>' . esc_html__( 'Last refresh', 'hiperlink-seo' ) . '</h2><p>';
    if ( is_array( $last ) && ! empty( $last['time'] ) ) {
        $types = in_array( '*', (array) $last['types'], true ) ? __( 'all sitemaps', 'hiperlink-seo' ) : implode( ', ', array_map( 'strval', (array) $last['types'] ) );
        /* translators: 1: date and time, 2: list of sitemap types such as "post, category", 3: where the change came from, such as "WP-CLI" */
        echo esc_html( sprintf( __( '%1$s: %2$s, after a change made through %3$s.', 'hiperlink-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ), $types, context_label( (string) $last['context'] ) ) );
    } else {
        echo esc_html__( 'None since the module was turned on.', 'hiperlink-seo' );
    }
    echo '</p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '">';
    wp_nonce_field( ACTION );
    submit_button( __( 'Clear the sitemap cache now', 'hiperlink-seo' ), 'secondary', 'submit', false, array( 'id' => 'hl-sitemap-clear' ) );
    echo '</form>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'sitemap-refresh', __NAMESPACE__ . '\render_tab' );
} );
