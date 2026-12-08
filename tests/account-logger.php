<?php
/**
 * Account logger: off by default, never logs credentials or query values.
 *
 * The WordPress Connect callback lands on the account page with the new
 * application password in its query string, so nothing from the query may
 * reach the PHP error log (often a web-readable wp-content/debug.log).
 *
 * @package ReactWoo_API_Manager
 */

foreach ( array(
	'wp_unslash'     => function ( $v ) { return $v; },
	'wp_parse_url'   => function ( $u, $c = -1 ) { return parse_url( $u, $c ); },
	'wp_json_encode' => function ( $v ) { return json_encode( $v ); },
) as $rw_fn => $rw_impl ) {
	if ( ! function_exists( $rw_fn ) ) {
		$GLOBALS[ 'rw_stub_' . $rw_fn ] = $rw_impl;
		eval( 'function ' . $rw_fn . '() { return call_user_func_array( $GLOBALS["rw_stub_' . $rw_fn . '"], func_get_args() ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
	}
}

require_once dirname( __DIR__ ) . '/includes/class-account-logger.php';

$rw_secret = 'abcd EFGH 1234 ijkl MNOP 5678';
$rw_uri    = '/my-account/connect/?site_url=https%3A%2F%2Fclient.example.com&user_login=admin&password=' . rawurlencode( $rw_secret ) . '&success=true';

rw_assert( false === ReactWoo_Account_Logger::enabled(), 'Account logger: off unless explicitly enabled' );

$rw_old_server_uri       = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
$_SERVER['REQUEST_URI']  = $rw_uri;
$GLOBALS['wp']           = (object) array( 'query_vars' => array( 'pagename' => 'my-account', 'password' => $rw_secret, 'user_login' => 'admin' ) );
$rw_ctx                  = ReactWoo_Account_Logger::redact( ReactWoo_Account_Logger::request_context() );
$rw_json                 = json_encode( $rw_ctx );
rw_assert( '/my-account/connect/' === $rw_ctx['uri'], 'Account logger: request context keeps only the path' );
rw_assert( array( 'site_url', 'user_login', 'password', 'success' ) === $rw_ctx['query_params'], 'Account logger: query parameter names kept for diagnosis' );
rw_assert( false === strpos( $rw_json, 'abcd' ) && false === strpos( $rw_json, '5678' ), 'Account logger: Connect callback password never in context' );
rw_assert( false === strpos( $rw_json, 'client.example.com' ), 'Account logger: query values never in context' );
rw_assert( '[redacted]' === $rw_ctx['query_vars']['password'] && '[redacted]' === $rw_ctx['query_vars']['user_login'], 'Account logger: credential query vars redacted' );
rw_assert( 'my-account' === $rw_ctx['query_vars']['pagename'], 'Account logger: harmless query vars kept' );

$rw_nested = ReactWoo_Account_Logger::redact( array( 'target' => 'https://x.example/a?password=zzz', 'deep' => array( 'App_Password' => 'zzz', 'licence_key' => 'zzz', 'order' => 7 ) ) );
rw_assert( false === strpos( json_encode( $rw_nested ), 'zzz' ), 'Account logger: nested secrets and URL queries redacted' );
rw_assert( 7 === $rw_nested['deep']['order'], 'Account logger: non-sensitive values preserved' );

$rw_log_file = tempnam( sys_get_temp_dir(), 'rwlog' );
$rw_old_log  = ini_set( 'error_log', $rw_log_file );
ReactWoo_Account_Logger::log( 'account template_redirect', ReactWoo_Account_Logger::request_context() );
ini_set( 'error_log', (string) $rw_old_log );
rw_assert( '' === (string) file_get_contents( $rw_log_file ), 'Account logger: nothing written to the PHP error log by default' );
unlink( $rw_log_file );

$rw_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-account-logger.php' );
rw_assert( false !== strpos( $rw_src, "REACTWOO_API_MANAGER_ACCOUNT_DEBUG_ERROR_LOG' ) && REACTWOO_API_MANAGER_ACCOUNT_DEBUG_ERROR_LOG" ), 'Account logger: PHP error log only behind its own constant' );
rw_assert( false === strpos( $rw_src, "get_option( self::OPTION_ENABLED, true )" ) && false === strpos( $rw_src, "'WP_DEBUG' ) && WP_DEBUG ) {\n\t\t\treturn true;" ), 'Account logger: WP_DEBUG and a missing option no longer enable it' );

if ( null === $rw_old_server_uri ) {
	unset( $_SERVER['REQUEST_URI'] );
} else {
	$_SERVER['REQUEST_URI'] = $rw_old_server_uri;
}
unset( $GLOBALS['wp'] );
