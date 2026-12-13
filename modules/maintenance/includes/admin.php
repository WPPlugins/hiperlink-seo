<?php
/**
 * Maintenance module, dashboard only: the Settings > SEO > Maintenance tab, the preview link and the logo picker.
 */

namespace Hiperlink\SEO\Maintenance;

defined( 'ABSPATH' ) || exit;

const ACTION = 'hiperlink_seo_maintenance';

/** Who sees the real site while a mode is on: a capability standing for the lowest role that may. */
function roles() {
    return array(
        'manage_options'    => __( 'Administrators', 'hiperlink-seo' ),
        'edit_others_posts' => __( 'Editors and administrators', 'hiperlink-seo' ),
        'publish_posts'     => __( 'Authors and above', 'hiperlink-seo' ),
        'edit_posts'        => __( 'Contributors and above', 'hiperlink-seo' ),
        'read'              => __( 'Every logged-in user', 'hiperlink-seo' ),
    );
}

function sanitize( $input ) {
    $input = is_array( $input ) ? $input : array();
    $old   = settings();
    $mode  = isset( $input['mode'] ) && in_array( $input['mode'], MODES, true ) ? $input['mode'] : 'off';
    $who   = isset( $input['who'] ) && isset( roles()[ $input['who'] ] ) ? $input['who'] : 'edit_others_posts';
    $logo  = isset( $input['logo'] ) ? absint( $input['logo'] ) : 0;
    if ( $mode !== $old['mode'] ) {
        do_action( 'hiperlink_seo_maintenance_changed', $mode, $old['mode'] );
    }
    return array(
        'mode'    => $mode,
        'who'     => $who,
        'retry'   => min( 72, max( 1, isset( $input['retry'] ) ? (int) $input['retry'] : 1 ) ),
        'title'   => isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '',
        'text'    => isset( $input['text'] ) ? wp_kses_post( $input['text'] ) : '',
        'logo'    => $logo && wp_attachment_is_image( $logo ) ? $logo : 0,
        // The preview link is made and revoked with its own buttons (which save it here too) and survives saving the form.
        'preview' => isset( $input['preview'] ) && is_array( $input['preview'] ) ? clean_preview( $input['preview'] ) : $old['preview'],
    );
}

function clean_preview( array $preview ) {
    if ( empty( $preview['hash'] ) || ! preg_match( '/^[a-f0-9]{64}$/', (string) $preview['hash'] ) || empty( $preview['expires'] ) ) {
        return array();
    }
    return array( 'hash' => (string) $preview['hash'], 'expires' => (int) $preview['expires'] );
}

/** A changed mode changes every page, so Hiperlink Cache (and any cache listening to the same action) is cleared. */
function clear_caches( $old, $new ) {
    if ( ( is_array( $old ) ? ( $old['mode'] ?? 'off' ) : 'off' ) !== ( is_array( $new ) ? ( $new['mode'] ?? 'off' ) : 'off' ) ) {
        do_action( 'hiperlink_cache_clear_all' );
    }
}
add_action( 'update_option_' . OPTION, __NAMESPACE__ . '\clear_caches', 10, 2 );

