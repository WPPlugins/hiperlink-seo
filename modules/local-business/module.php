<?php
/**
 * Local business module: the address, phone, e-mail, opening hours, map location, price range and area served of the
 * business, added to the organisation in the Schema module's graph (hiperlink_seo_schema_graph), which then also gets
 * the kind of business (Dentist, Restaurant …). A site that belongs to a person gets a LocalBusiness of its own.
 * Without an address the organisation keeps its type and gets only the phone and e-mail: Google ignores a
 * LocalBusiness without one. The settings tab is in includes/admin.php.
 */

namespace Hiperlink\SEO\LocalBusiness;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_seo_local-business';

function settings() {
    $saved = get_option( OPTION, array() );
    return array_replace( defaults(), is_array( $saved ) ? $saved : array() );
}

function defaults() {
    return array(
        'type'     => 'LocalBusiness',
        'name'     => '',
        'street'   => '',
        'city'     => '',
        'postcode' => '',
        'region'   => '',
        'country'  => '',
        'phone'    => '',
        'email'    => '',
        'lat'      => '',
        'lng'      => '',
        'map'      => '',
        'price'    => '',
        'area'     => '',
        'hours'    => array(),
    );
}

/** The kinds of business offered (schema.org types under LocalBusiness), most common in Croatia first. */
function types() {
    return array(
        'LocalBusiness', 'ProfessionalService', 'Store', 'Restaurant', 'CafeOrCoffeeShop', 'BarOrPub', 'Bakery',
        'Dentist', 'MedicalClinic', 'Physician', 'Pharmacy', 'VeterinaryCare', 'HealthAndBeautyBusiness', 'BeautySalon',
        'HairSalon', 'DaySpa', 'ExerciseGym', 'LegalService', 'Notary', 'AccountingService', 'FinancialService',
        'InsuranceAgency', 'RealEstateAgent', 'TravelAgency', 'LodgingBusiness', 'Hotel', 'BedAndBreakfast',
        'Campground', 'AutoRepair', 'AutoDealer', 'HomeAndConstructionBusiness', 'Electrician', 'Plumber',
        'HVACBusiness', 'GeneralContractor', 'ChildCare', 'EmploymentAgency', 'EntertainmentBusiness',
        'SportsActivityLocation', 'ShoppingCenter',
    );
}

/** Days of the week: key => schema.org day. */
function days() {
    return array(
        'mo' => 'Monday',
        'tu' => 'Tuesday',
        'we' => 'Wednesday',
        'th' => 'Thursday',
        'fr' => 'Friday',
        'sa' => 'Saturday',
        'su' => 'Sunday',
    );
}

/**
 * The opening hours as OpeningHoursSpecification items: days with the same hours share one item. Saved hours are
 * day => array( array( opens, closes ), … ), up to two times a day (a break at noon); a day without times is closed.
 * A day that closes at 00:00 or 24:00 is given 23:59, as Google asks.
 */
function hours_spec( $hours ) {
    $groups = array();
    foreach ( days() as $key => $day ) {
        foreach ( (array) ( $hours[ $key ] ?? array() ) as $range ) {
            if ( ! is_array( $range ) || 2 !== count( $range ) ) {
                continue;
            }
            list( $opens, $closes ) = array_values( $range );
            if ( ! valid_time( $opens ) || ! valid_time( $closes ) ) {
                continue;
            }
            if ( in_array( $closes, array( '00:00', '24:00' ), true ) ) {
                $closes = '23:59';
            }
            $groups[ $opens . '-' . $closes ][] = $day;
        }
    }
    $spec = array();
    foreach ( $groups as $times => $group ) {
        list( $opens, $closes ) = explode( '-', $times );
        $spec[]                 = array(
            '@type'     => 'OpeningHoursSpecification',
            'dayOfWeek' => 1 === count( $group ) ? $group[0] : $group,
            'opens'     => $opens,
            'closes'    => $closes,
        );
    }
    return $spec;
}

/** A time as HH:MM, 00:00 to 24:00. */
function valid_time( $time ) {
    return is_string( $time ) && (bool) preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$|^24:00$/', $time );
}

/** Whether the settings have an address, which a LocalBusiness needs. */
function has_address( $s ) {
    return '' !== trim( (string) $s['street'] ) || '' !== trim( (string) $s['city'] );
}

