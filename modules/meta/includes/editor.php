<?php
/**
 * Meta module, dashboard only: the SEO box in the post editor (classic and block editor) and the SEO fields on the
 * edit screen of a category, tag or term. Not loaded while another SEO plugin is active, so there is one box only.
 */

namespace Hiperlink\SEO\Meta\Editor;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

const NONCE = 'hiperlink_seo_editor';

/** Text fields of the box and their limits. */
function text_fields() {
    return array( 'title', 'description', 'focus', 'canonical', 'og_title', 'og_description', 'og_image', 'breadcrumb' );
}

function add_box( $post_type ) {
    $type = get_post_type_object( $post_type );
    if ( ! $type || empty( $type->public ) ) {
        return;
    }
    add_meta_box( 'hiperlink-seo', __( 'SEO', 'hiperlink-seo' ), __NAMESPACE__ . '\render_box', $post_type, 'normal', 'high' );
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\add_box' );

function robots_select( $name, $id, $robots, $default_noindex ) {
    $choice = in_array( 'noindex', $robots, true ) ? 'noindex' : ( in_array( 'index', $robots, true ) ? 'index' : '' );
    $label  = $default_noindex ? __( 'Default (hidden from search engines)', 'hiperlink-seo' ) : __( 'Default (shown in search engines)', 'hiperlink-seo' );
    echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
    echo '<option value="">' . esc_html( $label ) . '</option>';
    echo '<option value="index"' . selected( $choice, 'index', false ) . '>' . esc_html__( 'Show in search engines (index)', 'hiperlink-seo' ) . '</option>';
    echo '<option value="noindex"' . selected( $choice, 'noindex', false ) . '>' . esc_html__( 'Hide from search engines (noindex)', 'hiperlink-seo' ) . '</option>';
    echo '</select>';
}

function robots_extras( $name, $id, $robots ) {
    $labels = array(
        'nofollow'     => __( 'Do not follow links (nofollow)', 'hiperlink-seo' ),
        'noarchive'    => __( 'No cached copy (noarchive)', 'hiperlink-seo' ),
        'nosnippet'    => __( 'No snippet (nosnippet)', 'hiperlink-seo' ),
        'noimageindex' => __( 'Do not index images (noimageindex)', 'hiperlink-seo' ),
    );
    foreach ( $labels as $key => $label ) {
        echo '<label style="display:block" for="' . esc_attr( $id . '-' . $key ) . '"><input type="checkbox" id="' . esc_attr( $id . '-' . $key ) . '" name="' . esc_attr( $name . '[]' ) . '" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $robots, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
    }
}

/** The tags and attributes of the fields fields() makes, for wp_kses() when a field is printed. */
function field_html() {
    return array(
        'input'    => array(
            'type'        => true,
            'class'       => true,
            'id'          => true,
            'name'        => true,
            'value'       => true,
            'placeholder' => true,
        ),
        'textarea' => array(
            'class'       => true,
            'rows'        => true,
            'id'          => true,
            'name'        => true,
            'placeholder' => true,
        ),
        'span'     => array(
            'class'    => true,
            'style'    => true,
            'data-for' => true,
            'data-max' => true,
        ),
    );
}

/** The fields shared by the post box and the term screen; $value( key ) gives a saved value. */
function fields( $value, $placeholder_title, $placeholder_description, $robots, $default_noindex ) {
    $row = static function ( $key, $label, $input ) {
        echo '<p><label for="hl-seo-' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>' . wp_kses( $input, field_html() ) . '</p>';
    };
    $text = static function ( $key, $placeholder = '', $type = 'text' ) use ( $value ) {
        return '<input type="' . esc_attr( $type ) . '" class="widefat hl-seo-count" id="hl-seo-' . esc_attr( $key ) . '" name="hiperlink_seo[' . esc_attr( $key ) . ']" value="' . esc_attr( $value( $key ) ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
    };
    $row( 'title', __( 'SEO title', 'hiperlink-seo' ), $text( 'title', $placeholder_title ) . '<span class="description hl-seo-counter" style="display:block" data-for="hl-seo-title" data-max="60"></span>' );
    $row( 'description', __( 'Meta description', 'hiperlink-seo' ), '<textarea class="widefat hl-seo-count" rows="3" id="hl-seo-description" name="hiperlink_seo[description]" placeholder="' . esc_attr( $placeholder_description ) . '">' . esc_textarea( $value( 'description' ) ) . '</textarea><span class="description hl-seo-counter" style="display:block" data-for="hl-seo-description" data-max="160"></span>' );
    $row( 'focus', __( 'Focus keyword', 'hiperlink-seo' ), $text( 'focus' ) );
    echo '<p><label for="hl-seo-robots"><strong>' . esc_html__( 'Search engines', 'hiperlink-seo' ) . '</strong></label><br>';
    robots_select( 'hiperlink_seo[robots]', 'hl-seo-robots', $robots, $default_noindex );
    echo '</p><fieldset><legend class="screen-reader-text">' . esc_html__( 'More robots settings', 'hiperlink-seo' ) . '</legend>';
    robots_extras( 'hiperlink_seo[robots_extra]', 'hl-seo-robots', $robots );
    echo '</fieldset>';
    $row( 'canonical', __( 'Canonical URL (leave empty for this page\'s own address)', 'hiperlink-seo' ), $text( 'canonical', '', 'url' ) );
    $row( 'breadcrumb', __( 'Title in breadcrumbs', 'hiperlink-seo' ), $text( 'breadcrumb' ) );
    echo '<details><summary>' . esc_html__( 'Social sharing (Open Graph)', 'hiperlink-seo' ) . '</summary>';
    $row( 'og_title', __( 'Title when shared', 'hiperlink-seo' ), $text( 'og_title' ) );
    $row( 'og_description', __( 'Description when shared', 'hiperlink-seo' ), $text( 'og_description' ) );
    $row( 'og_image', __( 'Image address when shared (leave empty for the featured image)', 'hiperlink-seo' ), $text( 'og_image', '', 'url' ) );
    echo '</details>';
}

function render_box( $post ) {
    wp_nonce_field( NONCE, NONCE . '_nonce' );
    $value  = static function ( $key ) use ( $post ) {
        return Suite\value( 'post', $post->ID, $key );
    };
    $robots = Suite\robots_list( $value( 'robots' ) );
    fields( $value, Suite\pt_setting( $post->post_type, 'title' ), Suite\pt_setting( $post->post_type, 'description' ), $robots, (bool) Suite\pt_setting( $post->post_type, 'noindex' ) );
    foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
        if ( empty( $taxonomy->hierarchical ) || empty( $taxonomy->public ) ) {
            continue;
        }
        $terms = get_the_terms( $post, $taxonomy->name );
        if ( ! is_array( $terms ) || count( $terms ) < 2 ) {
            continue;
        }
        $saved = (int) get_post_meta( $post->ID, Suite\PREFIX . 'primary_' . $taxonomy->name, true );
        $id    = 'hl-seo-primary-' . $taxonomy->name;
        /* translators: %s: taxonomy name, such as Categories */
        echo '<p><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( sprintf( __( 'Primary term in %s', 'hiperlink-seo' ), $taxonomy->labels->name ) ) . '</strong></label><br><select id="' . esc_attr( $id ) . '" name="hiperlink_seo_primary[' . esc_attr( $taxonomy->name ) . ']">';
        echo '<option value="0">' . esc_html__( 'First one', 'hiperlink-seo' ) . '</option>';
        foreach ( $terms as $term ) {
            echo '<option value="' . esc_attr( (string) $term->term_id ) . '"' . selected( $saved, (int) $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
        }
        echo '</select> <span class="description">' . esc_html__( 'Used in breadcrumbs, schema and in links whose permalink structure has the category. The list shows the saved terms.', 'hiperlink-seo' ) . '</span></p>';
    }
}

/** Saved values from the form (shared by posts and terms): key => value ('' deletes). */
function posted_values() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- save_post() and save_term(), the only callers, verify this form's nonce and the capability first.
    $out = array();
    foreach ( text_fields() as $key ) {
        $given = isset( $_POST['hiperlink_seo'][ $key ] ) && is_string( $_POST['hiperlink_seo'][ $key ] );
        if ( in_array( $key, array( 'canonical', 'og_image' ), true ) ) {
            $out[ $key ] = $given ? trim( esc_url_raw( wp_unslash( $_POST['hiperlink_seo'][ $key ] ) ) ) : '';
        } else {
            $out[ $key ] = $given ? sanitize_text_field( wp_unslash( $_POST['hiperlink_seo'][ $key ] ) ) : '';
        }
    }
    $robots = array();
    $main   = isset( $_POST['hiperlink_seo']['robots'] ) && is_string( $_POST['hiperlink_seo']['robots'] ) ? sanitize_key( wp_unslash( $_POST['hiperlink_seo']['robots'] ) ) : '';
    if ( in_array( $main, array( 'index', 'noindex' ), true ) ) {
        $robots[] = $main;
    }
    $extras = isset( $_POST['hiperlink_seo']['robots_extra'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['hiperlink_seo']['robots_extra'] ) ) : array();
    // phpcs:enable
    foreach ( $extras as $extra ) {
        if ( in_array( $extra, array( 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ), true ) ) {
            $robots[] = $extra;
        }
    }
    $out['robots'] = implode( ',', array_unique( $robots ) );
    return $out;
}

function save_post( $post_id, $post ) {
    if ( ! isset( $_POST[ NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NONCE . '_nonce' ] ) ), NONCE ) ) {
        return;
    }
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    foreach ( posted_values() as $key => $value ) {
        // A canonical equal to the post's own address says nothing and would keep it out of the sitemap.
        if ( 'canonical' === $key && '' !== $value && untrailingslashit( $value ) === untrailingslashit( (string) get_permalink( $post_id ) ) ) {
            $value = '';
        }
        if ( '' === $value ) {
            delete_post_meta( $post_id, Suite\PREFIX . $key );
        } else {
            update_post_meta( $post_id, Suite\PREFIX . $key, $value );
        }
    }
    if ( '' === Suite\value( 'post', $post_id, 'og_image' ) ) {
        delete_post_meta( $post_id, Suite\PREFIX . 'og_image_id' );
    }
    $primary = isset( $_POST['hiperlink_seo_primary'] ) && is_array( $_POST['hiperlink_seo_primary'] ) ? array_map( 'absint', wp_unslash( $_POST['hiperlink_seo_primary'] ) ) : array();
    foreach ( $primary as $taxonomy => $term_id ) {
        $taxonomy = sanitize_key( (string) $taxonomy );
        if ( ! taxonomy_exists( $taxonomy ) ) {
            continue;
        }
        if ( $term_id > 0 && has_term( $term_id, $taxonomy, $post ) ) {
            update_post_meta( $post_id, Suite\PREFIX . 'primary_' . $taxonomy, $term_id );
        } else {
            delete_post_meta( $post_id, Suite\PREFIX . 'primary_' . $taxonomy );
        }
    }
}
add_action( 'save_post', __NAMESPACE__ . '\save_post', 10, 2 );

