<?php

/**
 * set which custom field to display
 ************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Tools = new Tools($Database);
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

// set table name
$table = $POST->table;
unset($POST->table);
// remove csrf token, it is not a custom field
unset($POST->csrf_cookie);

// fetch custom fields
$fields = $Tools->fetch_custom_fields($table);

/* anything to write? */
if (count($POST) > 0) {
    foreach ($POST as $k => $v) {
        $kTest = str_replace('___', ' ', (string) $k);
        $filtered_fields[] = array_key_exists($kTest, $fields) ? $kTest : $k;
    }
} else {
    $filtered_fields = null;
}

/* save */
if ($Admin->save_custom_fields_filter($table, $filtered_fields)) {
    $Result->show('success', _('Filter saved'));
}
