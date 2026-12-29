<?php
/**
 * Our class responsible for changing options that several requests can change at once.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

/**
 * Class for changing part of an option without losing what another request changes in it.
 *
 * WordPress' update_option replaces whatever is stored. This only replaces the value that the change
 * was based on, and starts over when another request was first. It needs no database lock, which some
 * hosts don't allow.
 */
class Atomic_Option_Service {

    /**
     * How often to try saving. Each failed attempt means that another request did save its change.
     */
    const MAX_ATTEMPTS = 50;

    /**
     * How many database errors to allow, since one can be a conflict that is gone the next time.
     */
    const MAX_ERRORS = 3;

    /**
     * How often to try getting the new value into a persistent object cache.
     */
    const MAX_CACHE_ATTEMPTS = 5;

    /**
     * Change an option, based on the value that is stored now.
     *
     * @param string   $option The option name.
     * @param callable $change Gets the stored value, or null when there is none, and returns the new
     *                         one. It can be called more than once.
     *
     * @return bool True when the new value is stored.
     */
    public static function update( string $option, callable $change ): bool {
        $is_saved = false;
        $errors   = 0;

        for ( $attempt = 0; $attempt < self::MAX_ATTEMPTS && $errors < self::MAX_ERRORS && ! $is_saved; $attempt++ ) {
            if ( $attempt > 0 ) {
                // Keep requests that started together from colliding again.
                usleep( random_int( 1000, 10000 ) );
            }

            // Within a transaction, only a locking read sees what other requests saved since it started.
            $stored = self::get_stored( $option, $attempt > 0 );
            $value  = (string) maybe_serialize( $change( maybe_unserialize( $stored ) ) );
            $rows   = $stored === $value ? 1 : self::replace( $option, $stored, $value );

            $errors  += false === $rows ? 1 : 0;
            $is_saved = $rows > 0;
        }

        self::refresh_cache( $option );

        return $is_saved;
    }

    /**
     * Get an option from the database, because an object cache can be behind.
     *
     * @param string $option The option name.
     *
     * @return mixed The value, or null when there is none.
     */
    public static function get( string $option ) {
        return maybe_unserialize( self::get_stored( $option ) );
    }

    /**
     * Make WordPress read options from the database the next time they're used.
     *
     * @param string[] $options The option names.
     *
     * @return void
     */
    public static function clear_cache( array $options ): void {
        foreach ( array_merge( $options, array( 'alloptions', 'notoptions' ) ) as $key ) {
            wp_cache_delete( $key, 'options' );
        }
    }

    /**
     * Make every request get the stored value of an option.
     *
     * With a persistent object cache, a request that read the options before the change can still add
     * its old copy to an empty cache. WordPress never replaces a copy that is there, so this leaves
     * the new one.
     *
     * @param string $option The option name.
     *
     * @return void
     */
    private static function refresh_cache( string $option ): void {
        self::clear_cache( array( $option ) );

        if ( ! wp_using_ext_object_cache() ) {
            return;
        }

        for ( $attempt = 0; $attempt < self::MAX_CACHE_ATTEMPTS; $attempt++ ) {
            get_option( $option );

            // Another request can have been first, so check what is really in the cache.
            $all_options = wp_load_alloptions( true );
            $cached      = $all_options[ $option ] ?? wp_cache_get( $option, 'options', true );

            if ( self::get_stored( $option ) === $cached ) {
                return;
            }

            self::clear_cache( array( $option ) );
        }
    }

    /**
     * Get the text that is stored for an option.
     *
     * @param string $option    The option name.
     * @param bool   $is_locked Whether to keep others from changing it, when this is in a transaction.
     *
     * @return string|null Null when the option doesn't exist.
     */
    private static function get_stored( string $option, bool $is_locked = false ): ?string {
        global $wpdb;

        $query = $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $option );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
        $row = $wpdb->get_row( $is_locked ? $query . ' FOR UPDATE' : $query );

        return $row ? (string) $row->option_value : null;
    }

    /**
     * Store a new text for an option, unless another request changed it.
     *
     * @param string      $option The option name.
     * @param string|null $stored The text that must still be stored, or null when the option must not exist.
     * @param string      $value  The new text.
     *
     * @return int|bool The number of changed rows, which is 0 when another request was first, or false on an error.
     */
    private static function replace( string $option, ?string $stored, string $value ) {
        global $wpdb;

        // add_option can't be used for a new option, since it overwrites one that was just added.
        $query = null === $stored
            ? $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", $option, $value )
            : $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $option, $stored );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
        return $wpdb->query( $query );
    }
}
