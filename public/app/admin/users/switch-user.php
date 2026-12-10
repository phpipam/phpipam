<?php

/*
 * Switch the acting user, or undo a switch
 *************************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize objects
$Database = new Database_PDO;
$User = new User($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();

// validate csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

// switch back to the original account ; the acting identity may be a non-admin, so only the session marker proves eligibility
if ($POST->action == 'back') {
    $back = $_SESSION['realipamusername'] ?? false;
    $back !== false ?: $Result->die('danger', _('No user to switch back to'));

    $_SESSION['ipamusername'] = $back;
    unset($_SESSION['realipamusername']);

    $Result->warn('success', _('Switched back to user').' '.$back);

    return;
}

// starting a switch requires an administrator ; Admin::__construct() enforces the gate
$Admin = new Admin($Database);

// only a real account can be switched to
$switch_user = $Admin->fetch_object('users', 'username', $POST->username);
$switch_user !== false ?: $Result->die('danger', _('Invalid username'));

$_SESSION['realipamusername'] = $_SESSION['ipamusername'];
$_SESSION['ipamusername'] = $POST->username;

$Result->warn('success', _('Switched to user').' '.$switch_user->real_name);
