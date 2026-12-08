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

// for edit and delete the item must exist and belong to the supplied vault, so an
// item of a locked vault cannot be mutated with another vault's secret
if ($POST->action != 'add') {
    $vault_item = $Tools->fetch_object('vaultItems', 'id', $POST->id);
    if (! is_object($vault_item) || (int) $vault_item->vaultId !== (int) $vault->id) {
        $Result->die('danger', _('Invalid ID'));
    }
    // only certificate items may be mutated by the certificate handler, otherwise a
    // password item in the same vault would be overwritten with certificate content
    if ($vault_item->type !== 'certificate') {
        $Result->die('danger', _('Invalid ID'));
    }
}

// cert check
if ($POST->action == 'add') {
    // print_r(base64_decode($POST->certificate));
    // if(openssl_x509_parse(base64_decode($POST->certificate))===false) { $Result->show("danger", _("Cannot parse certificate"), true); }
}
// for edits without certificate get old value!
elseif ($POST->action == 'edit') {
    // a blank posted certificate means "keep the stored one" - check that before parsing,
    // otherwise openssl_x509_parse('') warns before returning false
    if (! is_blank($POST->certificate) && openssl_x509_parse(base64_decode((string) $POST->certificate)) === false) {
        $vault_item_values = db_json_decode($User->Crypto->decrypt($vault_item->values, $vault_secret));
        // the stored value must decode and carry a certificate; otherwise there is no old
        // value to fall back to and reading ->certificate off null would warn
        if (! isset($vault_item_values->certificate)) {
            $Result->die('danger', _('Cannot decrypt vault'));
        }

        $POST->certificate = $vault_item_values->certificate;
    }
}

// add, edit
if ($POST->action != 'delete') {
    // name must be more than 2 and alphanumeric
    if (strlen((string) $POST->name) < 3 || strlen((string) $POST->name) > 64) {
        $error[] = 'Invalid name';
    }
}

// custom

// die if errors
if (count($error) > 0) {
    $Result->show('danger', $error, true);
} else {
    // values to encrypt — for delete, only name and description are retained
    $values_array = [
        'name' => $POST->name,
        'description' => $POST->description,
    ];

    // a delete keeps only name and description, everything else must carry a certificate
    if ($POST->action != 'delete') {
        if (is_blank($POST->certificate)) {
            $Result->show('danger', _('Invalid certificate'), true);
        }

        $values_array['certificate'] = $POST->certificate;
    }

    // print "<pre>";
    // print_r(base64_decode($POST->certificate));
    // die('alert-danger');

    // create array of values for modification
    $values = [
        'id' => $POST->id,
        'values' => $User->Crypto->encrypt(json_encode($values_array), $vault_secret),
    ];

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

    // add
    if ($POST->action == 'add') {
        $values['type'] = 'certificate';
        $values['type_certificate'] = $POST->type;
        $values['vaultId'] = $vault->id;
    }

    // execute
    if (! $Admin->object_modify('vaultItems', $POST->action, 'id', $values)) {
        $Result->show('danger', _('Vault item').' '.$User->get_post_action().' '._('error'), true);
    } else {
        $Result->show('success', _('Vault item').' '.$User->get_post_action().' '._('success'), true);
    }
}
