<?php
/**
 * Internal links module: link suggestions, worked out on this site only. Candidates are published posts of the same
 * language (Polylang), not the post itself and not already linked from it. A candidate scores when its focus keyword
 * (Rank Math or Yoast SEO) or its title appears in the text, and for title words the text uses often. Runs only when
 * the editor asks (REST) or the classic editor's box is drawn, over at most 400 candidates.
 */

namespace Hiperlink\SEO\InternalLinks;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/includes/indexable.php';

const CANDIDATES = 400;
const SUGGEST    = 10;

/** Words too common to say anything about a topic, in English and Croatian. */
function stopwords() {
    static $words = null;
    if ( null === $words ) {
        $list  = 'a about after all also an and any are as at be because been but by can could do does for from had has have how if in into is it its just more most my no not of on or other our out over so some such than that the their them then there these they this to up us was we were what when where which while who why will with you your bi bio bila bilo biti da do ga gdje i ih ili iz ja je jer još kad kako kao koja koje koji kojih koju li mi na nad nakon ne nego neki nema niti no o od oko on ona one oni ono ova ove ovaj ovo pa po pod prema pri sa se si sve svi svoj svoje što ta taj te ti to tu u uz vam vas već za zbog';
        $words = array_fill_keys( explode( ' ', apply_filters( 'hiperlink_seo_stopwords', $list ) ), true );
    }
    return $words;
}

function lower( $text ) {
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
}

/** Plain text of HTML content, lower case, with single spaces. */
function plain( $html ) {
    return trim( preg_replace( '/\s+/u', ' ', lower( html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) ) );
}

/**
 * A light stem: the first 6 letters of a longer word, so inflected forms meet (stranice and stranica, poveznice and
 * poveznica, website and websites). Crude, but the same for every language and cheap.
 */
function stem( $word ) {
    return function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 6, 'UTF-8' ) : substr( $word, 0, 6 );
}

/** Words of at least 3 letters that are not stop words, lower case and in the form they are written. */
function words( $text ) {
    $out = array();
    foreach ( preg_split( '/[^\p{L}\p{N}]+/u', lower( $text ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
        if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $word, 'UTF-8' ) : strlen( $word ) ) >= 3 && ! isset( stopwords()[ $word ] ) && ! is_numeric( $word ) ) {
            $out[] = $word;
        }
    }
    return $out;
}

/** Stems of the words of a text with how often each occurs, most frequent first. */
function terms( $text ) {
    $count = array();
    foreach ( words( $text ) as $word ) {
        $count[ stem( $word ) ] = ( $count[ stem( $word ) ] ?? 0 ) + 1;
    }
    arsort( $count );
    return $count;
}

/** The text as stems separated by single spaces, to find two-word phrases in any inflection. */
function stem_text( $text ) {
    return ' ' . implode( ' ', array_map( __NAMESPACE__ . '\stem', words( $text ) ) ) . ' ';
}

/** Whether a phrase occurs in text as whole words. */
function contains( $text, $phrase ) {
    return '' !== $phrase && 1 === preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/u', $text );
}

/** The focus keyword set in Rank Math (the first one) or Yoast SEO, lower case, or ''. */
function focus_keyword( $id ) {
    $rank = (string) get_post_meta( $id, 'rank_math_focus_keyword', true );
    $kw   = '' !== $rank ? strtok( $rank, ',' ) : (string) get_post_meta( $id, '_yoast_wpseo_focuskw', true );
    return trim( lower( $kw ) );
}

/** Words of a candidate's title and slug (the slug usually names the topic when the title is a headline). */
function topic_words( $title, $slug = '' ) {
    return array_keys( terms( $title . ' ' . str_replace( '-', ' ', (string) $slug ) ) );
}

/**
 * Two-word phrases of a title or slug without stop words, such as "internal links" or "web vitals": stemmed form
 * (for matching) => the words as written (shown as the suggested anchor).
 */
