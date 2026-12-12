<?php

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Tools = new Tools($Database);
$Subnets = new Subnets($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();

// perm check popup
if ($POST->action == 'edit') {
    $User->check_module_permissions('routing', User::ACCESS_RW, true, true);
} else {
    $User->check_module_permissions('routing', User::ACCESS_RWA, true, true);
}

// validate csrf cookie
$User->Crypto->csrf_validate($POST->csrf_cookie) === false ? $Result->die('danger', _('Invalid CSRF cookie'), true) : '';

// validate
if (! is_numeric($POST->bgp_id)) {
    $Result->die('danger', _('Invalid BGP session identifier'));
}
if (! is_numeric($POST->subnet_id)) {
    $Result->die('danger', _('Invalid subnet identifier'));
}

// both ends of the mapping must exist ; there are no foreign keys on this table
if ($Tools->fetch_object('routing_bgp', 'id', $POST->bgp_id) === false) {
    $Result->die('danger', _('Invalid BGP session identifier'));
}
if ($Subnets->fetch_subnet('id', $POST->subnet_id) === false) {
    $Result->die('danger', _('Invalid subnet identifier'));
}

// the user must be able to read the subnet being attached
if ($Subnets->check_permission($User->user, $POST->subnet_id) < User::ACCESS_R) {
    $Result->die('danger', _('You do not have permissions to access this subnet'));
}

// values
$values = [
    'type' => 'bgp',
    'direction' => $POST->direction,
    'object_id' => $POST->bgp_id,
    'subnet_id' => $POST->subnet_id,
];

// submit
if (! $Admin->object_modify('routing_subnets', 'add', 'id', $values)) {
    $Result->show('danger', _('Mapping').' '.$User->get_post_action().' '._('failed'), false);
} else {
    $Result->show('success', _('Mapping').' '.$User->get_post_action().' '._('successful'), false);
}
