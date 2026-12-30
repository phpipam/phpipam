<?php

/**
 * Script to print BGP
 ***************************/

// verify that user is logged in
$User->check_user_session();

if ($User->settings->enableRouting != '1') {
    $Result->die('danger', _('Routing module disabled.'));
}

// verify module permissions
$User->check_module_permissions('routing', User::ACCESS_R, true);

$csrf = $User->Crypto->csrf_session_token();
?>

<?php
// fetch all BGP entries
$all_bgp_entries = $Tools->fetch_all_objects('routing_bgp', 'peer_name', true);

// print link to manage
print "<div class='btn-group'>";
// add
if ($User->get_module_permissions('routing') >= User::ACCESS_RWA) {
    print "<a href='' class='btn btn-sm btn-default open_popup' data-script='app/admin/routing/edit-bgp.php' data-class='700' data-action='add' data-bgpid='' style='margin-bottom:10px;'><i class='fa fa-plus'></i> "._('Add peer').'</a>';
}
print "<a href='app/admin/import-export/export-bgp.php?csrf=$csrf' class='btn btn-sm btn-default' data-class='700' style='margin-bottom:10px;'><i class='fa fa-download'></i> "._('Export').'</a>';

print '</div>';

// colspan
$colspan = 7;
// table
print "<table class='table sortable sorted table-striped table-top table-td-top' data-cookie-id-table='routing_bgp_all'>";
// headers
print '<thead>';
print '<tr>';
print " <th data-field='peer_name' data-sortable='true'>"._('Peer name').'</th>';
print " <th data-field='peer_as' data-sortable='true'>"._('Peer AS').'</th>';
print " <th data-field='local_as' data-sortable='true'>"._('Local AS').'</th>';
print " <th data-field='peer_address' data-sortable='true' data-sorter='sortUnsignedInteger'>"._('Peer address').'</th>';
print " <th data-field='local_address' data-sortable='true' data-sorter='sortUnsignedInteger'>"._('Local address').'</th>';
print " <th data-field='bgp_type' data-sortable='true'>"._('BGP type').'</th>';
print ' <th data-field="cnt" data-sortable="true">'._('Subnets').'</th>';
if (is_array($custom_bgp)) {
    foreach ($custom_bgp as $field) {
        if (! in_array($field['name'], $hidden_custom_fields_bgp)) {
            $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
            print "<th class='hidden-xs hidden-sm hidden-md' data-field='$cf_token' data-sortable='true'>".$Tools->print_custom_field_name($field['name']).'</th>';
            $colspan++;
        }
    }
}
print " <th data-field='actions' style='width:80px'></th>";
print '</tr>';
print '</thead>';

print '<tbody>';
// print
if ($all_bgp_entries !== false) {
    // set printed locations array
    $printed_locations = [];

    // loop
    foreach ($all_bgp_entries as $bgp) {
        // print
        print '<tr>';

        print " <td><a class='btn btn-xs btn-default' href='".create_link($GET->page, 'routing', 'bgp', $bgp->id)."'><i class='fa fa-exchange prefix'></i> $bgp->peer_name</a></td>";
        print " <td>$bgp->peer_as</td>";
        print " <td>$bgp->local_as</td>";
        print " <td><span data-sort-value='".$Tools->transform_to_decimal($bgp->peer_address)."' hidden></span>$bgp->peer_address</td>";
        print " <td><span data-sort-value='".$Tools->transform_to_decimal($bgp->local_address)."' hidden></span>$bgp->local_address</td>";
        print " <td>$bgp->bgp_type</td>";
        // subnets
        print ' <td>'.$Tools->fetch_routing_subnets('bgp', $bgp->id, true)[0]->cnt.'</td>';

        // custom
        if (is_array($custom_bgp)) {
            foreach ($custom_bgp as $field) {
                if (! in_array($field['name'], $hidden_custom_fields_bgp)) {
                    print "<td class='hidden-xs hidden-sm hidden-md'>";
                    $Tools->print_custom_field($field['type'], $bgp->{$field['name']});
                    print '</td>';
                }
            }
        }

        // links
        print "<td class='actions'>";
        $links = [];
        if ($User->get_module_permissions('routing') >= User::ACCESS_R) {
            $links[] = ['type' => 'header', 'text' => _('Show BGP')];
            $links[] = ['type' => 'link', 'text' => _('Show BGP'), 'href' => create_link($GET->page, 'routing', 'bgp', $bgp->id), 'icon' => 'eye', 'visible' => 'dropdown'];
            $links[] = ['type' => 'divider'];
        }
        if ($User->get_module_permissions('routing') >= User::ACCESS_RW) {
            $links[] = ['type' => 'header', 'text' => _('Manage BGP')];
            $links[] = ['type' => 'link', 'text' => _('Edit BGP'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/routing/edit-bgp.php' data-action='edit' data-class='700' data-bgpid='$bgp->id'", 'icon' => 'pencil'];
        }
        if ($User->get_module_permissions('routing') >= User::ACCESS_RWA) {
            $links[] = ['type' => 'link', 'text' => _('Delete BGP'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/routing/edit-bgp.php' data-action='delete' data-class='700' data-bgpid='$bgp->id'", 'icon' => 'times'];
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

if ($all_bgp_entries === false) {
    $Result->warn('info', _('No BGP information available'));
}
