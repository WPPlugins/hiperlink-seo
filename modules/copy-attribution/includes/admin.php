<?php
/** Copy attribution module, dashboard only: the Source when copying tab. */

namespace Hiperlink\SEO\CopyAttribution;

defined( 'ABSPATH' ) || exit;

function sanitize( $input ) {
    if ( ! is_array( $input ) ) {
        return defaults();
    }
    $input = wp_unslash( $input );
    $types = array_keys( post_types() );
    // Without the form's own field (an update_option() from code) the saved choice of post types stays.
    $skip = isset( $input['form'] )
        ? array_values( array_diff( $types, array_map( 'strval', (array) ( $input['on_types'] ?? array() ) ) ) )
        : array_values( array_intersect( array_map( 'strval', (array) ( $input['skip_types'] ?? settings()['skip_types'] ) ), $types ) );
    return array(
        'min'        => max( MIN, min( MAX, (int) ( $input['min'] ?? 40 ) ) ),
        'label'      => mb_substr( sanitize_text_field( (string) ( $input['label'] ?? '' ) ), 0, 60 ),
        'skip_types' => $skip,
        'logged_in'  => empty( $input['logged_in'] ) ? 0 : 1,
    );
}

function register_settings() {
    register_setting( 'hiperlink_seo_copy-attribution', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\CopyAttribution\sanitize' ) );
    // An own label is translated per language with Polylang (Languages > Translations).
    $label = trim( settings()['label'] );
    if ( '' !== $label && function_exists( 'pll_register_string' ) ) {
        pll_register_string( 'copy-attribution-label', $label, 'Hiperlink SEO' );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s    = settings();
    $name = static function ( $key ) {
        return OPTION . '[' . $key . ']';
    };
    echo '<p>' . esc_html__( 'Text of at least the chosen length copied from a published post or page gets a blank line, the label and the page address. In the HTML copy the address is a link, so most editors, forums and social networks paste it as one. Text copied from forms and input fields is left as it is. Links on social networks are usually nofollow: the source tells readers where the text came from, it is not a way to build links.', 'hiperlink-seo' ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_copy-attribution' );
    echo '<input type="hidden" name="' . esc_attr( $name( 'form' ) ) . '" value="1">';
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="hl-seo-ca-min">' . esc_html__( 'Shortest copied text', 'hiperlink-seo' ) . '</label></th><td><input type="number" class="small-text" id="hl-seo-ca-min" name="' . esc_attr( $name( 'min' ) ) . '" value="' . esc_attr( (string) $s['min'] ) . '" min="' . esc_attr( (string) MIN ) . '" max="' . esc_attr( (string) MAX ) . '" aria-describedby="hl-seo-ca-min-help"> ' . esc_html__( 'characters', 'hiperlink-seo' ) . '<p class="description" id="hl-seo-ca-min-help">' . esc_html__( 'A shorter selection (a name, a phone number, an address) is copied without the source.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row"><label for="hl-seo-ca-label">' . esc_html__( 'Label', 'hiperlink-seo' ) . '</label></th><td><input type="text" class="regular-text" id="hl-seo-ca-label" name="' . esc_attr( $name( 'label' ) ) . '" value="' . esc_attr( $s['label'] ) . '" maxlength="60" placeholder="' . esc_attr__( 'Source:', 'hiperlink-seo' ) . '" aria-describedby="hl-seo-ca-label-help"><p class="description" id="hl-seo-ca-label-help">' . esc_html__( 'Empty: "Source:" in the language of the page. With Polylang an own label is translated under Languages > Translations.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Post types', 'hiperlink-seo' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Post types', 'hiperlink-seo' ) . '</legend>';
    foreach ( post_types() as $type => $object ) {
        $label = isset( $object->labels->name ) ? (string) $object->labels->name : $type;
        echo '<label><input type="checkbox" name="' . esc_attr( $name( 'on_types' ) ) . '[]" value="' . esc_attr( $type ) . '"' . checked( ! in_array( $type, $s['skip_types'], true ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
    }
    echo '</fieldset></td></tr>';
    echo '<tr><th scope="row">' . esc_html__( 'Logged-in users', 'hiperlink-seo' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name( 'logged_in' ) ) . '" value="1"' . checked( $s['logged_in'], 1, false ) . '> ' . esc_html__( 'Add the source also when a logged-in user copies', 'hiperlink-seo' ) . '</label><p class="description">' . esc_html__( 'Off by default, so editors copy their own text without it.', 'hiperlink-seo' ) . '</p></td></tr>';
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';
    $example = trim( $s['label'] );
    $example = '' !== $example ? $example : __( 'Source:', 'hiperlink-seo' );
    echo '<h2>' . esc_html__( 'What a reader pastes', 'hiperlink-seo' ) . '</h2>';
    echo '<pre style="max-width:760px;white-space:pre-wrap;background:#fff;border:1px solid #c3c4c7;padding:12px">' . esc_html( __( 'The copied text.', 'hiperlink-seo' ) . "\n\n" . $example . ' ' . home_url( '/example-page/' ) ) . '</pre>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'copy-attribution', __NAMESPACE__ . '\render_tab' );
} );
