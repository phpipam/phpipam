<?php

/**
 *  firewall zone ajax.php
 *  deliver content for ajax requests
 **************************************/

// functions
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Subnets = new Subnets($Database);
$Result = new Result;
$Zones = new FirewallZones($Database);
$Tools = new Tools($Database);

// verify that user is logged in
$User->check_user_session();
// perm check
if ($User->get_module_permissions('fwzones') == User::ACCESS_NONE) {
    $Result->warn('danger', _('You do not have permissions to access this module'));
}

// generate a dropdown list for all subnets within a section
if ($POST->operation == 'fetchSectionSubnets') {
    if ($POST->sectionId) {
        if (preg_match('/^[0-9]+$/i', (string) $POST->sectionId)) {
            $sectionId = $POST->sectionId;
            print $Subnets->print_mastersubnet_dropdown_menu($sectionId, 0, false, $User->user);
        } else {
            $Result->die('danger', _('Invalid ID.'));
        }
    }
}

// deliver zone details
if ($POST->operation == 'deliverZoneDetail') {
    if ($POST->zoneId) {
        if (preg_match('/^[0-9]+$/i', (string) $POST->zoneId)) {
            // return the zone details
            $Zones->get_zone_detail($POST->zoneId);
        } else {
            $Result->die('danger', _('Invalid zone ID.'));
        }
    }
}

// deliver networkinformations about a specific zone
if ($POST->netZoneId) {
    if (preg_match('/^[0-9]+$/i', (string) $POST->netZoneId)) {
        // return the zone details
        $Zones->get_zone_network($POST->netZoneId);
    } else {
        $Result->die('danger', _('Invalid netZone ID.'));
    }
}

// deliver networkinformations about a specific zone
if ($POST->noZone == 1) {
    if ($POST->masterSubnetId) {
        $POST->network = [$POST->masterSubnetId];
    }
    if ($POST->network) {
        // permissions - only subnets the user has access to
        $networks = [];
        foreach ((array) $POST->network as $key => $subnet_id) {
            $network = $Subnets->fetch_subnet(null, $subnet_id);
            if ($network !== false && $Subnets->check_permission($User->user, $network->id) > User::ACCESS_NONE) {
                $networks[$key] = $network;
            }
        }

        $rowspan = count($networks);
        $i = 1;
        print '<table class="table table-noborder table-condensed" style="padding-bottom:20px;">';
        foreach ($networks as $key => $network) {
            print '<tr>';
            if ($i === 1) {
                print '<td rowspan="'.$rowspan.'" style="width:150px;">Network</td>';
            }
            print '<td>';
            print '<span alt="'._('Delete Network').'" title="'._('Delete Network').'" class="deleteTempNetwork" style="color:red;margin-bottom:10px;margin-top: 10px;margin-right:15px;" data-action="delete" data-subnetArrayKey="'.$key.'"><i class="fa fa-close"></i></span>';
            if ($network->isFolder == 1) {
                print 'Folder: '.$network->description.'</td>';
            } else {
                // display network information with or without description
                if ($network->description) {
                    print $Subnets->transform_to_dotted($network->subnet).'/'.$network->mask.' ('.$network->description.')</td>';
                } else {
                    print $Subnets->transform_to_dotted($network->subnet).'/'.$network->mask.'</td>';
                }
            }
            print '<input type="hidden" name="network['.escape_input($key).']" value="'.$network->id.'">';
            print '</tr>';
            $i++;
        }
        print '</table>';
    }
}

// generate a new firewall address object on request
if ($POST->operation == 'autogen') {
    // validate csrf cookie
    if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
        $Result->die('danger', _('Invalid CSRF cookie'));
    }

    // permissions - only subnets the user has access to
    if (preg_match('/^[0-9]+$/i', (string) $POST->subnetId) && $Subnets->check_permission($User->user, $POST->subnetId) == User::ACCESS_NONE) {
        $Result->die('danger', _('You do not have permissions to access this subnet.'));
    }

    if ($POST->action == 'net') {
        if (preg_match('/^[0-9]+$/i', (string) $POST->subnetId)) {
            $Zones->update_address_objects($POST->subnetId);
        }
    } elseif ($POST->action == 'adr') {
        if (preg_match('/^[0-9]+$/i', (string) $POST->subnetId) && preg_match('/^[0-9a-z-.]+$/i', (string) $POST->dnsName) && preg_match('/^[0-9]+$/i', (string) $POST->IPId)) {
            $Zones->update_address_object($POST->subnetId, $POST->IPId, $POST->dnsName);
        }
    } elseif ($POST->action == 'subnet') {
        if (preg_match('/^[0-9]+$/i', (string) $POST->subnetId)) {
            $Zones->generate_subnet_object($POST->subnetId);
        }
    }
}

// check if there is any mapping for a specific zone, if not, display inputs
if ($POST->operation == 'checkMapping') {
    if (! $Zones->check_zone_mapping($POST->zoneId) && $POST->zoneId != 0) {
        // this form is only rendered when the zone has no device mapping yet, so there is nothing
        // to prefill and nothing to disable ($readonly lives in mapping-edit.php / zones-edit.php)
        $mapping = new StdClass;
        $readonly = '';

        // fetch all firewall zones
        $firewallZones = $Zones->get_zones();

        // fetch settings
        $firewallZoneSettings = db_json_decode($User->settings->firewallZoneSettings, true);

        // fetch all devices
        $devices = $Tools->fetch_multiple_objects('devices', 'type', $firewallZoneSettings['deviceType']);

        ?>
        <table class="table table-noborder table-condensed">
            <tr>
                <td colspan="2">
                    <?php print _('In order to map this network to a zone without an existing device mapping you have to specify the following values.'); ?>
                </td>
            </tr>
            <tr>
                <!-- zone indicator -->
                <td>
                    <?php print _('Firewall to map'); ?>
                </td>
                <td>
                    <select name="deviceId" class="form-control input-sm input-w-auto input-max-200" <?php print $readonly; ?>>
                    <option value="0"><?php print _('Select firewall'); ?></option>
                    <?php
                    if ($devices !== false) {
                        foreach ($devices as $device) {
                            if ($device->id == ($mapping->deviceId ?? 0)) {
                                if ($device->description) {
                                    print '<option value="'.$device->id.'" selected>'.$device->hostname.' ('.$device->description.')</option>';
                                } else {
                                    print '<option value="'.$device->id.'" selected>'.$device->hostname.'</option>';
                                }
                            } else {
                                if ($device->description) {
                                    print '<option value="'.$device->id.'">'.$device->hostname.' ('.$device->description.')</option>';
                                } else {
                                    print '<option value="'.$device->id.'">'.$device->hostname.'</option>';
                                }
                            }
                        }
                    }
        ?>
                    </select>
                </td>
            </tr>
            <tr>
                <td>
                    <?php print _('Interface'); ?>
                </td>
                <td>
                    <input type="text" class="form-control input-sm" name="interface" placeholder="<?php print _('Firewall interface'); ?>" value="<?php print $mapping->interface ?? ''; ?>" <?php print $readonly; ?>>
                </td>
            </tr>
            <tr>
                <!-- description -->
                <td>
                    <?php print _('Zone alias'); ?>
                </td>
                <td>
                    <input type="text" class="form-control input-sm" name="alias" placeholder="<?php print _('Local zone alias'); ?>" value="<?php print $mapping->alias ?? ''; ?>" <?php print $readonly; ?>>
                </td>
            </tr>
        </table>
        <?php
    } elseif ($POST->zoneId != 0) {
        // return the zone details
        $Zones->get_zone_detail($POST->zoneId);
    }
}

?>