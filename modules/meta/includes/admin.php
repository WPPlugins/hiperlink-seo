<?php
/**
 * Meta module, dashboard only: the Titles and meta tab under Settings > SEO (templates, robots defaults, archives,
 * verification codes, robots.txt and the category base).
 */

namespace Hiperlink\SEO\Meta;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

/** Post types and taxonomies that have public pages. */
function public_types() {
    $types = get_post_types( array( 'public' => true ), 'objects' );
    return array_filter( $types, static function ( $type ) {
        return ! empty( $type->publicly_queryable ) || 'page' === $type->name || 'attachment' === $type->name;
    } );
}

function public_taxonomies() {
    return get_taxonomies( array( 'public' => true, 'publicly_queryable' => true ), 'objects' );
}

/** A verification code from a pasted meta tag or the code alone. */
function verification_code( $value ) {
    $value = trim( (string) $value );
    if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m ) ) {
        $value = $m[1];
    }
    return preg_replace( '/[^A-Za-z0-9_\-=.:]/', '', $value );
}

function sanitize( $input ) {
    if ( ! is_array( $input ) || ! $input ) {
        return array();
    }
    $input = is_array( $input ) ? wp_unslash( $input ) : array();
    $old   = Suite\settings();
    $text  = static function ( $value ) {
        return sanitize_text_field( (string) $value );
    };
    $clean = array(
        'sep'                 => '' !== trim( (string) ( $input['sep'] ?? '' ) ) ? mb_substr( $text( $input['sep'] ), 0, 3 ) : '-',
        'home_title'          => $text( $input['home_title'] ?? '' ),
        'home_description'    => $text( $input['home_description'] ?? '' ),
        'author_title'        => $text( $input['author_title'] ?? '' ),
        'author_description'  => $text( $input['author_description'] ?? '' ),
        'author_noindex'      => empty( $input['author_noindex'] ) ? 0 : 1,
        'author_disabled'     => empty( $input['author_disabled'] ) ? 0 : 1,
        'date_title'          => $text( $input['date_title'] ?? '' ),
        'date_noindex'        => empty( $input['date_noindex'] ) ? 0 : 1,
        'date_disabled'       => empty( $input['date_disabled'] ) ? 0 : 1,
        'search_title'        => $text( $input['search_title'] ?? '' ),
        'notfound_title'      => $text( $input['notfound_title'] ?? '' ),
        'noindex_empty_terms' => empty( $input['noindex_empty_terms'] ) ? 0 : 1,
        'noindex_paged'       => empty( $input['noindex_paged'] ) ? 0 : 1,
        'thin_terms'          => empty( $input['thin_terms'] ) ? 0 : 1,
        'thin_terms_min'      => min( 100, max( 1, absint( $input['thin_terms_min'] ?? 2 ) ) ),
        'thin_author'         => empty( $input['thin_author'] ) ? 0 : 1,
        'thin_attachments'    => empty( $input['thin_attachments'] ) ? 0 : 1,
        'thin_posts'          => empty( $input['thin_posts'] ) ? 0 : 1,
        'thin_words_min'      => min( 1000, max( 1, absint( $input['thin_words_min'] ?? 50 ) ) ),
        'external_new_tab'    => empty( $input['external_new_tab'] ) ? 0 : 1,
        'strip_category_base' => empty( $input['strip_category_base'] ) ? 0 : 1,
        'excerpt_paragraph'   => empty( $input['excerpt_paragraph'] ) ? 0 : 1,
        'verify'              => array(),
        'robots_txt'          => sanitize_textarea_field( (string) ( $input['robots_txt'] ?? '' ) ),
        'pt'                  => array(),
        'tax'                 => array(),
    );
    foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest', 'norton' ) as $key ) {
        $code = verification_code( $input['verify'][ $key ] ?? '' );
        if ( '' !== $code ) {
            $clean['verify'][ $key ] = $code;
        }
    }
    foreach ( array_keys( public_types() ) as $type ) {
        $row                  = (array) ( $input['pt'][ $type ] ?? array() );
        $clean['pt'][ $type ] = array(
            'title'               => $text( $row['title'] ?? '' ),
            'description'         => $text( $row['description'] ?? '' ),
            'noindex'             => empty( $row['noindex'] ) ? 0 : 1,
            'archive_title'       => $text( $row['archive_title'] ?? '' ),
            'archive_description' => $text( $row['archive_description'] ?? '' ),
            'archive_noindex'     => empty( $row['archive_noindex'] ) ? 0 : 1,
        );
    }
    foreach ( array_keys( public_taxonomies() ) as $taxonomy ) {
        $row                       = (array) ( $input['tax'][ $taxonomy ] ?? array() );
        $clean['tax'][ $taxonomy ] = array(
            'title'       => $text( $row['title'] ?? '' ),
            'description' => $text( $row['description'] ?? '' ),
            'noindex'     => empty( $row['noindex'] ) ? 0 : 1,
        );
    }
    // Settings of post types and taxonomies that are gone (a plugin turned off) are kept.
    foreach ( array( 'pt', 'tax' ) as $group ) {
        if ( is_array( $old[ $group ] ) ) {
            $clean[ $group ] += $old[ $group ];
        }
    }
    if ( (int) $clean['strip_category_base'] !== (int) $old['strip_category_base'] ) {
        delete_option( 'rewrite_rules' );
    }
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_seo_meta', Suite\META_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\Meta\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** Rules with or without the category base change when the module itself is turned on or off. */
function modules_changed( $old, $new ) {
    if ( empty( Suite\settings()['strip_category_base'] ) ) {
        return;
    }
    $was = is_array( $old ) && ! empty( $old['meta'] );
    $is  = is_array( $new ) && ! empty( $new['meta'] );
    if ( $was !== $is ) {
        delete_option( 'rewrite_rules' );
    }
}
add_action( 'update_option_' . \Hiperlink\SEO\MODULES_OPTION, __NAMESPACE__ . '\modules_changed', 10, 2 );

