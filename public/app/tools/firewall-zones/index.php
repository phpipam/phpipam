<?php

/**
 *  firewall zone mapping.php
 *  list all firewall zone mappings
 ***************************************/

// initialize classes
$Database = new Database_PDO;
$Subnets = new Subnets($Database);
$Result = new Result;
$Zones = new FirewallZones($Database);

// validate session parameters
$User->check_user_session();
// perm check
if ($User->get_module_permissions('fwzones') == User::ACCESS_NONE) {
    $Result->show('danger', _('You do not have permissions to access this module'), false);
}

// fetch all zone mappings
$firewallZoneMapping = $Zones->get_zone_mappings();

// reorder by device
if (is_array($firewallZoneMapping)) {
    // devices
    $devices = [];
    // add
    foreach ($firewallZoneMapping as $m) {
        $devices[$m->deviceId][] = $m;
    }
}

// display a link to the firewall zone management admin site
print '<h4>'._(' Firewall Zones').'</h4><hr>';
// manage link for admins
if ($User->is_admin(false)) {
    print "<a href='".create_link('administration', 'firewall-zones')."' class='btn btn-sm btn-default'><i class='fa fa-pencil'></i> "._('Manage zones').'</a>';
}

print '<br><br>';

if ($firewallZoneMapping) {
    ?>
    <!-- table -->
    <table id="mappingsPrint" class="table table-td-top table-top table-condensed">

    <!-- headers -->
    <tr>
        <th><?php print _('Type'); ?></th>
        <th><?php print _('Zone'); ?></th>
        <th><?php print _('Alias'); ?></th>
        <th><?php print _('Description'); ?></th>
        <th><?php print _('Interface'); ?></th>
        <th><?php print _('Subnet'); ?></th>
        <th><?php print _('VLAN'); ?></th>
    </tr>
    <?php
    // loop
    foreach ($devices as $k => $firewallZoneMapping) { ?>
        <!-- header -->
        <tr>
        <?php
        $devices[$k][0]->deviceDescription = is_blank($devices[$k][0]->deviceDescription) ? '' : ' ('.$devices[$k][0]->deviceDescription.')';
        print '<th colspan="7" style="background:white"><h4>'.$devices[$k][0]->deviceName.$devices[$k][0]->deviceDescription.'</h4></th>';
        ?>
        </tr>
        <?php
        // mappings
        foreach ($firewallZoneMapping as $mapping) {
            // set rowspan in case if there are more than one networks bound to the zone
            $counter = is_array($mapping->network) ? count($mapping->network) : 0;
            if ($counter === 0) {
                $counter = 1;
            }
            // set the loop counter
            $i = 1;
            if ($mapping->network) {
                foreach ($mapping->network as $network) {
                    print '<tr class="border-top">';
                    if ($i === 1) {
                        $title = $mapping->indicator == 0 ? 'Own Zone' : 'Customer Zone';
                        print '<td rowspan="'.$counter.'"><span class="fa fa-home"  title="'._($title).'"></span></td>';
                        print '<td rowspan="'.$counter.'">'.$mapping->zone.'</td>';
                        print '<td rowspan="'.$counter.'">'.$mapping->alias.'</td>';
                        print '<td rowspan="'.$counter.'">'.$mapping->description.'</td>';
                        print '<td rowspan="'.$counter.'">'.$mapping->interface.'</td>';
                    }
                    // display subnet informations
                    if ($network->subnetId && empty($network->staleBinding)) {
                        // description fix
                        $subnetDescription = ! empty($network->subnetDescription) ? ' ('.$network->subnetDescription.')' : '';
                        if (! $network->subnetIsFolder) {
                            print '<td><a href="'.create_link('subnets', $network->sectionId, $network->subnetId).'">'.$Subnets->transform_to_dotted($network->subnet).'/'.$network->subnetMask.$subnetDescription.'</a></td>';
                        } else {
                            print '<td><a href="'.create_link('subnets', $network->sectionId, $network->subnetId).'">Folder'.$subnetDescription.'</a></td>';
                        }
                    } else {
                        print '<td>/</td>';
                    }
                    // display vlan informations
                    if ($network->vlanId) {
                        $vlanName = ! empty($network->vlanName) ? ' ('.$network->vlanName.')' : '';
                        print '<td><a href="'.create_link('tools', 'vlan', $network->domainId, $network->vlanId).'">Vlan '.$network->vlan.$vlanName.'</a></td>';
                    } else {
                        print '<td>/</td>';
                    }
                    print '</tr>';
                    // increase the loop counter
                    $i++;
                }
            }
            // display only the zone mapping data if there is no network data available
            else {
                $title = $mapping->indicator == 0 ? 'Own Zone' : 'Customer Zone';
                print '<tr class="border-top">';
                print '<td rowspan="'.$counter.'"><span class="fa fa-home"  title="'._($title).'"></span></td>';
                print '<td rowspan="'.$counter.'">'.$mapping->zone.'</td>';
                print '<td rowspan="'.$counter.'">'.$mapping->alias.'</td>';
                print '<td rowspan="'.$counter.'">'.$mapping->description.'</td>';
                print '<td rowspan="'.$counter.'">'.$mapping->interface.'</td>';
                print '<td colspan="2">';
                print '</tr>';
            }
        }
    }
    print '</table>';
} else {
    // print an info if there are no zones in the database
    $Result->show('info', _('No firewall zones configured'), false);
}
?>