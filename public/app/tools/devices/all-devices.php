<script>
/* fix for ajax-loading tooltips */
$('body').tooltip({ selector: '[rel=tooltip]' });
</script>

<?php

/**
 * Script to display devices
 */

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('devices', User::ACCESS_R, true, false);

// filter devices or fetch print all?
$devices = $Tools->fetch_all_objects('devices', 'hostname');
if ($User->settings->enableRACK == '1') {
    // rack object
    $Racks = new phpipam_rack($Database);
    $Racks->add_rack_start_print($devices);
}
$device_types = $Tools->fetch_all_objects('deviceTypes', 'tid');

// get custom device fields
$custom_fields = (array) $Tools->fetch_custom_fields('devices');

// set hidden fields
$hidden_fields = db_json_decode($User->settings->hiddenCustomFields, true);
$hidden_fields = is_array(@$hidden_fields['devices']) ? $hidden_fields['devices'] : [];

// size of custom fields
$csize = count($custom_fields) - count($hidden_fields);

// filter flag
$filter = false;

// reindex types
$device_types_indexed = [];
// fetch_all_objects() returns false when deviceTypes holds no rows, and isset() is true for
// false - only is_array() keeps the foreach below from warning on an empty table
if (is_array($device_types)) {
    foreach ($device_types as $dt) {
        $device_types_indexed[$dt->tid] = $dt->tname;
    }
}

// title
print '<h4>'._('List of devices').'</h4>';
print '<hr>';

// print link to manage
print "<div class='btn-group'>";
// administer
if ($User->get_module_permissions('devices') >= User::ACCESS_RW) {
    print "<button class='btn btn-sm btn-default btn-success open_popup' data-script='app/admin/devices/edit.php' data-class='500' data-action='add' data-switchid='' style='margin-bottom:10px;'><i class='fa fa-plus'></i> "._('Add device').'</button>';
}
// admin
if ($User->is_admin(false)) {
    print "<a href='".create_link('administration', 'device-types')."' class='btn btn-sm btn-default'><i class='fa fa-tablet'></i> "._('Manage device types').'</a>';
}
print '</div>';

if ($User->get_module_permissions('devices') >= User::ACCESS_RW) {
    $csrf = $User->Crypto->csrf_session_token();
    print '<div class="btn-group pull-right" style="margin-bottom:10px;">';
    print '    <div class="hidden"><select name="dataType" csrf="'.$csrf.'"><option value="devices" selected="selected">'._('Devices').'</option></select></div>';
    print '    <button class="dataExport btn btn-sm btn-default" rel="tooltip" data-placement="bottom" title="" data-original-title="'._('Export data entries for the selected type').'"><i class="fa fa-download"></i> '._('Export').'</button>';
    print '</div>';
    print '<div class="clearfix"></div>';
}

// filter
include_once __DIR__.'/all-devices-filter.php';

// table
print '<table id="switchManagement" class="table sorted sortable table-striped table-top" data-cookie-id-table="devices_all">';

$colspanCustom = count($custom_fields) - count($hidden_fields);

// headers
print '<thead>';
print '<tr>';
print '    <th data-field="hostname" data-sortable="true">'._('Name').'</th>';
print '    <th data-field="ip_addr" data-sortable="true">'._('IP address').'</th>';
print '    <th data-field="description" data-sortable="true">'._('Description').'</th>';
if ($User->settings->enableRACK == '1' && $User->get_module_permissions('racks') >= User::ACCESS_R) {
    print '    <th data-field="rack" data-sortable="true">'._('Rack').'</th>';
    $colspanCustom++;
}
if ($User->settings->enableLocations == '1' && $User->get_module_permissions('locations') >= User::ACCESS_R) {
    print '    <th data-field="location" data-sortable="true">'._('Location').'</th>';
    $colspanCustom++;
}
print "    <th data-field='number_of_hosts' data-sortable='true' style='color:#428bca'>"._('Number of hosts').'</th>';
print "    <th data-field='type' data-sortable='true' class='hidden-sm'>"._('Type').'</th>';

if (is_array(@$custom_fields)) {
    foreach ($custom_fields as $field) {
        if (! in_array($field['name'], $hidden_fields)) {
            $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
            print "    <th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
        }
    }
}

if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
    print '    <th data-field="actions" data-sortable="false" data-switchable="false" class="actions"></th>';
}
print '</tr>';
print '</thead>';

