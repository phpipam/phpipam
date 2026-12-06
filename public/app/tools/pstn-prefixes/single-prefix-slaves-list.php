<?php

// verify that user is logged in
$User->check_user_session();

// check that location support isenabled
if ($User->settings->enablePSTN != '1') {
    $Result->warn('danger', _('PSTN prefixes module disabled.'));
}
// perm check
elseif ($User->get_module_permissions('pstn') == User::ACCESS_NONE) {
    $Result->warn('danger', _('You do not have permissions to access this module'));
} else {
    // colspan for the free-space ("N Unused") rows : Prefix, Name, Range, Start, Stop and Objects,
    // plus the Device column when the devices module is readable and the actions column for anyone who
    // can read PSTN (its edit/delete links are gated RW/RWA below) ; the custom fields add to it
    $colspan = 6;
    if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
        $colspan++;
    }

    if ($User->get_module_permissions('pstn') >= User::ACCESS_R) {
        $colspan++;
    }

    // table.sorted provides search, pagination and the column toggle ; it is deliberately NOT sortable
    // (no `sortable` class and no `data-sortable` headers) : the free-space rows printed below are
    // interleaved with the prefixes, and bootstrap-table reads every row in <tbody> as an ordinary
    // record, so a header click would sort those full-width "Unused" rows away from the gap they fill.
    print "<table id='manageSubnets' class='ipaddresses table sorted table-striped table-top table-td-top' data-cookie-id-table='pstn_prefixes'>";
    // headers
    print '<thead>';
    print '<tr>';
    print ' <th>'._('Prefix').'</th>';
    print ' <th>'._('Name').'</th>';
    print ' <th>'._('Range').'</th>';
    print ' <th>'._('Start').'</th>';
    print ' <th>'._('Stop').'</th>';
    print ' <th>'._('Objects').'</th>';
    if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
        print ' <th>'._('Device').'</th>';
    }

    if (is_array($custom)) {
        foreach ($custom as $field) {
            if (! in_array($field['name'], $hidden_custom_fields)) {
                print "<th class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
                $colspan++;
            }
        }
    }

    if ($User->get_module_permissions('pstn') >= User::ACCESS_R) {
        print " <th data-switchable='false' style='width:80px'></th>";
    }

    print '</tr>';
    print '</thead>';

    print '<tbody>';

    // if none than print
    if ($subprefixes !== false) {
        // add raw before loop
        foreach ($subprefixes as $sp) {
            // number to raw - just number
            $sp->prefix_raw = $Tools->prefix_normalize($sp->prefix);
            $sp->prefix_raw_start = $Tools->prefix_normalize($sp->prefix.$sp->start);
            $sp->prefix_raw_stop = $Tools->prefix_normalize($sp->prefix.$sp->stop);
        }

        // print
        foreach ($subprefixes as $k => $sp) {
            // search for free space at beginning
            if ($User->user->hideFreeRange != 1) {
                if ($k == 0 && $sp->prefix_raw_start !== $prefix->prefix_raw_start) {
                    print '<tr>';
                    print " <td class='unused'></td>";
                    print " <td class='unused' colspan='".($colspan - 1)."'>".($sp->prefix_raw_start - $prefix->prefix_raw_start).' '._('Unused').'</td>';
                    print '</tr>';
                }
            }

            print '<tr>';
            // prefix, name
            print "    <td><a href='".create_link($GET->page, 'pstn-prefixes', $sp->id)."'>  ".$sp->prefix.'</a></td>';
            print "    <td><strong>$sp->name</strong></td>";
            // range
            print ' <td>'.$sp->prefix.$sp->start.'<br>'.$sp->prefix.$sp->stop.'</td>';
            // start/stop
            print '    <td>'.$sp->start.'</td>';
            print '    <td>'.$sp->stop.'</td>';
            // count slaves
            $cnt_sl = $Tools->count_database_objects('pstnPrefixes', 'master', $sp->id);
            if ($cnt_sl != 0) {
                $cnt = $cnt_sl.' Prefixes';
            } else {
                $cnt = $Tools->count_database_objects('pstnNumbers', 'prefix', $sp->id).' Addresses';
            }

            print "    <td><span class='badge badge1 badge5'>".$cnt.'</span></td>';

            // device
            if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
                $device = ($sp->deviceId == 0 || empty($sp->deviceId)) ? false : true;
                if ($device === false) {
                    print '    <td>/</td>'."\n";
                } else {
                    $device = $Tools->fetch_object('devices', 'id', $sp->deviceId);
                    if ($device !== false) {
                        print "    <td><a href='".create_link('tools', 'devices', $device->id)."'>".$device->hostname.'</a></td>'."\n";
                    } else {
                        print '    <td>/</td>'."\n";
                    }
                }
            }

            // custom
            if (is_array($custom)) {
                foreach ($custom as $field) {
                    // hidden?
                    if (! in_array($field['name'], $hidden_custom_fields)) {
                        print "<td class='hidden-xs hidden-sm hidden-md'>";
                        $Tools->print_custom_field($field['type'], $sp->{$field['name']});
                        print '</td>';
                    }
                }
            }

            if ($User->get_module_permissions('pstn') >= User::ACCESS_R) {
                print "    <td class='actions' style='padding:0px;'>";

                $links = [];
                $links[] = ['type' => 'header', 'text' => _('Show')];
                $links[] = ['type' => 'link', 'text' => _('View prefix'), 'href' => create_link($GET->page, 'pstn-prefixes', $sp->id), 'icon' => 'eye', 'visible' => 'dropdown'];

                if ($User->get_module_permissions('pstn') >= User::ACCESS_RW) {
                    $links[] = ['type' => 'header', 'text' => _('Manage')];
                    $links[] = ['type' => 'link', 'text' => _('Edit prefix'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/tools/pstn-prefixes/edit.php' data-class='700' data-action='edit' data-id='$sp->id'", 'icon' => 'pencil'];
                }

                if ($User->get_module_permissions('pstn') >= User::ACCESS_RWA) {
                    $links[] = ['type' => 'link', 'text' => _('Delete prefix'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/tools/pstn-prefixes/edit.php' data-class='700' data-action='delete' data-id='$sp->id'", 'icon' => 'times'];
                }

                print $User->print_actions($User->user->compress_actions, $links);

                print '    </td>';
            }

            print '</tr>';

            // search for free numbers in middle and end
            if ($User->user->hideFreeRange != 1) {
                if ($k != count($subprefixes) - 1 && (($subprefixes[$k + 1]->prefix_raw_start - $sp->prefix_raw_stop) != 1)) {
                    print '<tr>';
                    print " <td class='unused'></td>";
                    print " <td class='unused' colspan='".($colspan - 1)."'>".($subprefixes[$k + 1]->prefix_raw_start - $sp->prefix_raw_stop - 1).' '._('Unused').'</td>';
                    print '</tr>';
                }

                // the last gap runs from the last sub-prefix stop to the stop of this prefix ; $sp is
                // the row variable here, $n belongs to the numbers list and is not set on this page
                if ($k == count($subprefixes) - 1 && (($prefix->prefix_raw_stop - $sp->prefix_raw_stop) != 1)) {
                    print '<tr>';
                    print " <td class='unused'></td>";
                    print " <td class='unused' colspan='".($colspan - 1)."'>".($prefix->prefix_raw_stop - $sp->prefix_raw_stop).' '._('Unused').'</td>';
                    print '</tr>';
                }
            }
        }
    }

    print '</tbody>';
    print '</table>';

    if ($subprefixes === false) {
        $Result->warn('info', _('No PSTN prefixes configured'));
    }
}
