<?php

/**
 * Script to edit / add / delete APIs and keys
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// fetch all APIs
$all_apis = $Admin->fetch_all_objects('api');

// app security texts
$app_perms_text = ['SSL with User token' => 'ssl_token', 'SSL with App code token' => 'ssl_code', 'Encrypted' => 'crypt', 'User token' => 'none'];

?>

<!-- display existing groups -->
<h4><?php print _('API management'); ?></h4>
<hr><br>

<!-- only IF aPI enabled -->
<?php if ($User->settings->api == 1) { ?>
    <!-- Add new -->
    <button class='btn btn-sm btn-default open_popup' style="margin-bottom:10px;" data-script='app/admin/api/edit.php' data-class='700' data-action='add'><i class='fa fa-plus'></i> <?php print _('Create API key'); ?></button>

    <?php
    /* print existing APIs */
    if ($all_apis !== false) {
        print "<div class='clearfix'></div>";
        print '<div class="panel panel-default" style="width:auto;border-bottom: 1px solid rgba(255, 255, 255, 0.1) !important;float:left">';
        print '<table id="userPrint" class="table nosearch sortable sorted table-striped table-top table-auto" data-cookie-id-table="admin_api">';
        // headers
        print '<thead>';
        print '<tr>';
        print '<th data-field="app_id" data-sortable="true">'._('App id').'</th>';
        print '<th data-field="app_code" data-sortable="true">'._('App code').'</th>';
        print '<th data-field="app_permissions" data-sortable="true">'._('App permissions').'</th>';
        print '<th data-field="app_security" data-sortable="true">'._('App security').'</th>';
        print '<th data-field="app_lock_type" data-sortable="true">'._('Transaction locking').'</th>';
        print '<th data-field="app_lock_wait" data-sortable="true">'._('Lock timeout').'</th>';
        print '<th data-field="app_nest_custom_fields" data-sortable="true">'._('Nest custom fields').'</th>';
        print '<th data-field="app_show_links" data-sortable="true">'._('Show links').'</th>';
        print '<th data-field="app_comment" data-sortable="true">'._('Comment').'</th>';
        print '<th data-field="app_last_access" data-sortable="true">'._('Last access').'</th>';
        print '<th data-field="actions" data-sortable="false" data-switchable="false"></th>';
        print '</tr>';
        print '</thead>';

        // loop
        print '<tbody>';
        foreach ($all_apis as $a) {
            // cast
            $a = (array) $a;

            // set class
            $class = $a['app_permissions'] == 0 || (Config::ValueOf('api_allow_unsafe') !== true && $a['app_security'] == 'none') ? 'alert-danger' : '';

            print '<tr class="'.$class.'">'."\n";

            print '    <td>'.$a['app_id'].'</td>'."\n";
            print '    <td>'.$a['app_code'].'</td>'."\n";

            // reformat permissions
            if ($a['app_permissions'] == 0) {
                $a['app_permissions'] = _('Disabled');
            } elseif ($a['app_permissions'] == 1) {
                $a['app_permissions'] = _('Read');
            } elseif ($a['app_permissions'] == 2) {
                $a['app_permissions'] = _('Read / Write');
            } elseif ($a['app_permissions'] == 3) {
                $a['app_permissions'] = _('Read / Write / Admin');
            }

            // wait update
            $a['app_lock_wait'] = $a['app_lock_type'] != 'Disabled' ? $a['app_lock_wait'].' sec' : '/';
            $a['app_nest_custom_fields'] = $a['app_nest_custom_fields'] == 1 ? _('Yes') : _('No');
            $a['app_show_links'] = $a['app_show_links'] == 1 ? _('Yes') : _('No');

            $a['app_security'] = array_search($a['app_security'], $app_perms_text);

            $a['app_last_access'] = strlen((string) $a['app_last_access']) == 0 ? 'Never' : $a['app_last_access'];

            print '    <td>'.$a['app_permissions'].'</td>'."\n";
            print '    <td>'.$a['app_security'].'</td>'."\n";
            print '    <td>'.$a['app_lock_type'].'</td>'."\n";
            print '    <td>'.$a['app_lock_wait'].'</td>'."\n";
            print '    <td>'.$a['app_nest_custom_fields'].'</td>'."\n";
            print '    <td>'.$a['app_show_links'].'</td>'."\n";
            print '    <td>'.$a['app_comment'].'</td>'."\n";
            print '    <td>'.$a['app_last_access'].'</td>'."\n";

            // add/remove APIs
            print "    <td class='actions'>";
            print "    <div class='btn-group'>";
            print "        <button class='btn btn-xs btn-default open_popup' data-script='app/admin/api/edit.php' data-class='700' data-action='edit' data-appid='$a[id]' rel='tooltip' title='"._('edit app details')."'><i class='fa fa-pencil'></i></button>";
            print "        <button class='btn btn-xs btn-default open_popup' data-script='app/admin/api/edit.php' data-class='700' data-action='delete' data-appid='$a[id]' rel='tooltip' title='"._('remove app')."'><i class='fa fa-times'></i></button>";
            print '    </div>';
            print '</td>';

            print '</tr>'."\n";
        }
        print '</tbody>';
        print '</table>';
        print '</div>';
        print "<div class='clearfix'></div>";
    } else {
        $Result->warn('info alert-nomargin', _('No Apps available').'!');
    }
    ?>

    <h4><?php print _('API documentation'); ?></h4>
    <a href="http://phpipam.net/api-documentation/" target="_blank">http://phpipam.net/api-documentation/</a>

    <?php
} else {
    $Result->warn('info', _('Please enable API module under server management'));
}
