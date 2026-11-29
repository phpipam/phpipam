<?php

/**
 * Script to get all active IP requests
 ****************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// check maintaneance mode
$User->check_maintaneance_mode();

// validate csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger alert-absolute', _('Invalid CSRF cookie'));
}

// remove csrf token, it is not a filter field
unset($POST->csrf_cookie);

// set fields to update
$values = ['id' => 1,
    'IPfilter' => implode(';', $POST->as_array())];

// update
if (! $Admin->object_modify('settings', 'edit', 'id', $values)) {
    $Result->show('danger alert-absolute', _('Update failed'), true);
} else {
    $Result->show('success alert-absolute', _('Update successful'), true);
}
