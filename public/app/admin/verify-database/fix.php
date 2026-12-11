<?php

/**
 * Script to fix missing db fields
 ****************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Tools = new Tools($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();

// admin user is required
$User->is_admin();

// check csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

/* verifications */
if (! isset($POST->tableid) || is_blank($POST->tableid)) {
    $Result->show('danger', _('Wrong parameters'), true);
} else {
    // fix table
    if ($POST->type == 'table') {
        $fix = $Tools->get_table_fix($POST->tableid);
        if ($fix === false || $fix === '') {
            $Result->die('danger', _('Cannot get fix for table'));
        }
        $Tools->fix_table($POST->tableid);
        $Result->show('success', _('Table fixed'));
    }
    // fix field
    elseif ($POST->type == 'field') {
        $fix = $Tools->get_field_fix($POST->tableid, $POST->fieldid);
        if ($fix === false || $fix === '') {
            $Result->die('danger', _('Cannot get fix for table field'));
        }
        $Tools->fix_field($POST->tableid, $POST->fieldid);
        $Result->show('success', _('Field fixed'));
    } else {
        $Result->show('danger', _('Wrong parameters'), true);
    }
}
