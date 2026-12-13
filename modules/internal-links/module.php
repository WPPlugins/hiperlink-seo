<?php
/**
 * Internal links module: orphan pages, link counts, link suggestions in the editor and optional auto-linking.
 *
 * Visitors only meet the auto-linking filter, and only when it is switched on; its rules are saved already resolved
 * (target language included), so a page view runs no query. The report and the editor code load only in the
 * dashboard and for the module's REST route. Loaded by hiperlink-seo.php only when the module is on.
 */

namespace Hiperlink\SEO\InternalLinks;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 2 ) . '/includes/indexable.php';

const OPTION   = 'hiperlink_seo_internal-links';
const MAX_RULE = 2000;
/**
 * The rules and their matcher, in an option of their own that is not autoloaded (2000 rules are about 400 KB): only a
 * singular page view with auto-linking on reads it. OPTION keeps the switches and the number of rules.
 */
const RULES_OPTION = 'hiperlink_seo_internal-links_rules';

/**
 * The settings: auto, max, per_target, count, and with $rules also rules and matcher. Rules saved by 1.0.16 and
 * older are in OPTION itself and are read from there until the settings are saved again.
 */
function settings( $rules = true ) {
    $saved    = get_option( OPTION, array() );
    $settings = array_merge( array( 'auto' => 0, 'max' => 3, 'per_target' => 1, 'count' => null, 'rules' => array(), 'matcher' => null ), is_array( $saved ) ? $saved : array() );
    if ( is_array( $saved ) && array_key_exists( 'rules', $saved ) ) {
        $settings['count'] = count( (array) $saved['rules'] );
        return $settings;
    }
    $settings['count'] = (int) $settings['count'];
    if ( $rules && $settings['count'] > 0 ) {
        $stored              = get_option( RULES_OPTION, array() );
        $settings['rules']   = is_array( $stored ) && isset( $stored['rules'] ) ? (array) $stored['rules'] : array();
        $settings['matcher'] = is_array( $stored ) ? ( $stored['matcher'] ?? null ) : null;
    }
    return $settings;
}

/**
 * Saves settings with rules: the rules and their compiled matcher go to RULES_OPTION (not autoloaded), the
 * switches and the count to OPTION. Returns what OPTION holds.
 */
function save_settings( array $settings ) {
    $rules = array_values( (array) ( $settings['rules'] ?? array() ) );
    update_option( RULES_OPTION, array( 'rules' => $rules, 'matcher' => $rules ? compile_matcher( $rules ) : null ), false );
    $base = array(
        'auto'       => empty( $settings['auto'] ) ? 0 : 1,
        'max'        => (int) ( $settings['max'] ?? 3 ),
        'per_target' => (int) ( $settings['per_target'] ?? 1 ),
        'count'      => count( $rules ),
    );
    return $base;
}

add_filter(
    'hiperlink_seo_autoload_options',
    static function ( $options ) {
        return $options + array( OPTION => array() );
    }
);

if ( is_admin() ) {
    require_once __DIR__ . '/includes/suggest.php';
    require_once __DIR__ . '/includes/admin.php';
}
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
    require_once __DIR__ . '/includes/ilj.php';
}
add_action(
    'rest_api_init',
    static function () {
        require_once __DIR__ . '/includes/suggest.php';
        register_routes();
    }
);

/* Auto-linking. */

/** Tags whose text is never linked: links themselves, headings and code-like content. */
const SKIP_TAGS = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'script', 'style', 'code', 'pre', 'textarea', 'button', 'select', 'option', 'figcaption', 'kbd', 'svg', 'math' );

/** Phrases in one compiled regular expression: PCRE limits a pattern's size, so long lists are split. */
const CHUNK = 150;

/** The lower-case form phrases are compared in. */
function phrase_key( $phrase ) {
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $phrase ), 'UTF-8' ) : strtolower( trim( (string) $phrase ) );
}

function rules_hash( array $rules ) {
    // "v2": patterns that find overlapping phrases (1.0.16); a matcher saved before is compiled again.
    return md5( 'v2' . (string) wp_json_encode( array_values( $rules ) ) );
}

/**
 * The rules as a matcher: array( hash, patterns, map ). Phrases are tried longest first (most words, then most
 * characters), so "tvrđava sv. Nikole" wins over "tvrđava"; map is phrase key => indexes of the rules with that
 * phrase. Saved with the rules (sanitize() and the import), so a page view compiles nothing.
 */
function compile_matcher( array $rules ) {
    $map = array();
    foreach ( array_values( $rules ) as $i => $rule ) {
        $key = phrase_key( $rule[0] ?? '' );
        if ( '' !== $key ) {
            $map[ $key ][] = $i;
        }
    }
    $keys = array_map( 'strval', array_keys( $map ) );
    usort(
        $keys,
        static function ( $a, $b ) {
            $words = substr_count( $b, ' ' ) <=> substr_count( $a, ' ' );
            return 0 !== $words ? $words : strlen( $b ) <=> strlen( $a );
        }
    );
    $patterns = array();
    foreach ( array_chunk( $keys, CHUNK ) as $chunk ) {
        $quoted     = array_map( static fn( $key ) => preg_quote( $key, '/' ), $chunk );
        // A lookahead finds a phrase at every position, also inside another phrase found there: when "web design"
        // cannot be linked, "design agency" in "web design agency" still can.
        $patterns[] = '/(?<![\p{L}\p{N}])(?=((?:' . implode( '|', $quoted ) . ')(?![\p{L}\p{N}])))/iu';
    }
    return array( rules_hash( $rules ), $patterns, $map );
}

