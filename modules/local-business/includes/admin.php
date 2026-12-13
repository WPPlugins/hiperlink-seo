<?php
/** Local business module, dashboard only: the Local business tab (address, contact, opening hours, location). */

namespace Hiperlink\SEO\LocalBusiness;

use Hiperlink\SEO\Suite;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/includes/seo.php';

/** A time from the form as HH:MM ('8:00' and '8.00' too); '' when it is not a time. */
function clean_time( $time ) {
    $time = trim( str_replace( '.', ':', (string) $time ) );
    if ( preg_match( '/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $time, $m ) ) {
        $time = sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
    } elseif ( preg_match( '/^\d{1,2}$/', $time ) ) {
        $time = sprintf( '%02d:00', (int) $time );
    }
    return valid_time( $time ) ? $time : '';
}

/** A coordinate within its range, as a string with at most 7 decimals; '' otherwise. */
function clean_coordinate( $value, $max ) {
    $value = str_replace( ',', '.', trim( (string) $value ) );
    if ( ! is_numeric( $value ) || abs( (float) $value ) > $max ) {
        return '';
    }
    return rtrim( rtrim( number_format( (float) $value, 7, '.', '' ), '0' ), '.' );
}

function sanitize( $input ) {
    if ( ! is_array( $input ) ) {
        return defaults();
    }
    $input = wp_unslash( $input );
    $text  = static function ( $key, $max = 200 ) use ( $input ) {
        return mb_substr( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ), 0, $max );
    };
    $country = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $input['country'] ?? '' ) ) );
    $clean   = array(
        'type'     => in_array( (string) ( $input['type'] ?? '' ), types(), true ) ? (string) $input['type'] : 'LocalBusiness',
        'name'     => $text( 'name' ),
        'street'   => $text( 'street' ),
        'city'     => $text( 'city', 100 ),
        'postcode' => $text( 'postcode', 20 ),
        'region'   => $text( 'region', 100 ),
        'country'  => 2 === strlen( $country ) ? $country : '',
        // A phone number keeps digits, spaces, + ( ) / - and dots.
        'phone'    => trim( preg_replace( '/[^0-9+()\/.\s-]/', '', (string) ( $input['phone'] ?? '' ) ) ),
        'email'    => sanitize_email( (string) ( $input['email'] ?? '' ) ),
        'lat'      => clean_coordinate( $input['lat'] ?? '', 90 ),
        'lng'      => clean_coordinate( $input['lng'] ?? '', 180 ),
        'map'      => esc_url_raw( trim( (string) ( $input['map'] ?? '' ) ), array( 'https', 'http' ) ),
        'price'    => $text( 'price', 100 ),
        'area'     => $text( 'area', 300 ),
        'hours'    => array(),
    );
    // A pasted "45.8150, 15.9819" in the latitude field fills both.
    if ( '' === $clean['lng'] && preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*[,;]\s*(-?\d+(?:\.\d+)?)\s*$/', (string) ( $input['lat'] ?? '' ), $m ) ) {
        $clean['lat'] = clean_coordinate( $m[1], 90 );
        $clean['lng'] = clean_coordinate( $m[2], 180 );
    }
    if ( '' === $clean['lat'] || '' === $clean['lng'] ) {
        $clean['lat'] = '';
        $clean['lng'] = '';
    }
    $hours = is_array( $input['hours'] ?? null ) ? $input['hours'] : array();
    foreach ( array_keys( days() ) as $day ) {
        foreach ( array( 0, 1 ) as $n ) {
            $opens  = clean_time( $hours[ $day ][ $n ][0] ?? '' );
            $closes = clean_time( $hours[ $day ][ $n ][1] ?? '' );
            if ( '00:00' === $opens && '00:00' === $closes ) {
                $closes = '23:59';
            }
            if ( '' !== $opens && '' !== $closes && $opens !== $closes ) {
                $clean['hours'][ $day ][] = array( $opens, $closes );
            }
        }
    }
    return $clean;
}

