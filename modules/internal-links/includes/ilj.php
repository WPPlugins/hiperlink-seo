<?php
/**
 * Internal links module: import from Internal Link Juicer (free and premium). Its keywords per target post or term
 * become auto-link rules (phrase => that page's address), its "links per page" and "links per target" become this
 * module's limits, and a post's own outgoing limit and keyword blacklist become that post's settings. Internal Link
 * Juicer's data is only read. Dashboard (the Internal links tab) and WP-CLI (wp hiperlink-seo autolinks).
 */

namespace Hiperlink\SEO\InternalLinks;

use Hiperlink\SEO\Links;

defined( 'ABSPATH' ) || exit;

/** Whether this site has Internal Link Juicer's keywords. */
function ilj_has_data() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read once for the tab.
    return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> %s LIMIT 1", 'ilj_linkdefinition', 'a:0:{}' ) )
        || (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> %s LIMIT 1", 'ilj_linkdefinition', 'a:0:{}' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read once for the tab.
}

/** An Internal Link Juicer switch: "1" or "on" is on, an empty value is off. */
function ilj_on( $value ) {
    return in_array( (string) $value, array( '1', 'on', 'true', 'yes' ), true );
}

/**
 * Everything the import would do, without writing: array(
 *   rules    => rows array( phrase, url, language ), in Internal Link Juicer's order (most words first),
 *   max      => links per post, per_target => links to the same page,
 *   limits   => post ID => own outgoing limit, skips => post ID => phrases not linked there,
 *   targets  => number of posts and terms with keywords, keywords => number of keywords read,
 *   skipped  => reason => count, notes => what is not carried over ).
 */
