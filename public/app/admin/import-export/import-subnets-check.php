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

if (! isset($Subnets)) {
    $Subnets = new Subnets($Database);
}

// verify that user is logged in, to guard against direct access of page and possible exploits
$User->check_user_session();
// admin check
$User->is_admin();

// Get mask check
// automated $cidrformat = isset($GET->cidrformat) ? $GET->cidrformat : "off";
// separate option $rebuildmnr = isset($GET->rebuildmnr) ? $GET->rebuildmnr : "off";

// read again the custom fields, if any
if (! isset($custom_fields)) {
    $custom_fields = $Tools->fetch_custom_fields('subnets');
}

// fetch all l2 domains
$vlan_domains = $Admin->fetch_all_objects('vlanDomains', 'id');
// load VLANs and process for easier later check
$vlan_data = [];
$default_domain = 'default';
foreach ($vlan_domains as $vlan_domain) {
    // cast
    $vlan_domain = (array) $vlan_domain;
    // the default L2 domain is always id 1, but it may have been renamed
    if ($vlan_domain['id'] == 1) {
        $default_domain = $vlan_domain['name'];
    }
    // read vlans
    $all_vlans = $Admin->fetch_multiple_objects('vlans', 'domainId', $vlan_domain['id'], 'number');
    $all_vlans = is_array($all_vlans) ? $all_vlans : [];
    // skip empty domains
    if (count($all_vlans) == 0) {
        // create entry for domain check
        $vlan_data[$vlan_domain['name']] = [];

        continue;
    }

    // write all VLAN entries
    foreach ($all_vlans as $vlan) {
        // cast
        $vlan = (array) $vlan;
        $vlan_data[$vlan_domain['name']][$vlan['number']] = $vlan;
        $vlan_data[$vlan_domain['name']][strtolower((string) $vlan['name'])] = $vlan;
    }
}

// fetch all VRFs
$all_vrfs = $Admin->fetch_all_objects('vrf', 'vrfId');
if (! $all_vrfs) {
    $all_vrfs = [];
}

// insert default VRF in the list
array_splice($all_vrfs, 0, 0, (object) [['vrfId' => '0', 'name' => 'default', 'rd' => '0:0']]);
// process for easier later check
$vrf_data = [];
foreach ($all_vrfs as $vrf) {
    // cast
    $vrf = (array) $vrf;
    $vrf_data[$vrf['name']] = $vrf;
    $vrf_data[(string) $vrf['rd']] = $vrf;   // add also RD as VRF name, will allow matches against both name and RD
}

// fetch all devices, indexed by hostname
$all_devices = $Admin->fetch_all_objects('devices', 'id');
if (! $all_devices) {
    $all_devices = [];
}

$device_data = [];
foreach ($all_devices as $device) {
    // cast
    $device = (array) $device;
    // keep the first device if hostnames are duplicated
    if (! isset($device_data[strtolower((string) $device['hostname'])])) {
        $device_data[strtolower((string) $device['hostname'])] = $device;
    }
}

// fetch all sections and load all subnets
$all_sections = $Sections->fetch_all_sections();