function register_settings() {
    register_setting( 'hiperlink_seo_local-business', OPTION, array( 'type' => 'array', 'sanitize_callback' => 'Hiperlink\SEO\LocalBusiness\sanitize' ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\register_settings' );

/** Day names in the site's language. */
function day_labels() {
    return array(
        'mo' => __( 'Monday', 'hiperlink-seo' ),
        'tu' => __( 'Tuesday', 'hiperlink-seo' ),
        'we' => __( 'Wednesday', 'hiperlink-seo' ),
        'th' => __( 'Thursday', 'hiperlink-seo' ),
        'fr' => __( 'Friday', 'hiperlink-seo' ),
        'sa' => __( 'Saturday', 'hiperlink-seo' ),
        'su' => __( 'Sunday', 'hiperlink-seo' ),
    );
}

function render_tab() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    Suite\other_seo_notice();
    $s      = settings();
    $schema = get_option( 'hiperlink_seo_schema', array() );
    if ( ! \Hiperlink\SEO\module_enabled( 'schema' ) ) {
        echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( sprintf(
            /* translators: %s: link to the module list */
            __( 'This data is added to the structured data of the Schema module, which is off. Turn it on in the <a href="%s">module list</a>.', 'hiperlink-seo' ),
            esc_url( \Hiperlink\SEO\tab_url() )
        ) ) . '</p></div>';
    }
    $person = is_array( $schema ) && 'Person' === ( $schema['type'] ?? '' );
    echo '<p>' . esc_html( $person
        ? __( 'The site belongs to a person (Schema tab), so the business is described as a business of its own, founded by that person.', 'hiperlink-seo' )
        : __( 'The organisation of the Schema tab becomes a local business with this address, contact and opening hours. Google needs at least the street or the town; without them only the phone and e-mail are added.', 'hiperlink-seo' ) ) . '</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hiperlink_seo_local-business' );
    $name  = static function ( $key ) {
        return OPTION . '[' . $key . ']';
    };
    $field = static function ( $key, $label, $type = 'text', $attrs = array(), $help = '' ) use ( $s, $name ) {
        $id = 'hl-seo-lb-' . $key;
        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name( $key ) ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '"';
        foreach ( $attrs as $attr => $value ) {
            echo ' ' . esc_attr( $attr ) . '="' . esc_attr( $value ) . '"';
        }
        echo ( '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '' ) . '>';
        if ( '' !== $help ) {
            echo '<p class="description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $help ) . '</p>';
        }
        echo '</td></tr>';
    };
    echo '<h2>' . esc_html__( 'Business', 'hiperlink-seo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="hl-seo-lb-type">' . esc_html__( 'Kind of business', 'hiperlink-seo' ) . '</label></th><td><select id="hl-seo-lb-type" name="' . esc_attr( $name( 'type' ) ) . '" aria-describedby="hl-seo-lb-type-help">';
    foreach ( types() as $type ) {
        echo '<option value="' . esc_attr( $type ) . '"' . selected( $s['type'], $type, false ) . '>' . esc_html( $type ) . '</option>';
    }
    echo '</select><p class="description" id="hl-seo-lb-type-help">' . esc_html__( 'The schema.org type closest to what you do. LocalBusiness fits any business.', 'hiperlink-seo' ) . '</p></td></tr>';
    $field( 'name', __( 'Business name', 'hiperlink-seo' ), 'text', array( 'placeholder' => is_array( $schema ) && ! empty( $schema['name'] ) ? (string) $schema['name'] : get_bloginfo( 'name' ) ), __( 'As on the sign and on Google Maps. Empty: the name from the Schema tab.', 'hiperlink-seo' ) );
    $field( 'phone', __( 'Phone', 'hiperlink-seo' ), 'tel', array( 'placeholder' => '+385 1 234 5678' ), __( 'With the country code.', 'hiperlink-seo' ) );
    $field( 'email', __( 'E-mail', 'hiperlink-seo' ), 'email' );
    $field( 'price', __( 'Price range', 'hiperlink-seo' ), 'text', array( 'placeholder' => '€€' ), __( 'Such as €, €€ or "from 30 EUR".', 'hiperlink-seo' ) );
    $field( 'area', __( 'Area served', 'hiperlink-seo' ), 'text', array( 'placeholder' => 'Zagreb, Velika Gorica' ), __( 'Towns or regions, separated by commas.', 'hiperlink-seo' ) );
    echo '</tbody></table>';

    echo '<h2>' . esc_html__( 'Address', 'hiperlink-seo' ) . '</h2><table class="form-table" role="presentation"><tbody>';
    $field( 'street', __( 'Street and number', 'hiperlink-seo' ), 'text', array( 'autocomplete' => 'street-address' ) );
    $field( 'postcode', __( 'Postcode', 'hiperlink-seo' ), 'text', array( 'autocomplete' => 'postal-code', 'inputmode' => 'numeric' ) );
    $field( 'city', __( 'Town', 'hiperlink-seo' ), 'text', array( 'autocomplete' => 'address-level2' ) );
    $field( 'region', __( 'County or region', 'hiperlink-seo' ) );
    $field( 'country', __( 'Country code', 'hiperlink-seo' ), 'text', array( 'maxlength' => '2', 'placeholder' => 'HR', 'style' => 'width:5em' ), __( 'Two letters: HR, BA, SI, RS …', 'hiperlink-seo' ) );
    $field( 'lat', __( 'Latitude', 'hiperlink-seo' ), 'text', array( 'inputmode' => 'decimal', 'placeholder' => '45.8150' ), __( 'In Google Maps, right-click the place and click the numbers to copy them; you can paste both numbers here.', 'hiperlink-seo' ) );
    $field( 'lng', __( 'Longitude', 'hiperlink-seo' ), 'text', array( 'inputmode' => 'decimal', 'placeholder' => '15.9819' ) );
    $field( 'map', __( 'Map link', 'hiperlink-seo' ), 'url', array(), __( 'The address of the business on Google Maps (Share > Copy link).', 'hiperlink-seo' ) );
    echo '</tbody></table>';

    echo '<h2>' . esc_html__( 'Opening hours', 'hiperlink-seo' ) . '</h2>';
    echo '<p id="hl-seo-lb-hours-help">' . esc_html__( 'Leave a day empty when you are closed. The second time is for a break during the day. A day open until midnight closes at 00:00; 00:00 to 00:00 is open all day.', 'hiperlink-seo' ) . '</p>';
    echo '<table class="widefat striped" style="max-width:640px" aria-describedby="hl-seo-lb-hours-help"><thead><tr><th scope="col">' . esc_html__( 'Day', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Open', 'hiperlink-seo' ) . '</th><th scope="col">' . esc_html__( 'Open again (after a break)', 'hiperlink-seo' ) . '</th></tr></thead><tbody>';
    foreach ( day_labels() as $day => $label ) {
        echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
        foreach ( array( 0, 1 ) as $n ) {
            $range = $s['hours'][ $day ][ $n ] ?? array( '', '' );
            echo '<td>';
            foreach ( array( 0, 1 ) as $end ) {
                $id = 'hl-seo-lb-' . $day . '-' . $n . '-' . $end;
                /* translators: 1: day, such as Monday, 2: "from" or "until" */
                $aria = sprintf( __( '%1$s, %2$s', 'hiperlink-seo' ), $label, 0 === $end ? __( 'from', 'hiperlink-seo' ) : __( 'until', 'hiperlink-seo' ) );
                if ( 1 === $n ) {
                    /* translators: %s: a label such as "Monday, from" */
                    $aria = sprintf( __( '%s (after a break)', 'hiperlink-seo' ), $aria );
                }
                echo '<input type="time" id="' . esc_attr( $id ) . '" name="' . esc_attr( OPTION . '[hours][' . $day . '][' . $n . '][' . $end . ']' ) . '" value="' . esc_attr( (string) ( $range[ $end ] ?? '' ) ) . '" aria-label="' . esc_attr( $aria ) . '">' . ( 0 === $end ? ' – ' : '' );
            }
            echo '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    submit_button( __( 'Save changes', 'hiperlink-seo' ) );
    echo '</form>';

    $preview = add_to_graph( array( $person ? array( '@type' => 'Person', '@id' => home_url( '/#person' ), 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ) : array( '@type' => 'Organization', '@id' => home_url( '/#organization' ), 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ) ), $s );
    $node    = end( $preview );
    echo '<h2>' . esc_html__( 'What search engines get', 'hiperlink-seo' ) . '</h2>';
    echo '<p>' . esc_html__( 'The business as it appears in the structured data of every page (saved settings). Check the home page with Google\'s Rich Results Test.', 'hiperlink-seo' ) . '</p>';
    echo '<pre style="max-width:760px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:12px">' . esc_html( (string) wp_json_encode( $node, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
}

add_action( 'admin_menu', static function () {
    \Hiperlink\SEO\register_tab( 'local-business', __NAMESPACE__ . '\render_tab' );
} );
