<?php

/**
 * Script to edit / add / delete users
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// print all or specific user?
if (isset($GET->subnetId)) {
    include __DIR__.'/print-user/index.php';
} else {
    include __DIR__.'/print-all.php';
}
