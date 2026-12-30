<?php

/**
 * Script to edit / add / delete groups
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// fetch all APIs
$groups = $Admin->fetch_all_objects('userGroups', 'g_name');

// fetch all admin users
$admins = $Admin->fetch_multiple_objects('users', 'role', 'Administrator');

// fetch all auth methods
$auth_methods = $Admin->fetch_all_objects('usersAuthMethod');
if ($auth_methods !== false) {
    foreach ($auth_methods as $k => $m) {
        if ($m->type != 'AD' && $m->type != 'LDAP') {
            unset($auth_methods[$k]);
        }
    }
    // none
    if (count($auth_methods) == 0) {
        $auth_methods = false;
    }
}

// fetch custom fields
$custom = $Tools->fetch_custom_fields('userGroups');

/* check customfields */
$ffields = db_json_decode($User->settings->hiddenCustomFields, true);
$ffields = is_array(@$ffields['userGroups']) ? $ffields['userGroups'] : [];

// Columns in print order ; the Administrators row pads from this list.
$group_table_columns = ['g_name', 'belonging_users', 'section_permissions'];
if (is_array(@$custom)) {
    foreach ($custom as $field) {
        if (! in_array($field['name'], $ffields)) {
            // custom field names are unvalidated, so keep the token to safe characters
            $group_table_columns[] = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
        }
    }
}
$group_table_columns[] = 'view_users';
$group_table_columns[] = 'edit_group';

// One empty cell for every column except those named in $skip.
$print_row_pad = function (array $columns, string $class, array $skip = []) {
    foreach ($columns as $column) {
        if (! in_array($column, $skip, true)) {
            print "\t<td class='".$class."'></td>";
        }
    }
};
?>


<!-- display existing groups -->
<h4><?php print _('Group management'); ?></h4>
<hr><br>

<!-- Add new -->
<div class="btn-group">
    <button class='btn btn-sm btn-default open_popup' data-script='app/admin/groups/edit-group.php' data-class='700' data-action='add'><i class='fa fa-plus'></i> <?php print _('Create group'); ?></button>
    <?php if ($auth_methods !== false) { ?>
    <button class='btn btn-sm btn-default adLookup'><i class='fa fa-search'></i> <?php print _('Search domain groups'); ?></button>
    <?php } ?>
</div>

<!-- table -->
<table id="userPrint" class="table sortable sorted table-striped table-top" data-cookie-id-table="admin_groups">

<!-- Headers -->
<thead>
<tr>
    <th data-field="g_name" data-sortable="true"><?php print _('Group'); ?></th>
    <th data-field="belonging_users" data-sortable="true"><?php print _('Belonging users'); ?></th>
    <th data-field="section_permissions" data-sortable="true"><?php print _('Section permissions'); ?></th>
    <?php
    if (is_array(@$custom)) {
        foreach ($custom as $field) {
            if (! in_array($field['name'], $ffields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print '<th data-field="'.$cf_token.'" data-sortable="true">'.$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
?>
    <th data-field="view_users" data-switchable="false"></th>
    <th data-field="edit_group" data-switchable="false"></th>
</tr>
</thead>

<tbody>
<tr>
    <td>
        <span class='badge badge1 badge-white'><?php print _('Administrators'); ?></span><br>
        <span class="muted"><?php print _('Administrator level users'); ?></span>
    </td>
    <td>
    <?php
foreach ($admins as $user) {
    print '<img src="css/images/userVader.png" alt="Standard user icon" rel="tooltip" title="" data-original-title="User"> '."<a href='".create_link('administration', 'users', $user->id)."'>".$user->real_name.'</a><br>';
}
?>
    </td>
    <td><?php print _('All sections:'); ?> <span class="badge badge1 badge5"><?php print _('Read / Write'); ?></span></td>
    <?php $print_row_pad($group_table_columns, '', ['g_name', 'belonging_users', 'section_permissions']); ?>
</tr>
<?php
/* print existing sections */
if (is_array($groups)) {
    foreach ($groups as $g) {
        // cast
        $g = (array) $g;

        print '<tr>'."\n";
        print '    <td>';
        print '        <span class="badge badge1 badge-white">'.$g['g_name'].'</span><br>'."\n";
        print '        <span class="muted">'.$g['g_desc'].'</span></td>'."\n";
        // users in group
        print '    <td>';
        $u = $Admin->group_fetch_users($g['g_id']);
        if (is_array($u) && $u != []) {
            foreach ($u as $name) {
                // get details
                $user = $Admin->fetch_object('users', 'id', $name);
                print '<img src="css/images/userTrooper.png" alt="Standard user icon" rel="tooltip" title="" data-original-title="User"> '."<a href='".create_link('administration', 'users', $user->id)."'>".$user->real_name.'</a><br>';
            }
        } else {
            print "<span class='text-muted'>"._('No users').'</span>';
        }
        print '</td>';

        // section permissions
        print '    <td>';
        $permissions = $Sections->get_group_section_permissions($g['g_id']);
        if (is_array($permissions)) {
            foreach ($permissions as $sec => $perm) {
                // reformat permissions
                $perm = $Subnets->parse_permissions($perm);
                print $sec." : <span class='badge badge1 badge5'>".$perm.'</span><br>';
            }
        }
        print '</td>';

        // custom
        if (is_array($custom)) {
            foreach ($custom as $field) {
                if (! in_array($field['name'], $ffields)) {
                    print "<td class='hidden-xs hidden-sm hidden-md'>";
                    $Tools->print_custom_field($field['type'], $g[$field['name']]);
                    print '</td>';
                }
            }
        }

        // add/remove users
        print "    <td class='actions'>";
        print "    <div class='btn-group'>";
        print "        <a class='btn btn-xs btn-default open_popup' data-script='app/admin/groups/add-users.php' data-class='700' data-action='add' data-g_id='$g[g_id]' rel='tooltip' data-container='body'  title='"._('add users to this group')."'><i class='fa fa-plus'></i></a>";
        print "        <a class='btn btn-xs btn-default open_popup' data-script='app/admin/groups/remove-users.php' data-class='700' data-action='remove' data-g_id='$g[g_id]' rel='tooltip' data-container='body'  title='"._('remove users from this group')."'><i class='fa fa-minus'></i></a>";
        print '    </div>';
        print '</td>';

        // edit, delete
        print "<td class='actions'>";
        print "    <div class='btn-group'>";
        print "        <a class='btn btn-xs btn-default open_popup' data-script='app/admin/groups/edit-group.php' data-class='700' data-action='edit' data-id='$g[g_id]'><i class='fa fa-pencil'></i></a>";
        print "        <a class='btn btn-xs btn-default open_popup' data-script='app/admin/groups/edit-group.php' data-class='700' data-action='delete' data-id='$g[g_id]'><i class='fa fa-times'></i></a>";
        print '    </div>';
        print '</td>';

        print '</tr>'."\n";
    }
}

?>
</tbody>
</table>