function ilj_plan() {
    global $wpdb;
    $plan = array(
        'rules'      => array(),
        'max'        => 0,
        'per_target' => 1,
        'limits'     => array(),
        'skips'      => array(),
        'targets'    => 0,
        'keywords'   => 0,
        'skipped'    => array(),
        'notes'      => array(),
    );
    $skip = static function ( $reason ) use ( &$plan ) {
        $plan['skipped'][ $reason ] = ( $plan['skipped'][ $reason ] ?? 0 ) + 1;
    };
    $seen = array();
    $add  = static function ( $keywords, $url, $lang ) use ( &$plan, &$seen, $skip ) {
        foreach ( is_array( $keywords ) ? $keywords : array() as $keyword ) {
            $keyword = sanitize_text_field( (string) $keyword );
            if ( '' === $keyword ) {
                continue;
            }
            ++$plan['keywords'];
            // Premium's "keyword gaps" ({3}, {+2}, {-1}) match a varying number of words in between.
            if ( preg_match( '/\{[-+]?\d+\}/', $keyword ) ) {
                $skip( __( 'Keywords with gaps ({3}, {+2}) are not imported.', 'hiperlink-seo' ) );
                continue;
            }
            // The same keyword in another language is another rule: each language links its own page.
            $key = $lang . '|' . phrase_key( $keyword );
            if ( isset( $seen[ $key ] ) ) {
                $skip( __( 'The same keyword for a second page: the first page keeps it.', 'hiperlink-seo' ) );
                continue;
            }
            $seen[ $key ]    = true;
            $plan['rules'][] = array( $keyword, $url, $lang );
        }
    };
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the import reads Internal Link Juicer's data once.
    $posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> %s ORDER BY post_id", 'ilj_linkdefinition', 'a:0:{}' ) );
    foreach ( $posts as $row ) {
        $post = get_post( (int) $row->post_id );
        if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
            $skip( __( 'Keywords of pages that are not published are not imported.', 'hiperlink-seo' ) );
            continue;
        }
        ++$plan['targets'];
        $lang = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $post->ID ) : '';
        $add( maybe_unserialize( $row->meta_value ), (string) get_permalink( $post ), $lang );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the import reads Internal Link Juicer's data once.
    $terms = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> %s ORDER BY term_id", 'ilj_linkdefinition', 'a:0:{}' ) );
    foreach ( $terms as $row ) {
        $term = get_term( (int) $row->term_id );
        $link = $term && ! is_wp_error( $term ) ? get_term_link( $term ) : '';
        if ( ! is_string( $link ) || '' === $link ) {
            $skip( __( 'Keywords of terms that no longer exist are not imported.', 'hiperlink-seo' ) );
            continue;
        }
        ++$plan['targets'];
        $lang = function_exists( 'pll_get_term_language' ) ? (string) pll_get_term_language( $term->term_id ) : '';
        $add( maybe_unserialize( $row->meta_value ), $link, $lang );
    }
    // Internal Link Juicer links the keywords with the most words first, as this module does.
    usort(
        $plan['rules'],
        static function ( $a, $b ) {
            $words = substr_count( phrase_key( $b[0] ), ' ' ) <=> substr_count( phrase_key( $a[0] ), ' ' );
            return 0 !== $words ? $words : strlen( $b[0] ) <=> strlen( $a[0] );
        }
    );
    if ( count( $plan['rules'] ) > MAX_RULE ) {
        $plan['skipped'][ __( 'Keywords over the limit of rules are not imported.', 'hiperlink-seo' ) ] = count( $plan['rules'] ) - MAX_RULE;
        $plan['rules'] = array_slice( $plan['rules'], 0, MAX_RULE );
    }

    // Global limits. 0 links per page is no limit, here as there (0 in Links per post); more than 10 becomes 10.
    $per_page           = (int) get_option( 'ilj_settings_field_links_per_page', 0 ); // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.
    $plan['max']        = $per_page > 0 ? min( 10, $per_page ) : 0;
    $per_target         = (int) get_option( 'ilj_settings_field_links_per_target', 1 ); // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.
    $plan['per_target'] = ilj_on( get_option( 'ilj_settings_field_multiple_keywords', '' ) ) || $per_target < 1 ? 10 : min( 10, $per_target ); // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.

    // A post's own limits: the outgoing limit when its switch is on, and its keyword blacklist.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the import reads Internal Link Juicer's data once.
    $own = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ( %s, %s, %s, %s, %s )", 'ilj_limitoutgoinglinks', 'ilj_maxoutgoinglinks', 'ilj_blacklistdefinition', 'ilj_limitincominglinks', 'ilj_limitlinksperparagraph' ) );
    $by  = array();
    foreach ( $own as $row ) {
        $by[ (int) $row->post_id ][ $row->meta_key ] = $row->meta_value;
    }
    $incoming  = 0;
    $paragraph = 0;
    foreach ( $by as $id => $meta ) {
        if ( ilj_on( $meta['ilj_limitoutgoinglinks'] ?? '' ) ) {
            $plan['limits'][ $id ] = max( 0, (int) ( $meta['ilj_maxoutgoinglinks'] ?? 0 ) );
        }
        $black = maybe_unserialize( $meta['ilj_blacklistdefinition'] ?? '' );
        if ( is_array( $black ) ) {
            $black = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $black ) ) ) );
            if ( $black ) {
                $plan['skips'][ $id ] = $black;
            }
        }
        $incoming  += ilj_on( $meta['ilj_limitincominglinks'] ?? '' ) ? 1 : 0;
        $paragraph += ilj_on( $meta['ilj_limitlinksperparagraph'] ?? '' ) ? 1 : 0;
    }
    if ( $incoming ) {
        /* translators: %s: number of posts */
        $plan['notes'][] = sprintf( __( 'Limits on incoming links (%s posts) are not carried over.', 'hiperlink-seo' ), number_format_i18n( $incoming ) );
    }
    if ( $paragraph || ilj_on( get_option( 'ilj_settings_field_links_per_paragraph_switch', '' ) ) ) { // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.
        $plan['notes'][] = __( 'Limits per paragraph are not carried over; the limit per post applies.', 'hiperlink-seo' );
    }
    if ( ilj_on( get_option( 'ilj_settings_field_case_sensitive_mode_switch', '' ) ) ) { // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.
        $plan['notes'][] = __( 'Internal Link Juicer matched keywords case-sensitively; this module ignores case.', 'hiperlink-seo' );
    }
    $whitelist = get_option( 'ilj_settings_field_whitelist', array() ); // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.
    if ( is_array( $whitelist ) && $whitelist ) {
        $others = array_diff( array_keys( get_post_types( array( 'public' => true ) ) ), $whitelist, array( 'attachment' ) );
        if ( $others ) {
            /* translators: %s: post types, separated by commas */
            $plan['notes'][] = sprintf( __( 'Internal Link Juicer added links only in some post types; this module links in every one, also in: %s.', 'hiperlink-seo' ), implode( ', ', $others ) );
        }
    }
    if ( ilj_on( get_option( 'ilj_settings_field_internal_nofollow', '' ) ) ) { // wporg-ok: prefix Internal Link Juicer's settings, read only for the import.
        $plan['notes'][] = __( 'Internal Link Juicer\'s nofollow on its links is not carried over.', 'hiperlink-seo' );
    }
    return $plan;
}

