<?php
/**
 * Hreflang check module, dashboard only: the report on Settings > SEO > Hreflang check.
 */

namespace Hiperlink\SEO\HreflangCheck;

use function Hiperlink\SEO\object_problem;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/includes/indexable.php';

/* Report on the settings tab. */

/** Public post types Polylang translates. */
function post_types() {
    $types = array();
    foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
        if ( 'attachment' !== $type && pll_is_translated_post_type( $type ) ) {
            $types[] = $type;
        }
    }
    return $types;
}

/**
 * Checks the newest REPORT_LIMIT published posts of translated types (by last change):
 * total, checked, no_language (IDs), missing (ID => missing slugs) and removed (rows of id, translation, slug, problem).
 */
function report() {
    $report = array( 'total' => 0, 'checked' => 0, 'no_language' => array(), 'missing' => array(), 'removed' => array() );
    $types  = post_types();
    if ( ! $types ) {
        return $report;
    }
    foreach ( $types as $type ) {
        $report['total'] += (int) ( wp_count_posts( $type )->publish ?? 0 );
    }
    $slugs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
    $ids   = get_posts(
        array(
            'post_type'        => $types,
            'post_status'      => 'publish',
            'numberposts'      => REPORT_LIMIT,
            'orderby'          => 'modified',
            'order'            => 'DESC',
            'fields'           => 'ids',
            'lang'             => '',
            'no_found_rows'    => true,
            'suppress_filters' => false,
        )
    );
    // Posts, their meta (robots, canonical) and terms (Polylang's language and translation groups) in a few queries,
    // then the same for the translations they link to, instead of several queries per page.
    $ids = array_map( 'intval', $ids );
    _prime_post_caches( $ids, true, true );
    $linked = array();
    foreach ( $ids as $id ) {
        $linked = array_merge( $linked, array_values( translations( 'post', $id ) ) );
    }
    $linked = array_values( array_diff( array_unique( $linked ), $ids ) );
    if ( $linked ) {
        _prime_post_caches( $linked, true, true );
    }
    foreach ( $ids as $id ) {
        $report['checked']++;
        if ( '' !== object_problem( 'post', $id ) ) {
            continue;
        }
        if ( ! pll_get_post_language( $id ) ) {
            $report['no_language'][] = $id;
            continue;
        }
        $translations = translations( 'post', $id );
        $missing      = array_values( array_diff( $slugs, array_keys( $translations ) ) );
        if ( $missing ) {
            $report['missing'][ $id ] = $missing;
        }
        foreach ( $translations as $slug => $tr ) {
            if ( $tr === $id ) {
                continue;
            }
            $problem = object_problem( 'post', $tr );
            if ( '' !== $problem ) {
                $report['removed'][] = array( $id, $tr, $slug, $problem );
            }
        }
    }
    return $report;
}

