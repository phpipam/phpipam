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

if (! isset($Sections)) {
    $Sections = new Sections($Database);
}

if (! isset($Addresses)) {
    $Addresses = new Addresses($Database);
}

if (! isset($Subnets)) {
    $Subnets = new Subnets($Database);
}

if (! isset($Devtype)) {
    $Devtype = new Devtype($Database);
}

if (! isset($Devices)) {
    $Devices = new Devtype($Database);
}

// verify that user is logged in, to guard against direct access of page and possible exploits
$User->check_user_session();
// admin check
$User->is_admin();

// read again the custom fields, if any
if (! isset($custom_fields)) {
    $custom_fields = $Tools->fetch_custom_fields('devices');
}

// check which sections we need to care about
$used_section = [];
foreach ($data as &$cdata) {
    $used_section[strtolower((string) $cdata['section'])] = $cdata['section'];
}

// fetch all sections and load all subnets
$all_sections = $Sections->fetch_all_sections();
// $devtypes = $Sections->fetch_all_sections();

// get all addresses in all subnets in all sections
$edata = [];
$section_names = [];
$subnet_data = [];
$subnet_search = [];

$devices = $Devices->fetch_all_objects('devices', 'id');
$deviceTypes = $Devtype->fetch_all_objects('deviceTypes', 'tid');

foreach ($all_sections as $section) {
    $section = (array) $section;
    $section_names[strtolower((string) $section['name'])] = $section;
}

foreach ($devices as $d) {
    $d = (array) $d;
    $edata['devices'][strtolower((string) $d['hostname'])] = $d;
}

foreach ($deviceTypes as $d) {
    $d = (array) $d;
    $edata['deviceTypes'][strtolower((string) $d['tname'])] = $d;
}

// error_log ( "devicestypes : " . json_encode ($deviceTypes) ) ;

$rows = '';
$counters = ['add' => 0, 'edit' => 0, 'skip' => 0, 'error' => 0];
$ndata = []; // store new addresses in a similar format with edata for easier processing

// check the fields
foreach ($data as &$cdata) {
    $msg = '';
    $action = '';
    $cfieldtds = '';

    // check if required fields are present and not empty
    foreach ($reqfields as $creq) {
        if ((! isset($cdata[$creq]) || ($cdata[$creq] == ''))) {
            $msg .= 'Required field '.$creq.' missing or empty.';
            $action = 'error';
        }
    }

    // Check if section is provided and valid and link it if it is
    if (! isset($section_names[strtolower((string) $cdata['section'])])) {
        $msg .= 'Invalid section.';
        $action = 'error';
    } else {
        $cdata['sections'] = $section_names[strtolower((string) $cdata['section'])]['id'];
    }

    // Check if deviceType is provided and valid and link it if it is
    if (
        ! isset($edata['deviceTypes'][strtolower((string) $cdata['deviceType'])])
    ) {
        $msg .= 'Invalid deviceType.';
        $action = 'error';
    } else {
        $cdata['type'] = $edata['deviceTypes'][strtolower((string) $cdata['deviceType'])]['tid'];
    }

    if ($action != 'error') {
        if (
            isset($cdata['ip_addr']) &&
            ! is_blank($cdata['ip_addr']) &&
            ! $Addresses->validate_ip($cdata['ip_addr'])
        ) {
            $msg .= 'Invalid IP address.';
            $action = 'error';
        }

        if ((! empty($cdata['hostname'])) && (! preg_match("/^(?=.{1,255}$)[0-9A-Za-z](?:(?:[0-9A-Za-z]|-){0,61}[0-9A-Za-z])?(?:\.[0-9A-Za-z](?:(?:[0-9A-Za-z]|-){0,61}[0-9A-Za-z])?)*\.?$/", (string) $cdata['hostname']))) {
            $msg .= 'Invalid DNS name.';
            $action = 'error';
        }

        //       Allow all chars in description ... Why Limit it ?
        //       if (preg_match("/[;'\"]/", $cdata['description'])) { $msg.="Invalid characters in description."; $action = "error"; }
        if ($cdata['mac']) {
            if (! preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/', (string) $cdata['mac'])) {
                $msg .= 'Invalid MAC address.';
                $action = 'error';
            }
        }
    }

    // check if existing in database
    if ($action != 'error') {
        if (isset($edata['devices'][strtolower((string) $cdata['hostname'])])) {
            $cdata['id'] = $edata['devices'][strtolower((string) $cdata['hostname'])]['id'];
            // copy content to a variable for easier checks
            $cedata = $edata[strtolower((string) $cdata['hostname'])];
            // Check if we need to change any fields
            $action = 'skip'; // skip duplicate fields if identical, update if different
            // Should we just let the database decided to update or not?  Nice for UI, but alot of
            // code maintenance here.
            if ($cdata['description'] != $cedata['description']) {
                $msg .= 'Device description will be updated.';
                $action = 'edit';
            }

            if ($cdata['ip_addr'] != $cedata['ip_addr']) {
                $msg .= 'Device ip_addr will be updated.';
                $action = 'edit';
            }

            if ($cdata['type'] != $cedata['type']) {
                $msg .= 'DeviceType will be updated.';
                $action = 'edit';
            }

            if ($cdata['sectionId'] != $cedata['sectionId']) {
                $msg .= 'sectionId will be updated.';
                $action = 'edit';
            }

            if ($cdata['rack'] != $cedata['rack']) {
                $msg .= 'rack will be updated.';
                $action = 'edit';
            }

            if ($cdata['rack_start'] != $cedata['rack_start']) {
                $msg .= 'rack_start will be updated.';
                $action = 'edit';
            }

            if ($cdata['rack_size'] != $cedata['rack_size']) {
                $msg .= 'rack_size will be updated.';
                $action = 'edit';
            }

            if ($cdata['location'] != $cedata['location']) {
                $msg .= 'location will be updated.';
                $action = 'edit';
            }

            // Check if the values of the custom fields have changed
            if (is_array($custom_fields)) {
                foreach ($custom_fields as $myField) {
                    if ($cdata[$myField['name']] != $cedata[$myField['name']]) {
                        $msg .= $myField['name'].' will be updated.';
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
            // Add it to ndata for duplicate check
            // $ndata[$cdata['sectionId']][$cdata['vrfId']][$cdata['subnet']][$cdata['mask']][$cdata['ip_addr']] = $cdata;
        }
    }

    $cdata['msg'] = isset($cdata['msg']) ? $cdata['msg'].$msg : $msg;
    $cdata['action'] = $action;
    $counters[$action]++;

    $rows .= "<tr class='".$colors[$action]."'><td><i class='fa ".$icons[$action]."' rel='tooltip' data-placement='bottom' title='".escape_input(_($msg))."'></i></td>";
    foreach ($expfields as $cfield) {
        $rows .= '<td>'.(isset($cdata[$cfield]) ? escape_input($cdata[$cfield]) : '').'</td>';
    }

    $rows .= '<td>'._((string) $cdata['msg']).'</td></tr>';
}
