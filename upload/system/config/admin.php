<?php
// Site
$_['site_url']          = HTTP_SERVER;

// Database
$_['db_autostart']      = true;
$_['db_option']         = [
	'engine'   => DB_DRIVER, // mysqli, pdo or pgsql
	'hostname' => DB_HOSTNAME,
	'username' => DB_USERNAME,
	'password' => DB_PASSWORD,
	'database' => DB_DATABASE,
	'port'     => DB_PORT,
	'ssl_key'  => DB_SSL_KEY,
	'ssl_cert' => DB_SSL_CERT,
	'ssl_ca'   => DB_SSL_CA
];

// Session
$_['session_autostart'] = false;
$_['session_engine']    = 'db'; // db or file

// Error
$_['error_display']     = true;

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
	'startup/session',
	'startup/language',
	'startup/application',
	'startup/extension',
	'startup/startup',
	'startup/error',
	'startup/event',
	'startup/cli',
	'startup/task',
	'startup/login',
	'startup/authorize',
	'startup/permission'
];

// Actions
$_['action_default']     = 'common/dashboard';

// Action Events
$_['action_event']       = [
	'controller/*/before' => [
		0 => 'event/language.before'
	],
	'controller/*/after' => [
		0 => 'event/language.after'
	],
	//'model/*/before' => [
	//  0 => 'event/debug.before'
	//],
	//'model/*/after' => [
	//	0 => 'event/debug.after'
	//],
	'view/*/before' => [
		999 => 'event/language.template'
	],
	'language/*/after' => [
		0 => 'startup/language.after'
	]
];
