<?php

/**
 * 2FA user edit
 *************/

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

// check if site is demo
$User->is_demo(true);

// validate csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'), true);
}

// check id
if (! is_numeric($POST->id)) {
    $Result->show('danger', _('Invalid id'), true, true);
}

// activate
if ($POST->action == 'activate') {
    if ($Admin->object_modify('users', 'edit', 'id', ['id' => $POST->id, '2fa' => '1']) === false) {
        $Result->show('danger', _('Failed to activate 2fa for user'), true, true, false, false, true);
    } else {
        $Result->show('success', _('2fa activated'), true, true, false, false, true);
    }
}
// deactivate
elseif ($POST->action == 'deactivate') {
    if ($Admin->object_modify('users', 'edit', 'id', ['id' => $POST->id, '2fa' => '0']) === false) {
        $Result->show('danger', _('Failed to deactivate 2fa for user'), true, true, false, false, true);
    } else {
        $Result->show('success', _('2fa deactivated'), true, true, false, false, true);
    }
}
// remove secret
elseif ($POST->action == 'remove_secret') {
    if ($Admin->object_modify('users', 'edit', 'id', ['id' => $POST->id, '2fa_secret' => null]) === false) {
        $Result->show('danger', _('Failed to remove 2fa secret for user'), true, true, false, false, true);
    } else {
        $Result->show('success', _('2fa secret removed'), true, true, false, false, true);
    }
}
// invalid action
else {
    $Result->show('success', _('2fa deactivated'), true, true, false, false, true);
}
