<?php

// verify that user is logged in
$User->check_user_session();

// perm check
if ($User->get_module_permissions('vaults') == User::ACCESS_NONE) {
    $Result->warn('danger', _('You do not have permissions to access this module'));
} else {
    // title
    print '<h4>'._('Vaults').'</h4><hr>';

    // fetch vaults
    $all_vaults = $Tools->fetch_all_objects('vaults');

    // get custom fields
    $custom_fields_v = $Tools->fetch_custom_fields('vaults');

    // create new Vault
    if ($User->get_module_permissions('vaults') >= User::ACCESS_RWA) {
        print "<button class='btn btn-sm btn-default open_popup' style='margin-bottom:10px;' data-script='app/admin/vaults/edit.php' data-class='700' data-action='add'><i class='fa fa-plus'></i> "._('Create Vault').'</button>';
    }

    // group by type
    $all_vault_types = ['certificates' => [], 'passwords' => []];
    if (is_array($all_vaults)) {
        foreach ($all_vaults as $v) {
            $all_vault_types[$v->type][] = $v;
        }
    }

    // print
    foreach ($all_vault_types as $key => $all_vaults_grouped) {
        // title
        print "<h4 style='margin-top:30px;'>"._(ucwords((string) $key)).'</h4><hr>';

        print '<table id="userPrint" class="table sortable sorted table-striped table-auto" data-cookie-id-table="admin_vaults">';
        // headers
        print '<thead>';
        print '<tr>';
        print "<th data-sortable='true' data-width='300' data-width-unit='px'>"._('Name').'</th>';
        print "<th data-sortable='true' data-width='120' data-width-unit='px'>"._('Status').'</th>';
        print '<th data-sortable="true">'._('Description').'</th>';
        // custom
        if ($custom_fields_v !== []) {
            foreach ($custom_fields_v as $field) {
                print "    <th data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }

        print '<th data-switchable="false"></th>';
        print '</tr>';
        print '</thead>';

        // icon
        if ($key == 'passwords') {
            $icon = 'fa fa-key';
        } else {
            $icon = 'fa fa-certificate';
        }

        $notice = [];

        // loop
        print '<tbody>';

        if (is_array($all_vaults_grouped) && $all_vaults_grouped != []) {
            foreach ($all_vaults_grouped as $a) {
                // set link - use the same tier-aware check as every vault handler, so a
                // secret that is no longer usable cannot show this vault as unlocked
                $vault_unlocked = $User->Crypto->vault_session_secret($a) !== false;
                if ($vault_unlocked) {
                    $href = '<a class="btn btn-xs btn-success" href="'.create_link('tools', 'vaults', $a->id).'">'.$a->name.'</a>';
                    $status = 'Unlocked';
                } else {
                    $href = '<a class="btn btn-xs btn-default open_popup" data-script="app/admin/vaults/unlock.php" data-class="500" data-id="'.$a->id.'">'.$a->name.'</a>';
                    $status = 'Locked';
                }

                print '<tr class="text-top">';
                print '    <td><i class="'.$icon.'"></i> '.$href.'</td>';
                print '    <td>'._($status).'</td>';
                print '    <td class="text-muted">'.($a->description ?? '').'</td>'.PHP_EOL;

                // custom fields
                if ($custom_fields_v !== []) {
                    foreach ($custom_fields_v as $field) {
                        print "<td class='hidden-xs hidden-sm hidden-md'>";

                        // fix for text
                        if ($status == 'Unlocked') {
                            if ($field['type'] == 'text') {
                                $field['type'] = 'varchar(255)';
                            }

                            $Tools->print_custom_field($field['type'], $a->{$field['name']}, "\n", '<br>');
                        } else {
                            print '********';
                        }

                        print '</td>';
                    }
                }

                // add/remove vaults
                print "    <td class='actions'>";
                print "    <div class='btn-group'>";
                if ($vault_unlocked) {
                    print "        <button class='btn btn-xs btn-success open_popup' data-script='app/admin/vaults/lock.php' data-class='500' data-id='{$a->id}' data-csrf_cookie='{$User->Crypto->csrf_session_token()}' rel='tooltip' title='"._('Lock Vault')."'><i class='fa fa-lock'></i></button>";
                } else {
                    print "        <button class='btn btn-xs btn-default open_popup' data-script='app/admin/vaults/unlock.php' data-class='500' data-id='{$a->id}' rel='tooltip' title='"._('Unlock Vault')."'><i class='fa fa-unlock'></i></button>";
                }

                if ($User->get_module_permissions('vaults') >= User::ACCESS_RW) {
                    print "        <button class='btn btn-xs btn-default open_popup' data-script='app/admin/vaults/edit.php' data-class='700' data-action='edit' data-id='{$a->id}' data-csrf_cookie='{$User->Crypto->csrf_session_token()}' rel='tooltip' title='"._('Edit Vault details')."'><i class='fa fa-pencil'></i></button>";
                }

                if ($User->get_module_permissions('vaults') >= User::ACCESS_RWA) {
                    print "        <button class='btn btn-xs btn-default open_popup' data-script='app/admin/vaults/edit.php' data-class='700' data-action='delete' data-id='{$a->id}' data-csrf_cookie='{$User->Crypto->csrf_session_token()}' rel='tooltip' title='"._('Remove Vault')."'><i class='fa fa-times'></i></button>";
                }

                print '    </div>';
                print '</td>';

                print '</tr>'."\n";
            }
        } else {
            $notice[] = $Result->warn('info', _('No vaults created'), false, true);
        }

        print '</tbody>';
        print '</table>';

        foreach ($notice as $n) {
            print $n;
        }
    }
}
