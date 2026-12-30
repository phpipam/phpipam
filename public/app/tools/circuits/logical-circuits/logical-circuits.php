<script>
/* fix for ajax-loading tooltips */
$('body').tooltip({ selector: '[rel=tooltip]' });
</script>

<?php

/**
 * Script to display circuits
 */

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('circuits', User::ACCESS_R, true, false);

// get custom fields
$custom_fields = $Tools->fetch_custom_fields('circuitsLogical');
// filter circuits or fetch print all?
$circuits = $Tools->fetch_all_objects('circuitsLogical', 'logical_cid');
$circuit_types = $Tools->fetch_all_objects('circuitTypes', 'ctname');
$circuit_types = is_array($circuit_types) ? $circuit_types : [];
$type_hash = [];
foreach ($circuit_types as $t) {
    $type_hash[$t->id] = $t->ctname;
}

// title
print '<h4>'._('List of logical circuits').'</h4>';
print '<hr>';

// print link to manage
print "<div class='btn-group'>";
// add
if ($User->get_module_permissions('circuits') >= User::ACCESS_RWA) {
    print "<a href='' class='btn btn-sm btn-default open_popup' data-script='app/admin/circuits/edit-logical-circuit.php' data-class='700' data-action='add' data-circuitid='' style='margin-bottom:10px;'><i class='fa fa-plus'></i> "._('Add logical circuit').'</a>';
}
print '</div>';

// table
print '<table id="userPrint" class="table sortable sorted table-striped table-top" data-cookie-id-table="all_logical_circuits">';

// headers
print '<thead>';
print '<tr>';
print '    <th data-field="logical_cid" data-sortable="true">'._('Circuit ID').'</th>';
print '    <th data-field="purpose" data-sortable="true">'._('Purpose').'</th>';
print '    <th data-field="member_count" data-sortable="true">'._('Circuit Count').'</th>';
print '    <th data-field="members" data-sortable="true">'._('Members').'</th>';
print '    <th data-field="comments" data-sortable="true">'._('Comment').'</th>';
$colspanCustom = 0;
if (is_array(@$custom_fields)) {
    foreach ($custom_fields as $field) {
        if (! in_array($field['name'], $hidden_logical_fields)) {
            $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
            print "<th class='hidden-sm hidden-xs hidden-md' data-field='$cf_token' data-sortable='true'>".$Tools->print_custom_field_name($field['name']).'</th>';
            $colspanCustom++;
        }
    }
}
print '    <th class="actions" data-field="actions" data-switchable="false"></th>';
print '</tr>';
print '</thead>';

print '<tbody>';
// result
if ($circuits !== false) {
    foreach ($circuits as $circuit) {
        // print details
        print '<tr>';
        print "    <td style='vertical-align:top !important;'><a class='btn btn-xs btn-default' href='".create_link($GET->page, 'circuits', 'logical', $circuit->id)."'><i class='fa fa-random prefix'></i> $circuit->logical_cid</a></td>";
        print '    <td>'.$circuit->purpose.'</td>';
        print '    <td>'.$circuit->member_count.'</td>';
        // members
        print '    <td>';
        $member_circuits = $Tools->fetch_all_logical_circuit_members($circuit->id);
        if ($member_circuits !== false) {
            foreach ($member_circuits as $mc) {
                print "<a class='btn btn-xs btn-default' href='".create_link($GET->page, 'circuits', $mc->id)."'><i class='fa fa-random prefix' style='border:none;'></i> $mc->cid</a><br>";
            }
        } else {
            print "<span class='text-muted'>"._('No members').'</span>';
        }
        print '    <td>'.$circuit->comments.'</td>';
        print '    </td>';
        // custom
        if (is_array(@$custom_fields)) {
            foreach ($custom_fields as $field) {
                if (! in_array($field['name'], $hidden_logical_fields)) {
                    // create html links
                    $circuit->{$field['name']} = $User->create_links($circuit->{$field['name']}, $field['type']);

                    print "<td class='hidden-xs hidden-sm hidden-md'>".$circuit->{$field['name']}.'</td>';
                }
            }
        }

        // actions
        print "<td class='actions'>";
        $links = [];
        if ($User->get_module_permissions('circuits') >= User::ACCESS_R) {
            $links[] = ['type' => 'header', 'text' => _('Show circuit')];
            $links[] = ['type' => 'link', 'text' => _('View'), 'href' => create_link($GET->page, 'circuits', 'logical', $circuit->id), 'icon' => 'eye', 'visible' => 'dropdown'];
            $links[] = ['type' => 'divider'];
        }
        if ($User->get_module_permissions('circuits') >= User::ACCESS_RW) {
            $links[] = ['type' => 'header', 'text' => _('Manage circuit')];
            $links[] = ['type' => 'link', 'text' => _('Edit circuit'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/circuits/edit-logical-circuit.php' data-class='700' data-action='edit' data-circuitid='$circuit->id'", 'icon' => 'pencil'];
        }
        if ($User->get_module_permissions('circuits') >= User::ACCESS_RWA) {
            $links[] = ['type' => 'link', 'text' => _('Delete circuit'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "  data-script='app/admin/circuits/edit-logical-circuit.php' data-class='700' data-action='delete' data-circuitid='$circuit->id'", 'icon' => 'times'];
        }
        // print links
        print $User->print_actions($User->user->compress_actions, $links);
        print '</td>';

        print '</tr>'."\n";
    }
}
print '</tbody>';
print '</table>';

if ($circuits === false) {
    $Result->warn('info', _('No results').'!');
}