function field( $name, $value, $label, $id, $wide = true ) {
    echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
    echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="' . ( $wide ? 'large-text' : 'small-text' ) . '">';
    echo '</td></tr>';
}

function checkbox( $name, $value, $label, $id ) {
    echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $value ), true, false ) . '> ' . esc_html__( 'Hide from search engines (noindex)', 'hiperlink-seo' ) . '</label></td></tr>';
}

function check( $name, $value, $label, $text, $id ) {
    echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $value ), true, false ) . '> ' . esc_html( $text ) . '</label></td></tr>';
}

/** How many terms of the public taxonomies have fewer than $min posts. */
function thin_term_count( $min ) {
    global $wpdb;
    $count = 0;
    foreach ( array_keys( public_taxonomies() ) as $taxonomy ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a count for the settings screen only.
        $count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND count < %d", $taxonomy, $min ) );
    }
    return $count;
}

/** One rule of Thin pages: its switch, an optional number inside the sentence, and how many pages it hides now. */
function thin_row( $name, $value, $label, $text, $now, $id, $number = null ) {
    echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $value ), true, false ) . '> ' . esc_html( $text ) . '</label>';
    if ( $number ) {
        echo ' <input type="number" min="1" max="' . esc_attr( (string) $number[2] ) . '" step="1" class="small-text" id="' . esc_attr( $id . '-min' ) . '" name="' . esc_attr( $number[0] ) . '" value="' . esc_attr( (string) $number[1] ) . '" aria-label="' . esc_attr( $number[3] ) . '">';
    }
    echo '<p class="description">' . esc_html( $now ) . '</p></td></tr>';
}

