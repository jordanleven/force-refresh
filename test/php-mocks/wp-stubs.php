<?php
/**
 * WordPress class and constant stubs for unit testing.
 *
 * @package ForceRefresh
 */

require_once __DIR__ . '/wp-stub-wp-http.php';
require_once __DIR__ . '/wp-stub-wpdb.php';
require_once __DIR__ . '/wp-stub-wp-rest-server.php';
require_once __DIR__ . '/wp-stub-wp-rest-request.php';
require_once __DIR__ . '/wp-stub-wp-rest-response.php';
require_once __DIR__ . '/wp-stub-wp-cli.php';

if ( ! defined( 'WP_FORCE_REFRESH_CAPABILITY' ) ) {
    define( 'WP_FORCE_REFRESH_CAPABILITY', 'manage_options' );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
    define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
    define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! class_exists( 'WP_Error' ) ) {
    /**
     * Stub for WP_Error.
     */
    class WP_Error {

        /** @var string|int */
        private $code;

        private string $message;

        /** @var mixed */
        private $data;

        public function __construct( $code = '', string $message = '', $data = '' ) {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }

        public function get_error_code() {
            return $this->code;
        }

        public function get_error_message(): string {
            return $this->message;
        }

        public function get_error_data() {
            return $this->data;
        }
    }
}

if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $thing ): bool {
        return $thing instanceof WP_Error;
    }
}

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/wp-root/' );
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    /**
     * Stub for wp_strip_all_tags.
     *
     * @param string $text The string to clean.
     *
     * @return string
     */
    function wp_strip_all_tags( string $text ): string {
        return strip_tags( $text );
    }
}

if ( ! function_exists( 'add_action' ) ) {
    function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ): bool {
        return true;
    }
}

if ( ! defined( 'REFRESH_INTERVAL_CUSTOM_MINIMUM_IN_SECONDS' ) ) {
    define( 'REFRESH_INTERVAL_CUSTOM_MINIMUM_IN_SECONDS', 30 );
}

if ( ! defined( 'REFRESH_INTERVAL_CUSTOM_MAXIMUM_IN_SECONDS' ) ) {
    define( 'REFRESH_INTERVAL_CUSTOM_MAXIMUM_IN_SECONDS', 14400 );
}

if ( ! function_exists( 'apply_filters' ) ) {
    /**
     * Stubs for WordPress hooks that run the callbacks added with `add_filter`.
     */
    function add_filter( string $hook, callable $callback ): bool {
        $GLOBALS['wp_stub_hooks'][ $hook ][] = $callback;
        return true;
    }

    function remove_filter( string $hook, callable $callback ): bool {
        $callbacks = $GLOBALS['wp_stub_hooks'][ $hook ] ?? array();
        $GLOBALS['wp_stub_hooks'][ $hook ] = array_filter( $callbacks, fn ( $added ) => $added !== $callback );
        return true;
    }

    function __return_zero(): int {
        return 0;
    }

    function remove_all_filters( string $hook ): bool {
        unset( $GLOBALS['wp_stub_hooks'][ $hook ] );
        return true;
    }

    function apply_filters( string $hook, $value, ...$args ) {
        foreach ( $GLOBALS['wp_stub_hooks'][ $hook ] ?? array() as $callback ) {
            $value = $callback( $value, ...$args );
        }
        return $value;
    }

    function do_action( string $hook, ...$args ): void {
        foreach ( $GLOBALS['wp_stub_hooks'][ $hook ] ?? array() as $callback ) {
            $callback( ...$args );
        }
    }
}

if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data ) {
        return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $name, $fallback = false ) {
        return $GLOBALS['wp_stub_options'][ $name ] ?? $fallback;
    }
}

if ( ! function_exists( 'get_post' ) ) {
    function get_post( $post_id ): ?object {
        return in_array( $post_id, $GLOBALS['wp_stub_post_ids'] ?? array(), true ) ? (object) array( 'ID' => $post_id ) : null;
    }
}

if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( string $value ): string {
        return stripslashes( $value );
    }
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( string $str ): string {
        return trim( strip_tags( $str ) );
    }
}

if ( ! function_exists( 'wp_delete_file' ) ) {
    function wp_delete_file( string $file ): void {
        if ( file_exists( $file ) ) {
            unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
    }
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
    /**
     * Stub for wp_cache_delete that records each call, so tests can check what was deleted.
     */
    function wp_cache_delete( $key, $group = '' ): bool {
        $GLOBALS['wp_cache_delete_calls'][] = array( $key, $group );
        return true;
    }
}

if ( ! function_exists( 'maybe_serialize' ) ) {
    function maybe_serialize( $value ) {
        return is_array( $value ) ? serialize( $value ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
    }

    function maybe_unserialize( $value ) {
        return is_string( $value ) && 0 === strpos( $value, 'a:' ) ? unserialize( $value ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
    }
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
    $GLOBALS['wpdb'] = new wpdb();
}

if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
    function wp_using_ext_object_cache(): bool {
        return isset( $GLOBALS['wp_stub_object_cache'] );
    }

    function wp_load_alloptions(): array {
        return array_shift( $GLOBALS['wp_stub_object_cache'] );
    }
}

if ( ! function_exists( 'plugins_api' ) ) {
    function plugins_api( $action, $args = array() ) {
        return new WP_Error();
    }
}
