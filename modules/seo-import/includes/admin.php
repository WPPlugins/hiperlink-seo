<?php
/**
 * Import module, dashboard only: the Import tab. The preview reads only; the import runs in batches of posts, each
 * batch a form post that sends the next one, so a large site never runs into a time limit.
 */

namespace Hiperlink\SEO\Import;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

const ACTION = 'hiperlink_seo_import';

function result_key() {
    return 'hiperlink_seo_import_' . get_current_user_id();
}

/** One step of the import (admin-post.php): settings and terms first, then posts batch by batch. */
function handle() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to do this.', 'hiperlink-seo' ), 403 );
    }
    check_admin_referer( ACTION );
    $source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
    $overwrite = ! empty( $_POST['overwrite'] );
    $offset    = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
    if ( ! isset( sources()[ $source ] ) ) {
        wp_safe_redirect( \Hiperlink\SEO\tab_url( 'seo-import' ) );
        exit;
    }
    $result = get_transient( result_key() );
    if ( 0 === $offset || ! is_array( $result ) ) {
        $terms  = import_terms( $source, $overwrite );
        $result = array(
            'source'   => $source,
            'settings' => import_settings( $source, $overwrite ),
            'terms'    => $terms[0],
            'values'   => $terms[1],
            'posts'    => 0,
            'done'     => false,
        );
    }
    $start = microtime( true );
    $next  = $offset;
    do {
        list( $count, $written, , $next ) = import_posts( $source, $next, $overwrite );
        $result['posts']                += $count;
        $result['values']               += $written;
    } while ( $next && microtime( true ) - $start < 10 );
    $result['done'] = ! $next;
    set_transient( result_key(), $result, HOUR_IN_SECONDS );
    $args = array( 'source' => $source );
    if ( $next ) {
        $args['next']      = $next;
        $args['overwrite'] = $overwrite ? 1 : 0;
    } else {
        $args['imported'] = 1;
    }
    wp_safe_redirect( add_query_arg( $args, \Hiperlink\SEO\tab_url( 'seo-import' ) ) );
    exit;
}
add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\handle' );

function import_form( $source, $offset, $overwrite, $label, $auto = false ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $auto ? ' id="hl-seo-import-next"' : '' ) . '>';
    wp_nonce_field( ACTION );
    echo '<input type="hidden" name="action" value="' . esc_attr( ACTION ) . '"><input type="hidden" name="source" value="' . esc_attr( $source ) . '"><input type="hidden" name="offset" value="' . esc_attr( (string) $offset ) . '">';
    if ( $auto ) {
        echo '<input type="hidden" name="overwrite" value="' . ( $overwrite ? '1' : '' ) . '">';
    } else {
        echo '<p><label for="hl-seo-import-overwrite"><input type="checkbox" id="hl-seo-import-overwrite" name="overwrite" value="1"> ' . esc_html__( 'Overwrite values and settings already saved here (otherwise they are kept)', 'hiperlink-seo' ) . '</label></p>';
    }
    submit_button( $label, 'primary', 'submit', false );
    echo '</form>';
    if ( $auto ) {
        wp_print_inline_script_tag( 'document.getElementById("hl-seo-import-next").submit();' );
    }
}

/**
 * The result of this user's finished import, shown once on the next view of the tab and then forgotten. handle()
 * marks the result done after the last batch; the notice does not depend on the request.
 */
