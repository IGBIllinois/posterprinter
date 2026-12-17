<?php
/////////////////////////////////////////////////
//
//  settings.docker.inc.php
//
//  Environment-driven settings for the Docker image. The entrypoint copies
//  this to conf/settings.inc.php on first boot when none is present, so the
//  image carries no secrets - every value comes from a PP_* environment
//  variable at runtime (see .env.example). Mount your own
//  conf/settings.inc.php to override this file entirely.
//
/////////////////////////////////////////////////

$pp_str  = function ($k, $d = '') { $v = getenv($k); return $v !== false ? $v : $d; };
$pp_int  = function ($k, $d = 0) use ($pp_str) { return (int) $pp_str($k, (string) $d); };
$pp_bool = function ($k, $d = false) use ($pp_str) {
	return filter_var($pp_str($k, $d ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN);
};

define("ENABLE",         $pp_bool('PP_ENABLE', true));
define("TITLE",          $pp_str('PP_TITLE', 'Poster Printer'));
define("SESSION_NAME",   $pp_str('PP_SESSION_NAME', 'posterprinter'));
define("SESSION_TIMEOUT", $pp_int('PP_SESSION_TIMEOUT', 3600));
define("LOG_FILE",       $pp_str('PP_LOG_FILE', __DIR__ . '/../log/posterprinter.log'));
define("ENABLE_LOG",     $pp_bool('PP_ENABLE_LOG', true));
define("TIMEZONE",       $pp_str('PP_TIMEZONE', 'America/Chicago'));
define("DEBUG",          $pp_bool('PP_DEBUG', false));

define("ADMIN_EMAIL",    $pp_str('PP_ADMIN_EMAIL'));
define("ADMIN_NAME",     $pp_str('PP_ADMIN_NAME'));

// --- Database --------------------------------------------------------------
define("MYSQL_HOST",     $pp_str('PP_MYSQL_HOST', 'db'));
define("MYSQL_DATABASE", $pp_str('PP_MYSQL_DATABASE', 'posterprinter'));
define("MYSQL_USER",     $pp_str('PP_MYSQL_USER', 'posterprinter'));
define("MYSQL_PASSWORD", $pp_str('PP_MYSQL_PASSWORD'));
define("MYSQL_PORT",     $pp_int('PP_MYSQL_PORT', 3306));
define("MYSQL_SSL",      $pp_bool('PP_MYSQL_SSL', false));

// --- LDAP authentication ---------------------------------------------------
define("LDAP_HOST",      $pp_str('PP_LDAP_HOST'));
define("LDAP_BASE_DN",   $pp_str('PP_LDAP_BASE_DN'));
define("LDAP_GROUP",     $pp_str('PP_LDAP_GROUP'));
define("LDAP_BIND_USER", $pp_str('PP_LDAP_BIND_USER'));
define("LDAP_BIND_PASS", $pp_str('PP_LDAP_BIND_PASS'));
define("LDAP_SSL",       $pp_bool('PP_LDAP_SSL', false));
define("LDAP_TLS",       $pp_bool('PP_LDAP_TLS', false));
define("LDAP_PORT",      $pp_int('PP_LDAP_PORT', 389));

// --- SMTP (optional; omit PP_SMTP_HOST to fall back to PHP mail()) ----------
if ($pp_str('PP_SMTP_HOST') !== '') {
	define("SMTP_HOST",     $pp_str('PP_SMTP_HOST'));
	define("SMTP_PORT",     $pp_int('PP_SMTP_PORT', 587));
	define("SMTP_USERNAME", $pp_str('PP_SMTP_USERNAME'));
	define("SMTP_PASSWORD", $pp_str('PP_SMTP_PASSWORD'));
}

// --- Printing + ordering ---------------------------------------------------
define("PRINTER_MAX_WIDTH",  $pp_int('PP_PRINTER_MAX_WIDTH', 60));
define("PRINTER_MAX_LENGTH", $pp_int('PP_PRINTER_MAX_LENGTH', 200));
define("ORDER_TIME",         $pp_int('PP_ORDER_TIME', 72));
define("RUSH_ORDER_TIME",    $pp_int('PP_RUSH_ORDER_TIME', 24));
define("VALID_FILETYPES",    $pp_str('PP_VALID_FILETYPES', 'ppt,pptx,pdf,jpg,tiff'));
define("UNOCONV_EXEC",       $pp_str('PP_UNOCONV_EXEC', '/usr/bin/unoconv'));

// --- Billing / integration -------------------------------------------------
define("BOA_CFOP",           $pp_str('PP_BOA_CFOP'));
define("BOA_ACTIVITY_CODE",  $pp_str('PP_BOA_ACTIVITY_CODE'));
define("CFOP_API_KEY",       $pp_str('PP_CFOP_API_KEY'));
define("FAQ_URL",            $pp_str('PP_FAQ_URL'));
define("PASSWORD_RESET_URL", $pp_str('PP_PASSWORD_RESET_URL'));
