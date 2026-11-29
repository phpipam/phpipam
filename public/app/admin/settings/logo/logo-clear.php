<?php

/*
 * CSV import verify + parse data
 *************************************************/

/* functions */
require_once __DIR__.'/../../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// validate csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

// define file
$file = __DIR__.'/../../../../css/images/logo/logo.png';

// try to remove logo
try {
    if (! is_writable($file)) {
        throw new Exception("File $file not writable");
    }

    // remove
    unlink($file);
    // ok
    $Result->show('success', 'Logo removed');
} catch (Exception $exception) {
    $Result->show('danger', 'Cannot remove logo file '.$file.' - error '.$exception->getMessage());
}
