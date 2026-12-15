<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

// Request data what is coming by AJAX and another ways is sanitizing here
class WOOF_REQUEST {

	public static function set( $key, $value ) {
		$_REQUEST[ $key ] = self::sanitize( $value );
	}

	public static function push( $key, $value, $key2 = null ) {
		if ( $key2 ) {
			$_REQUEST[ $key ][ $key2 ] = self::sanitize( $value );
		} else {
			$_REQUEST[ $key ][] = self::sanitize( $value );
		}
	}

	public static function get( $key = null, $key2 = null ) {

		if ( ! $key ) {
			return self::sanitize( $_REQUEST );
		}

		if ( $key2 ) {
			if ( self::isset( $key ) ) {
				// Objects never come from HTTP input, only from set(); unslashing would modify them in place
				if ( isset( $_REQUEST[ $key ][ $key2 ] ) && is_object( $_REQUEST[ $key ][ $key2 ] ) ) {
					return $_REQUEST[ $key ][ $key2 ];// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- an object the plugin stored itself with set(), HTTP input is never an object
				}
				return isset( $_REQUEST[ $key ][ $key2 ] ) ? self::sanitize( wp_unslash( $_REQUEST[ $key ][ $key2 ] ) ) : '';// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		if ( self::isset( $key ) ) {
			// Objects never come from HTTP input, only from set(); unslashing would strip the escaping from a stored WP_Query SQL
			if ( is_object( $_REQUEST[ $key ] ) ) {
				return $_REQUEST[ $key ];// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- an object the plugin stored itself with set(), HTTP input is never an object
			}
			return self::sanitize( wp_unslash( $_REQUEST[ $key ] ) );// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		return null;
	}

	public static function del( $key ) {
		if ( self::isset( $key ) ) {
			unset( $_REQUEST[ $key ] );
		}
	}

	public static function isset( $key ) {
		return isset( $_REQUEST[ $key ] );
	}

	private static function sanitize( $value ) {
		return WOOF_HELPER::sanitize_array( $value );
	}
}
