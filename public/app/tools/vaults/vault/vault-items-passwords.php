<?php

// verify that user is logged in
$User->check_user_session();

// the session must hold a secret that decrypts this vault
$vault_secret = $User->Crypto->vault_session_secret($vault);

// fetch items
$passwords = $Tools->fetch_multiple_objects('vaultItems', 'vaultId', $GET->subnetId);

// create new item
if ($vault_secret !== false && $User->get_module_permissions('vaults') >= User::ACCESS_RW) {
    print "<button class='btn btn-sm btn-default open_popup' style='margin-bottom:10px;' data-script='app/admin/vaults/edit-item-password.php' data-class='700' data-action='add' data-vaultid='{$vault->id}' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'><i class='fa fa-plus'></i> "._('Create password').'</button>';
}

// get custom fields
$custom_fields = $Tools->fetch_custom_fields('vaultItems');
// size of custom fields
$csize = count($custom_fields) + 5;

// printout
print "<table class='table sortable sorted table-striped table-passwords' data-cookie-id-table='vault-passwords'>";

// headers
print '<thead>';
print '    <th data-field="name" data-sortable="true">'._('Name').'</th>';
print '    <th data-field="username" data-sortable="true">'._('Username').'</th>';
print "    <th data-field='password' data-sortable='true' data-width='300' data-width-unit='px'>"._('Password').'</th>';
print "    <th data-field='description' data-sortable='true' class='hidden-sm'>"._('Description').'</th>';
// custom
if ($custom_fields !== []) {
    foreach ($custom_fields as $field) {
        $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
        print "    <th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
    }
}
print "    <th data-field='actions' data-switchable='false' style='width:50px;'></th>";
print '</thead>';

$notice = [];
$footer = [];

print '<tbody>';
if ($vault_secret === false) {
    $footer[] = $Result->warn('danger', _('Cannot unlock vault'), false, true);
} elseif ($passwords !== false) {
    // loop
    foreach ($passwords as $p) {
        // skip items that are not passwords (e.g. certificate items in a mixed vault)
        if ($p->type !== 'password') {
            continue;
        }

        // decrypt values
        $values = $User->Crypto->decrypt($p->values, $vault_secret);
        // check - decrypt() can return false or null; mirror the certificates list guard
        if ($values === false || $values === null) {
            $values = ['name' => 'Cannot decrypt', 'username' => 'Cannot decrypt', 'password' => 'Cannot decrypt', 'description' => 'Cannot decrypt'];
            $trclass = 'alert-danger';
        } else {
            $values = db_json_decode($values, true);

            // a stored value that does not decode to an array must not be indexed below:
            // the keys are absent rather than empty, so flag the row instead of printing blanks
            if (! is_array($values)) {
                $values = ['name' => 'Cannot decrypt', 'username' => 'Cannot decrypt', 'password' => 'Cannot decrypt', 'description' => 'Cannot decrypt'];
                $trclass = 'alert-danger';
            } else {
                $trclass = '';
            }
        }

        // print
        print "<tr class='$trclass'>";
        print '    <td><strong>'.escape_input($values['name'] ?? '').'</strong></td>';
        print '    <td>'.escape_input($values['username'] ?? '').'</td>';
        if ($trclass == 'alert-danger') {
            print "    <td><i class='fa fa-warning' style='width:20px;'></i> <span>********</span></td>";
        } else {
            print "    <td><i class='fa fa-eye passShow' style='width:20px;' rel='tooltip' title='"._('Show password')."' data-pass='".escape_input($values['password'] ?? '')."'></i> <span>********</span></td>";
        }
        print "    <td class='hidden-sm'>".escape_input($values['description'] ?? '').'</td>';

        // custom fields
        if ($custom_fields !== []) {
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
            $links[] = ['type' => 'link', 'text' => _('Edit password'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-password.php' data-class='700' data-action='edit' data-vaultid='$vault->id' data-id='$p->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'pencil'];
            $links[] = ['type' => 'link', 'text' => _('Delete password'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-password.php' data-class='700' data-action='delete' data-vaultid='$vault->id' data-id='$p->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'times'];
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
if ($footer !== []) {
    // bootstrap-table only reads <tbody> rows; keep alert banners in the footer so they are
    // never sorted, paginated or searched as data records.
    print '<tfoot>';
    foreach ($footer as $f) {
        print "<tr><td colspan='$csize'>$f</td></tr>";
    }
    print '</tfoot>';
}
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
    // .html() would parse the secret as markup; the value is plain text
    $(this).next().next().text($(this).attr("data-pass"))
})

// hide pass
$(document).on("click", ".fa-lock.passShow", function () {
    $(this).removeClass('fa-lock').addClass('fa-eye');
    $(this).attr('data-original-title', "<?php print _('Show password'); ?>");
    $(this).next().next().html("********")
})

});
</script>