function problem_label( $problem, $id = 0 ) {
    // A scheduled translation is not a mistake: say when its link comes.
    if ( 'not-published' === $problem && $id && 'future' === get_post_status( $id ) ) {
        /* translators: %s: date and time the translation is published. */
        return sprintf( __( 'scheduled for %s; the link is added when it is published', 'hiperlink-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) get_post_time( 'U', true, $id ) ) );
    }
    $labels = array(
        'missing'       => __( 'deleted', 'hiperlink-seo' ),
        'not-published' => __( 'not published (draft, scheduled or private)', 'hiperlink-seo' ),
        'password'      => __( 'protected with a password', 'hiperlink-seo' ),
        'noindex'       => __( 'set to noindex', 'hiperlink-seo' ),
        'canonical'     => __( 'its canonical URL points at another page', 'hiperlink-seo' ),
    );
    return $labels[ $problem ] ?? $problem;
}

/** Title of a post linked to its edit screen, or plain when the user cannot edit it. */
function post_link( $id ) {
    $title = get_the_title( $id );
    $title = '' !== $title ? $title : '#' . $id;
    $edit  = get_edit_post_link( $id );
    return $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
}

/** The tags post_link() makes, for wp_kses() when it is printed. */
function link_html() {
    return array( 'a' => array( 'href' => true ) );
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! function_exists( 'pll_languages_list' ) ) {
        echo '<p>' . esc_html__( 'Polylang is not active, so this module has nothing to do.', 'hiperlink-seo' ) . '</p>';
        return;
    }
    echo '<p>' . esc_html__( 'Hreflang links tell search engines which pages are translations of each other. A link to a translation that is set to noindex, has a canonical URL pointing at another page or is protected with a password is an error, so this module removes it before Polylang prints the links; the language switcher keeps it. A page that is itself not indexable gets no hreflang links.', 'hiperlink-seo' ) . '</p>';

    $names  = array_combine( (array) pll_languages_list( array( 'fields' => 'slug' ) ), (array) pll_languages_list( array( 'fields' => 'name' ) ) );
    $name   = static function ( $slug ) use ( $names ) {
        return $names[ $slug ] ?? $slug;
    };
    $report = report();

    /* translators: 1: number of pages checked, 2: number of published pages */
    echo '<p>' . esc_html( sprintf( __( 'Checked %1$s of %2$s published pages and posts in translated post types, the most recently changed first. Pages that are not indexable are skipped.', 'hiperlink-seo' ), number_format_i18n( $report['checked'] ), number_format_i18n( $report['total'] ) ) ) . '</p>';

    echo '<h2>' . esc_html__( 'Hreflang links removed', 'hiperlink-seo' ) . '</h2>';
    if ( ! $report['removed'] ) {
        echo '<p>' . esc_html( $report['checked'] < $report['total'] ? __( 'None among the pages checked: every translation that is linked can be indexed.', 'hiperlink-seo' ) : __( 'None: every translation that is linked can be indexed.', 'hiperlink-seo' ) ) . '</p>';
    } else {
        echo '<p>' . esc_html__( 'These pages have a translation that search engines should not index, so the hreflang link to it is not printed. Publish the translation and make it indexable, or leave it as it is.', 'hiperlink-seo' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Translation', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Why it is not linked', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
        foreach ( array_slice( $report['removed'], 0, SHOW_ROWS ) as $row ) {
            echo '<tr><td>' . wp_kses( post_link( $row[0] ), link_html() ) . '</td><td>' . wp_kses( post_link( $row[1] ), link_html() ) . ' (' . esc_html( $name( $row[2] ) ) . ')</td><td>' . esc_html( problem_label( $row[3], $row[1] ) ) . '</td></tr>';
        }
        echo '</tbody></table>';
        more( count( $report['removed'] ) );
    }

    echo '<h2>' . esc_html__( 'Pages without a language', 'hiperlink-seo' ) . '</h2>';
    if ( ! $report['no_language'] ) {
        echo '<p>' . esc_html( $report['checked'] < $report['total'] ? __( 'None among the pages checked.', 'hiperlink-seo' ) : __( 'None.', 'hiperlink-seo' ) ) . '</p>';
    } else {
        echo '<p>' . esc_html__( 'Polylang cannot link these pages with their translations. Set the language in the editor, or set all of them to the default language with the link in the notice under Languages.', 'hiperlink-seo' ) . '</p><ul>';
        foreach ( array_slice( $report['no_language'], 0, SHOW_ROWS ) as $id ) {
            echo '<li>' . wp_kses( post_link( $id ), link_html() ) . '</li>';
        }
        echo '</ul>';
        more( count( $report['no_language'] ) );
    }

    echo '<h2>' . esc_html__( 'Pages that miss a translation', 'hiperlink-seo' ) . '</h2>';
    if ( ! $report['missing'] ) {
        echo '<p>' . esc_html( $report['checked'] < $report['total'] ? __( 'None among the pages checked: each has a translation in every language.', 'hiperlink-seo' ) : __( 'None: every page has a translation in every language.', 'hiperlink-seo' ) ) . '</p>';
        return;
    }
    echo '<p>' . esc_html__( 'Not every page needs a translation. When a translation exists as a separate page that is not linked here, link the two in the Languages box of the editor, so Polylang can add hreflang links.', 'hiperlink-seo' ) . '</p>';
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Language', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'No translation in', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    foreach ( array_slice( $report['missing'], 0, SHOW_ROWS, true ) as $id => $missing ) {
        echo '<tr><td>' . wp_kses( post_link( $id ), link_html() ) . '</td><td>' . esc_html( $name( (string) pll_get_post_language( $id ) ) ) . '</td><td>' . esc_html( implode( ', ', array_map( $name, $missing ) ) ) . '</td></tr>';
    }
    echo '</tbody></table>';
    more( count( $report['missing'] ) );
}

function more( $count ) {
    if ( $count > SHOW_ROWS ) {
        /* translators: %s: number of rows not shown */
        echo '<p>' . esc_html( sprintf( __( 'And %s more.', 'hiperlink-seo' ), number_format_i18n( $count - SHOW_ROWS ) ) ) . '</p>';
    }
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'hreflang-check', __NAMESPACE__ . '\render_tab' );
} );
