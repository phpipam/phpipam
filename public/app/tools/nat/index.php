<?php

/**
 * Script to print nats
 ***************************/

// verify that user is logged in
$User->check_user_session();

// check that nat support isenabled
if ($User->settings->enableNAT != '1') {
    $Result->die('danger', _('NAT module disabled.'));
}

if ($User->check_module_permissions('nat', User::ACCESS_R, false, false) === false) {
    $Result->die('danger', _('You do not have permissions to access this module'));
}

// single nat
if (isset($GET->subnetId)) {
    include __DIR__.'/nat_details.php';
}
// all nats
else {
    include __DIR__.'/all_nats.php';
}
