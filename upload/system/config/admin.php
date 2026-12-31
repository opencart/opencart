<?php
// Site
$_['site_url']          = HTTP_SERVER;
$_['site_ssl']          = HTTPS_SERVER;

// Database
$_['db_autostart']      = true;
$_['db_engine']         = DB_DRIVER; // mpdo, mysqli or pgsql
$_['db_hostname']       = DB_HOSTNAME;
$_['db_username']       = DB_USERNAME;
$_['db_password']       = DB_PASSWORD;
$_['db_database']       = DB_DATABASE;
$_['db_port']           = DB_PORT;
$_['db_ssl_ca']         = defined('DB_SSL_CA') ? DB_SSL_CA : '';
$_['db_ssl_cert']       = defined('DB_SSL_CERT') ? DB_SSL_CERT : '';
$_['db_ssl_key']        = defined('DB_SSL_KEY') ? DB_SSL_KEY : '';

// Session
$_['session_autostart'] = true;

// Template
$_['template_cache']    = true;

// Response
// Admin URLs carry the user_token, so admin pages are not framed by other sites and do not send a referrer to
// other origins. Content-Type is repeated because this list replaces the one in default.php.
$_['response_header']   = array(
	'Content-Type: text/html; charset=utf-8',
	"Content-Security-Policy: frame-ancestors 'self'",
	'X-Frame-Options: SAMEORIGIN',
	'X-Content-Type-Options: nosniff',
	'Referrer-Policy: same-origin'
);

// Actions
$_['action_pre_action'] = array(
	'startup/startup',
	'startup/csp',
	'startup/error',
	'startup/event',
	'startup/sass',
	'startup/login',
	'startup/permission'
);

// Actions
$_['action_default'] = 'common/dashboard';

// Action Events
$_['action_event'] = array(
	'controller/*/before' => array(
		'event/language/before'
	),
	'controller/*/after' => array(
		'event/language/after'
	),
	'view/*/before' => array(
		999  => 'event/language',
		1000 => 'event/theme'
	)
);