function phrases( $text ) {
    $words = words( $text );
    $found = array();
    for ( $i = 0; $i + 1 < count( $words ); $i++ ) {
        $found[ stem( $words[ $i ] ) . ' ' . stem( $words[ $i + 1 ] ) ] = $words[ $i ] . ' ' . $words[ $i + 1 ];
    }
    return $found;
}

/** Phrases of a candidate's title and slug together. */
function topic_phrases( $title, $slug = '' ) {
    return phrases( $title ) + phrases( str_replace( '-', ' ', (string) $slug ) );
}

/**
 * Scores one candidate against the text: array( score, anchor, reason ). The focus keyword in the text counts most
 * (10), then the whole title (6), then two-word phrases of the title or slug in any inflection (up to 4 each by
 * rarity, at most 8), then shared words weighted by how rare they are among the candidates ($rarity: stem => 0..1; a
 * word in most titles adds almost nothing), each counted at most 3 times. $stems is stem_text() of the text.
 */
function score( $text, array $terms, $title, $keyword, array $rarity = array(), $slug = '', $stems = null ) {
    $stems = null === $stems ? stem_text( $text ) : $stems;
    $score  = 0.0;
    $anchor = '';
    $reason = '';
    if ( '' !== $keyword && ( function_exists( 'mb_strlen' ) ? mb_strlen( $keyword, 'UTF-8' ) : strlen( $keyword ) ) >= 3 && contains( $text, $keyword ) ) {
        $score += 10;
        $anchor = $keyword;
        $reason = 'keyword';
    }
    $title_lower = lower( $title );
    if ( '' !== $title_lower && contains( $text, $title_lower ) ) {
        $score += 6;
        if ( '' === $anchor ) {
            $anchor = $title_lower;
            $reason = 'title';
        }
    }
    $phrase_score = 0;
    foreach ( topic_phrases( $title, $slug ) as $stemmed => $phrase ) {
        if ( $phrase_score < 8 && false !== strpos( $stems, ' ' . $stemmed . ' ' ) ) {
            $phrase_score += 4 * ( $rarity[ 'p:' . $stemmed ] ?? 1.0 );
            if ( '' === $anchor ) {
                $anchor = $phrase;
                $reason = 'phrase';
            }
        }
    }
    $score += $phrase_score;
    $shared = 0.0;
    foreach ( topic_words( $title, $slug ) as $word ) {
        if ( isset( $terms[ $word ] ) ) {
            $shared += min( 3, $terms[ $word ] ) * ( $rarity[ $word ] ?? 1.0 );
        }
    }
    $score += $shared;
    if ( '' === $reason && $shared >= 1 ) {
        $reason = 'words';
    }
    return array( round( $score, 1 ), $anchor, $reason );
}

/** Rarity of each title and slug word (and two-word phrase, as p:<phrase>) among the candidates: 1 for one title, near 0 for all. */
function rarity( array $candidates ) {
    $df = array();
    foreach ( $candidates as $candidate ) {
        foreach ( topic_words( $candidate->post_title, $candidate->post_name ) as $word ) {
            $df[ $word ] = ( $df[ $word ] ?? 0 ) + 1;
        }
        foreach ( array_keys( topic_phrases( $candidate->post_title, $candidate->post_name ) ) as $stemmed ) {
            $df[ 'p:' . $stemmed ] = ( $df[ 'p:' . $stemmed ] ?? 0 ) + 1;
        }
    }
    $n    = max( 2, count( $candidates ) );
    $rare = array();
    foreach ( $df as $word => $count ) {
        $rare[ $word ] = max( 0.0, log( $n / $count ) / log( $n ) );
    }
    return $rare;
}

