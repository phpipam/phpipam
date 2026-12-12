<?php

/**
 * Edit rack result
 ***************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Tools = new Tools($Database);
$Racks = new phpipam_rack($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// perm check popup
if ($POST->action == 'edit') {
    $User->check_module_permissions('racks', User::ACCESS_RW, true, true);
} else {
    $User->check_module_permissions('racks', User::ACCESS_RWA, true, true);
}

// check maintaneance mode
$User->check_maintaneance_mode();

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// ID must be numeric
if ($POST->action != 'add' && ! is_numeric($POST->rackid)) {
    $Result->show('danger', _('Invalid ID'), true);
}

// Hostname must be present
if ($POST->name == '') {
    $Result->show('danger', _('Name is mandatory').'!', true);
}

// rack checks
// validate position and size
if (! is_numeric($POST->size)) {
    $Result->show('danger', _('Invalid rack size').'!', true);
}

if (isset($POST->row) && strlen($POST->row) == 0) {
    unset($POST->row);
}

if (isset($POST->row) && ! is_numeric($POST->row)) {
    $Result->show('danger', _('Row').' '._('must be numeric').'!', true);
}

if (isset($POST->subrack) && $POST->subrack != '1') {
    $POST->subrack = '0';
}

// validate rack
if ($POST->action == 'edit') {
    if (! is_numeric($POST->rackid)) {
        $Result->show('danger', _('Invalid rack identifier').'!', true);
    }

    $rack_details = $Racks->fetch_rack_details($POST->rackid);
    if ($rack_details === false) {
        $Result->show('danger', _('Rack does not exist').'!', true);
    }
} elseif ($POST->action == 'delete') {
    if (! is_numeric($POST->rackid)) {
        $Result->show('danger', _('Invalid rack identifier').'!', true);
    }
}

// if subrack is being enabled, prevent nesting subracks ; a new rack has no contents to check
if ($POST->subrack == '1' && isset($rack_details)) {
    $rack_content = $Racks->fetch_rack_contents($rack_details->id) ?: [];
    foreach ($rack_content as $c) {
        if ($c->subrackId > 0) {
            $Result->show('danger', _('Nesting subracks is not allowed').'!', true);
        }
    }
}

// check if rack shrinks that no overflow of devices ocur
if ($POST->action == 'edit' && $POST->hasBack == '1' && $POST->size < $rack_details->size) {
    // fetch all devices
    $rack_devices = $Racks->fetch_rack_devices($rack_details->id);
    // split to front / back
    if (is_array($rack_devices)) {
        foreach ($rack_devices as $d) {
            // front devices
            if ($d->rack_start <= $rack_details->size) {
                if (($d->rack_start + $d->rack_size - 1) > $POST->size) {
                    $Result->show('danger', _('Device')." $d->hostname ".('is out of bounds for new rack size'.'!'), true);
                }
            }
            // back devices
            else {
                if (($d->rack_start - $rack_details->size + $d->rack_size - 1) > $POST->size) {
                    $Result->show('danger', _('Device')." $d->hostname ".('is out of bounds for new rack size'.'!'), true);
                }
            }
        }
    }

    // fetch all custom devices
    $rack_content = $Racks->fetch_rack_contents($rack_details->id);
    // split to front / back
    if (is_array($rack_content)) {
        foreach ($rack_content as $d) {
            // front devices
            if ($d->rack_start <= $rack_details->size) {
                if (($d->rack_start + $d->rack_size - 1) > $POST->size) {
                    $Result->show('danger', _('Device')." $d->hostname ".('is out of bounds for new rack size'.'!'), true);
                }
            }
            // back devices
            else {
                if (($d->rack_start - $rack_details->size + $d->rack_size - 1) > $POST->size) {
                    $Result->show('danger', _('Device')." $d->hostname ".('is out of bounds for new rack size'.'!'), true);
                }
            }
        }
    }
}

// set update values
$values = [
    'id' => $POST->rackid,
    'name' => $POST->name,
    'size' => $POST->size,
    'subrack' => $Admin->verify_checkbox($POST->subrack),
    'hasBack' => $Admin->verify_checkbox($POST->hasBack),
    'topDown' => $POST->topDown,
    'description' => $POST->description,
];
if (isset($POST->row)) {
    $values['row'] = $POST->row;
}

// fetch custom fields
$update = $Tools->update_POST_custom_fields('racks', $POST->action, $POST);
$values = array_merge($values, $update);

// append location
if ($User->settings->enableLocations == '1' && $User->get_module_permissions('locations') >= User::ACCESS_RW) {
    if (is_numeric($POST->location)) {
        $values['location'] = $POST->location > 0 ? $POST->location : null;
    }
}

// append customerId
if ($User->settings->enableCustomers == '1' && $User->get_module_permissions('customers') >= User::ACCESS_RW) {
    if (is_numeric($POST->customer_id)) {
        $values['customer_id'] = $POST->customer_id > 0 ? $POST->customer_id : null;
    }
}

// update rack
if ($Admin->object_modify('racks', $POST->action, 'id', $values)) {
    $Result->show('success', _('Rack').' '.$User->get_post_action().' '._('successful').'!', false);
}

if ($POST->action == 'delete') {
    // remove all references from subnets and ip addresses
    $Admin->remove_object_references('devices', 'rack', $values['id']);
    // remove all custom devices for the rack
    try {
        $Database->runQuery('delete from rackContents where `rack` = ?', [$values['id']]);
    } catch (Exception $e) {
    }
}

// remove all devices if back is removed
if ($POST->action == 'edit' && $POST->hasBack != '1') {
    try {
        $Database->runQuery('update devices set `rack` = 0 where `rack` = ? and rack_start > ?;', [$POST->rackid, $POST->size]);
    } catch (Exception $e) {
    }

    try {
        $Database->runQuery('delete from rackContents where `rack` = ? and rack_start > ?;', [$POST->rackid, $POST->size]);
    } catch (Exception $e) {
    }
}

// update positions of rack devices when rack size changes
if ($POST->action == 'edit' && $POST->hasBack == '1' && $rack_details->size != $POST->size) {
    $values = [
        'rackid' => $rack_details->id,
        'new_size' => $POST->size,
        'old_size' => $rack_details->size,
    ];
    try {
        $Database->runQuery('UPDATE `devices` set `rack_start` = `rack_start` + :new_size - :old_size where `rack` = :rackid and rack_start > :old_size', $values);
    } catch (Exception $e) {
    }

    try {
        $Database->runQuery('UPDATE `rackContents` set `rack_start` = `rack_start` + :new_size - :old_size where `rack` = :rackid and rack_start > :old_size', $values);
    } catch (Exception $e) {
    }
}
