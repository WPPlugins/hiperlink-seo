<?php
/** Import module, WP-CLI: wp hiperlink-seo import --from=yoast|rank-math [--dry-run] [--overwrite] [--only=settings|terms|posts|redirects]. */

namespace Hiperlink\SEO\Import;

defined( 'ABSPATH' ) || exit;

\WP_CLI::add_command(
    'hiperlink-seo import',
    /**
     * Copies Yoast SEO or Rank Math data into Hiperlink SEO. Their data is not changed.
     *
     * ## OPTIONS
     *
     * --from=<source>
     * : yoast or rank-math.
     *
     * [--dry-run]
     * : Count what would be written, write nothing.
     *
     * [--overwrite]
     * : Overwrite values and settings already saved in Hiperlink SEO.
     *
     * [--only=<part>]
     * : settings, terms, posts or redirects (Rank Math's, while the Redirects module is on).
     */
    static function ( $args, $assoc ) {
        $source = (string) ( $assoc['from'] ?? '' );
        if ( ! isset( sources()[ $source ] ) ) {
            \WP_CLI::error( '--from must be yoast or rank-math.' );
        }
        $dry       = ! empty( $assoc['dry-run'] );
        $overwrite = ! empty( $assoc['overwrite'] );
        $only      = (string) ( $assoc['only'] ?? '' );
        $unknown   = array();
        if ( '' === $only || 'settings' === $only ) {
            $written = import_settings( $source, $overwrite, $dry );
            $from    = settings_from( $source );
            $unknown = array_merge( $unknown, $from['unknown'] );
            \WP_CLI::log( 'Settings: ' . ( $written ? implode( ', ', $written ) : 'kept (already saved; use --overwrite)' ) );
            foreach ( $from['notes'] as $note ) {
                \WP_CLI::log( 'Not carried over: ' . $note );
            }
        }
        if ( '' === $only || 'terms' === $only ) {
            list( $done, $written, $found ) = import_terms( $source, $overwrite, $dry );
            $unknown                        = array_merge( $unknown, $found );
            \WP_CLI::log( sprintf( 'Terms: %d read, %d values %s.', $done, $written, $dry ? 'would be written' : 'written' ) );
        }
        if ( '' === $only || 'posts' === $only ) {
            $offset = 0;
            $posts  = 0;
            $values = 0;
            do {
                list( $count, $written, $found, $offset ) = import_posts( $source, $offset, $overwrite, $dry );
                $posts                                   += $count;
                $values                                  += $written;
                $unknown                                  = array_merge( $unknown, $found );
            } while ( $offset );
            \WP_CLI::log( sprintf( 'Posts: %d read, %d values %s.', $posts, $values, $dry ? 'would be written' : 'written' ) );
        }
        // Rank Math's redirects, so they keep working once Rank Math is off (the Redirects tab offers the same import).
        if ( 'rank-math' === $source && ( '' === $only || 'redirects' === $only ) && \Hiperlink\SEO\module_enabled( 'redirects' ) ) {
            require_once dirname( __DIR__, 2 ) . '/redirects/includes/io.php';
            global $wpdb;
            if ( ! \Hiperlink\SEO\Redirects\table_exists( \Hiperlink\SEO\Redirects\rank_math_table() ) ) {
                \WP_CLI::log( 'Redirects: Rank Math has none.' );
            } elseif ( $dry ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the other plugin's table, counted once on the command line.
                $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', \Hiperlink\SEO\Redirects\rank_math_table() ) );
                \WP_CLI::log( sprintf( 'Redirects: %d in Rank Math would be imported.', $count ) );
            } else {
                list( $done, $skipped ) = \Hiperlink\SEO\Redirects\import_rank_math( true );
                \WP_CLI::log( sprintf( 'Redirects: %d imported, %d skipped.', $done, $skipped ) );
            }
        }
        $unknown = array_values( array_unique( $unknown ) );
        if ( $unknown ) {
            \WP_CLI::warning( 'Variables left out: ' . implode( ', ', $unknown ) );
        }
        \WP_CLI::success( $dry ? 'Dry run, nothing written.' : 'Import done.' );
    }
);
