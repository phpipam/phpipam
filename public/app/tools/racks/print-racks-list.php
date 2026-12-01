<?php

/**
 * Script to print racks
 ***************************/

// verify that user is logged in
$User->check_user_session();
// verify module permissions
$User->check_module_permissions('racks', User::ACCESS_R, true);
?>

<?php

// check that rack support isenabled
if ($User->settings->enableRACK != '1') {
    $Result->warn('danger', _('RACK management disabled.'));
} else {
    // init racks object
    $Racks = new phpipam_rack($Database);

    // fetch racks
    $User->settings->enableLocations == '1' ? $Racks->fetch_all_racks(true) : $Racks->fetch_all_racks(false);

    // table
    print "<table class='table sortable sorted table-striped table-top table-td-top' data-cookie-id-table='racks_list'>";
    // headers
    print '<thead>';
    print '<tr>';
    print ' <th data-sortable="true">'._('Name').'</th>';
    // location is printed as a column, not as a full-width caption row inside <tbody>: such a row
    // is parsed as an ordinary record, so the first click on any header detaches every rack from
    // its location group.
    if ($User->settings->enableLocations == '1') {
        print ' <th data-field="location" data-sortable="true">'._('Location').'</th>';
    }
    print ' <th data-sortable="true">'._('Size').'</th>';
    print ' <th data-sortable="true">'._('Row').'</th>';
    print ' <th data-sortable="true">'._('Back side').'</th>';
    print ' <th data-sortable="true">'._('Devices').'</th>';
    print ' <th data-sortable="true">'._('Description').'</th>';

    if ($User->settings->enableCustomers == '1') {
        print ' <th data-field="customer" data-sortable="true">'._('Customer').'</th>'."\n";
    }
    if (is_array($custom)) {
        foreach ($custom as $field) {
            if (! in_array($field['name'], $hidden_custom_fields)) {
                print "<th class='hidden-xs hidden-sm hidden-md' data-sortable='true'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
    print " <th style='width:80px' data-switchable='false'></th>";
    print '</tr>';
    print '</thead>';

    print '<tbody>';
    // print
    if ($Racks->all_racks !== false) {
        // cache fetched locations, one query per location id
        $locations = [];

        // loop
        foreach ($Racks->all_racks as $r) {
            // back
            $r->back = $r->hasBack != '0' ? 'Yes' : 'No';
            // count contained devices
            $cnt = $Tools->count_database_objects('devices', 'rack', $r->id) + $Tools->count_database_objects('rackContents', 'rack', $r->id);

            // fix possible null
            if (is_blank($r->location)) {
                $r->location = 0;
            }

            // print
            print '<tr>';

            print " <td><a class='btn btn-xs btn-default' href='".create_link($GET->page, 'racks', $r->id)."'><i class='fa fa-bars prefix'></i> $r->name</a></td>";
            // location
            if ($User->settings->enableLocations == '1') {
                if ($r->location == 0) {
                    print ' <td>'._('No location').'</td>';
                } else {
                    if (! isset($locations[$r->location])) {
                        $locations[$r->location] = $Tools->fetch_object('locations', 'id', $r->location);
                    }
                    $location = $locations[$r->location];

                    if ($location === false) {
                        print ' <td>'._('Invalid location').'</td>';
                    } else {
                        print " <td><a href='".create_link($GET->page, 'locations', $location->id)."'>$location->name</a></td>";
                    }
                }
            }
            print " <td>$r->size U</td>";
            print " <td>$r->row</td>";
            print ' <td>'._($r->back).'</td>';
            print " <td>$cnt "._('devices').'</td>';
            print " <td>$r->description</td>";
            if ($User->settings->enableCustomers == '1') {
                $customer = $Tools->fetch_object('customers', 'id', $r->customer_id);
                print $customer === false ? '<td></td>' : "<td>{$customer->title} <a target='_blank' href='".create_link('tools', 'customers', unescape_input($customer->title))."'><i class='fa fa-external-link'></i></a></td>";
            }
            // custom
            if (is_array($custom)) {
                foreach ($custom as $field) {
                    if (! in_array($field['name'], $hidden_custom_fields)) {
                        print "<td class='hidden-xs hidden-sm hidden-md'>";
                        $Tools->print_custom_field($field['type'], $r->{$field['name']});
                        print '</td>';
                    }
                }
            }

            // links
            print "<td class='actions'>";
            $links = [];
            if ($User->get_module_permissions('racks') >= User::ACCESS_R) {
                $links[] = ['type' => 'header', 'text' => _('Show rack')];
                $links[] = ['type' => 'link', 'text' => _('Show rack'), 'href' => create_link($GET->page, 'racks', $r->id), 'icon' => 'eye', 'visible' => 'dropdown'];
                $links[] = ['type' => 'link', 'text' => _('Show popup'), 'href' => '', 'class' => 'showRackPopup', 'dataparams' => "data-rackId='$r->id' data-deviceId='0'", 'icon' => 'server'];
                $links[] = ['type' => 'divider'];
            }
            if ($User->get_module_permissions('racks') >= User::ACCESS_RW) {
                $links[] = ['type' => 'header', 'text' => _('Manage rack')];
                $links[] = ['type' => 'link', 'text' => _('Edit rack'), 'href' => '', 'class' => 'editRack', 'dataparams' => " data-action='edit' data-rackid='$r->id'", 'icon' => 'pencil'];
            }
            if ($User->get_module_permissions('racks') >= User::ACCESS_RWA) {
                $links[] = ['type' => 'link', 'text' => _('Delete rack'), 'href' => '', 'class' => 'editRack', 'dataparams' => " data-action='delete' data-rackid='$r->id'", 'icon' => 'times'];
                $links[] = ['type' => 'divider'];
            }
            // print links
            print $User->print_actions($User->user->compress_actions, $links);
            print '</td>';

            print '</tr>';
        }
    }
    print '</tbody>';
    print '</table>';

    if ($Racks->all_racks === false) {
        $Result->warn('info', _('No racks available'));
    }
}
