<h4><?php print _('List of all locations'); ?></h4>
<hr>

<?php
if ($User->get_module_permissions('locations') >= User::ACCESS_RW) {
    include __DIR__.'/menu.php';
}
?>


<?php

/**
 * Script to print locations
 ***************************/

// verify that user is logged in
$User->check_user_session();

// perm check
if ($User->get_module_permissions('locations') == User::ACCESS_NONE) {
    $Result->warn('danger', _('You do not have permissions to access this module'));
}
// check that location support isenabled
elseif ($User->settings->enableLocations != '1') {
    $Result->warn('danger', _('Locations module disabled.'));
} else {
    // fetch all locations
    $all_locations = $Tools->fetch_all_objects('locations', 'name');

    $colspan = 6;

    // table
    print "<table class='table sortable sorted table-striped table-top table-td-top' data-cookie-id-table='all_locations'>";
    // headers
    print '<thead>';
    print '<tr>';
    print ' <th data-sortable="true">'._('Name').'</th>';
    print ' <th data-sortable="true">'._('Objects').'</th>';
    print ' <th data-sortable="true">'._('Description').'</th>';
    print ' <th data-sortable="true">'._('Address').'</th>';
    print ' <th data-sortable="true">'._('Coordinates').'</th>';
    if (is_array($custom)) {
        foreach ($custom as $field) {
            if (! in_array($field['name'], $hidden_custom_fields)) {
                print "<th data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
                $colspan++;
            }
        }
    }
    if ($User->get_module_permissions('locations') >= User::ACCESS_RW) {
        print " <th data-switchable='false' style='width:80px'></th>";
    }
    print '</tr>';
    print '</thead>';

    print '<tbody>';

    // if none than print
    if ($all_locations === false) {
        print '<tr>';
        print " <td colspan='$colspan'>".$Result->warn('info', _('No Locations configured'), false, true).'</td>';
        print '</tr>';
    } else {
        foreach ($all_locations as $l) {
            // Do not count subnets and addresses in sections the user has no access to
            $cnt = $Tools->fetch_location_objects($l->id, true);

            // print
            print '<tr>';
            print " <td><a class='btn btn-xs btn-default' href='".create_link('tools', 'locations', $l->id)."'><i class='fa fa-map prefix'></i> $l->name</a></td>";
            print " <td><span class='badge badge1 badge5'>$cnt "._('objects').'</span></td>';
            // description
            $l->description = is_blank($l->description) ? '/' : $l->description;
            print " <td><span class='text-muted'>$l->description</span></td>";
            // address
            $l->address = is_blank($l->address) ? '/' : $l->address;
            print "<td>$l->address</td>";
            // coordinates
            if (! is_blank($l->lat) || is_blank($l->long)) {
                print "<td><span class='text-muted'>$l->lat / $l->long</span></td>";
            } else {
                print '<td>'.$Result->warn('warning', _('Location not set'), false, true).'</td>';
            }
            // custom
            if (is_array($custom)) {
                foreach ($custom as $field) {
                    if (! in_array($field['name'], $hidden_custom_fields)) {
                        print "<td class='hidden-xs hidden-sm hidden-md'>";
                        $Tools->print_custom_field($field['type'], $l->{$field['name']});
                        print '</td>';
                    }
                }
            }
            // actions
            if ($User->get_module_permissions('locations') >= User::ACCESS_RW) {
                print "<td class='actions'>";
                $links = [];
                $links[] = ['type' => 'header', 'text' => _('Show')];
                $links[] = ['type' => 'link', 'text' => _('Show location'), 'href' => create_link($GET->page, 'locations', $l->id), 'icon' => 'eye', 'visible' => 'dropdown'];
                $links[] = ['type' => 'divider'];

                $links[] = ['type' => 'header', 'text' => _('Manage')];
                $links[] = ['type' => 'link', 'text' => _('Edit location'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/locations/edit.php' data-action='edit'  data-id='$l->id'", 'icon' => 'pencil'];

                if ($User->get_module_permissions('locations') >= User::ACCESS_RWA) {
                    $links[] = ['type' => 'link', 'text' => _('Delete location'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/locations/edit.php' data-action='delete'  data-id='$l->id'", 'icon' => 'times'];
                    $links[] = ['type' => 'divider'];
                }
                // print links
                print $User->print_actions($User->user->compress_actions, $links);
                print '</td>';
            }

            print '</tr>';
        }
    }
    print '</tbody>';
    print '</table>';
}
