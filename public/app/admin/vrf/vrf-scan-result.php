<?php

/*
 * insert new hosts to database
 *******************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Subnets = new Subnets($Database);
$Addresses = new Addresses($Database);
$Tools = new Tools($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// check maintaneance mode
$User->check_maintaneance_mode();
// perm check
$User->check_module_permissions('vrf', User::ACCESS_RWA, true, false);

// validate csrf cookie
$User->Crypto->csrf_validate($POST->csrf_cookie) === false ? $Result->die('danger', _('Invalid CSRF cookie')) : '';

// check for number of input values
$max = ini_get('max_input_vars');
if (count($POST) >= ini_get('max_input_vars')) {
    $Result->show('danger', _('Number of discovered hosts exceed maximum possible defined by php.ini - set to ')." $max <hr>"._('Please adjust your php.ini settings for value `max_input_vars`'), true);
}

// fetch custom fields and check for required
$required_fields = $Tools->fetch_custom_fields('vrf');
if ($required_fields !== false) {
    foreach ($required_fields as $k => $f) {
        if ($f['Null'] != 'NO') {
            unset($required_fields[$k]);
        }
    }
}

// ok, lets get results form post array!
$res = [];
foreach ($POST as $key => $line) {
    // IP address
    if (substr((string) $key, 0, 2) == 'rd') {
        $res[substr((string) $key, 2)]['rd'] = $line;
    }
    // mac
    elseif (substr((string) $key, 0, 4) == 'name') {
        $res[substr((string) $key, 4)]['name'] = $line;
    }
    // description
    elseif (substr((string) $key, 0, 11) == 'description') {
        $res[substr((string) $key, 11)]['description'] = $line;
    }
    // custom fields
    elseif (isset($required_fields)) {
        foreach ($required_fields as $f) {
            if ((strpos((string) $key, (string) $f['name'])) !== false) {
                $res[substr((string) $key, strlen((string) $f['name']))][$f['name']] = $line;
            }
        }
    }
}

// insert entries
if (count($res) > 0) {
    $errors = 0;
    foreach ($res as $r) {
        // set insert values
        $values = ['rd' => $r['rd'],
            'name' => $r['name'],
            'description' => $r['description'],
        ];
        // custom fields
        if (isset($required_fields)) {
            foreach ($required_fields as $f) {
                $values[$f['name']] = $r[$f['name']];
            }
        }

        // insert vrfs
        if (! $Admin->object_modify('vrf', 'add', 'vrfId', $values)) {
            $Result->warn('danger', _('Failed to import entry').' '.$r['name']);
            $errors++;
        }
    }

    // success if no errors
    if ($errors == 0) {
        $Result->show('success', _('Scan results added to database').'!', true);
    }
}
// error
else {
    $Result->show('danger', _('No entries available'), true);
}
