<?php

/**
 * Script to display usermod result
 *************************************/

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
$User->is_demo();
// check maintaneance mode
$User->check_maintaneance_mode();

// validate csrf cookie
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

// id must be numeric
if (! is_numeric($POST->gid)) {
    $Result->die('danger', _('Invalid ID'));
}

// parse result
$users = [];
foreach ($POST as $k => $p) {
    if (substr((string) $k, 0, 4) == 'user') {
        $users[substr((string) $k, 4)] = substr((string) $k, 4);
    }
}

// remove each user from group
if (is_array($users) && $users != []) {
    foreach ($users as $u) {
        if (! $Admin->remove_group_from_user($POST->gid, $u)) {
            // get user details
            $user = $Admin->fetch_object('users', 'id', $u);
            $errors[] = $user->real_name;
        }
    }
} else {
    $errors[] = _('Please select user(s) to remove from group!');
}

// print result
if (isset($errors)) {
    print "<div class='alert alert alert-danger'>";
    print _('Failed to remove users').':<hr>';
    print '<ul>';
    foreach ($errors as $e) {
        // either a translation or users.real_name, which the PDO layer already HTML-escaped
        print '<li>'.$e.'</li>';
    }

    print '</ul>';
    print '</div>';
} else {
    $Result->die('success', _('Users removed from group'));
}
