<?php
/**
 * hl-admin 1.0.1: the shared look of Hiperlink plugins' settings pages (javni-dodaci/brand/admin-ui/).
 *
 * WordPress.org does not let one plugin need another, so every plugin carries its own copy, made by sync.mjs, which
 * sets the namespace. Edit the source, never a copy. The functions keep no state, print escaped HTML and hold no
 * strings of their own: the plugin passes its translated texts.
 */

namespace Hiperlink\SEO\UI;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.1';

/** Loads the stylesheet ($url: the plugin's assets/hl-admin.css); call it only for the plugin's own screen. */
function enqueue( $handle, $url ) {
    wp_enqueue_style( $handle, $url, array(), VERSION );
}

/** The Hiperlink logo mark, decorative. */
function logo() {
    echo '<svg class="hl-logo" viewBox="0 0 231.2 231.2" width="28" height="28" aria-hidden="true" focusable="false">'
        . '<path d="M174.58,174.58H56.62V56.62h66.25L69.75,0h-26.24C19.48,0,0,19.48,0,43.51v187.69h231.2v-59.11l-56.62-60.35v62.84Z" fill="#2d343a"/>'
        . '<polygon points="231.2 0 107.25 0 152.75 46.62 132.6 66.77 165.23 101.66 185.85 81.48 231.2 128.01 231.2 0" fill="#f86802"/></svg>';
}

/**
 * The page header: logo, title (h1), version and links opening in a new tab, then WordPress's notice anchor.
 * $args: title, version, links (array of array( url, label )), new_tab (screen reader text, e.g. "(opens in a new tab)").
 */
function page_header( array $args ) {
    echo '<div class="hl-header">';
    logo();
    echo '<h1>' . esc_html( (string) ( $args['title'] ?? '' ) );
    if ( ! empty( $args['version'] ) ) {
        echo ' <span class="hl-version">' . esc_html( (string) $args['version'] ) . '</span>';
    }
    echo '</h1>';
    if ( ! empty( $args['links'] ) ) {
        echo '<span class="hl-header-links">';
        foreach ( (array) $args['links'] as $link ) {
            echo '<a href="' . esc_url( (string) $link[0] ) . '" target="_blank" rel="noopener">' . esc_html( (string) $link[1] );
            if ( ! empty( $args['new_tab'] ) ) {
                echo '<span class="screen-reader-text"> ' . esc_html( (string) $args['new_tab'] ) . '</span>';
            }
            echo '</a>';
        }
        echo '</span>';
    }
    echo '</div><hr class="wp-header-end">';
}

/** A state label: ok, review, error or neutral. The text always goes with the colour. */
function badge( $state, $label ) {
    $state = in_array( $state, array( 'ok', 'review', 'error', 'neutral' ), true ) ? $state : 'neutral';
    echo '<span class="hl-badge hl-badge--' . esc_attr( $state ) . '">' . esc_html( (string) $label ) . '</span>';
}

/** A score ring (0–100) with its accessible name, e.g. "Score 72 out of 100"; $score null shows a dash. */
function score_ring( $score, $state, $label ) {
    $state = in_array( $state, array( 'ok', 'review', 'error', 'neutral' ), true ) ? $state : 'neutral';
    $value = null === $score ? 0 : max( 0, min( 100, (int) $score ) );
    echo '<svg class="hl-ring hl-ring--' . esc_attr( $state ) . '" viewBox="0 0 36 36" role="img" aria-label="' . esc_attr( (string) $label ) . '">'
        . '<circle class="hl-ring-track" cx="18" cy="18" r="15.9155"/>'
        . '<circle class="hl-ring-value" cx="18" cy="18" r="15.9155" stroke-dasharray="' . esc_attr( $value . ' ' . ( 100 - $value ) ) . '" transform="rotate(-90 18 18)"/>'
        . '<text x="18" y="18" aria-hidden="true">' . esc_html( null === $score ? '–' : (string) $value ) . '</text></svg>';
}

/**
 * A button: a link ( url, label, primary ) or, with 'post' => admin-post action, a small form with a nonce (nonce =
 * the nonce action, fields = more hidden fields).
 */
function button( array $action ) {
    $class = ! empty( $action['primary'] ) ? 'button button-primary' : 'button';
    if ( ! empty( $action['post'] ) ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr( (string) $action['post'] ) . '">';
        foreach ( (array) ( $action['fields'] ?? array() ) as $name => $value ) {
            echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
        }
        wp_nonce_field( (string) ( $action['nonce'] ?? $action['post'] ) );
        echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( (string) $action['label'] ) . '</button></form>';
        return;
    }
    echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( (string) $action['url'] ) . '">' . esc_html( (string) $action['label'] ) . '</a>';
}

/**
 * The status card at the top of the plugin's first screen. $args: ring (array( score|null, state, label )) or null,
 * title, text, badges (array of array( state, label )), actions (at most two, see button(), one primary), compact
 * (true: no frame and a smaller ring, for a dashboard widget).
 */
