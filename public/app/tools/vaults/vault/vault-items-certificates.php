<?php

// verify that user is logged in
$User->check_user_session();

// the session must hold a secret that decrypts this vault
$vault_secret = $User->Crypto->vault_session_secret($vault);

// fetch items — only certificates, not password items that may share the same vault
$certificates_db = $Tools->fetch_multiple_objects('vaultItems', 'vaultId', $GET->subnetId);

// create new item
if ($vault_secret !== false && $User->get_module_permissions('vaults') >= User::ACCESS_RW) {
    print "<button class='btn btn-sm btn-default open_popup' style='margin-bottom:10px;' data-script='app/admin/vaults/edit-item-certificate.php' data-class='700' data-action='add' data-vaultid='{$vault->id}' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'><i class='fa fa-plus'></i> "._('Import certificate').'</button>';
}

// get custom fields
$custom_fields = $Tools->fetch_custom_fields('vaultItems');
// size of the table: the seven fixed data columns plus the actions column,
// then one per custom field.  Must match the <th> count printed below.
$csize = count($custom_fields) + 8;

// printout
print "<table class='table sortable sorted table-striped table-certificates' data-cookie-id-table='vault-certificates'>";

// headers
print '<thead>';
print '    <th data-field="name" data-sortable="true">'._('Name').'</th>';
print '    <th data-field="key" data-sortable="true">'._('Key').'</th>';
print '    <th data-field="status" data-sortable="true">'._('Status').'</th>';
print '    <th data-field="common_name" data-sortable="true">'._('Common name').'</th>';
print "    <th data-field='expires' data-sortable='true' class='hidden-sm'>"._('Expires').'</th>';
print "    <th data-field='issuer' data-sortable='true' class='hidden-sm'>"._('Issuer').'</th>';
print "    <th data-field='alt_names' data-sortable='true' class='hidden-sm'>"._('Alt names').'</th>';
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
} elseif ($certificates_db !== false) {
    // loop
    foreach ($certificates_db as $p) {
        // skip items that are not certificates (e.g. password items in a mixed vault)
        if ($p->type !== 'certificate') {
            continue;
        }

        // decrypt values
        $values = $User->Crypto->decrypt($p->values, $vault_secret);
        // check
        if ($values === false || $values === null) {
            $footer[] = $Result->warn('danger', _('Cannot decrypt'), false, true);
        } else {
            $values = db_json_decode($values, true);

            // a stored value that does not decode to an object, or carries no certificate,
            // must not be indexed below: the keys are absent rather than empty.
            if (! is_array($values) || ! isset($values['certificate'])) {
                $footer[] = $Result->warn('danger', _('Cannot decrypt'), false, true);

                continue;
            }

            $trclass = '';
            // parse certificate
            $certificate = openssl_x509_parse(base64_decode((string) $values['certificate']));

            // if($values['name']=="pkey test") {
            //  print "<pre>";
            //  print_r($certificate);
            // }

            // validity.  A stored value that is not a parsable certificate makes openssl_x509_parse()
            // return false, so the timestamps must not be read from it unguarded.
            if ($certificate === false) {
                // display-only placeholders; the numeric status comparisons below live in the
                // else branch, where $valid_days is always a number - never compare '-' here
                $validFrom = '-';
                $validTo = '-';
                $valid_days = '-';
                $status = "<span class='badge alert-danger'>"._('Cannot parse certificate').'</span>';
                $warning = 'danger';
                $warningIcon = "<i class='fa fa-warning'></i>";
            } else {
                $validFrom = date('Y-m-d H:i:s', $certificate['validFrom_time_t']);
                $validTo = date('Y-m-d H:i:s', $certificate['validTo_time_t']);
                $valid_days = round((strtotime(date('Y-m-d', $certificate['validTo_time_t'])) - time()) / (60 * 60 * 24));

                // warning class
                // status
                if ($valid_days < 0) {
                    $status = "<span class='badge alert-danger'>"._('Expired').'</span>';
                    $warning = 'danger';
                    $warningIcon = "<i class='fa fa-warning'></i>";
                } elseif ($valid_days < 30) {
                    $status = "<span class='badge alert-warning'>"._('Warning').'</span>';
                    $warning = 'warning';
                    $warningIcon = "<i class='fa fa-warning'></i>";
                } else {
                    $status = "<span class='badge alert-success'>"._('OK').'</span>';
                    $warning = '';
                    $warningIcon = '';
                }
            }

            // pkey
            $pkey = openssl_get_privatekey(base64_decode((string) $values['certificate'])) === false ? '-' : "<i class='fa fa-key' rel='tooltip' title='"._('Certificate has private key')."'></i>";

            // print
            print "<tr class='text-top $warning'>";
            print "    <td><strong><a href='".create_link('tools', 'vaults', $vault->id, $p->id)."'>".escape_input((string) ($values['name'] ?? ''))."</a> $warningIcon</strong></td>";
            print '    <td>'._($pkey).'</td>';
            print "    <td>$status</td>";
            print '    <td>'.escape_input((string) ($certificate['subject']['CN'] ?? '')).'</td>';
            print '    <td>'.$validTo." ($valid_days days)</td>";
            print '    <td>'.escape_input((string) ($certificate['issuer']['O'] ?? '')).'</td>';
            print '    <td>'.str_replace([','], '<br>', escape_input((string) ($certificate['extensions']['subjectAltName'] ?? ''))).'</td>';

            // custom fields
            if ($custom_fields !== []) {
                foreach ($custom_fields as $field) {
                    print "<td class='hidden-xs hidden-sm hidden-md'>";

                    // fix for text
                    if ($field['type'] == 'text') {
                        $field['type'] = 'varchar(255)';
                    }

                    $Tools->print_custom_field($field['type'], $p->{$field['name']}, "\n", '<br>');
                    print '</td>';
                }
            }

            // actions
            print " <td class='actions' style='width:50px;'>";
            $links = [];

            $links[] = ['type' => 'header', 'text' => _('Download')];
            $links[] = ['type' => 'link', 'text' => _('Download certificate'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/download-certificate.php' data-class='700' data-vaultid='$vault->id' data-id='$p->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'download'];

            if ($User->get_module_permissions('vaults') >= User::ACCESS_RW) {
                $links[] = ['type' => 'header', 'text' => _('Manage')];
                $links[] = ['type' => 'link', 'text' => _('Edit certificate'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-certificate.php' data-class='700' data-action='edit' data-vaultid='$vault->id' data-id='$p->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'pencil'];
                $links[] = ['type' => 'link', 'text' => _('Delete certificate'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-certificate.php' data-class='700' data-action='delete' data-vaultid='$vault->id' data-id='$p->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'times'];
            }

            // print links
            print $User->print_actions($User->user->compress_actions, $links, false, true);
            print '</td>';

            print '    </tr>';
        }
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