/** Titles and meta > Thin pages: four rules, each off until chosen. */
function thin_section( $s, $opt ) {
    echo '<h2>' . esc_html__( 'Thin pages', 'hiperlink-seo' ) . '</h2>';
    echo '<p>' . esc_html__( 'Pages with little of their own can be hidden from search engines (noindex) and left out of the sitemaps. A page whose own robots setting says index stays indexed; the front page and the posts page are never hidden by these rules.', 'hiperlink-seo' ) . '</p>';
    echo '<table class="form-table" role="presentation"><tbody>';
    $terms_min = max( 1, (int) $s['thin_terms_min'] );
    $terms_now = thin_term_count( $terms_min );
    /* translators: %s: number of categories, tags and terms */
    thin_row( $opt . '[thin_terms]', $s['thin_terms'], __( 'Terms with few posts', 'hiperlink-seo' ), __( 'Hide categories, tags and terms with fewer posts than', 'hiperlink-seo' ), sprintf( _n( 'Now %s term has fewer posts than that.', 'Now %s terms have fewer posts than that.', $terms_now, 'hiperlink-seo' ), number_format_i18n( $terms_now ) ), 'hl-seo-thin-terms', array( $opt . '[thin_terms_min]', $terms_min, 100, __( 'Fewest posts', 'hiperlink-seo' ) ) );
    thin_row( $opt . '[thin_author]', $s['thin_author'], __( 'Single author', 'hiperlink-seo' ), __( 'Hide the author archive while all posts have the same author (it repeats the list of posts)', 'hiperlink-seo' ), Suite\single_author() ? __( 'Now all posts have one author, so the rule hides the author archive.', 'hiperlink-seo' ) : __( 'Now posts have more than one author, so the rule hides nothing.', 'hiperlink-seo' ), 'hl-seo-thin-author' );
    $attachments = (int) ( wp_count_posts( 'attachment' )->inherit ?? 0 );
    /* translators: %s: number of media files */
    thin_row( $opt . '[thin_attachments]', $s['thin_attachments'], __( 'Attachment pages', 'hiperlink-seo' ), __( 'Hide the pages WordPress shows for single media files', 'hiperlink-seo' ), sprintf( _n( 'The media library has %s file.', 'The media library has %s files.', $attachments, 'hiperlink-seo' ), number_format_i18n( $attachments ) ), 'hl-seo-thin-attachments' );
    $words_min = max( 1, (int) $s['thin_words_min'] );
    $posts_now = ! empty( $s['thin_posts'] ) && $words_min === Suite\words_min() ? count( Suite\short_posts() ) : null;
    /* translators: %s: number of posts */
    thin_row( $opt . '[thin_posts]', $s['thin_posts'], __( 'Posts with little text', 'hiperlink-seo' ), __( 'Hide posts (not pages or products) with fewer words than', 'hiperlink-seo' ), null === $posts_now ? __( 'The number of posts it hides is shown here once the rule is on.', 'hiperlink-seo' ) : sprintf( _n( 'Now %s post has fewer words than that.', 'Now %s posts have fewer words than that.', $posts_now, 'hiperlink-seo' ), number_format_i18n( $posts_now ) ), 'hl-seo-thin-posts', array( $opt . '[thin_words_min]', $words_min, 1000, __( 'Fewest words', 'hiperlink-seo' ) ) );
    echo '</tbody></table>';
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Suite\other_seo_notice();
    $s   = Suite\settings();
    $opt = Suite\META_OPTION;
    echo '<p>' . esc_html__( 'Templates give every page its title and description until you write one in the editor. Variables are written between percent signs; the list is at the bottom of the page.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_meta' );

    echo '<h2>' . esc_html__( 'General', 'hiperlink-seo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
    field( $opt . '[sep]', $s['sep'], __( 'Separator', 'hiperlink-seo' ), 'hl-seo-sep', false );
    field( $opt . '[home_title]', $s['home_title'], __( 'Home page title', 'hiperlink-seo' ), 'hl-seo-home-title' );
    field( $opt . '[home_description]', $s['home_description'], __( 'Home page description', 'hiperlink-seo' ), 'hl-seo-home-desc' );
    echo '<tr><td colspan="2" class="description" style="padding-left:0">' . esc_html__( 'A static front page uses the title and description of that page, like any other page.', 'hiperlink-seo' ) . '</td></tr>';
    check( $opt . '[noindex_empty_terms]', $s['noindex_empty_terms'], __( 'Empty archives', 'hiperlink-seo' ), __( 'Hide categories, tags and terms without posts from search engines', 'hiperlink-seo' ), 'hl-seo-empty' );
    check( $opt . '[noindex_paged]', $s['noindex_paged'], __( 'Later pages of archives', 'hiperlink-seo' ), __( 'Hide page 2 and later of archives from search engines', 'hiperlink-seo' ), 'hl-seo-paged' );
    check( $opt . '[strip_category_base]', $s['strip_category_base'], __( 'Category links', 'hiperlink-seo' ), __( 'Remove /category/ from category links (old links answer with a 301)', 'hiperlink-seo' ), 'hl-seo-catbase' );
    check( $opt . '[excerpt_paragraph]', $s['excerpt_paragraph'], __( 'Automatic description', 'hiperlink-seo' ), __( 'Take the excerpt variable from the first paragraph only (as Rank Math), not from the start of the whole text (as Yoast SEO)', 'hiperlink-seo' ), 'hl-seo-excerpt' );
    check( $opt . '[external_new_tab]', $s['external_new_tab'], __( 'Links to other sites', 'hiperlink-seo' ), __( 'Open links to other sites in the content in a new tab (target="_blank" with rel="noopener")', 'hiperlink-seo' ), 'hl-seo-external-tab' );
    echo '</tbody></table>';
    thin_section( $s, $opt );

    echo '<h2>' . esc_html__( 'Post types', 'hiperlink-seo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
    foreach ( public_types() as $type ) {
        $name = $opt . '[pt][' . $type->name . ']';
        $id   = 'hl-seo-pt-' . $type->name;
        echo '<tr><th colspan="2" scope="rowgroup"><h3 style="margin:0">' . esc_html( $type->labels->name ) . '</h3></th></tr>';
        field( $name . '[title]', Suite\pt_setting( $type->name, 'title' ), __( 'Title', 'hiperlink-seo' ), $id . '-title' );
        field( $name . '[description]', Suite\pt_setting( $type->name, 'description' ), __( 'Description', 'hiperlink-seo' ), $id . '-desc' );
        checkbox( $name . '[noindex]', Suite\pt_setting( $type->name, 'noindex' ), __( 'Robots', 'hiperlink-seo' ), $id . '-noindex' );
        if ( $type->has_archive ) {
            field( $name . '[archive_title]', Suite\pt_setting( $type->name, 'archive_title' ), __( 'Archive title', 'hiperlink-seo' ), $id . '-atitle' );
            field( $name . '[archive_description]', Suite\pt_setting( $type->name, 'archive_description' ), __( 'Archive description', 'hiperlink-seo' ), $id . '-adesc' );
            checkbox( $name . '[archive_noindex]', Suite\pt_setting( $type->name, 'archive_noindex' ), __( 'Archive robots', 'hiperlink-seo' ), $id . '-anoindex' );
        }
    }
    echo '</tbody></table>';

    echo '<h2>' . esc_html__( 'Categories, tags and other taxonomies', 'hiperlink-seo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
    foreach ( public_taxonomies() as $taxonomy ) {
        $name = $opt . '[tax][' . $taxonomy->name . ']';
        $id   = 'hl-seo-tax-' . $taxonomy->name;
        echo '<tr><th colspan="2" scope="rowgroup"><h3 style="margin:0">' . esc_html( $taxonomy->labels->name ) . '</h3></th></tr>';
        field( $name . '[title]', Suite\tax_setting( $taxonomy->name, 'title' ), __( 'Title', 'hiperlink-seo' ), $id . '-title' );
        field( $name . '[description]', Suite\tax_setting( $taxonomy->name, 'description' ), __( 'Description', 'hiperlink-seo' ), $id . '-desc' );
        checkbox( $name . '[noindex]', Suite\tax_setting( $taxonomy->name, 'noindex' ), __( 'Robots', 'hiperlink-seo' ), $id . '-noindex' );
    }
    echo '</tbody></table>';

    echo '<h2>' . esc_html__( 'Other archives', 'hiperlink-seo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
    field( $opt . '[author_title]', $s['author_title'], __( 'Author archive title', 'hiperlink-seo' ), 'hl-seo-author-title' );
    field( $opt . '[author_description]', $s['author_description'], __( 'Author archive description', 'hiperlink-seo' ), 'hl-seo-author-desc' );
    checkbox( $opt . '[author_noindex]', $s['author_noindex'], __( 'Author archive robots', 'hiperlink-seo' ), 'hl-seo-author-noindex' );
    check( $opt . '[author_disabled]', $s['author_disabled'], __( 'Author archives', 'hiperlink-seo' ), __( 'Turn off author archives (301 to the home page)', 'hiperlink-seo' ), 'hl-seo-author-off' );
    field( $opt . '[date_title]', $s['date_title'], __( 'Date archive title', 'hiperlink-seo' ), 'hl-seo-date-title' );
    checkbox( $opt . '[date_noindex]', $s['date_noindex'], __( 'Date archive robots', 'hiperlink-seo' ), 'hl-seo-date-noindex' );
    check( $opt . '[date_disabled]', $s['date_disabled'], __( 'Date archives', 'hiperlink-seo' ), __( 'Turn off date archives (301 to the home page)', 'hiperlink-seo' ), 'hl-seo-date-off' );
    field( $opt . '[search_title]', $s['search_title'], __( 'Search results title', 'hiperlink-seo' ), 'hl-seo-search-title' );
    field( $opt . '[notfound_title]', $s['notfound_title'], __( 'Title of the "not found" page', 'hiperlink-seo' ), 'hl-seo-404-title' );
    echo '<tr><td colspan="2" class="description" style="padding-left:0">' . esc_html__( 'Search results and the "not found" page are always hidden from search engines.', 'hiperlink-seo' ) . '</td></tr>';
    echo '</tbody></table>';

    echo '<h2>' . esc_html__( 'Verification codes', 'hiperlink-seo' ) . '</h2><p>' . esc_html__( 'Paste the code or the whole meta tag a search console gives you; it is printed on the home page only.', 'hiperlink-seo' ) . '</p><table class="form-table" role="presentation"><tbody>';
    $verify = (array) $s['verify'];
    foreach ( array( 'google' => 'Google Search Console', 'bing' => 'Bing Webmaster Tools', 'yandex' => 'Yandex Webmaster', 'baidu' => 'Baidu', 'pinterest' => 'Pinterest', 'norton' => 'Norton Safe Web' ) as $key => $label ) {
        field( $opt . '[verify][' . $key . ']', $verify[ $key ] ?? '', $label, 'hl-seo-verify-' . $key );
    }
    echo '</tbody></table>';

    echo '<h2><label for="hl-seo-robots-txt">' . esc_html__( 'robots.txt', 'hiperlink-seo' ) . '</label></h2>';
    echo '<p>' . esc_html__( 'Lines added to the end of the robots.txt WordPress makes. A text with a User-agent line replaces WordPress\'s rules instead (WordPress\'s Sitemap line stays when the text has none). A robots.txt file in the site folder wins over both, and then this has no effect.', 'hiperlink-seo' ) . '</p>';
    echo '<textarea id="hl-seo-robots-txt" name="' . esc_attr( $opt . '[robots_txt]' ) . '" rows="6" class="large-text code">' . esc_textarea( (string) $s['robots_txt'] ) . '</textarea>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';

    echo '<h2>' . esc_html__( 'Variables', 'hiperlink-seo' ) . '</h2><table class="widefat striped" style="max-width:720px"><tbody>';
    foreach ( Suite\variables() as $name => $description ) {
        echo '<tr><td><code>%' . esc_html( $name ) . '%</code></td><td>' . esc_html( $description ) . '</td></tr>';
    }
    echo '<tr><td><code>%customfield(name)%</code></td><td>' . esc_html__( 'A custom field of the post', 'hiperlink-seo' ) . '</td></tr>';
    echo '<tr><td><code>%customterm(taxonomy)%</code></td><td>' . esc_html__( 'Terms of the post in a taxonomy', 'hiperlink-seo' ) . '</td></tr>';
    echo '</tbody></table>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'meta', __NAMESPACE__ . '\render_tab' );
} );
