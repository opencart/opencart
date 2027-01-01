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

// Session
// The admin has a session of its own, and its cookie is only sent to the admin directory. If config.php has another path
// than the browser, for example behind a proxy, the cookie is sent to the whole site, so that the login still works.
$_['session_autostart'] = true;
$_['session_admin']     = true;
$_['session_name']      = 'OCADMINSESSID';
$_['session_path']      = str_replace('%2F', '/', rawurlencode(rawurldecode((string)parse_url(HTTP_SERVER, PHP_URL_PATH))));

if (!$_['session_path'] || !isset($_SERVER['REQUEST_URI']) || strpos($_SERVER['REQUEST_URI'], $_['session_path']) !== 0) {
	$_['session_path']  = '/';
}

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