function register_settings() {
    register_setting( 'hiperlink_seo_maintenance', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Maintenance\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** Makes a new preview link (the old one stops working) valid for $days, or revokes it; the token is shown once. */
function handle() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( ACTION, 'hl_mm_nonce' );
    $settings = settings();
    $back     = \Hiperlink\SEO\tab_url( 'maintenance' );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
    if ( isset( $_POST['do'] ) && 'create' === sanitize_key( wp_unslash( $_POST['do'] ) ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
        $days                = isset( $_POST['days'] ) ? min( 30, max( 1, (int) $_POST['days'] ) ) : 7;
        $token               = wp_generate_password( 32, false, false );
        $settings['preview'] = array( 'hash' => hash( 'sha256', $token ), 'expires' => time() + $days * DAY_IN_SECONDS );
        update_option( OPTION, $settings, true );
        // The link is shown once, right after it is made; only its hash is stored.
        set_transient( 'hiperlink_seo_preview_link_' . get_current_user_id(), add_query_arg( param_name(), $token, home_url( '/' ) ), 5 * MINUTE_IN_SECONDS );
    } else {
        $settings['preview'] = array();
        update_option( OPTION, $settings, true );
    }
    wp_safe_redirect( $back );
    exit;
}
add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\handle' );

function assets( $hook ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether this tab is shown.
    if ( 'settings_page_hiperlink-seo' !== $hook || ! isset( $_GET['tab'] ) || 'maintenance' !== sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script( 'hiperlink-seo-maintenance', plugins_url( 'assets/maintenance-admin.js', dirname( __DIR__, 3 ) . '/hiperlink-seo.php' ), array( 'jquery', 'media-editor' ), (string) filemtime( dirname( __DIR__, 3 ) . '/assets/maintenance-admin.js' ), true );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\assets' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s = settings();
    echo '<p>' . esc_html__( 'Visitors see a simple page instead of the site. Choose maintenance while you work on a live site, or coming soon before it is launched; the code in brackets is what search engines are told.', 'hiperlink-seo' ) . '</p>';
    echo '<p>' . esc_html__( 'Feeds and sitemaps answer 503 while a mode is on, the REST API answers anonymous visitors with 503, and robots.txt, the login page and the dashboard work as usual.', 'hiperlink-seo' ) . ' ';
    // Hiperlink Cache listens to hiperlink_cache_clear_all and is cleared when the mode changes (see clear_caches()).
    echo esc_html( has_action( 'hiperlink_cache_clear_all' ) ? __( 'Hiperlink Cache is cleared for you when you change the mode. Clear any other cache or CDN in front of the site yourself.', 'hiperlink-seo' ) : __( 'If a page cache or CDN in front of the site keeps pages, clear it after you turn a mode on or off.', 'hiperlink-seo' ) ) . '</p>';
    if ( class_exists( 'WooCommerce' ) ) {
        echo '<p>' . wp_kses_post( sprintf( /* translators: %s: link to WooCommerce's site visibility settings */ __( 'WooCommerce has its own coming soon mode under %s. Use only one of them.', 'hiperlink-seo' ), '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=site-visibility' ) ) . '">' . esc_html__( 'WooCommerce > Settings > Site visibility', 'hiperlink-seo' ) . '</a>' ) ) . '</p>';
    }
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_maintenance' );
    echo '<table class="form-table" role="presentation"><tbody>';
    $modes = array(
        'off'         => __( 'Off: everyone sees the site', 'hiperlink-seo' ),
        'maintenance' => __( 'Maintenance: briefly unavailable, search engines keep your rankings (503)', 'hiperlink-seo' ),
        'soon'        => __( 'Coming soon: search engines may look but do not list the site (200, noindex)', 'hiperlink-seo' ),
        'soon-503'    => __( 'Coming soon: hidden from search engines until launch (503)', 'hiperlink-seo' ),
    );
    echo '<tr><th scope="row"><label for="hl-mm-mode">' . esc_html__( 'Mode', 'hiperlink-seo' ) . '</label></th><td><select id="hl-mm-mode" name="' . esc_attr( OPTION . '[mode]' ) . '">';
    foreach ( $modes as $value => $label ) {
        echo '<option value="' . esc_attr( $value ) . '"' . selected( $s['mode'], $value, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select></td></tr>';
    echo '<tr><th scope="row"><label for="hl-mm-who">' . esc_html__( 'Who sees the site', 'hiperlink-seo' ) . '</label></th><td><select id="hl-mm-who" name="' . esc_attr( OPTION . '[who]' ) . '">';
    foreach ( roles() as $cap => $label ) {
        echo '<option value="' . esc_attr( $cap ) . '"' . selected( $s['who'], $cap, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select><p class="description">' . esc_html__( 'Logged-in users with this role see the real site, with a notice in the admin bar.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row"><label for="hl-mm-retry">' . esc_html__( 'Back in', 'hiperlink-seo' ) . '</label></th><td><input type="number" min="1" max="72" class="small-text" id="hl-mm-retry" name="' . esc_attr( OPTION . '[retry]' ) . '" value="' . esc_attr( (int) $s['retry'] ) . '"> ' . esc_html__( 'hours', 'hiperlink-seo' ) . '<p class="description">' . esc_html__( 'Sent as Retry-After with a 503, so search engines know when to come back.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row"><label for="hl-mm-title">' . esc_html__( 'Title', 'hiperlink-seo' ) . '</label></th><td><input type="text" class="regular-text" id="hl-mm-title" name="' . esc_attr( OPTION . '[title]' ) . '" value="' . esc_attr( $s['title'] ) . '" placeholder="' . esc_attr( default_title( $s['mode'] ) ) . '"></td></tr>';
    echo '<tr><th scope="row"><label for="hl-mm-text">' . esc_html__( 'Text', 'hiperlink-seo' ) . '</label></th><td><textarea id="hl-mm-text" class="large-text" rows="4" name="' . esc_attr( OPTION . '[text]' ) . '">' . esc_textarea( $s['text'] ) . '</textarea><p class="description">' . esc_html__( 'Simple HTML is allowed, for example a link or an email address.', 'hiperlink-seo' ) . '</p></td></tr>';
    $logo = $s['logo'] ? wp_get_attachment_image( (int) $s['logo'], 'thumbnail' ) : '';
    echo '<tr><th scope="row">' . esc_html__( 'Logo', 'hiperlink-seo' ) . '</th><td><div id="hl-mm-logo-preview">' . wp_kses_post( $logo ) . '</div><input type="hidden" id="hl-mm-logo" name="' . esc_attr( OPTION . '[logo]' ) . '" value="' . esc_attr( (int) $s['logo'] ) . '"> <button type="button" class="button" id="hl-mm-logo-choose" data-title="' . esc_attr__( 'Choose a logo', 'hiperlink-seo' ) . '">' . esc_html__( 'Choose from the media library', 'hiperlink-seo' ) . '</button> <button type="button" class="button-link" id="hl-mm-logo-remove">' . esc_html__( 'Remove', 'hiperlink-seo' ) . '</button></td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';

    echo '<h2>' . esc_html__( 'Preview link', 'hiperlink-seo' ) . '</h2>';
    echo '<p>' . esc_html__( 'A secret link that lets someone without an account, such as a client, see the real site while a mode is on. Opening it sets a cookie in their browser until the link expires. Making a new link or revoking it stops the old one.', 'hiperlink-seo' ) . '</p>';
    $fresh = get_transient( 'hiperlink_seo_preview_link_' . get_current_user_id() );
    if ( $fresh ) {
        delete_transient( 'hiperlink_seo_preview_link_' . get_current_user_id() );
        echo '<p><input type="text" class="large-text code" readonly value="' . esc_attr( $fresh ) . '" onfocus="this.select()" aria-label="' . esc_attr__( 'Preview link', 'hiperlink-seo' ) . '"><br><small>' . esc_html__( 'Copy it now: it is shown only once.', 'hiperlink-seo' ) . '</small></p>';
    }
    if ( ! empty( $s['preview']['expires'] ) && time() < (int) $s['preview']['expires'] ) {
        /* translators: %s: date and time */
        echo '<p>' . esc_html( sprintf( __( 'A preview link is valid until %s.', 'hiperlink-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $s['preview']['expires'] ) ) ) . '</p>';
    }
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="do" value="create">';
    wp_nonce_field( ACTION, 'hl_mm_nonce' );
    echo '<label for="hl-mm-days">' . esc_html__( 'Valid for', 'hiperlink-seo' ) . '</label> <select id="hl-mm-days" name="days"><option value="1">1</option><option value="3">3</option><option value="7" selected>7</option><option value="30">30</option></select> ' . esc_html__( 'days', 'hiperlink-seo' ) . ' ';
    submit_button( __( 'Make a new preview link', 'hiperlink-seo' ), 'secondary', 'submit', false, array( 'id' => 'hl-mm-create' ) );
    echo '</form>';
    if ( ! empty( $s['preview'] ) ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px"><input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="do" value="revoke">';
        wp_nonce_field( ACTION, 'hl_mm_nonce' );
        submit_button( __( 'Revoke the preview link', 'hiperlink-seo' ), 'link-delete', 'submit', false, array( 'id' => 'hl-mm-revoke' ) );
        echo '</form>';
    }
}

function default_title( $mode ) {
    require_once __DIR__ . '/page.php';
    return default_texts( 'maintenance' === $mode ? 'maintenance' : 'soon' )[0];
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'maintenance', __NAMESPACE__ . '\render_tab' );
} );