print '<tbody>';
// result
if ($devices !== false) {
    $cnt_ips = $Tools->count_all_database_objects('ipaddresses', 'switch');
    $cnt_subnets = $Tools->count_all_database_objects('subnets', 'device');

    foreach ($devices as $device) {
        // cast
        $device = (array) $device;

        // count items
        $cnt1 = $cnt_ips[$device['id']] ?? 0;
        $cnt2 = $cnt_subnets[$device['id']] ?? 0;
        $cnt = $cnt1 + $cnt2;

        // print details
        print '<tr>'."\n";

        print "    <td><a class='btn btn-xs btn-default' href='".create_link('tools', 'devices', $device['id'])."'><i class='fa fa-desktop prefix'></i> ".$device['hostname'].'</a></td>'."\n";
        print '    <td>'.$device['ip_addr'].'</td>'."\n";
        print '    <td class="description">'.$device['description'].'</td>'."\n";
        // rack
        if ($User->settings->enableRACK == '1' && $User->get_module_permissions('racks') >= User::ACCESS_R) {
            print '<td>';
            // rack
            $rack = $Racks->fetch_rack_details($device['rack']);
            if (is_object($rack)) {
                print "<a href='".create_link('tools', 'racks', $rack->id)."'>".$rack->name.'</a><br>';
                print "<span class='badge badge1 badge5'>"._('Position').": $device[rack_start_print], "._('Size').": $device[rack_size] U</span>";
            }
            print '</td>';
        }
        // location
        if ($User->settings->enableLocations == '1' && $User->get_module_permissions('locations') >= User::ACCESS_R) {
            print '<td>';
            // Only show nameservers if defined for subnet
            if (! empty($device['location']) && $device['location'] != 0) {
                // fetch recursive nameserver details
                $location2 = $Tools->fetch_object('locations', 'id', $device['location']);
                if ($location2 !== false) {
                    print "<a href='".create_link('tools', 'locations', $device['location'])."'>$location2->name</a>";
                }
            }
            print '</td>';
        }
        print '    <td><span class="badge badge1 badge5">'.$cnt.'</span> '._('Objects').'</td>'."\n";
        print '    <td class="hidden-sm">'.($device_types_indexed[$device['type']] ?? '').'</td>'."\n";

        // custom fields - no subnets
        if (is_array(@$custom_fields)) {
            foreach ($custom_fields as $field) {
                // hidden
                if (! in_array($field['name'], $hidden_fields)) {
                    print "<td class='hidden-xs hidden-sm hidden-md'>";
                    $Tools->print_custom_field($field['type'], $device[$field['name']]);
                    print '</td>';
                }
            }
        }

        // actions
        // actions ; rendered for every reader of the module, the write links inside
        // it are gated RW (edit, SNMP) and RWA (delete)
        if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
            // links
            print "<td class='actions'>";
            $links = [];
            $links[] = ['type' => 'header', 'text' => _('Show')];
            $links[] = ['type' => 'link', 'text' => _('View device'), 'href' => create_link('tools', 'devices', $device['id']), 'icon' => 'eye', 'visible' => 'dropdown'];
            if ($User->get_module_permissions('devices') >= User::ACCESS_RW) {
                $links[] = ['type' => 'divider'];
                $links[] = ['type' => 'header', 'text' => _('Manage device')];
                $links[] = ['type' => 'link', 'text' => _('Edit device'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/devices/edit.php' data-class='500' data-action='edit' data-switchId='$device[id]'", 'icon' => 'pencil'];
            }

            if ($User->get_module_permissions('devices') >= User::ACCESS_RWA) {
                $links[] = ['type' => 'link', 'text' => _('Delete device'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/devices/edit.php' data-class='500' data-action='delete' data-switchId='$device[id]'", 'icon' => 'times'];
                $links[] = ['type' => 'divider'];
            }
            if ($User->settings->enableSNMP == '1' && $User->is_admin(false)) {
                $links[] = ['type' => 'header', 'text' => _('SNMP')];
                $links[] = ['type' => 'link', 'text' => _('Manage SNMP'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "  data-script='app/admin/devices/edit-snmp.php' data-class='500' data-action='edit' data-switchId='$device[id]'", 'icon' => 'cogs'];
            }
            // print links
            print $User->print_actions($User->user->compress_actions, $links);
            print '</td>';
        }

        print '</tr>'."\n";
    }

    // print for unspecified
    if (! $filter) {
        print '<tr class="unspecified">'."\n";

        // count empty
        $cnt1 = ($cnt_ips[''] ?? 0) + ($cnt_ips[0] ?? 0);
        $cnt2 = ($cnt_subnets[''] ?? 0) + ($cnt_subnets[0] ?? 0);
        $cnt = $cnt1 + $cnt2;

        print '    <td>'._('Device not specified').'</td>'."\n";
        print '    <td></td>'."\n";
        print '    <td></td>'."\n";
        if ($User->settings->enableRACK == '1' && $User->get_module_permissions('racks') >= User::ACCESS_R) {
            print '    <td></td>'."\n";
        }
        // this placeholder cell stands for the Location column above, so it has to follow the
        // same condition as the header and the per-device rows ; it used to be gated on SNMP,
        // which left the row one cell short whenever the Location column was shown
        if ($User->settings->enableLocations == '1' && $User->get_module_permissions('locations') >= User::ACCESS_R) {
            print '    <td></td>'."\n";
        }
        print '    <td><span class="badge badge1 badge5">'.$cnt.'</span> '._('Objects').'</td>'."\n";
        print '    <td class="hidden-sm"></td>'."\n";

        print ' <td colspan="'.$csize.'"></td>';

        if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
            print '    <td class="actions"></td>';
        }
        print '</tr>'."\n";
    }
}
print '</tbody>';
print '</table>';

if ($devices === false) {
    $Result->warn('info', _('No results').'!');
}
