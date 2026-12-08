<?php
/**
 * Account diagnostics logger.
 *
 * @package ReactWoo_API_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ReactWoo_Account_Logger {

	const OPTION_ENABLED = 'reactwoo_api_manager_account_debug';

	/** Context keys whose values are never logged (matched case-insensitively, anywhere in the key). */
	const SENSITIVE_KEYS = array( 'pass', 'pwd', 'secret', 'token', 'key', 'state', 'auth', 'nonce', 'signature', 'code', 'cookie', 'session', 'user_login', 'email' );

	/**
	 * Whether account debug logging is enabled.
	 *
	 * Off unless switched on: define REACTWOO_API_MANAGER_ACCOUNT_DEBUG, or set
	 * the reactwoo_api_manager_account_debug option. WP_DEBUG alone does not
	 * enable it (staging sites run with WP_DEBUG on).
	 *
	 * @return bool
	 */
	public static function enabled() {
		if ( defined( 'REACTWOO_API_MANAGER_ACCOUNT_DEBUG' ) ) {
			return (bool) REACTWOO_API_MANAGER_ACCOUNT_DEBUG;
		}
		return (bool) get_option( self::OPTION_ENABLED, false );
	}

	/**
	 * Replace the values of credential-like keys, recursively.
	 *
	 * @param mixed $value Context value.
	 * @return mixed
	 */
	public static function redact( $value ) {
		if ( ! is_array( $value ) ) {
			return is_string( $value ) ? self::redact_string( $value ) : $value;
		}
		$out = array();
		foreach ( $value as $key => $item ) {
			$out[ $key ] = self::is_sensitive_key( (string) $key ) ? '[redacted]' : self::redact( $item );
		}
		return $out;
	}

	/**
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_sensitive_key( $key ) {
		$key = strtolower( $key );
		foreach ( self::SENSITIVE_KEYS as $needle ) {
			if ( false !== strpos( $key, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Strip query strings from anything that looks like a URL or path.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function redact_string( $value ) {
		return (string) preg_replace( '/\?[^\s"\'|]*/', '?[query removed]', $value );
	}

	/**
	 * Write a structured log line.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public static function log( $message, $context = array() ) {
		if ( ! self::enabled() ) {
			return;
		}

		$context = self::redact( (array) $context );
		$line    = '[ReactWoo API Manager] ' . $message;
		if ( ! empty( $context ) ) {
			$encoded = wp_json_encode( $context );
			if ( is_string( $encoded ) ) {
				$line .= ' | ' . $encoded;
			}
		}

		// The PHP error log is often debug.log in wp-content, readable from the
		// web on badly configured sites. Write there only when a developer asks.
		if ( defined( 'REACTWOO_API_MANAGER_ACCOUNT_DEBUG_ERROR_LOG' ) && REACTWOO_API_MANAGER_ACCOUNT_DEBUG_ERROR_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( $line );
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info(
				$message . ( empty( $context ) ? '' : ' ' . wp_json_encode( $context ) ),
				array( 'source' => 'reactwoo-api-manager-account' )
			);
		}
	}

	/**
	 * Snapshot of the current account request for diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	public static function request_context() {
		global $wp;

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the path and parameter names are kept below.
		$query_vars  = ( isset( $wp->query_vars ) && is_array( $wp->query_vars ) ) ? $wp->query_vars : array();
		$path        = (string) strtok( (string) $request_uri, '?' );
		$query       = (string) wp_parse_url( (string) $request_uri, PHP_URL_QUERY );
		$params      = array();
		if ( '' !== $query ) {
			parse_str( $query, $parsed );
			$params = array_keys( (array) $parsed );
		}

		return array(
			// Path and parameter names only: query values can hold credentials
			// (the Connect callback carries an application password).
			'uri'            => $path,
			'query_params'   => $params,
			'user_id'        => get_current_user_id(),
			'is_account'     => function_exists( 'is_account_page' ) ? (bool) is_account_page() : null,
			'is_endpoint'    => function_exists( 'is_wc_endpoint_url' ) ? (bool) is_wc_endpoint_url() : null,
			'query_vars'     => $query_vars,
			'rewrites_ready' => function_exists( 'reactwoo_api_manager_rewrites_ready' ) ? reactwoo_api_manager_rewrites_ready() : null,
			'rewrite_ver'    => get_option( 'reactwoo_api_manager_rewrite_version', '' ),
			'plugin_ver'     => defined( 'REACTWOO_API_MANAGER_VERSION' ) ? REACTWOO_API_MANAGER_VERSION : '',
		);
	}
}
