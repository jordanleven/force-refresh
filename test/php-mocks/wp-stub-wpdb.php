<?php
/**
 * Stub for the global $wpdb object used in unit tests.
 *
 * @package ForceRefresh
 */

if ( ! class_exists( 'wpdb' ) ) {
    /**
     * Minimal stub for wpdb.
     */
    class wpdb {

        /**
         * The postmeta table name.
         *
         * @var string
         */
        public string $postmeta = 'wp_postmeta';

        /**
         * The options table name.
         *
         * @var string
         */
        public string $options = 'wp_options';

        /**
         * Called before each change of an option, to simulate another request that is first.
         *
         * @var callable|null
         */
        public $before_option_change = null;

        /**
         * Constructor — accepts optional credentials so callers match the real wpdb signature.
         *
         * @param string $dbuser     Unused in stub.
         * @param string $dbpassword Unused in stub.
         * @param string $dbname     Unused in stub.
         * @param string $dbhost     Unused in stub.
         */
        public function __construct( // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
            string $dbuser = '',
            string $dbpassword = '',
            string $dbname = '',
            string $dbhost = ''
        ) {}

        /**
         * Rows returned by the next get_results() call.
         *
         * @var array
         */
        private array $next_results = array();

        /**
         * Value returned by the next get_var() call.
         *
         * @var string|null
         */
        private ?string $next_var = null;

        /**
         * Arguments passed to the last delete() call.
         *
         * @var array|null
         */
        public ?array $last_delete_args = null;

        /**
         * Arguments passed to the last prepare() call.
         *
         * @var array|null
         */
        public ?array $last_prepare_args = null;

        /**
         * Set the rows that get_results() will return on the next call.
         *
         * @param array $rows The rows to return.
         *
         * @return void
         */
        public function set_next_results( array $rows ): void {
            $this->next_results = $rows;
        }

        /**
         * Set the value that get_var() will return on the next call.
         *
         * @param string|null $value The value to return.
         *
         * @return void
         */
        public function set_next_var( ?string $value ): void {
            $this->next_var = $value;
        }

        /**
         * Stub for wpdb::prepare().
         *
         * @param string $query  The query template.
         * @param mixed  ...$args The values to substitute.
         *
         * @return string The query (unmodified in this stub).
         */
        public function prepare( string $query, ...$args ): string {
            $this->last_prepare_args = array_merge( array( $query ), $args );
            return $query;
        }

        /**
         * Stub for wpdb::get_results().
         *
         * @param string $query Unused in this stub.
         *
         * @return array The pre-set rows.
         */
        public function get_results( string $query ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
            return $this->next_results;
        }

        /**
         * Stub for wpdb::get_var().
         *
         * @param string $query Unused in this stub.
         *
         * @return string|null The pre-set value.
         */
        public function get_var( string $query ): ?string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
            return $this->next_var;
        }

        /**
         * Stub for wpdb::get_row() that reads an option.
         *
         * The mocked option functions of the services stand in for the options table.
         *
         * @param string $query Unused in this stub, since it follows prepare().
         *
         * @return object|null The row, or null when the option doesn't exist.
         */
        public function get_row( string $query ): ?object { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
            $value = \JordanLeven\Plugins\ForceRefresh\Services\get_option( $this->last_prepare_args[1] );

            return null === $value || false === $value ? null : (object) array( 'option_value' => maybe_serialize( $value ) );
        }

        /**
         * Stub for wpdb::query() that adds an option, or changes it when the expected value is still stored.
         *
         * @param string $query The query.
         *
         * @return int|bool The number of changed rows, or false when it can't be saved.
         */
        public function query( string $query ) {
            $is_insert = 0 === strpos( $query, 'INSERT IGNORE' );
            $args      = $this->last_prepare_args;

            list( $name, $value, $expected ) = $is_insert ? array( $args[1], $args[2], null ) : array( $args[2], $args[1], $args[3] );

            if ( $this->before_option_change ) {
                ( $this->before_option_change )();
            }

            $row = $this->get_row( $this->prepare( 'SELECT', $name ) );
            if ( ( $row ? (string) $row->option_value : null ) !== $expected ) {
                return 0;
            }

            return \JordanLeven\Plugins\ForceRefresh\Services\update_option( $name, maybe_unserialize( $value ) ) ? 1 : false;
        }

        /**
         * Stub for wpdb::delete().
         *
         * @param string $table  The table name.
         * @param array  $where  The WHERE clause conditions.
         *
         * @return void
         */
        public function delete( string $table, array $where ): void {
            $this->last_delete_args = array( $table, $where );
        }
    }
}