function finished_notice() {
    $result = get_transient( result_key() );
    if ( ! is_array( $result ) || empty( $result['done'] ) ) {
        return;
    }
    delete_transient( result_key() );
    /* translators: 1: number of posts, 2: number of terms, 3: number of values */
    echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'Import finished: %1$s posts and %2$s terms read, %3$s values written.', 'hiperlink-seo' ), number_format_i18n( (int) $result['posts'] ), number_format_i18n( (int) $result['terms'] ), number_format_i18n( (int) $result['values'] ) ) ) . ' ';
    echo esc_html( $result['settings'] ? __( 'Settings were imported too.', 'hiperlink-seo' ) : __( 'Settings already saved here were kept.', 'hiperlink-seo' ) ) . '</p></div>';
    echo '<p>' . esc_html__( 'Next: check the tabs of the modules, turn on the modules you need, then deactivate the other SEO plugin. Its data stays in the database, so turning it on again brings everything back.', 'hiperlink-seo' ) . '</p>';
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only choose what the page shows; the import itself checks its nonce.
    $source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : guess();
    $next   = isset( $_GET['next'] ) ? absint( $_GET['next'] ) : 0;
    $over   = ! empty( $_GET['overwrite'] );
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ( ! isset( sources()[ $source ] ) ) {
        $source = guess();
    }
    $result = get_transient( result_key() );
    if ( $next && is_array( $result ) ) {
        /* translators: %s: number of posts */
        echo '<p>' . esc_html( sprintf( _n( 'Imported %s post so far. The next batch starts by itself.', 'Imported %s posts so far. The next batch starts by itself.', (int) $result['posts'], 'hiperlink-seo' ), number_format_i18n( (int) $result['posts'] ) ) ) . '</p>';
        import_form( $source, $next, $over, __( 'Continue', 'hiperlink-seo' ), true );
        return;
    }
    finished_notice();

    echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( \Hiperlink\SEO\PAGE ) . '"><input type="hidden" name="tab" value="seo-import"><label for="hl-seo-import-source">' . esc_html__( 'Import from', 'hiperlink-seo' ) . '</label> <select id="hl-seo-import-source" name="source">';
    foreach ( sources() as $key => $name ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $source, $key, false ) . '>' . esc_html( $name ) . '</option>';
    }
    echo '</select> <button type="submit" class="button">' . esc_html__( 'Show preview', 'hiperlink-seo' ) . '</button></form>';

    $name = sources()[ $source ];
    if ( ! has_data( $source ) ) {
        /* translators: %s: Yoast SEO or Rank Math */
        echo '<p>' . esc_html( sprintf( __( 'There is no data of %s on this site.', 'hiperlink-seo' ), $name ) ) . '</p>';
        return;
    }
    $preview = preview( $source );
    echo '<h2>' . esc_html__( 'Preview', 'hiperlink-seo' ) . '</h2>';
    /* translators: 1: number of posts, 2: number of terms, 3: Yoast SEO or Rank Math */
    echo '<p>' . esc_html( sprintf( __( '%1$s posts and %2$s terms have data of %3$s. Nothing has been written yet.', 'hiperlink-seo' ), number_format_i18n( $preview['posts'] ), number_format_i18n( $preview['terms'] ), $name ) ) . '</p>';
    if ( $preview['sample'] ) {
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Post', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'SEO title', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Meta description', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Robots', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
        foreach ( $preview['sample'] as $row ) {
            list( $id, $values ) = $row;
            echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></td><td>' . esc_html( $values['title'] ?? '' ) . '</td><td>' . esc_html( $values['description'] ?? '' ) . '</td><td>' . esc_html( $values['robots'] ?? '' ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    $meta = $preview['settings']['meta'];
    echo '<h3>' . esc_html__( 'Settings', 'hiperlink-seo' ) . '</h3><table class="widefat striped" style="max-width:900px"><tbody>';
    $rows = array(
        __( 'Separator', 'hiperlink-seo' )       => $meta['sep'],
        __( 'Home page title', 'hiperlink-seo' ) => $meta['home_title'],
    );
    foreach ( (array) $meta['pt'] as $type => $row ) {
        $object = get_post_type_object( $type );
        if ( $object ) {
            /* translators: %s: post type name */
            $rows[ sprintf( __( 'Title of %s', 'hiperlink-seo' ), $object->labels->name ) ] = $row['title'] . ( $row['noindex'] ? ' · noindex' : '' );
        }
    }
    foreach ( (array) $meta['tax'] as $taxonomy => $row ) {
        $object = get_taxonomy( $taxonomy );
        if ( $object ) {
            /* translators: %s: taxonomy name */
            $rows[ sprintf( __( 'Title of %s', 'hiperlink-seo' ), $object->labels->name ) ] = $row['title'] . ( $row['noindex'] ? ' · noindex' : '' );
        }
    }
    $rows[ __( 'Remove /category/ from category links', 'hiperlink-seo' ) ] = $meta['strip_category_base'] ? __( 'Yes', 'hiperlink-seo' ) : __( 'No', 'hiperlink-seo' );
    $rows[ __( 'Verification codes', 'hiperlink-seo' ) ]                   = implode( ', ', array_keys( (array) $meta['verify'] ) );
    foreach ( $rows as $label => $value ) {
        echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><code>' . esc_html( (string) $value ) . '</code></td></tr>';
    }
    echo '</tbody></table>';
    $notes = $preview['settings']['notes'];
    if ( $preview['unknown'] ) {
        /* translators: %s: template variables, separated by commas */
        $notes[] = sprintf( __( 'These variables have no counterpart and are left out: %s', 'hiperlink-seo' ), implode( ', ', $preview['unknown'] ) );
    }
    if ( 'rank-math' === $source ) {
        $notes[] = __( 'Redirects of Rank Math are imported on the Redirects tab (turn on the Redirects module).', 'hiperlink-seo' );
    }
    if ( $notes ) {
        echo '<h3>' . esc_html__( 'Not carried over', 'hiperlink-seo' ) . '</h3><ul class="ul-disc">';
        foreach ( $notes as $note ) {
            echo '<li>' . esc_html( $note ) . '</li>';
        }
        echo '</ul>';
    }
    echo '<h2>' . esc_html__( 'Import', 'hiperlink-seo' ) . '</h2><p>' . esc_html__( 'Values are copied into this plugin\'s own fields; nothing of the other plugin is changed or deleted. Make a database backup first.', 'hiperlink-seo' ) . '</p>';
    /* translators: %s: Yoast SEO or Rank Math */
    import_form( $source, 0, false, sprintf( __( 'Import from %s', 'hiperlink-seo' ), $name ) );
    if ( '' !== Suite\other_seo() ) {
        echo '<p class="description">' . esc_html__( 'You can import while the other plugin is still active: this plugin\'s output starts only after it is deactivated.', 'hiperlink-seo' ) . '</p>';
    }
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'seo-import', __NAMESPACE__ . '\render_tab' );
} );