/** The saved matcher when it belongs to these rules, else one compiled now (rules saved by an older version). */
function matcher( array $settings ) {
    $rules = (array) $settings['rules'];
    $saved = $settings['matcher'] ?? null;
    if ( is_array( $saved ) && 3 === count( $saved ) && $saved[0] === rules_hash( $rules ) ) {
        return $saved;
    }
    return compile_matcher( $rules );
}

/**
 * Links phrases in text outside SKIP_TAGS: each phrase once, each target at most $per_target times, at most $max
 * links, never to the page itself or to a page in another language. $rules are rows array( phrase, url, language
 * or '' ); $skip lists phrases this post must not link. One preg_match_all() per text block and pattern.
 */
function auto_link( $html, array $rules, $max, $self_url, $lang, $per_target = 1, $matcher = null, array $skip = array() ) {
    if ( $max < 1 || ! $rules || '' === trim( (string) $html ) ) {
        return $html;
    }
    $rules   = array_values( $rules );
    $matcher = is_array( $matcher ) ? $matcher : compile_matcher( $rules );
    $usable  = array();
    foreach ( $rules as $i => $rule ) {
        if ( '' !== (string) $rule[0] && ! \Hiperlink\SEO\same_url( $rule[1], $self_url ) && ( '' === $lang || '' === (string) ( $rule[2] ?? '' ) || $lang === $rule[2] ) ) {
            $usable[ $i ] = true;
        }
    }
    foreach ( $skip as $phrase ) {
        foreach ( $matcher[2][ phrase_key( $phrase ) ] ?? array() as $i ) {
            unset( $usable[ $i ] );
        }
    }
    if ( ! $usable ) {
        return $html;
    }
    $parts = preg_split( '#(<!--.*?-->|<[^>]+>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( ! is_array( $parts ) ) {
        // preg_split() gives up on very long comments (over about 1 MB): the content stays as it is.
        return $html;
    }
    $depth   = 0;
    $made    = 0;
    $used    = array();
    $targets = array();
    foreach ( $parts as $p => $part ) {
        if ( '' === $part ) {
            continue;
        }
        if ( '<' === $part[0] ) {
            if ( preg_match( '#^<(/?)([a-z0-9]+)#i', $part, $tag ) && in_array( strtolower( $tag[2] ), SKIP_TAGS, true ) && '/' !== substr( rtrim( $part, '>' ), -1 ) ) {
                $depth = max( 0, $depth + ( '/' === $tag[1] ? -1 : 1 ) );
            }
            continue;
        }
        if ( $depth > 0 ) {
            continue;
        }
        // Every phrase found in this block, from all patterns, by position; the longest wins where two start together.
        $found = array();
        foreach ( $matcher[1] as $pattern ) {
            if ( preg_match_all( $pattern, $part, $m, PREG_OFFSET_CAPTURE ) ) {
                // Group 1 holds the phrase; a matcher compiled by an older version has only the whole match.
                foreach ( $m[ isset( $m[1] ) ? 1 : 0 ] as $hit ) {
                    $at = (int) $hit[1];
                    if ( ! isset( $found[ $at ] ) || strlen( $hit[0] ) > strlen( $found[ $at ] ) ) {
                        $found[ $at ] = $hit[0];
                    }
                }
            }
        }
        if ( ! $found ) {
            continue;
        }
        ksort( $found );
        $out  = '';
        $last = 0;
        foreach ( $found as $at => $text ) {
            if ( $at < $last ) {
                continue; // Inside a phrase linked a moment ago.
            }
            $key = phrase_key( $text );
            if ( isset( $used[ $key ] ) ) {
                continue;
            }
            $rule = null;
            foreach ( $matcher[2][ $key ] ?? array() as $i ) {
                if ( isset( $usable[ $i ] ) && ( $targets[ $rules[ $i ][1] ] ?? 0 ) < $per_target ) {
                    $rule = $rules[ $i ];
                    break;
                }
            }
            if ( ! $rule ) {
                continue;
            }
            $out                .= substr( $part, $last, $at - $last ) . '<a href="' . esc_url( $rule[1] ) . '">' . $text . '</a>';
            $last                = $at + strlen( $text );
            $used[ $key ]        = true;
            $targets[ $rule[1] ] = ( $targets[ $rule[1] ] ?? 0 ) + 1;
            if ( ++$made >= $max ) {
                break;
            }
        }
        $parts[ $p ] = $out . substr( $part, $last );
        if ( $made >= $max ) {
            break;
        }
    }
    return implode( '', $parts );
}

function filter_content( $content ) {
    $settings = settings( false );
    if ( ! $settings['auto'] || ! $settings['count'] || ! is_singular() || is_feed() ) {
        return $content;
    }
    // Only the content of the page being viewed (block themes render it outside the classic loop).
    $id = (int) get_the_ID();
    if ( ! $id || get_queried_object_id() !== $id ) {
        return $content;
    }
    $settings = settings();
    if ( ! $settings['rules'] ) {
        return $content;
    }
    // A post's own limit and phrases it must not link (imported from Internal Link Juicer; the post's meta is cached).
    $own  = get_post_meta( $id, '_hiperlink_seo_il_max', true );
    $max  = '' !== $own ? (int) $own : (int) $settings['max'];
    // 0 in the settings is no limit (as Internal Link Juicer's 0 links per page); a post's own 0 is no links.
    if ( '' === $own && $max < 1 ) {
        $max = PHP_INT_MAX;
    }
    $skip = get_post_meta( $id, '_hiperlink_seo_il_skip', true );
    $lang = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id ) : '';
    return auto_link( $content, (array) $settings['rules'], $max, (string) get_permalink( $id ), $lang, max( 1, (int) $settings['per_target'] ), matcher( $settings ), is_array( $skip ) ? $skip : array() );
}
add_filter( 'the_content', __NAMESPACE__ . '\filter_content', 12 );
