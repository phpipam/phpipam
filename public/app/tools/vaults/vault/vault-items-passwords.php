<?php

// verify that user is logged in
$User->check_user_session();

// fetch items
$passwords = $Tools->fetch_multiple_objects('vaultItems', 'vaultId', $GET->subnetId);

// create new item
if ($User->get_module_permissions('vaults') >= User::ACCESS_RW) {
    print "<button class='btn btn-sm btn-default open_popup' style='margin-bottom:10px;' data-script='app/admin/vaults/edit-item-password.php' data-class='700' data-action='add' data-vaultId='{$vault->id}'><i class='fa fa-plus'></i> "._('Create password').'</button>';
}

// get custom fields
$custom_fields = $Tools->fetch_custom_fields('vaultItems');
// size of custom fields
$csize = count($custom_fields) + 5;

// printout
print "<table class='table sortable sorted table-striped table-passwords' data-cookie-id-table='vault-passwords'>";

// headers
print '<thead>';
print '    <th data-sortable="true">'._('Name').'</th>';
print '    <th data-sortable="true">'._('Username').'</th>';
print "    <th data-sortable='true' data-width='300' data-width-unit='px'>"._('Password').'</th>';
print "    <th data-sortable='true' class='hidden-sm'>"._('Description').'</th>';
// custom
if (is_array(@$custom_fields)) {
    foreach ($custom_fields as $field) {
        print "    <th data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
    }
}
print "    <th data-switchable='false' style='width:50px;'></th>";
print '</thead>';

$notice = [];

print '<tbody>';
if ($passwords !== false) {
    // loop
    foreach ($passwords as $p) {
        // decrypt values
        $values = $User->Crypto->decrypt($p->values, $_SESSION['vault'.$vault->id]);
        // check
        if ($values === false) {
            $values = ['name' => 'Cannot decrypt', 'username' => 'Cannot decrypt', 'password' => 'Cannot decrypt', 'description' => 'Cannot decrypt'];
            $trclass = 'alert-danger';
        } else {
            $values = db_json_decode($values, true);
            $trclass = '';
        }

        // print
        print "<tr class='$trclass'>";
        print '    <td><strong>'.escape_input($values['name']).'</strong></td>';
        print '    <td>'.escape_input($values['username']).'</td>';
        if ($trclass == 'alert-danger') {
            print "    <td><i class='fa fa-warning' style='width:20px;'></i> <span>********</span></td>";
        } else {
            print "    <td><i class='fa fa-eye passShow' style='width:20px;' rel='tooltip' title='"._('Show password')."' data-pass='".escape_input($values['password'])."'></i> <span>********</span></td>";
        }
        print "    <td class='hidden-sm'>".escape_input($values['description']).'</td>';

        // custom fields
        if (is_array(@$custom_fields)) {
            foreach ($custom_fields as $field) {
                print "<td class='hidden-xs hidden-sm hidden-md'>";
                $Tools->print_custom_field($field['type'], $p->{$field['name']});
                print '</td>';
            }
        }

        // actions
        print " <td class='actions' style='width:50px;'>";
        $links = [];
        if ($User->get_module_permissions('vaults') >= User::ACCESS_RW) {
            $links[] = ['type' => 'header', 'text' => _('Manage')];
            $links[] = ['type' => 'link', 'text' => _('Edit password'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-password.php' data-class='700' data-action='edit' data-vaultid='$vault->id', data-id='$p->id'", 'icon' => 'pencil'];
            $links[] = ['type' => 'link', 'text' => _('Delete password'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-password.php' data-class='700' data-action='delete' data-vaultId='$vault->id', data-id='$p->id'", 'icon' => 'times'];
        }
        // print links
        print $User->print_actions($User->user->compress_actions, $links, false, true);
        print '</td>';

        print '    </tr>';
    }
} else {
    $notice[] = $Result->warn('info', _('No items'), false, true);
}

print '</tbody>';
print '</table>';

foreach ($notice as $n) {
    print $n;
}
?>

<script type="text/javascript">
$(document).ready(function () {
//show pass
$(document).on("click", ".fa-eye.passShow", function () {
    $(this).removeClass('fa-eye').addClass('fa-lock');
    $(this).attr('data-original-title', "<?php print _('Hide password'); ?>");
    $(this).next().next().html($(this).attr("data-pass"))
})

// hide pass
$(document).on("click", ".fa-lock.passShow", function () {
    $(this).removeClass('fa-lock').addClass('fa-eye');
    $(this).attr('data-original-title', "<?php print _('Show password'); ?>");
    $(this).next().next().html("********")
})

});
</script>