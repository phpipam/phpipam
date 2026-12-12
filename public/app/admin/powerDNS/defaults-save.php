<?php

/**
 *  Site settings
 **************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// perm check popup
if ($POST->action == 'edit') {
    $User->check_module_permissions('pdns', User::ACCESS_RW, true, false);
} else {
    $User->check_module_permissions('pdns', User::ACCESS_RWA, true, false);
}

// check if site is demo
$User->is_demo();
// check maintaneance mode
$User->check_maintaneance_mode();

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// validations : fall back to the same default the PowerDNS class uses (class.PowerDNS.php:208)
if (is_blank($POST->ttl)) {
    $POST->ttl = 86400;
}

// ttl is written into the settings json and used in SOA records
if (! is_numeric($POST->ttl)) {
    $Result->die('danger', _('Invalid TTL'));
}

// formulate json
$values = new StdClass;

// get old settings for defaults
$old_values = db_json_decode($User->settings->powerDNS);

$values->host = $old_values->host;
$values->name = $old_values->name;
$values->username = $old_values->username;
$values->password = $old_values->password;
$values->port = $old_values->port;
$values->autoserial = @$old_values->autoserial;

// defaults
$values->ns = $POST->ns;
$values->hostmaster = $POST->hostmaster;
$values->def_ptr_domain = $POST->def_ptr_domain;
$values->refresh = $POST->refresh;
$values->retry = $POST->retry;
$values->expire = $POST->expire;
$values->nxdomain_ttl = $POST->nxdomain_ttl;
$values->ttl = $POST->ttl;

// set update values
$values = ['id' => 1,
    'powerDNS' => json_encode($values),
];
if (! $Admin->object_modify('settings', 'edit', 'id', $values)) {
    $Result->show('danger', _('Cannot update settings'), true);
} else {
    $Result->show('success', _('Settings updated successfully'), true);
}
