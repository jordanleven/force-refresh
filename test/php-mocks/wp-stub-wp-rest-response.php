<?php
/**
 * Stub for the WordPress WP_REST_Response class.
 *
 * @package ForceRefresh
 */

if ( ! class_exists( 'WP_REST_Response' ) ) {
    /**
     * Stub for WP_REST_Response.
     */
    class WP_REST_Response {

        /**
         * The response data.
         *
         * @var mixed
         */
        private $data;

        /**
         * The HTTP status code.
         *
         * @var int
         */
        private int $status;

        /**
         * The response headers.
         *
         * @var array
         */
        private array $headers = array();

        /**
         * Constructor.
         *
         * @param mixed $data   The response data.
         * @param int   $status The HTTP status code.
         */
        public function __construct( $data = null, int $status = 200 ) {
            $this->data   = $data;
            $this->status = $status;
        }

        /**
         * Get the response data.
         *
         * @return mixed
         */
        public function get_data() {
            return $this->data;
        }

        /**
         * Get the HTTP status code.
         *
         * @return int
         */
        public function get_status(): int {
            return $this->status;
        }

        /**
         * Set a response header.
         *
         * @param string $key   The header name.
         * @param string $value The header value.
         *
         * @return void
         */
        public function header( string $key, string $value ): void {
            $this->headers[ $key ] = $value;
        }

        /**
         * Get the response headers.
         *
         * @return array
         */
        public function get_headers(): array {
            return $this->headers;
        }
    }
}
