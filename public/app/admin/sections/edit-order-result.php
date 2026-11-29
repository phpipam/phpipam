<?php

/**
 * Function to add / edit / delete section
 *************************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Sections = new Sections($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();
// check maintaneance mode
$User->check_maintaneance_mode();

// validate csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

// create array of ordering
$order = [];
$otmp = explode(';', (string) $POST->position);
foreach ($otmp as $ot) {
    $ptmp = explode(':', $ot);
    // section id and new order must both be numeric
    if (count($ptmp) != 2 || ! is_numeric($ptmp[0]) || ! is_numeric($ptmp[1])) {
        $Result->die('danger', _('Invalid ID'));
    }

    $order[(int) $ptmp[0]] = (int) $ptmp[1];
}

// update
if (! $Sections->modify_section('reorder', $order)) {
    $Result->show('danger', _('Section reordering failed'), true);
} else {
    $Result->show('success', _('Section reordering successful'), true);
}