/** Posts the given post links to already (from the link index). */
function linked_ids( $post_id ) {
    global $wpdb;
    if ( ! function_exists( '\Hiperlink\SEO\Links\installed' ) || ! \Hiperlink\SEO\Links\installed() ) {
        return array();
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
    return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT target_id FROM %i WHERE source_id = %d AND target_id > 0', \Hiperlink\SEO\Links\table(), (int) $post_id ) ) );
}

/**
 * Suggestions for a post, best first: rows with id, title, url, anchor, reason and score. $title and $content are
 * the text being edited (unsaved); empty means the saved post.
 */
function suggestions( $post_id, $title = '', $content = '' ) {
    $post = get_post( $post_id );
    if ( ! $post ) {
        return array();
    }
    $title   = '' !== $title ? $title : $post->post_title;
    $content = '' !== $content ? $content : $post->post_content;
    $text    = plain( $title . ' ' . $content );
    $terms   = array_slice( terms( $text ), 0, 40, true );
    $stems   = stem_text( $text );
    $exclude = array_merge( array( (int) $post_id ), linked_ids( $post_id ) );
    // Links already in the text being edited count too.
    foreach ( \Hiperlink\SEO\Links\parse( $content, (string) get_permalink( $post ) ) as $link ) {
        $id = \Hiperlink\SEO\Links\is_internal( $link[0] ) ? url_to_postid( $link[0] ) : 0;
        if ( $id ) {
            $exclude[] = (int) $id;
        }
    }
    $args = array(
        'post_type'        => \Hiperlink\SEO\Links\post_types(),
        'post_status'      => 'publish',
        'numberposts'      => CANDIDATES + count( $exclude ),
        'orderby'          => 'date',
        'order'            => 'DESC',
        'suppress_filters' => false,
        'has_password'     => false,
    );
    if ( function_exists( 'pll_get_post_language' ) ) {
        $args['lang'] = (string) pll_get_post_language( $post_id );
    }
    $found      = array();
    $candidates = get_posts( $args );
    $rarity     = rarity( $candidates );
    foreach ( $candidates as $candidate ) {
        // The post itself and posts it already links to are skipped here rather than with post__not_in.
        if ( in_array( (int) $candidate->ID, $exclude, true ) ) {
            continue;
        }
        list( $score, $anchor, $reason ) = score( $text, $terms, $candidate->post_title, focus_keyword( $candidate->ID ), $rarity, $candidate->post_name, $stems );
        // Indexability is read only for posts that scored: with Yoast SEO it is not a cheap check.
        if ( $score >= 3 && '' !== $reason && '' === \Hiperlink\SEO\object_problem( 'post', $candidate->ID ) ) {
            $found[] = array(
                'id'     => (int) $candidate->ID,
                'title'  => html_entity_decode( get_the_title( $candidate ), ENT_QUOTES, 'UTF-8' ),
                'url'    => (string) get_permalink( $candidate ),
                'anchor' => $anchor,
                'reason' => $reason,
                'score'  => $score,
            );
        }
    }
    usort(
        $found,
        static function ( $a, $b ) {
            return $b['score'] <=> $a['score'] ?: $b['id'] <=> $a['id'];
        }
    );
    return array_slice( $found, 0, SUGGEST );
}

/* REST: POST /wp-json/hiperlink-seo/v1/link-suggestions/<id> with the title and content being edited. */

function register_routes() {
    // Only the editor uses this route, so visitors' /wp-json/ does not list it (the permission is still checked below).
    if ( ! is_user_logged_in() ) {
        return;
    }
    register_rest_route(
        'hiperlink-seo/v1',
        '/link-suggestions/(?P<id>\d+)',
        array(
            'methods'             => array( 'GET', 'POST' ),
            'permission_callback' => static function ( $request ) {
                return current_user_can( 'edit_post', (int) $request['id'] );
            },
            'args'                => array(
                'title'   => array( 'type' => 'string', 'default' => '' ),
                'content' => array( 'type' => 'string', 'default' => '' ),
            ),
            'callback'            => static function ( $request ) {
                $content = (string) $request['content'];
                // A very long post is read up to 200 KB, so one request stays small.
                return rest_ensure_response( suggestions( (int) $request['id'], sanitize_text_field( (string) $request['title'] ), substr( $content, 0, 204800 ) ) );
            },
        )
    );
}
