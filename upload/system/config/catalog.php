<?php
// Site
$_['site_url']           = HTTP_SERVER;

// Database
$_['db_autostart']       = true;
$_['db_engine']          = DB_DRIVER; // mysqli, pdo or pgsql
$_['db_hostname']        = DB_HOSTNAME;
$_['db_username']        = DB_USERNAME;
$_['db_password']        = DB_PASSWORD;
$_['db_database']        = DB_DATABASE;
$_['db_port']            = DB_PORT;
//$_['db_ssl_key']         = DB_SSL_KEY;
//$_['db_ssl_cert']        = DB_SSL_CERT;
//$_['db_ssl_ca']          = DB_SSL_CA;

// Session
$_['session_autostart']  = false;
$_['session_engine']     = 'db'; // db or file

// Error
$_['error_page']         = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/error.html';

// Response
// Other sites can not show the store in a frame (clickjacking). Content-Type is repeated because this list replaces the
// one in default.php. startup/csp replaces the Content-Security-Policy, so its policy has frame-ancestors too.
$_['response_header']    = [
	'Content-Type: text/html; charset=utf-8',
	"Content-Security-Policy: frame-ancestors 'self'",
	'X-Frame-Options: SAMEORIGIN',
	'X-Content-Type-Options: nosniff',
	'Referrer-Policy: strict-origin-when-cross-origin'
];

// Actions
$_['action_pre_action']  = [
	'startup/setting',
	'startup/csp',
	'startup/seo_url',
	'startup/session',
	'startup/language',
	'startup/customer',
	'startup/currency',
	'startup/tax',
	'startup/extension',
	'startup/application',
	'startup/startup',
	'startup/marketing',
	'startup/error',
	'startup/event',
	'startup/sass',
	'startup/api',
	'startup/maintenance',
	'startup/authorize'
];

// Action Events
$_['action_event']      = [
	'controller/*/before' => [
		0 => 'event/modification.controller',
		1 => 'event/language.before',
		//2 => 'event/debug.before'
	],
	'controller/*/after' => [
		0 => 'event/language.after',
		//2 => 'event/debug.after'
	],
	'model/*/before' => [
		0 => 'event/modification.model'
		//1 => 'event/debug.before'
	],
	'library/*/before' => [
		0 => 'event/modification.library',
		//2 => 'event/debug.before'
	],
	'view/*/before' => [
		0   => 'event/modification.view',
		500 => 'event/theme',
		998 => 'event/language'
	],
	'language/*/before' => [
		0 => 'event/modification.language'
	],
	'language/*/after' => [
		0 => 'startup/language.after',
		1 => 'event/translation'
	]
];