/* Terms: the fields on the edit screen of each public taxonomy. */

function term_fields( $term, $taxonomy ) {
    echo '<tr class="form-field"><th scope="row">' . esc_html__( 'SEO', 'hiperlink-seo' ) . '</th><td>';
    wp_nonce_field( NONCE, NONCE . '_nonce' );
    $value  = static function ( $key ) use ( $term ) {
        return Suite\value( 'term', $term->term_id, $key );
    };
    $robots = Suite\robots_list( $value( 'robots' ) );
    fields( $value, Suite\tax_setting( $taxonomy, 'title' ), Suite\tax_setting( $taxonomy, 'description' ), $robots, (bool) Suite\tax_setting( $taxonomy, 'noindex' ) );
    echo '</td></tr>';
}

function save_term( $term_id ) {
    if ( ! isset( $_POST[ NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NONCE . '_nonce' ] ) ), NONCE ) || ! current_user_can( 'edit_term', $term_id ) ) {
        return;
    }
    foreach ( posted_values() as $key => $value ) {
        if ( '' === $value ) {
            delete_term_meta( $term_id, Suite\PREFIX . $key );
        } else {
            update_term_meta( $term_id, Suite\PREFIX . $key, $value );
        }
    }
}

function term_hooks() {
    foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
        add_action( $taxonomy . '_edit_form_fields', __NAMESPACE__ . '\term_fields', 20, 2 );
        add_action( 'edited_' . $taxonomy, __NAMESPACE__ . '\save_term' );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\term_hooks' );

/** Character counters under the title and description (the editor screens only). */
function counters( $hook ) {
    if ( ! in_array( $hook, array( 'post.php', 'post-new.php', 'term.php' ), true ) ) {
        return;
    }
    /* translators: 1: characters typed, 2: recommended maximum */
    $text = wp_json_encode( __( '%1$d characters, up to about %2$d are shown in search results', 'hiperlink-seo' ) );
    wp_add_inline_script( 'common', '(function(){function u(c){var f=document.getElementById(c.getAttribute("data-for"));if(!f)return;var n=f.value.length,m=+c.getAttribute("data-max");c.textContent=' . $text . '.replace("%1$d",n).replace("%2$d",m);c.style.color=n>m?"#b32d2e":"";}document.addEventListener("input",function(e){if(e.target.classList&&e.target.classList.contains("hl-seo-count")){document.querySelectorAll(".hl-seo-counter[data-for=\'"+e.target.id+"\']").forEach(u);}});document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll(".hl-seo-counter").forEach(u);});})();' );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\counters' );
