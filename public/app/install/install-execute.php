<?php

/*
 *	Script to install database
 **************************************/

// Manually start session as we do not have $User.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    session_start();
}

/* functions */
require_once __DIR__.'/../../../functions/functions.php';

if (Config::ValueOf('disable_installer')) {
    print _('Install scripts disabled');
    exit(0);
}

// initialize user object
$Database = new Database_PDO;
$Install = new Install($Database);
$Tools = new Tools($Database);
$Crypto = new Crypto;
$Result = new Result;

if ($Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// make sure it is properly requested
if (! isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest') {
    $Result->show('danger', _('Invalid request'), true);
}

// if already installed ignore!
if ($Install->check_table('widgets', false) && $POST->dropdb != 'on') {
    // check for possible errors
    if (count($errors = $Tools->verify_database()) == 0) {
        $Result->show('danger', _('Database already installed'), true);
    }
}

// get possible advanced options
$dropdb = $POST->dropdb == 'on';
$createdb = $POST->createdb == 'on';
$creategrants = $POST->creategrants == 'on';

// migration flag - select different sql file
$migrate = $POST->install_type === 'migrate';

// try to install new database */
$installed = false;
try {
    $installed = $Install->install_database($POST->mysqlrootuser, $POST->mysqlrootpass, $dropdb, $createdb, $creategrants, $migrate);
} catch (Exception $exception) {
    // database failures (eg, access denied for the configured user) must be fed back to the
    // user, not left as an uncaught fatal error. The message embeds the username, so escape it.
    $Result->die('danger', _('Cannot install database').': '.escape_input($exception->getMessage()));
}

if ($installed) {
    // schema was imported with the provided account, but phpIPAM might still be unable to
    // connect with the credentials from config.php
    if (! is_blank($Install->exception)) {
        $Result->warn('danger', _('Database installed, but phpIPAM cannot connect to it').': '.escape_input($Install->exception).'<br>'._('Please check the database settings in config.php and the permissions for the phpipam user.'));
    }

    if ($migrate) {
        $Result->show('success alert-block', _('Database installed successfully!').' <a href="'.create_link().'" class="btn btn-sm btn-default">'._('Continue').'</a>', true, false, false, false, false);
    } else {
        $Result->show('success alert-block', _('Database installed successfully!').' <a href="index.php?page=install&section=install_automatic&subnetId=configure" class="btn btn-sm btn-default">'._('Continue').'</a>', true);
    }
}
