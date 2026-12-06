<?php

/*
 * Data import load
 *************************************************/

// include required scripts
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object, if not already set
if (! isset($Database)) {
    $Database = new Database_PDO;
}

if (! isset($User)) {
    $User = new User($Database);
}

if (! isset($Admin)) {
    $Admin = new Admin($Database);
}

if (! isset($Tools)) {
    $Tools = new Tools($Database);
}

// verify that user is logged in, to guard against direct access of page and possible exploits
$User->check_user_session();
// admin check
$User->is_admin();

// fetch all l2 domains
$vlan_domains = $Admin->fetch_all_objects('vlanDomains', 'id');

// read again the custom fields, if any
if (! isset($custom_fields)) {
    $custom_fields = $Tools->fetch_custom_fields('vlans');
}

// Load existing data
$edata = [];
$vdom = [];
$vdomid = [];
// process for easier later check
foreach ($vlan_domains as $vlan_domain) {
    // cast
    $vlan_domain = (array) $vlan_domain;
    $vdom[] = $vlan_domain['name'];
    $vdomid[$vlan_domain['name']] = $vlan_domain['id'];
    // read vlans
    $all_vlans = $Admin->fetch_multiple_objects('vlans', 'domainId', $vlan_domain['id'], 'number');
    $all_vlans = is_array($all_vlans) ? $all_vlans : [];
    // skip empty domains
    if (count($all_vlans) == 0) {
        continue;
    }

    // write all VLAN entries
    foreach ($all_vlans as $vlan) {
        // cast
        $vlan = (array) $vlan;
        $edata[$vlan_domain['name']][$vlan['number']] = $vlan;
    }
}

$rows = '';
$counters = ['add' => 0, 'edit' => 0, 'skip' => 0, 'error' => 0];
$unique = [];

// check the fields
foreach ($data as &$cdata) {
    $msg = '';
    $action = '';
    $cfieldtds = '';

    // set a default domain if none specified
    if ($cdata['domain'] != '') {
        $cdom = $cdata['domain'];
    } else {
        $cdom = 'default';
    }

    // check if domain exists and link ID, otherwise issue error
    if (! in_array($cdom, $vdom)) {
        $msg .= 'Missing VLAN domain. Please add/import VLAN domain first.';
        $action = 'error';
    } else {
        $cdata['domainId'] = $vdomid[$cdom];
    }

    // check if required fields are present and not empty
    foreach ($reqfields as $creq) {
        if ((! isset($cdata[$creq])) || ($cdata[$creq] == '')) {
            $msg .= 'Required field '.$creq.' missing or empty.';
            $action = 'error';
        }
    }

    // check data format
    if ($action != 'error') {
        if (! preg_match('//u', (string) $cdata['name'])) {
            $msg .= 'Invalid name format.';
            $action = 'error';
        }

        if (! preg_match('/^[0-9]+$/', (string) $cdata['number'])) {
            $msg .= 'Invalid number format.';
            $action = 'error';
        }

        if (preg_match("/[;'\"]/", (string) $cdata['description'])) {
            $msg .= 'Invalid characters in description.';
            $action = 'error';
        }

        if (! preg_match('/^[a-zA-Z0-9-_. ]+$/', (string) $cdom)) {
            $msg .= 'Invalid domain format.';
            $action = 'error';
        }

        if ($action != 'error') {
            if ($cdata['number'] > $User->settings->vlanMax) {
                $msg .= _('Highest possible VLAN number is ').$User->settings->vlanMax.'!';
                $action = 'error';
            }
        }
    }

    // Generate the custom fields columns
    if (is_array($custom_fields)) {
        foreach ($custom_fields as $myField) {
            $cfieldtds .= '<td>'.(isset($cdata[$myField['name']]) ? escape_input($cdata[$myField['name']]) : '').'</td>';
        }
    }

    // check if duplicate VLAN
    if (isset($unique[$cdom][$cdata['number']])) {
        $msg .= 'Duplicate VLAN domain and number not supported. Please check import file.';
        $action = 'error';
    }

    // check if existing
    if ($action != 'error') {
        if (isset($edata[$cdom][$cdata['number']])) {
            $cdata['vlanId'] = $edata[$cdom][$cdata['number']]['vlanId'];
            $action = 'skip'; // skip duplicate fields if identical, update if different
            if ($cdata['name'] != $edata[$cdom][$cdata['number']]['name']) {
                $msg .= 'VLAN name will be updated.';
                $action = 'edit';
            }

            if ($cdata['description'] != $edata[$cdom][$cdata['number']]['description']) {
                $msg .= 'VLAN description will be updated.';
                $action = 'edit';
            }

            // Check if the values of the custom fields have changed
            if (is_array($custom_fields)) {
                foreach ($custom_fields as $myField) {
                    if ($cdata[$myField['name']] != $edata[$cdom][$cdata['number']][$myField['name']]) {
                        $msg .= 'VLAN '.$myField['name'].' will be updated.';
                        $action = 'edit';
                    }
                }
            }

            if ($action == 'skip') {
                $msg .= 'Duplicate, will skip.';
            }
        } else {
            $msg .= 'New entry, will be added.';
            $action = 'add';
        }
    }

    $cdata['msg'] = isset($cdata['msg']) ? $cdata['msg'].$msg : $msg;
    $cdata['action'] = $action;
    $counters[$action]++;
    if (! isset($unique[$cdom][$cdata['number']])) {
        $unique[$cdom][$cdata['number']] = $cdata['name'];
    }

    $rows .= "<tr class='".$colors[$action]."'><td><i class='fa ".$icons[$action]."' rel='tooltip' data-placement='bottom' title='".escape_input(_($msg))."'></i></td>
        <td>".escape_input($cdata['name']).'</td>
        <td>'.escape_input($cdata['number']).'</td>
        <td>'.escape_input($cdata['description']).'</td>
        <td>'.escape_input($cdata['domain']).'</td>
        '.$cfieldtds.'
        <td>'._((string) $cdata['msg']).'</td></tr>';
}