/**
 * Saves the plan: the rules (added after the module's own, a phrase that is already there keeps its page, or with
 * $replace instead of them), the limits, each post's own limit and blacklist. With $enable, auto-linking is turned
 * on. Returns array( rules now, rules added ).
 */
function ilj_import( array $plan, $replace = false, $enable = false ) {
    $settings = settings();
    $rules    = $replace ? array() : array_values( (array) $settings['rules'] );
    $have     = array();
    foreach ( $rules as $rule ) {
        $have[ (string) ( $rule[2] ?? '' ) . '|' . phrase_key( $rule[0] ) ] = true;
    }
    $added = 0;
    foreach ( $plan['rules'] as $rule ) {
        if ( count( $rules ) >= MAX_RULE ) {
            break;
        }
        $key = (string) ( $rule[2] ?? '' ) . '|' . phrase_key( $rule[0] );
        if ( ! isset( $have[ $key ] ) ) {
            $rules[]      = $rule;
            $have[ $key ] = true;
            ++$added;
        }
    }
    $settings['rules']      = $rules;
    $settings['per_target'] = (int) $plan['per_target'];
    $settings['max']        = (int) $plan['max'];
    if ( $enable ) {
        $settings['auto'] = 1;
    }
    require_once __DIR__ . '/admin.php';
    update_option( OPTION, save_settings( $settings ), true );
    foreach ( $plan['limits'] as $id => $max ) {
        update_post_meta( (int) $id, '_hiperlink_seo_il_max', (int) $max );
    }
    foreach ( $plan['skips'] as $id => $phrases ) {
        update_post_meta( (int) $id, '_hiperlink_seo_il_skip', $phrases );
    }
    return array( count( $rules ), $added );
}

/** The import's form action (admin-post.php). */
function ilj_handle() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( 'hiperlink_seo_ilj' );
    list( $total, $added ) = ilj_import( ilj_plan(), ! empty( $_POST['replace'] ), ! empty( $_POST['enable'] ) );
    wp_safe_redirect( add_query_arg( array( 'ilj' => 1, 'total' => $total, 'added' => $added ), \Hiperlink\SEO\tab_url( 'internal-links' ) . '#hl-ilj' ) );
    exit;
}
add_action( 'admin_post_hiperlink_seo_ilj', __NAMESPACE__ . '\ilj_handle' );