/** The properties the business adds to a node: address, geo, phone, e-mail, hours, price range, area served, map. */
function properties( $s ) {
    $props = array();
    if ( has_address( $s ) ) {
        $address = array( '@type' => 'PostalAddress' );
        $parts   = array(
            'streetAddress'   => 'street',
            'addressLocality' => 'city',
            'postalCode'      => 'postcode',
            'addressRegion'   => 'region',
            'addressCountry'  => 'country',
        );
        foreach ( $parts as $property => $key ) {
            if ( '' !== trim( (string) $s[ $key ] ) ) {
                $address[ $property ] = trim( (string) $s[ $key ] );
            }
        }
        $props['address'] = $address;
        if ( is_numeric( $s['lat'] ) && is_numeric( $s['lng'] ) ) {
            $props['geo'] = array(
                '@type'     => 'GeoCoordinates',
                'latitude'  => (float) $s['lat'],
                'longitude' => (float) $s['lng'],
            );
        }
    }
    if ( '' !== (string) $s['phone'] ) {
        $props['telephone'] = (string) $s['phone'];
    }
    if ( '' !== (string) $s['email'] ) {
        $props['email'] = (string) $s['email'];
    }
    if ( ! has_address( $s ) ) {
        return $props;
    }
    $hours = hours_spec( (array) $s['hours'] );
    if ( $hours ) {
        $props['openingHoursSpecification'] = $hours;
    }
    if ( '' !== (string) $s['price'] ) {
        $props['priceRange'] = (string) $s['price'];
    }
    $areas = array_values( array_filter( array_map( 'trim', explode( ',', (string) $s['area'] ) ), 'strlen' ) );
    if ( $areas ) {
        $props['areaServed'] = 1 === count( $areas ) ? $areas[0] : $areas;
    }
    if ( '' !== (string) $s['map'] ) {
        $props['hasMap'] = (string) $s['map'];
    }
    return $props;
}

/** The business's schema.org type (one of types()). */
function business_type( $s ) {
    return in_array( (string) $s['type'], types(), true ) ? (string) $s['type'] : 'LocalBusiness';
}

/**
 * The graph with the business added: the organisation becomes array( Organization, <type> ) and gets the properties;
 * for a person, a node of its own (#localbusiness) whose founder is the person.
 */
function add_to_graph( $graph, $s = null ) {
    if ( ! is_array( $graph ) || ! $graph ) {
        return $graph;
    }
    $s     = is_array( $s ) ? array_replace( defaults(), $s ) : settings();
    $props = properties( $s );
    if ( ! $props ) {
        return $graph;
    }
    $type = business_type( $s );
    foreach ( $graph as $i => $node ) {
        if ( ! is_array( $node ) || ! isset( $node['@id'], $node['@type'] ) ) {
            continue;
        }
        if ( 'Organization' === $node['@type'] ) {
            if ( has_address( $s ) ) {
                $node['@type'] = array( 'Organization', $type );
                if ( '' !== trim( (string) $s['name'] ) ) {
                    $node['name'] = trim( (string) $s['name'] );
                }
                // Google shows a business with a picture: the logo, when there is one.
                if ( isset( $node['logo']['@id'] ) ) {
                    $node['image'] = array( '@id' => $node['logo']['@id'] );
                }
            }
            $graph[ $i ] = array_merge( $node, $props );
            return $graph;
        }
        if ( 'Person' === $node['@type'] && has_address( $s ) ) {
            $url      = isset( $node['url'] ) ? (string) $node['url'] : home_url( '/' );
            $business = array(
                '@type'   => $type,
                '@id'     => $url . '#localbusiness',
                'name'    => '' !== trim( (string) $s['name'] ) ? trim( (string) $s['name'] ) : ( $node['name'] ?? '' ),
                'url'     => $url,
                'founder' => array( '@id' => $node['@id'] ),
            );
            if ( isset( $node['image']['@id'] ) ) {
                $business['image'] = array( '@id' => $node['image']['@id'] );
            }
            array_splice( $graph, $i + 1, 0, array( array_merge( $business, $props ) ) );
            return $graph;
        }
    }
    return $graph;
}

function graph_filter( $graph ) {
    return add_to_graph( $graph );
}
add_filter( 'hiperlink_seo_schema_graph', __NAMESPACE__ . '\graph_filter', 5 );

/** The option is read on every page view with structured data, so it is autoloaded. */
add_filter(
    'hiperlink_seo_autoload_options',
    static function ( $options ) {
        $options[ OPTION ] = array();
        return $options;
    }
);

if ( is_admin() ) {
    require_once __DIR__ . '/includes/admin.php';
}
