 <h4><?php print _('List of PSTN prefixes'); ?></h4>
<hr>

<div class="btn-group">
    <?php if ($User->get_module_permissions('pstn') >= User::ACCESS_RWA) { ?>
    <a href="" class='btn btn-sm btn-default editPSTN' data-action='add' data-id='0' style='margin-bottom:10px;'><i class='fa fa-plus'></i> <?php print _('Add prefix'); ?></a>
    <?php }?>
</div>
<br>

<?php

/**
 * Script to print locations
 ***************************/

// verify that user is logged in
$User->check_user_session();

// perm check
if ($User->get_module_permissions('pstn') == User::ACCESS_NONE) {
    $Result->warn('danger', _('You do not have permissions to access this module'));
}
// check that location support isenabled
elseif ($User->settings->enablePSTN != '1') {
    $Result->warn('danger', _('PSTN prefixes module disabled.'));
} else {
    // fetch all locations
    $all_prefixes = $Tools->fetch_all_prefixes();

    $colspan = $User->get_module_permissions('pstn') >= User::ACCESS_RWA ? 9 : 8;

    // table
    print "<table id='manageSubnets' class='table sortable sorted table-striped table-top table-td-top' data-cookie-id-table='pstn_p'>";
    // headers
    print '<thead>';
    print '<tr>';
    print ' <th data-sortable="true">'._('Prefix').'</th>';
    print ' <th data-sortable="true">'._('Name').'</th>';
    print ' <th data-sortable="true">'._('Range').'</th>';
    print ' <th data-sortable="true">'._('Start').'</th>';
    print ' <th data-sortable="true">'._('Stop').'</th>';
    print ' <th data-sortable="true">'._('Numbers').'</th>';
    if ($User->get_module_permissions('devices') >= User::ACCESS_RW) {
        print ' <th data-sortable="true">'._('Device').'</th>';
    }
    if (is_array($custom)) {
        foreach ($custom as $field) {
            if (! in_array($field['name'], $hidden_custom_fields)) {
                print "<th data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
                $colspan++;
            }
        }
    }
    if ($User->get_module_permissions('pstn') >= User::ACCESS_RW) {
        print " <th data-switchable='false' style='width:80px'></th>";
    }
    print '</tr>';
    print '</thead>';

    print '<tbody>';

    // if none than print
    if ($all_prefixes === false) {
        print '<tr>';
        print " <td colspan='$colspan'>".$Result->warn('info', _('No PSTN prefixes configured'), false, true).'</td>';
        print '</tr>';
    } else {
        $html = $Tools->print_menu_prefixes($User->user, $all_prefixes, $custom);
        if ($html !== false) {
            print implode("\n", $html);
        } else {
            print '<tr>';
            print " <td colspan='$colspan'>".$Result->warn('info', _('No PSTN prefixes available'), false, true).'</td>';
            print '</tr>';
        }
    }
    print '</tbody>';
    print '</table>';
}
