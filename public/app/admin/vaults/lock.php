<?php

/**
 * Script to display vault edit result
 *************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// check maintaneance mode
$User->check_maintaneance_mode();

// make sure user has access
if ($User->get_module_permissions('vaults') < User::ACCESS_R) {
    $Result->show('danger', _('Insufficient privileges').'.', true, true);
}

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

// fetch vault
$vault = $Admin->fetch_object('vaults', 'id', $POST->id);
if (! is_object($vault)) {
    $Result->show('danger', _('Invalid ID'), true, true);
}

// delete session
$User->Crypto->vault_session_secret_clear($vault->id);

// OK, redirect
$Result->show('success', _('Vault locked').'.', false, true, false, false, true);
