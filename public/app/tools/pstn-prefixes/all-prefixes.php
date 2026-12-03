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

    // table.sorted provides search, pagination and the column toggle ; it is deliberately NOT sortable
    // (no `sortable` class and no `data-sortable` headers) : the rows are printed as a prefix tree by
    // Tools::print_menu_prefixes(), which walks master/slave prefixes depth-first and indents each one
    // with the `level$count` classes and the `structure`/`structure-last` connector spans. bootstrap-table
    // reads every row in <tbody> as an independent record, so a header click would scatter the children
    // away from their parent and leave the indentation attached to the wrong prefix.
    print "<table id='manageSubnets' class='table sorted table-striped table-top table-td-top' data-cookie-id-table='pstn_p'>";
    // headers
    print '<thead>';
    print '<tr>';
    print ' <th>'._('Prefix').'</th>';
    print ' <th>'._('Name').'</th>';
    print ' <th>'._('Range').'</th>';
    print ' <th>'._('Start').'</th>';
    print ' <th>'._('Stop').'</th>';
    print ' <th>'._('Numbers').'</th>';
    // the header gates below must match the body gates in Tools::print_menu_prefixes() : the device
    // column is readable with devices ACCESS_R, the actions column is present for every user who can
    // read PSTN and its links are gated RW/RWA inside that method.
    if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
        print ' <th>'._('Device').'</th>';
    }
    if (is_array($custom)) {
        foreach ($custom as $field) {
            if (! in_array($field['name'], $hidden_custom_fields)) {
                print "<th class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
    if ($User->get_module_permissions('pstn') >= User::ACCESS_R) {
        print " <th data-switchable='false' style='width:80px'></th>";
    }
    print '</tr>';
    print '</thead>';

    print '<tbody>';

    $notice = [];
    if ($all_prefixes === false) {
        $notice[] = $Result->warn('info', _('No PSTN prefixes configured'), false, true);
    } else {
        $html = $Tools->print_menu_prefixes($User->user, $all_prefixes, $custom);
        if ($html !== false) {
            print implode("\n", $html);
        } else {
            $notice[] = $Result->warn('info', _('No PSTN prefixes available'), false, true);
        }
    }
    print '</tbody>';
    print '</table>';

    foreach ($notice as $n) {
        print $n;
    }
}
