<?php

/**
 * Script to display favourite networks
 */

// verify that user is logged in
$User->check_user_session();

$csrf = $User->Crypto->csrf_session_token();

// fetch favourite subnets
$favourite_subnets = [];
foreach ($User->fetch_favourite_subnets() as $f) {
    if ($Subnets->check_permission($User->user, $f['subnetId']) >= User::ACCESS_R) {
        $favourite_subnets[] = $f;
    }
}

// title
print '<h4>'._('Favourite subnets').'</h4>';
print '<hr>';

// print if none
if ($favourite_subnets === []) {
    print "<blockquote style='margin-top:20px;margin-left:20px;'>";
    print '<p>'._('No favourite subnets selected').'</p><br>';
    print '<small>'._('You can add subnets to favourites by clicking star icon in subnet details').'!</small><br>';
    print '</blockquote>';
} else {
    print "<table class='table sortable sorted table-condensed table-striped table-hover table-top' data-cookie-id-table='tools_favs'>";

    // headers
    print '<thead>';
    print '<tr>';
    print '    <th data-field="object" data-sortable="true">'._('Object').'</th>';
    print '    <th data-field="description" data-sortable="true">'._('Description').'</th>';
    print '    <th data-field="section" data-sortable="true">'._('Section').'</th>';
    if ($User->get_module_permissions('vlan') >= User::ACCESS_R) {
        print "    <th data-field='vlan' data-sortable='true' class='hidden-xs hidden-sm'>"._('VLAN').'</th>';
    }

    print "    <th data-field='used' data-sortable='true' class='hidden-xs hidden-sm'>"._('Used').'</th>';
    print '    <th data-field="actions" data-switchable="false"></th>';
    print '</tr>';
    print '</thead>';

    print '<tbody>';
    // logs
    foreach ($favourite_subnets as $f) {
        // if subnet already removed (doesn't exist) don't print it!
        if (count($f) > 0) {
            print "<tr class='favSubnet-$f[subnetId]'>";

            // add full information
            $fullinfo = $f['isFull'] == 1 ? " <span class='badge badge1 badge2 badge4'>"._('Full').'</span>' : '';

            if ($f['isFolder'] == 1) {
                $master = true;
                print "    <td><a href='".create_link('folder', $f['sectionId'], $f['subnetId'])."'><i class='fa fa-folder fa-sfolder'></i> $f[description]</a></td>";
            } else {
                // master?
                if ($Subnets->has_slaves($f['subnetId'])) {
                    $master = true;
                    print "    <td><a class='btn btn-xs btn-default' href='".create_link('subnets', $f['sectionId'], $f['subnetId'])."'><i class='fa fa-sfolder fa-folder-o prefix'></i> ".$Subnets->transform_to_dotted($f['subnet'])."/$f[mask]</a>$fullinfo</td>";
                } else {
                    $master = false;
                    print "    <td><a class='btn btn-xs btn-default' href='".create_link('subnets', $f['sectionId'], $f['subnetId'])."'><i class='fa fa-sfolder fa-sitemap prefix' ></i> ".$Subnets->transform_to_dotted($f['subnet'])."/$f[mask]</a>$fullinfo</td>";
                }
            }

            print "    <td>$f[description]</td>";
            print "    <td><a href='".create_link('subnets', $f['sectionId'])."'>$f[section]</a></td>";

            // vlan
            $vlan = $Tools->fetch_object('vlans', 'vlanId', $f['vlanId']);
            $vlan = $vlan === false ? '' : $vlan->number;

            if ($User->get_module_permissions('vlan') >= User::ACCESS_R) {
                print "    <td class='hidden-xs hidden-sm'>$vlan</td>";
            }

            // usage
            if ($f['isFolder'] == 1) {
                print '<td class="hidden-xs hidden-sm"></td>';
            } elseif (! $master) {
                $subnet_usage = $Subnets->calculate_subnet_usage($Subnets->fetch_subnet(null, $f['subnetId']));

                print ' <td class="used hidden-xs hidden-sm">'.$Subnets->reformat_number($subnet_usage['used']).'/'.$Subnets->reformat_number($subnet_usage['maxhosts']).' ('.$Subnets->reformat_number(100 - $subnet_usage['freehosts_percent']).' %)</td>';
            } else {
                print '<td class="hidden-xs hidden-sm"></td>'."\n";
            }

            // add address
            if ($master || $f['isFolder'] == 1 || $Subnets->reformat_number($subnet_usage['freehosts']) == '0') {
                $disabled = 'disabled';
            } else {
                $disabled = '';
            }

            // remove
            print "    <td class='actions'>";
            print "    <div class='btn-group'>";
            print "    <a class='btn btn-xs btn-default modIPaddr btn-success $disabled' href='' data-container='body' rel='tooltip' title='"._('Add new IP address')."' data-subnetId='$f[subnetId]' data-action='add' data-id=''><i class='fa fa-plus'></i></a>";
            print "    <a class='btn btn-xs btn-default editFavourite' data-subnetId='$f[subnetId]' data-action='remove' data-from='widget' csrf='$csrf'><i class='fa fa-star favourite-$f[subnetId]' rel='tooltip' title='"._('Click to remove from favourites')."'></i></a>";
            print '    </div>';
            print ' </td>';

            print '</tr>';
        }
    }

    print '</tbody>';
    print '</table>';
}