function status_card( array $args ) {
    echo '<section class="hl-card hl-status' . ( ! empty( $args['compact'] ) ? ' hl-status--compact' : '' ) . '" aria-label="' . esc_attr( (string) ( $args['label'] ?? $args['title'] ?? '' ) ) . '">';
    if ( ! empty( $args['ring'] ) ) {
        score_ring( $args['ring'][0], $args['ring'][1], $args['ring'][2] );
    }
    echo '<div class="hl-status-main"><p class="hl-status-title">' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</p>';
    if ( ! empty( $args['text'] ) ) {
        echo '<p class="hl-status-text">' . esc_html( (string) $args['text'] ) . '</p>';
    }
    if ( ! empty( $args['badges'] ) ) {
        echo '<ul class="hl-badges">';
        foreach ( (array) $args['badges'] as $b ) {
            echo '<li>';
            badge( $b[0], $b[1] );
            echo '</li>';
        }
        echo '</ul>';
    }
    echo '</div>';
    if ( ! empty( $args['actions'] ) ) {
        echo '<div class="hl-status-actions">';
        foreach ( array_slice( (array) $args['actions'], 0, 2 ) as $action ) {
            button( $action );
        }
        echo '</div>';
    }
    echo '</section>';
}

/** A switch: a real checkbox with role="switch", named by the element $labelledby points to. */
function switch_field( array $args ) {
    echo '<input type="checkbox" class="hl-switch" role="switch" id="' . esc_attr( (string) $args['id'] ) . '" name="' . esc_attr( (string) $args['name'] ) . '" value="1"'
        . ( ! empty( $args['checked'] ) ? ' checked' : '' )
        . ( ! empty( $args['labelledby'] ) ? ' aria-labelledby="' . esc_attr( (string) $args['labelledby'] ) . '"' : '' )
        . ( ! empty( $args['describedby'] ) ? ' aria-describedby="' . esc_attr( (string) $args['describedby'] ) . '"' : '' )
        . '>';
}

/**
 * One module row: name, one sentence, a link when on, a badge when there is something to say, the switch. The name is
 * the switch's label, so clicking it toggles the switch too.
 */
function module_row( $id, array $row, $prefix ) {
    $base = $prefix . '-' . $id;
    echo '<li class="hl-row"><div class="hl-row-main">';
    if ( empty( $row['needs'] ) ) {
        echo '<label class="hl-row-name" id="' . esc_attr( $base . '-name' ) . '" for="' . esc_attr( $base ) . '">' . esc_html( (string) $row['name'] ) . '</label>';
    } else {
        echo '<span class="hl-row-name" id="' . esc_attr( $base . '-name' ) . '">' . esc_html( (string) $row['name'] ) . '</span>';
    }
    echo '<p class="hl-row-desc" id="' . esc_attr( $base . '-desc' ) . '">' . esc_html( (string) ( $row['description'] ?? '' ) );
    if ( ! empty( $row['link'] ) ) {
        echo ' <a href="' . esc_url( (string) $row['link'][0] ) . '">' . esc_html( (string) $row['link'][1] ) . '</a>';
    }
    echo '</p></div>';
    if ( ! empty( $row['badge'] ) ) {
        echo '<span class="hl-row-badge">';
        badge( $row['badge'][0], $row['badge'][1] );
        echo '</span>';
    }
    if ( ! empty( $row['needs'] ) ) { // depends on another plugin: no switch, just why
        echo '<span class="hl-row-needs">';
        badge( 'neutral', $row['needs'] );
        echo '</span>';
    } else {
        switch_field(
            array(
                'id'          => $base,
                'name'        => (string) $row['field'],
                'checked'     => ! empty( $row['checked'] ),
                'describedby' => $base . '-desc',
            )
        );
    }
    echo '</li>';
}

/**
 * The modules card, inside the plugin's settings form: heading and note, the first rows, the rest under a closed
 * "Advanced" (open when one of them is on), and the save button. $args: title, note, prefix (id prefix), rows (id =>
 * array( name, description, field, checked, badge, link, needs, advanced )), advanced (summary label),
 * save (button label), save_note.
 */
function modules( array $args ) {
    $prefix   = (string) ( $args['prefix'] ?? 'hl-module' );
    $visible  = array();
    $advanced = array();
    foreach ( (array) $args['rows'] as $id => $row ) {
        if ( ! empty( $row['advanced'] ) ) {
            $advanced[ $id ] = $row;
        } else {
            $visible[ $id ] = $row;
        }
    }
    echo '<section class="hl-card hl-modules" aria-labelledby="' . esc_attr( $prefix . '-title' ) . '"><div class="hl-card-head"><h2 id="' . esc_attr( $prefix . '-title' ) . '">' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</h2>';
    if ( ! empty( $args['note'] ) ) {
        echo '<p class="hl-card-note">' . esc_html( (string) $args['note'] ) . '</p>';
    }
    echo '</div><ul class="hl-rows">';
    foreach ( $visible as $id => $row ) {
        module_row( $id, $row, $prefix );
    }
    echo '</ul>';
    if ( $advanced ) {
        $open = array_filter( $advanced, static fn( $row ) => ! empty( $row['checked'] ) );
        echo '<details class="hl-advanced"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( (string) ( $args['advanced'] ?? '' ) )
            . ' <span>' . esc_html( implode( ', ', array_map( static fn( $row ) => (string) $row['name'], $advanced ) ) ) . '</span></summary><ul class="hl-rows">';
        foreach ( $advanced as $id => $row ) {
            module_row( $id, $row, $prefix );
        }
        echo '</ul></details>';
    }
    echo '<div class="hl-card-foot"><button type="submit" class="button button-primary">' . esc_html( (string) ( $args['save'] ?? '' ) ) . '</button>';
    if ( ! empty( $args['save_note'] ) ) {
        echo '<p>' . esc_html( (string) $args['save_note'] ) . '</p>';
    }
    echo '</div></section>';
}
