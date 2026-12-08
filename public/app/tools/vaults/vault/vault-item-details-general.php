<?php

// verify that user is logged in
$User->check_user_session();

// printout
// perm check
if ($User->get_module_permissions('vaults') == User::ACCESS_NONE) {
    $Result->warn('danger', _('You do not have permissions to access this module'));
} else {
    print '<h4>'._('Certificate details').'</h4>';
    print '<hr>';
    print '<br>';

    // back
    print "<a class='btn btn-sm btn-default' href='".create_link($GET->page, 'vaults', $GET->subnetId)."'><i class='fa fa-angle-left'></i> "._('All vault items').'</a><br><br>';

    // test
    $vault_secret = $User->Crypto->vault_session_secret($vault);
    if ($vault_secret === false) {
        $Result->warn('danger', _('Cannot unlock vault'));
    } else {
        // a mixed-type vault holds both kinds of item; this fragment only ever shows the
        // certificate list, so an item from the other kind must not be reachable here --
        // checking before the fetch keeps its existence hidden as well
        if (($vault->type ?? '') !== 'certificates') {
            $Result->warn('danger', _('Invalid ID'));
        }
        // fetch item - it must belong to the supplied vault
        elseif (! is_object($vault_item = $Tools->fetch_object('vaultItems', 'id', $GET->sPage))
                || (int) $vault_item->vaultId !== (int) $vault->id) {
            $Result->warn('danger', _('Invalid ID'));
        } elseif ($vault_item->type !== 'certificate') {
            // this fragment parses the decrypted values as a certificate; password
            // items are edited through their own popup instead, so they have no
            // details page at all
            $Result->warn('danger', _('This vault item has no details page'));
        } else {
            $vault_item_values = db_json_decode($User->Crypto->decrypt($vault_item->values, $vault_secret));

            // bail out early when the stored value does not decode or carries no certificate
            if ($vault_item_values === false || $vault_item_values === null || ! isset($vault_item_values->certificate)) {
                $Result->warn('danger', _('Cannot decrypt vault item'));
            } else {

                // get custom fields
                $custom_fields = $Tools->fetch_custom_fields('vaultItems');

                print "<table class='ipaddress_subnet table-condensed table-auto'>";

                // name
                print '<tr>';
                print '    <th>'._('Name').'</th>';
                print '    <td><strong>'.escape_input((string) ($vault_item_values->name ?? '')).'</strong></td>';
                print '</tr>';

                // description
                print '<tr>';
                print '    <th>'._('Description').'</th>';
                print '    <td>'.escape_input((string) ($vault_item_values->description ?? '')).'</td>';
                print '</tr>';

                // private key
                $pkey = openssl_get_privatekey(base64_decode((string) $vault_item_values->certificate)) !== false ? "<i class='fa fa-key'></i> ["._('Certificate has private key').']' : '-';
                print '<tr>';
                print '    <th>'._('Private key').'</th>';
                print '    <td>'.$pkey.'</td>';
                print '</tr>';

                // print custom fields
                if ($custom_fields !== []) {
                    print '<tr>';
                    print "    <td colspan='2'><hr></td>";
                    print '</tr>';

                    foreach ($custom_fields as $key => $field) {
                        $vault_item->{$key} = str_replace("\n", '<br>', (string) $vault_item->{$key});

                        // fix for boolean
                        if ($field['type'] == 'tinyint(1)' || $field['type'] == 'boolean') {
                            if ($vault_item->{$key} == 0) {
                                $vault_item->{$key} = 'false';
                            } elseif ($vault_item->{$key} == 1) {
                                $vault_item->{$key} = 'true';
                            } else {
                                $vault_item->{$key} = '';
                            }
                        }

                        // create links
                        $vault_item->{$key} = $Tools->create_links($vault_item->{$key});

                        print '<tr>';
                        print '    <th>'.$Tools->print_custom_field_name($key).'</th>';
                        print "    <td style='vertical-align:top;align-content:left;'>".$vault_item->{$key}.'</td>';
                        print '</tr>';
                    }
                }

                // actions
                // divider
                print '<tr>';
                print "    <td colspan='2'><hr></td>";
                print '</tr>';

                print '<tr>';
                print '    <td></td>';
                // actions
                print "<td class='actions'>";
                $links = [];

                $links[] = ['type' => 'header', 'text' => _('Download')];
                $links[] = ['type' => 'link', 'text' => _('Download certificate (.cer)'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/download-certificate.php' data-class='700' data-type='public' data-vaultid='$vault->id' data-id='$vault_item->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'download'];
                if (openssl_get_privatekey(base64_decode((string) $vault_item_values->certificate)) !== false) {
                    $links[] = ['type' => 'link', 'text' => _('Download certificate with key (.p12)'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/download-certificate.php' data-class='700' data-type='pkcs12' data-vaultid='$vault->id' data-id='$vault_item->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'download'];
                }

                if ($User->get_module_permissions('vaults') >= User::ACCESS_RW) {
                    $links[] = ['type' => 'header', 'text' => _('Manage')];
                    $links[] = ['type' => 'link', 'text' => _('Edit item'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-certificate.php' data-class='700' data-action='edit' data-vaultid='$vault->id' data-id='$vault_item->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'pencil'];
                }

                if ($User->get_module_permissions('vaults') >= User::ACCESS_RWA) {
                    $links[] = ['type' => 'link', 'text' => _('Delete item'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/vaults/edit-item-certificate.php' data-class='700' data-action='delete' data-vaultid='$vault->id' data-id='$vault_item->id' data-csrf_cookie='{$User->Crypto->csrf_session_token()}'", 'icon' => 'times'];
                }

                // print links
                print $User->print_actions($User->user->compress_actions, $links, true, true);
                print '</td>';
                print '</tr>';

                $cert_chain = preg_split('/(?=-----BEGIN CERTIFICATE-----)/m', base64_decode((string) $vault_item_values->certificate), -1, PREG_SPLIT_NO_EMPTY);

                foreach ($cert_chain as $link) {
                    // decode and print cert.  A stored value that is not a parsable certificate must
                    // not reach the openssl calls below: they return false, and passing that on raises
                    // warnings or (for openssl_pkey_get_details()) an uncaught TypeError.
                    $certificate_details = openssl_x509_parse($link, true);

                    if ($certificate_details === false) {
                        print '<tr>';
                        print "    <td colspan='2'><h4 style='margin-top:50px;'>".escape_input((string) _('Certificate details')).'</h4><hr></td>';
                        print '</tr>';
                        print '<tr>';
                        print '    <th>'.escape_input((string) _('Status')).'</th>';
                        print '    <td><span class="text-danger">'.escape_input((string) _('Cannot parse certificate')).'</span></td>';
                        print '</tr>';

                        continue;
                    }

                    // get public key details and the fingerprint of THIS link.  Reading them from the
                    // whole stored blob instead of $link would report the first certificate's key and
                    // hash for every entry in a chain.
                    $key = openssl_pkey_get_public($link);
                    $key_details = $key === false ? null : openssl_pkey_get_details($key);

                    // get hash
                    $cert = openssl_x509_read($link);

                    // print "<pre>";
                    // print_r($key_details);
                    // print_r($certificate_details);
                    // print_r($sha1_hash);
                    // print "</pre>";

                    // Subject name
                    print '<tr>';
                    print "    <td colspan='2'><h4 style='margin-top:50px;'>"._('Subject name').'</h4><hr></td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Common name').'</th>';
                    print '    <td>'.escape_input((string) ($certificate_details['subject']['CN'] ?? '')).'</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Alt names').'</th>';
                    print '    <td>'.str_replace(',', '<br>', escape_input((string) ($certificate_details['extensions']['subjectAltName'] ?? ''))).'</td>';
                    print '</tr>';

                    // Certificate details
                    print '<tr>';
                    print "    <td colspan='2'><h4 style='margin-top:30px;'>"._('Certificate details').'</h4><hr></td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Serial number').'</th>';
                    print '    <td>'.chunk_split(escape_input((string) ($certificate_details['serialNumberHex'] ?? '')), 2, ' ').'</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Key size').'</th>';
                    print '    <td>'.escape_input((string) ($key_details['bits'] ?? '')).' kB</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Version').'</th>';
                    print '    <td>'.escape_input((string) ($certificate_details['version'] ?? '')).'</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Signature algorithm').'</th>';
                    print '    <td>'.escape_input((string) ($certificate_details['signatureTypeSN'] ?? '')).'</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Not valid before').'</th>';
                    print '    <td>'.date('Y-m-d H:i:s', (int) ($certificate_details['validFrom_time_t'] ?? 0)).'</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('Not valid after').'</th>';
                    print '    <td>'.date('Y-m-d H:i:s', (int) ($certificate_details['validTo_time_t'] ?? 0)).'</td>';
                    print '</tr>';

                    // Fingerptints
                    print '<tr>';
                    print "    <td colspan='2'><h4 style='margin-top:30px;'>"._('Fingerprints').'</h4><hr></td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('SHA-256').'</th>';
                    print '    <td>'.chunk_split(escape_input((string) ($cert === false ? '' : openssl_x509_fingerprint($cert, 'SHA256'))), 2, ' ').'</td>';
                    print '</tr>';
                    print '<tr>';
                    print '    <th>'._('SHA-1').'</th>';
                    print '    <td>'.chunk_split(escape_input((string) ($cert === false ? '' : openssl_x509_fingerprint($cert, 'SHA1'))), 2, ' ').'</td>';
                    print '</tr>';

                    // Issuer
                    print '<tr>';
                    print "    <td colspan='2'><h4 style='margin-top:30px;'>"._('Issuer').'</h4><hr></td>';
                    print '</tr>';
                    if (! is_blank($certificate_details['issuer']['C'] ?? '')) {
                        print '<tr>';
                        print '    <th>'._('Country').'</th>';
                        print '    <td>'.escape_input((string) ($certificate_details['issuer']['C'] ?? '')).'</td>';
                        print '</tr>';
                    }

                    if (! is_blank($certificate_details['issuer']['ST'] ?? '')) {
                        print '<tr>';
                        print '    <th>'._('County').'</th>';
                        print '    <td>'.escape_input((string) ($certificate_details['issuer']['ST'] ?? '')).'</td>';
                        print '</tr>';
                    }

                    if (! is_blank($certificate_details['issuer']['L'] ?? '')) {
                        print '<tr>';
                        print '    <th>'._('Locality').'</th>';
                        print '    <td>'.escape_input((string) ($certificate_details['issuer']['L'] ?? '')).'</td>';
                        print '</tr>';
                    }

                    if (! is_blank($certificate_details['issuer']['O'] ?? '')) {
                        print '<tr>';
                        print '    <th>'._('Organisation name').'</th>';
                        print '    <td>'.escape_input((string) ($certificate_details['issuer']['O'] ?? '')).'</td>';
                        print '</tr>';
                    }

                    print '<tr>';
                    print '    <th>'._('Common name').'</th>';
                    print '    <td>'.escape_input((string) ($certificate_details['issuer']['CN'] ?? '')).'</td>';
                    print '</tr>';

                    // Extensions

                    unset($certificate_details['extensions']['ct_precert_scts']);

                    print '<tr>';
                    print "    <td colspan='2'><h4 style='margin-top:30px;'>"._('Extensions').'</h4><hr></td>';
                    print '</tr>';
                    foreach (($certificate_details['extensions'] ?? []) as $ext_key => $e) {
                        print '<tr>';
                        print '    <th>'.escape_input(ucwords((string) preg_replace('/(?<!\ )[A-Z]/', ' $0', (string) $ext_key))).'</th>';
                        print '    <td>'.str_replace(',', '<br>', escape_input((string) $e)).'</td>';
                        print '</tr>';
                    }
                }

                print '</table>';
            }
        }
    }
}