// get all subnets in all sections
$edata = [];
$folder_data = [];
$section_names = [];
$section_keys = [];
// section names are matched ignoring case, surrounding spaces and HTML entities
$section_key = fn ($name) => mb_strtolower(trim(html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8')), 'UTF-8');

foreach ($all_sections as $section) {
    $section = (array) $section;
    $section_names[$section['name']] = $section;
    $section_keys[$section_key($section['name'])] = $section['name'];
    $section_subnets = $Subnets->fetch_section_subnets($section['id']);
    // skip empty sections
    if (is_array($section_subnets)) {
        foreach ($section_subnets as $subnet) {
            $subnet = (array) $subnet;
            // load whole record in array
            // a section can hold the same subnet more than once (same VRF), so keep a list per key
            $subnet['type'] = $Subnets->identify_address($subnet['ip']);
            $edata[$section['id']][(int) $subnet['vrfId']][(string) $subnet['ip']][(int) $subnet['mask']][] = $subnet;
            // folders, by name, for master subnet lookup
            if ($subnet['isFolder'] && ! isset($folder_data[$section['id']][mb_strtolower(trim((string) $subnet['description']), 'UTF-8')])) {
                $folder_data[$section['id']][mb_strtolower(trim((string) $subnet['description']), 'UTF-8')] = $subnet['id'];
            }
        }
    }
}

// returns [address, bitmask] for "ip/mask" or ip + separate mask, false if invalid
$parse_cidr = function ($subnet, $mask = '') use ($Subnets) {
    $subnet = trim((string) $subnet);
    if (strpos($subnet, '/') !== false) {
        [$subnet, $mask] = $Subnets->cidr_network_and_mask($subnet);
    }
    if ($subnet === '' || (string) $mask === '' || filter_var($subnet, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    $net = $Subnets->get_network_boundaries($subnet, $mask);

    return $net ? [$subnet, (int) $net['bitmask']] : false;
};

// subnets in the import file, so a master can be a subnet added by the same import
$import_cidrs = [];
foreach ($data as $crow) {
    $skey = $section_key($crow['section'] ?? '');
    $cidr = $parse_cidr($crow['subnet'] ?? '', $crow['mask'] ?? '');
    if (isset($section_keys[$skey]) && $cidr !== false) {
        $import_cidrs[$section_names[$section_keys[$skey]]['id']][$cidr[0]][$cidr[1]] = true;
    }
}

// error_log('vlan data : '.json_encode($vlan_data, true));

$rows = '';
$counters = ['add' => 0, 'edit' => 0, 'skip' => 0, 'error' => 0];
$ndata = []; // store new networks in a similar format with edata for easier processing
$claimed = []; // ids of existing subnets already matched by an earlier row

// returns the change messages for an import row compared with an existing subnet, empty if identical
$subnet_changes = function ($cdata, $cedata) use ($custom_fields) {
    $changes = '';
    if ($cdata['description'] != $cedata['description']) {
        $changes .= 'Subnet description will be updated.';
    }
    if ($cdata['vlanId'] != $cedata['vlanId']) {
        $changes .= 'VLAN ID will be updated.';
    }
    if (isset($cdata['deviceId']) && ($cdata['deviceId'] != $cedata['device'])) {
        $changes .= 'Device will be updated.';
    }
    if (isset($cdata['showNameValue']) && ($cdata['showNameValue'] != (int) $cedata['showName'])) {
        $changes .= 'Show name will be updated.';
    }
    if (isset($cdata['masterRef'])) {
        // a master that is added by this import has no id yet, so it is always a change
        if (isset($cdata['masterRef']['pending']) || ($cdata['masterRef']['id'] != $cedata['masterSubnetId'])) {
            $changes .= 'Master subnet will be updated.';
        }
    }
    // Check if the values of the custom fields have changed
    if (is_array($custom_fields)) {
        foreach ($custom_fields as $myField) {
            if ($cdata[$myField['name']] != $cedata[$myField['name']]) {
                $changes .= $myField['name'].' will be updated.';
            }
        }
    }

    return $changes;
};

// check the fields
foreach ($data as &$cdata) {
    $msg = '';
    $action = '';
    $cfieldtds = '';

    // check if required fields are present and not empty
    foreach ($reqfields as $creq) {
        if ((! isset($cdata[$creq])) || ($cdata[$creq] == '')) {
            $msg .= 'Required field '.$creq.' missing or empty.';
            $action = 'error';
        }
    }

    // if the subnet contains "/", split it in network and mask
    if ($action != 'error') {
        if (preg_match("/\//", (string) $cdata['subnet'])) {
            [$caddr, $cmask] = $Subnets->cidr_network_and_mask($cdata['subnet']);
            $cdata['mask'] = $cmask;
            $cdata['subnet'] = $caddr;
        } else { // check that mask is provided
            if ((! isset($cdata['mask'])) || ($cdata['mask'] == '')) {
                $msg .= 'Required field mask missing or empty.';
                $action = 'error';
            }
        }

        if ((! empty($cdata['mask'])) && (! preg_match("/^([0-9]+|[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+)$/", (string) $cdata['mask']))) {
            $msg .= 'Invalid network mask format.';
            $action = 'error';
        } else {
            $cdata['type'] = $Subnets->identify_address($cdata['subnet']);
            if (($cdata['type'] == 'IPv6') && (($cdata['mask'] < 0) || ($cdata['mask'] > 128))) {
                $msg .= 'Invalid IPv6 network mask.';
                $action = 'error';
            }
        }
    }

    // Check if section is provided and valid and link it if it is
    if (isset($section_keys[$section_key($cdata['section'])])) {
        // use the section name as stored in the database
        $cdata['section'] = $section_keys[$section_key($cdata['section'])];
    }

    if (! isset($section_names[$cdata['section']])) {
        $msg .= 'Invalid section "'.escape_input($cdata['section']).'".';
        $action = 'error';
    } else {
        $cdata['sectionId'] = $section_names[$cdata['section']]['id'];
    }

    // Check if VRF is provided and valid and link it if it is
    if (! empty($cdata['vrf'])) {
        if (! isset($vrf_data[$cdata['vrf']])) {
            $msg .= 'Invalid VRF.';
            $action = 'error';
        } else {
            $cdata['vrfId'] = $vrf_data[$cdata['vrf']]['vrfId'];
        }
    } else {
        // no VRF provided
        $cdata['vrfId'] = 0;
    }

    // Check if device is provided and valid and link it if it is
    // empty device leaves deviceId unset, so existing subnets keep their current device
    if (! empty($cdata['device'])) {
        if (! isset($device_data[strtolower((string) $cdata['device'])])) {
            $msg .= 'Invalid device.';
            $action = 'error';
        } else {
            $cdata['deviceId'] = $device_data[strtolower((string) $cdata['device'])]['id'];
        }
    }

    // Check showName if provided (0/1, yes/no, true/false, on/off)
    // empty showName leaves showNameValue unset, so existing subnets keep their current value
    if (isset($cdata['showName']) && trim((string) $cdata['showName']) !== '') {
        $show_name = strtolower(trim((string) $cdata['showName']));
        if (in_array($show_name, ['1', 'yes', 'y', 'true', 'on'], true)) {
            $cdata['showNameValue'] = 1;
        } elseif (in_array($show_name, ['0', 'no', 'n', 'false', 'off'], true)) {
            $cdata['showNameValue'] = 0;
        } else {
            $msg .= 'Invalid showName value (use 0/1).';
            $action = 'error';
        }
    }

    // Check if VLAN Domain and VLAN are valid, and link them if they are
    // exports from before this change wrote NA for subnets without a VLAN,
    // treat it as no VLAN unless a real VLAN with that name exists in the domain
    $cdom = ! empty($cdata['domain']) ? $cdata['domain'] : 'default';
    $v = strtolower((string) $cdata['vlan']);
    if (in_array($v, ['na', 'n/a', 'nan']) && ! isset($vlan_data[$cdom][$v])) {
        $cdata['vlan'] = '';
    }

    if (empty($cdata['vlan'])) {
        // no VLAN provided, the domain is irrelevant
        $cdata['vlanId'] = 0;
    } else {
        if (! isset($vlan_data[$cdom])) {
            $msg .= 'Invalid VLAN domain.';
            $action = 'error';
        } else {
            if (! isset($vlan_data[$cdom][$v])) {
                $msg .= 'VLAN not found in provided domain.';
                $action = 'error';
            } else {
                $cdata['vlanId'] = $vlan_data[$cdom][$v]['vlanId'];
            }
        }
    }

    // check data format
    if ($action != 'error') {
        if ($net = $Subnets->get_network_boundaries($cdata['subnet'], $cdata['mask'])) {
            $cdata['mask'] = $net['bitmask'];
            $cidr_check = $Subnets->verify_cidr_address($cdata['subnet'].'/'.$cdata['mask']);
            if (strlen((string) $cidr_check) > 5) {
                $msg .= $cidr_check;
                $action = 'error';
            }
        } else {
            $msg .= $net['message'];
            $action = 'error';
        }

        // no character check on description: the subnet edit form accepts any text, and object_modify()
        // strips tags and saves through prepared statements (values like "&amp;" must round-trip)

        // no format checks for VRF and VLAN domain names, they were already matched against existing names above
    }

    // Master subnet, as exported: "ip/mask", "<folder name> [folder]", or "/" for no master
    // empty leaves masterRef unset, so existing subnets keep their master and new ones start at root
    if ($action != 'error' && isset($cdata['master']) && trim((string) $cdata['master']) !== '') {
        $mtext = trim((string) $cdata['master']);
        $sid = $cdata['sectionId'];

        if ($mtext === '/') {
            $cdata['masterRef'] = ['id' => 0];
        } elseif (preg_match('/^(.*?)\s*\[folder\]$/i', $mtext, $mmatch)) {
            $fkey = mb_strtolower(trim($mmatch[1]), 'UTF-8');
            if (! isset($folder_data[$sid][$fkey])) {
                $msg .= 'Master folder not found in section.';
                $action = 'error';
            } else {
                $cdata['masterRef'] = ['id' => $folder_data[$sid][$fkey]];
            }
        } elseif (($mcidr = $parse_cidr($mtext)) === false) {
            $msg .= 'Invalid master subnet.';
            $action = 'error';
        } elseif (($mcidr[0] == $cdata['subnet'] && $mcidr[1] == $cdata['mask'])
            || ! $Subnets->is_subnet_inside_subnet($cdata['subnet'].'/'.$cdata['mask'], $mcidr[0].'/'.$mcidr[1])) {
            $msg .= 'Subnet is not inside master subnet.';
            $action = 'error';
        } else {
            // existing master in the same section, prefer the same VRF
            $master_id = null;
            if (! empty($edata[$sid][$cdata['vrfId']][$mcidr[0]][$mcidr[1]])) {
                $master_id = $edata[$sid][$cdata['vrfId']][$mcidr[0]][$mcidr[1]][0]['id'];
            } else {
                foreach ($edata[$sid] ?? [] as $vrf_subnets) {
                    if (! empty($vrf_subnets[$mcidr[0]][$mcidr[1]])) {
                        $master_id = $vrf_subnets[$mcidr[0]][$mcidr[1]][0]['id'];
                        break;
                    }
                }
            }

            if ($master_id !== null) {
                $cdata['masterRef'] = ['id' => $master_id];
            } elseif (isset($import_cidrs[$sid][$mcidr[0]][$mcidr[1]])) {
                // master is added by this import, its id is set after it is created
                $cdata['masterRef'] = ['pending' => $sid.'|'.$mcidr[0].'|'.$mcidr[1]];
            } else {
                $msg .= 'Master subnet not found in section or import file.';
                $action = 'error';
            }
        }
    }

    // check if duplicate in the import data
    if ($action != 'error') {
        if (isset($ndata[$cdata['sectionId']][$cdata['vrfId']][$cdata['subnet']][$cdata['mask']])) {
            $msg .= 'Duplicate entry in imported data.';
            $action = 'error';
        }
    }

    // check if existing in database
    if ($action != 'error') {
        $candidates = $edata[$cdata['sectionId']][$cdata['vrfId']][$cdata['subnet']][$cdata['mask']] ?? [];
        // drop subnets already matched by an earlier row
        $candidates = array_values(array_filter($candidates, fn ($s) => ! isset($claimed[$s['id']])));

        if (empty($candidates) && isset($edata[$cdata['sectionId']][$cdata['vrfId']][$cdata['subnet']][$cdata['mask']])) {
            // every existing copy of this subnet is already matched by earlier rows
            $msg .= 'Duplicate entry in imported data.';
            $action = 'error';
        } elseif (! empty($candidates)) {
            // prefer an identical subnet, otherwise update the first unmatched one
            $cedata = $candidates[0];
            foreach ($candidates as $candidate) {
                if ($subnet_changes($cdata, $candidate) === '') {
                    $cedata = $candidate;
                    break;
                }
            }
            $claimed[$cedata['id']] = true;

            // Check if we need to change any fields
            $changes = $subnet_changes($cdata, $cedata);
            $msg .= $changes;
            $action = $changes === '' ? 'skip' : 'edit'; // skip duplicate fields if identical, update if different

            if ($action == 'skip') {
                $msg .= 'Duplicate, will skip.';
            } else {
                // set id of matched subnet
                $cdata['id'] = $cedata['id'];
                // copy some fields which we don't import, but need to set
                $cdata['masterSubnetId'] = $cedata['masterSubnetId'];
                $cdata['permissions'] = $cedata['permissions'];
                // $cdata['allowRequests'] = $cedata['allowRequests'];          $cdata['showName'] = $cedata['showName'];
                // $cdata['pingSubnet'] = $cedata['pingSubnet'];                $cdata['discoverSubnet'] = $cedata['discoverSubnet'];
            }
        } else {
            $msg .= 'New entry, will be added.';
            $action = 'add';
            // Set master to 0 for now, will figure that after we add it, with the recompute function
            $cdata['masterSubnetId'] = '0';
            // Inherit section permissions for new subnets
            $cdata['permissions'] = $section_names[$cdata['section']]['permissions'];

            // No overlap checking, smaller subnets will be considered nested, larger ones will be masters
            // Master ID is set later, with the recompute functions

            // Add it to ndata for duplicate check
            $ndata[$cdata['sectionId']][$cdata['vrfId']][$cdata['subnet']][$cdata['mask']] = $cdata;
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
