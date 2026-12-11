<?php

/**
 * Function to set subnet permissions
 *************************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Sections = new Sections($Database);
$Subnets = new Subnets($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// check maintaneance mode
$User->check_maintaneance_mode();

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// ID must be numeric
if (! is_numeric($POST->subnetId)) {
    $Result->die('danger', _('Invalid ID'), true);
}

if ($Subnets->check_permission($User->user, $POST->subnetId) != User::ACCESS_RWA) {
    $Result->die('danger', _('You do not have permissions to add edit/delete this subnet').'!');
}

// fetch old subnet
$subnet_old = $Subnets->fetch_subnet('id', $POST->subnetId);
if (! is_object($subnet_old)) {
    $Result->die('danger', _('Invalid ID'), true);
}
// parse old permissions
$old_permissions = db_json_decode($subnet_old->permissions, true);

[$removed_permissions, $changed_permissions] = $Subnets->get_permission_changes($POST->as_array(), $old_permissions);

$subnet_list = [];
// propagate ?
if ($POST->set_inheritance == 'Yes') {
    // fetch all possible slaves + master
    $Subnets->fetch_subnet_slaves_recursive($POST->subnetId);

    if (is_array($Subnets->slaves_full)) {
        $subnet_list = $Subnets->slaves_full;
    }
}

// append self
$subnet_list[] = $subnet_old;

// apply permission changes
$Subnets->set_permissions($subnet_list, $removed_permissions, $changed_permissions);
