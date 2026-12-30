<?php

/*
 * Script to display search results
 **********************************/

// verify that user is logged in
$User->check_user_session();

// get all custom fields
$custom_device_fields = $GET->devices == 'on' ? $Tools->fetch_custom_fields('devices') : [];
$hidden_device_fields = is_array(@$hidden_fields['devices']) ? $hidden_fields['devices'] : [];

// search devices
$result_devices = $Tools->search_devices($searchTerm, $custom_device_fields);

$device_types = $Tools->fetch_all_objects('deviceTypes', 'tname');
$device_types = is_array($device_types) ? $device_types : [];
$type_hash = [];
foreach ($device_types as $t) {
    $type_hash[$t->tid] = $t->tname;
}
?>

<br>
<h4><?php print _('Search results (Devices)'); ?>:</h4>
<hr>

<table class="searchTable table sorted table-striped table-condensed table-top sortable" data-cookie-id-table="search_devices">

<!-- headers -->
<thead>
<tr id="searchHeader">
    <th data-field="hostname" data-sortable="true"><?php print _('Hostname'); ?></th>
    <th data-field="description" data-sortable="true"><?php print _('Description'); ?></th>
    <th data-field="type" data-sortable="true"><?php print _('Type'); ?></th>
    <?php
    if (is_array($custom_device_fields)) {
        foreach ($custom_device_fields as $field) {
            if (! in_array($field['name'], $hidden_device_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "    <th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
?>
    <th data-field="actions" data-sortable="false" data-switchable="false"></th>
</tr>
</thead>

<tbody>
<?php
if (count($result_devices) > 0) {
    // print devices
    foreach ($result_devices as $device) {
        // cast
        $device = (array) $device;

        print '<tr class="nolink">'."\n";
        print ' <td><dd><a class="btn btn-xs btn-default" href="'.create_link('tools', 'devices', $device['id']).'">'.$device['hostname'].'</a></dd></td>'."\n";
        print ' <td><dd>'.$device['description'].'</dd></td>'."\n";
        // devices.type defaults to 0, which has no deviceTypes row -> no type name
        print ' <td><dd>'.($type_hash[$device['type']] ?? '').'</dd></td>'."\n";
        // custom fields
        if (is_array($custom_device_fields)) {
            foreach ($custom_device_fields as $field) {
                if (! in_array($field['name'], $hidden_device_fields)) {
                    // what are we creating links to??
                    $device[$field['name']] = $Tools->create_links($device[$field['name']], $field['type']);
                    print "    <td class='hidden-xs hidden-sm'>";
                    $Tools->print_custom_field($field['type'], $device[$field['name']]);
                    print '</td>';
                }
            }
        }
        // actions
        print "<td class='actions'>";
        $links = [];
        if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
            $links[] = ['type' => 'header', 'text' => _('View')];
            $links[] = ['type' => 'link', 'text' => _('Show Device'), 'href' => create_link('tools', 'devices', $device['id']), 'icon' => 'eye', 'visible' => 'dropdown'];
            $links[] = ['type' => 'divider'];
        }
        if ($User->get_module_permissions('devices') >= User::ACCESS_RW) {
            $links[] = ['type' => 'header', 'text' => _('Manage')];
            $links[] = ['type' => 'link', 'text' => _('Edit Device'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/devices/edit.php' data-action='edit' data-switchid='{$device['id']}'", 'icon' => 'pencil'];
        }
        if ($User->get_module_permissions('devices') >= User::ACCESS_RWA) {
            $links[] = ['type' => 'link', 'text' => _('Delete Device'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/devices/edit.php' data-action='delete' data-switchid='{$device['id']}'", 'icon' => 'times'];
        }
        // print links
        print $User->print_actions($User->user->compress_actions, $links);
        print '</td>';
        print '</tr>'."\n";
    }
}
?>
</tbody>
</table>
<?php
if (count($result_devices) == 0) {
    $Result->warn('info', _('No results'));
}
