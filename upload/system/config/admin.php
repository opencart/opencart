<?php
// Site
$_['site_url']          = HTTP_SERVER;

// Database
$_['db_autostart']      = true;
$_['db_engine']         = DB_DRIVER; // mysqli, pdo or pgsql
$_['db_hostname']       = DB_HOSTNAME;
$_['db_username']       = DB_USERNAME;
$_['db_password']       = DB_PASSWORD;
$_['db_database']       = DB_DATABASE;
$_['db_port']           = DB_PORT;
//$_['db_ssl_key']        = DB_SSL_KEY;
//$_['db_ssl_cert']       = DB_SSL_CERT;
//$_['db_ssl_ca']         = DB_SSL_CA;

// Session
// The admin does not share the session of the storefront, and its cookie is only sent to the admin directory. The path
// is encoded, as the browser sends it.
$_['session_autostart'] = false;
$_['session_engine']    = 'db'; // db or file
$_['session_name']      = 'OCADMINSESSID';
$_['session_path']      = preg_replace_callback('/[^\x21-\x7E]/', fn ($match) => rawurlencode($match[0]), (string)parse_url(HTTP_SERVER, PHP_URL_PATH)) ?: '/';

// Error
$_['error_page']        = rtrim(dirname($_SERVER['SCRIPT_NAME'], 2), '/\\') . '/error.html';

// Response
// Admin URLs carry the user_token, so admin pages are not framed by other sites and do not send a referrer to
// other origins. Content-Type is repeated because this list replaces the one in default.php.
$_['response_header']   = [
	'Content-Type: text/html; charset=utf-8',
	"Content-Security-Policy: frame-ancestors 'self'",
	'X-Frame-Options: SAMEORIGIN',
	'X-Content-Type-Options: nosniff',
	'Referrer-Policy: same-origin'
];

// Actions
$_['action_pre_action'] = [
	'startup/setting',
	'startup/csp',
	'startup/session',
	'startup/language',
	'startup/application',
	'startup/extension',
	'startup/startup',
	'startup/error',
	'startup/event',
	'startup/sass',
	'startup/login',
	'startup/authorize',
	'startup/permission'
];

// Actions
$_['action_default']     = 'common/dashboard';

// Action Events
$_['action_event']       = [
	'controller/*/before' => [
		0 => 'event/modification.controller',
		1 => 'event/language.before'
	],
	'controller/*/after' => [
		0 => 'event/language.after'
	],
	'model/*/before' => [
		0 => 'event/modification.model'
		//1 => 'event/debug.before'
	],
	//'model/*/after' => [
	//	0 => 'event/debug.after'
	//],
	'library/*/before' => [
		0 => 'event/modification.library',
		//2 => 'event/debug.before'
	],
	'view/*/before' => [
		0   => 'event/modification.view',
		999 => 'event/language'
	],
	'language/*/before' => [
		0 => 'event/modification.language'
	],
	'language/*/after' => [
		0 => 'startup/language.after'
	]
];