/** The section on the Internal links tab: shown only where Internal Link Juicer left keywords. */
function ilj_section() {
    if ( ! ilj_has_data() ) {
        return;
    }
    echo '<h2 id="hl-ilj">' . esc_html__( 'Import from Internal Link Juicer', 'hiperlink-seo' ) . '</h2>';
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows the result of the import.
    if ( ! empty( $_GET['ilj'] ) ) {
        /* translators: 1: number of rules added, 2: number of rules now */
        echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'Added %1$s rules; there are %2$s now. Internal Link Juicer\'s data is unchanged: turn it off once the links look right.', 'hiperlink-seo' ), number_format_i18n( isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0 ), number_format_i18n( isset( $_GET['total'] ) ? absint( $_GET['total'] ) : 0 ) ) ) . '</p></div>';
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $plan = ilj_plan();
    $now  = settings();
    /* translators: 1: number of keywords, 2: number of pages and terms */
    echo '<p>' . esc_html( sprintf( __( '%1$s keywords for %2$s pages and terms. Nothing has been written yet.', 'hiperlink-seo' ), number_format_i18n( $plan['keywords'] ), number_format_i18n( $plan['targets'] ) ) ) . '</p><ul class="ul-disc">';
    /* translators: %s: number of rules */
    echo '<li>' . esc_html( sprintf( __( 'Rules to import: %s', 'hiperlink-seo' ), number_format_i18n( count( $plan['rules'] ) ) ) ) . '</li>';
    /* translators: 1: links per post after the import, 2: links per post now */
    echo '<li>' . esc_html( $plan['max'] > 0 ? sprintf( __( 'Links per post: %1$s (now %2$s)', 'hiperlink-seo' ), number_format_i18n( $plan['max'] ), number_format_i18n( (int) $now['max'] ) ) : __( 'Links per post: no limit, as in Internal Link Juicer.', 'hiperlink-seo' ) ) . '</li>';
    /* translators: %s: number of links */
    echo '<li>' . esc_html( sprintf( __( 'Links to the same page in one post: %s', 'hiperlink-seo' ), number_format_i18n( $plan['per_target'] ) ) ) . '</li>';
    /* translators: 1: number of posts with their own limit, 2: number of posts with a keyword blacklist */
    echo '<li>' . esc_html( sprintf( __( 'Posts with their own limit: %1$s; with keywords they must not link: %2$s', 'hiperlink-seo' ), number_format_i18n( count( $plan['limits'] ) ), number_format_i18n( count( $plan['skips'] ) ) ) ) . '</li>';
    foreach ( $plan['skipped'] as $reason => $count ) {
        echo '<li>' . esc_html( $reason ) . ' (' . esc_html( number_format_i18n( (int) $count ) ) . ')</li>';
    }
    foreach ( $plan['notes'] as $note ) {
        echo '<li>' . esc_html( $note ) . '</li>';
    }
    echo '</ul>';
    if ( $plan['rules'] ) {
        echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th scope="col">' . esc_html__( 'Phrase', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Links to', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
        foreach ( array_slice( $plan['rules'], 0, 15 ) as $rule ) {
            echo '<tr><td>' . esc_html( $rule[0] ) . '</td><td><a href="' . esc_url( $rule[1] ) . '">' . esc_html( $rule[1] ) . '</a></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hiperlink_seo_ilj">';
    wp_nonce_field( 'hiperlink_seo_ilj' );
    echo '<p><label><input type="checkbox" name="replace" value="1"> ' . esc_html__( 'Replace the phrases above instead of adding to them', 'hiperlink-seo' ) . '</label><br><label><input type="checkbox" name="enable" value="1"> ' . esc_html__( 'Turn auto-linking on', 'hiperlink-seo' ) . '</label></p>';
    submit_button( __( 'Import from Internal Link Juicer', 'hiperlink-seo' ), 'secondary', 'submit', false );
    echo '</form>';
}

/* WP-CLI: wp hiperlink-seo autolinks import-ilj [--dry-run] [--replace] [--enable], wp hiperlink-seo autolinks status. */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    \WP_CLI::add_command(
        'hiperlink-seo autolinks',
        new class() {
            /**
             * Imports Internal Link Juicer's keywords as auto-link rules.
             *
             * ## OPTIONS
             *
             * [--dry-run]
             * : Show what would be imported, write nothing.
             *
             * [--replace]
             * : Replace the rules instead of adding to them.
             *
             * [--enable]
             * : Turn auto-linking on.
             *
             * @subcommand import-ilj
             */
            public function import_ilj( $args, $assoc ) {
                $plan = ilj_plan();
                \WP_CLI::log( sprintf( 'Keywords: %d for %d targets; rules: %d; links per post: %s; per target: %d; own limits: %d; blacklists: %d', $plan['keywords'], $plan['targets'], count( $plan['rules'] ), $plan['max'] > 0 ? (string) $plan['max'] : 'no limit', $plan['per_target'], count( $plan['limits'] ), count( $plan['skips'] ) ) );
                foreach ( $plan['skipped'] as $reason => $count ) {
                    \WP_CLI::log( "Skipped: $reason ($count)" );
                }
                foreach ( $plan['notes'] as $note ) {
                    \WP_CLI::log( "Not carried over: $note" );
                }
                if ( ! empty( $assoc['dry-run'] ) ) {
                    \WP_CLI::success( 'Dry run, nothing written.' );
                    return;
                }
                list( $total, $added ) = ilj_import( $plan, ! empty( $assoc['replace'] ), ! empty( $assoc['enable'] ) );
                \WP_CLI::success( sprintf( 'Added %d rules; %d now.', $added, $total ) );
            }

            /** Shows the auto-link settings. */
            public function status() {
                $s = settings();
                \WP_CLI::log( sprintf( 'Auto-linking %s, %d rules, %d links per post, %d per target, %d patterns.', $s['auto'] ? 'on' : 'off', count( (array) $s['rules'] ), (int) $s['max'], (int) $s['per_target'], count( matcher( $s )[1] ) ) );
            }
        }
    );
}
