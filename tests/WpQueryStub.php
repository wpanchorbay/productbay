<?php
/**
 * Minimal global WP_Query stand-in for the unit suite.
 *
 * @package WpabProductBay
 */

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		/** Called by query() with this instance, to inspect what runs during the query. */
		public static $on_query = null;

		public $args = array();

		public function __construct( $args = array() ) {
			$this->args = $args;
		}

		public function query( $args ) {
			$this->args = $args;
			if ( self::$on_query ) {
				( self::$on_query )( $this );
			}
			return array();
		}

		public function have_posts() {
			return false;
		}
	}
}
