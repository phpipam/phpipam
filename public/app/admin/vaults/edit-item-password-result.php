<?php

/**
 * Script to display vault edit result
 *************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Tools = new Tools($Database);
$Result = new Result;
$Password_check = new Password_check;

// verify that user is logged in
$User->check_user_session();
// check maintaneance mode
$User->check_maintaneance_mode();

// make sure user has access
if ($User->get_module_permissions('vaults') < User::ACCESS_RW) {
    $Result->show('danger', _('Insufficient privileges').'.', true, true);
}

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// validate action - reject anything that is not add/edit/delete before touching the vault
$Admin->validate_action();

// fetch vault details
$vault = $Admin->fetch_object('vaults', 'id', $POST->vaultid);
if (! is_object($vault)) {
    $Result->show('danger', _('Invalid ID'), true);
}

// the session must hold a secret that decrypts this vault, and it is the only
// secret that may be used to (de)crypt its items
$vault_secret = $User->Crypto->vault_session_secret($vault);
if ($vault_secret === false) {
    $Result->die('danger', _('Cannot unlock vault'));
}

// fetch custom fields
$custom = $Tools->fetch_custom_fields('vaultItems');

/* checks */
$error = [];

// add, edit
if ($POST->action != 'delete') {
    // name must be more than 2 and alphanumeric
    if (strlen((string) $POST->name) < 3 || strlen((string) $POST->name) > 64) {
        $error[] = 'Invalid name';
    }

    if (strlen((string) $POST->username) < 3 || strlen((string) $POST->username) > 64) {
        $error[] = 'Invalid username';
    }

    if (strlen((string) $POST->password) < 3 || strlen((string) $POST->password) > 64) {
        $error[] = 'Invalid password';
    }
}

// die if errors
if (count($error) > 0) {
    $Result->show('danger', $error, true);
} else {
    // for edit and delete the item must exist and belong to the supplied vault,
    // so an item of a locked vault cannot be mutated with another vault's secret
    if ($POST->action != 'add') {
        $vault_item = $Tools->fetch_object('vaultItems', 'id', $POST->id);
        if (! is_object($vault_item) || (int) $vault_item->vaultId !== (int) $vault->id) {
            $Result->die('danger', _('Invalid ID'));
        }
        // only password items may be mutated by the password handler, otherwise a
        // certificate item in the same vault would be overwritten with a password
        if ($vault_item->type !== 'password') {
            $Result->die('danger', _('Invalid ID'));
        }
    }

    // compose values to be encrypted
    $values_array = [
        'name' => $POST->name,
        'username' => $POST->username,
        'password' => $POST->password,
        'description' => $POST->description,
    ];

    // create array of values for modification
    $values = [
        'id' => $POST->id,
        'values' => $User->Crypto->encrypt(json_encode($values_array), $vault_secret),
    ];

    // add test
    if ($POST->action == 'add') {
        $values['type'] = 'password';
        $values['vaultId'] = $vault->id;
    }

    // append custom
    if (is_array($custom)) {
        foreach ($custom as $myField) {
            // replace possible ___ back to spaces!
            $myField['nameTest'] = str_replace(' ', '___', (string) $myField['name']);
            if (isset($POST->{$myField['nameTest']})) {
                $values[$myField['name']] = $POST->{$myField['nameTest']};
            }
        }
    }

    // execute
    if (! $Admin->object_modify('vaultItems', $POST->action, 'id', $values)) {
        $Result->show('danger', _('Vault item').' '.$User->get_post_action().' '._('error'), true);
    } else {
        $Result->show('success', _('Vault item').' '.$User->get_post_action().' '._('success'), true);
    }
}
