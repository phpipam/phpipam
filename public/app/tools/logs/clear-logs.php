<?php

/**
 *  clear log files
 **********************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// log files can only be cleared by administrators
$User->is_admin();

if ($User->Crypto->csrf_validate($GET->csrf) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// truncate logs table
if (! $Admin->truncate_table('logs')) {
    $Result->show('danger', _('Error clearing logs').'!', true);
} else {
    $Result->show('success', _('Logs cleared successfully').'!', true);
}
