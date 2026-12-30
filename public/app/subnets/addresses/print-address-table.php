<script>
/* fix for ajax-loading tooltips */
$('body').tooltip({ selector: '[rel=tooltip]' });
</script>

<?php
/**
 * Print sorted IP addresses
 ***********************************************************************/

// Helpers are closures, not functions : this fragment can be included more than once per page.
$unset_array_value = function (&$array, $value) {
    if (! is_array($array)) {
        return;
    }

    $index = array_search($value, $array);
    if ($index === false) {
        return;
    }

    unset($array[$index]);
};

// 'class' is only set on the range rows built by Addresses::compress_address_ranges().
$is_range_row = function ($row) {
    return ($row->class ?? '') === 'compressed-range';
};

// A temporary share link (app/temp_share/) prints the same table, read-only.
$temp_share = ! empty($temp_share);

// direct call, set default direction for sorting
if (! isset($POST->direction) && ! $temp_share) {
    // verify that user is logged in
    $User->check_user_session();
}

// We need DNS object
$DNS = new DNS($Database, $User->settings, true);

/* verifications */
// checks
if (! $temp_share && $location !== 'customers') {
    if (count($subnet) == 0) {
        $Result->die('danger', _('Subnet does not exist'));
    }                                  // subnet doesn't exist
    if ($subnet_permission == 0) {
        $Result->die('danger', _('You do not have permission to access this network'));
    }      // not allowed to access
    if (! is_numeric($GET->subnetId)) {
        $Result->die('danger', _('Invalid ID'));
    }                                             // subnet id must be numeric
}

/* selected and hidden fields */

// reset custom fields to ip addresses
$custom_fields = $Tools->fetch_custom_fields('ipaddresses');
// set hidden custom fields
$hidden_cfields = db_json_decode($User->settings->hiddenCustomFields, true) ?: ['ipaddresses' => null];
$hidden_cfields = is_array($hidden_cfields['ipaddresses']) ? $hidden_cfields['ipaddresses'] : [];

// set selected address fields array
$selected_ip_fields = $Tools->explode_filtered(';', $User->settings->IPfilter);                                                                     // format to array
// Remove state
$unset_array_value($selected_ip_fields, 'state');
// if modules not enabled - remove
if ($User->settings->enableFirewallZones != 1) {
    $unset_array_value($selected_ip_fields, 'firewallAddressObject');
}
if ($User->settings->enableLocations != 1) {
    $unset_array_value($selected_ip_fields, 'location');
}
if ($User->settings->enableCustomers != 1) {
    $unset_array_value($selected_ip_fields, 'customer_id');
}

/* Addresses and fields manupulations */
if (! isset($addresses) || ! is_array($addresses)) {
    $addresses = [];
}

// save for visual display !
$addresses_visual = $addresses;

// $User->user is null when there is no application session, so ask with isset().
$compress_ranges = ! isset($User->user->compressOverride) || $User->user->compressOverride !== 'Uncompress';
$hide_free_range = isset($User->user->hideFreeRange) && $User->user->hideFreeRange == 1;

// new compress functions
$Addresses->addresses_types_fetch();
foreach ($Addresses->address_types as $t) {
    if ($t['compress'] == 'Yes' && $compress_ranges) {
        if (count($addresses) > 0 && $addresses !== false) {
            $addresses = $Addresses->compress_address_ranges($addresses, $t['id']);
        }
    }
}
// remove port, owner, device, note, mac etc if none is set to preserve space
// $cnt_obj only keeps the fields no address here uses, all still valued 0.
$cnt_obj = ['port' => 0, 'switch' => 0, 'owner' => 0, 'note' => 0, 'mac' => 0, 'customer_id' => 0, 'location' => 0, 'firewallAddressObject' => 0];
foreach ($addresses as $a) {
    foreach ($cnt_obj as $field => $c) {
        // Remove field from $cnt_obj if we find a match
        if (! is_blank($a->{$field} ?? null)) {
            unset($cnt_obj[$field]);
        }
    }
}
// remove empty fields in $cnt_obj
foreach ($cnt_obj as $field => $c) {
    $unset_array_value($selected_ip_fields, $field);
}

$selected_ip_fields = array_values($selected_ip_fields);  // Clean up array index

// remove custom fields if all are empty!
foreach ($custom_fields as $field) {
    $sizeMyFields[$field['name']] = 0;              // default value
    // check against each IP address
    if ($addresses !== false) {
        $addresses = (array) $addresses;
        foreach ($addresses as $ip) {
            $ip = (array) $ip;
            if (! is_blank($ip[$field['name']])) {
                $sizeMyFields[$field['name']]++;        // +1
            }
        }
        // unset if value == 0
        if ($sizeMyFields[$field['name']] == 0) {
            unset($custom_fields[$field['name']]);
        }
    }
}

// hidden custom
if (is_array($custom_fields)) {
    foreach ($custom_fields as $ck => $myField) {
        if (in_array($myField['name'], $hidden_cfields)) {
            unset($custom_fields[$ck]);
        }
    }
}

// set ping statuses for warning and offline
$statuses = explode(';', (string) $User->settings->pingStatus);

// Set $zone
if (in_array('firewallAddressObject', $selected_ip_fields)) {
    // class
    if (! isset($Zones)) {
        $Zones = new FirewallZones($Database);
    }
    $zone = $Zones->get_zone_subnet_info($subnet['id']);
} else {
    $zone = false;
}

// Optional columns, decided once ; each <th> and its <td> share the same flag.
$col_fw = (bool) $zone;
$col_mac = in_array('mac', $selected_ip_fields);
$col_note = in_array('note', $selected_ip_fields);
$col_device = in_array('switch', $selected_ip_fields) && $User->get_module_permissions('devices') >= User::ACCESS_R;
$col_port = in_array('port', $selected_ip_fields);
$col_location = in_array('location', $selected_ip_fields) && $User->get_module_permissions('locations') >= User::ACCESS_R;
$col_owner = in_array('owner', $selected_ip_fields);
// customer_id survives in $selected_ip_fields only when the module is on and some address uses it.
$col_customer = $User->settings->enableCustomers == '1' && in_array('customer_id', $selected_ip_fields)
    && $User->get_module_permissions('customers') >= User::ACCESS_R;

// The columns, in print order.  'field' is what bootstrap-table keys the saved sort column and
// column visibility on, so it must not be a position.
$ip_table_columns = [
    ['field' => 'ip_addr',  'sort' => 'true',  'label' => _('IP address'), 'attr' => "class='s_ipaddr' data-sorter='sortUnsignedInteger'"],
    ['field' => 'hostname', 'sort' => 'true',  'label' => _('Hostname')],
];
if ($col_fw) {
    $ip_table_columns[] = ['field' => 'firewallAddressObject', 'sort' => 'true', 'label' => _('FW object')];
}
$ip_table_columns[] = ['field' => 'description', 'sort' => 'true', 'label' => _('Description')];
if ($col_mac) {
    $ip_table_columns[] = ['field' => 'mac', 'sort' => 'true', 'label' => _('MAC')];
}
if ($col_note) {
    $ip_table_columns[] = ['field' => 'note', 'sort' => 'false', 'label' => '', 'attr' => 'data-switchable="false"'];
}
if ($col_device) {
    $ip_table_columns[] = ['field' => 'switch', 'sort' => 'true', 'label' => _('Device'), 'attr' => "class='hidden-xs hidden-sm hidden-md'"];
}
if ($col_port) {
    $ip_table_columns[] = ['field' => 'port', 'sort' => 'true', 'label' => _('Port'), 'attr' => "class='hidden-xs hidden-sm hidden-md'"];
}
if ($col_location) {
    $ip_table_columns[] = ['field' => 'location', 'sort' => 'true', 'label' => _('Location'), 'attr' => "class='hidden-xs hidden-sm hidden-md'"];
}
if ($col_owner) {
    $ip_table_columns[] = ['field' => 'owner', 'sort' => 'true', 'label' => _('Owner'), 'attr' => "class='hidden-xs hidden-sm'"];
}
if ($col_customer) {
    $ip_table_columns[] = ['field' => 'customer_id', 'sort' => 'true', 'label' => _('Customer'), 'attr' => "class='hidden-xs hidden-sm'"];
}
// Custom field names are not validated, so build the identity from safe characters only.
if (is_array($custom_fields)) {
    foreach ($custom_fields as $myField) {
        $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $myField['name']));

        $ip_table_columns[] = ['field' => $cf_token, 'sort' => 'true', 'label' => $Tools->print_custom_field_name($myField['name']), 'attr' => "class='hidden-xs hidden-sm hidden-md'"];
    }
}
// a temporary share link is read-only, so it has no action column at all
if (! $temp_share) {
    $ip_table_columns[] = ['field' => 'actions', 'sort' => 'false', 'label' => '', 'attr' => 'data-switchable="false" class="actions"'];
}

// One empty cell for every column, except those named in $skip and the IP address column.
$print_row_pad = function (array $columns, string $class, array $skip = []) {
    $skip[] = 'ip_addr';
    foreach ($columns as $column) {
        if (! in_array($column['field'], $skip, true)) {
            print "\t<td class='".$class."'></td>";
        }
    }
};

// Shared by a normal row and by a linked (similar) address row.
$customer_cell = function ($customer_id) use ($Tools) {
    $customer = is_blank($customer_id) ? false : $Tools->fetch_object('customers', 'id', $customer_id);

    return $customer === false ? '<td></td>' : "<td>$customer->title <a target='_blank' href='".create_link('tools', 'customers', unescape_input($customer->title))."'><i class='fa fa-external-link'></i></a></td>";
};
?>

<!-- print title and pagenum -->
<h4 style="margin-top:40px;">
<?php
if ($temp_share) {
    if (! $slaves) {
        print _('IP addresses in subnet ');
    } else {
        print _('IP addresses belonging to ALL nested subnets');
    }
} elseif ($location === 'customers') {
} elseif (! $slaves) {
    print _('IP addresses in')." $location ";
} elseif (@$orphaned) {
    print "<div class='alert alert-warning alert-block'>"._('Orphaned IP addresses for subnet')." <strong>$subnet[description]</strong> (".count($addresses)." orphaned) <br><span class='text-muted' style='font-size:12px;margin-top:10px;'>"._('This happens if subnet contained IP addresses when new child subnet was created')."'<span><hr><a class='btn btn-sm btn-default' id='truncate' href='' data-subnetid='".$subnet['id']."'><i class='fa fa-times'></i> "._('Remove all').'</a></div>';
} else {
    print _('IP addresses belonging to ALL nested subnets');
}
?>
</h4>

<!-- table -->
<table class="ipaddresses sortable sorted normalTable table table-condensed table-full table-top" data-cookie-id-table="<?php print $temp_share ? 'ipaddresses_temp_share' : 'ipaddresses'; ?>">

<!-- headers -->
<thead>
<tr class="th">
    <?php
// one <th> per column of the list above
foreach ($ip_table_columns as $column) {
    $attr = isset($column['attr']) ? ' '.$column['attr'] : '';
    print '<th data-field="'.$column['field'].'" data-sortable="'.$column['sort'].'"'.$attr.'>'.$column['label'].'</th>';
}
?>
</tr>
</thead>

<tbody>
<?php

// if no IP is configured only display free subnet!
if ($addresses === false || count($addresses) == 0) {
    if (! $hide_free_range && $subnet['isFull'] != '1') {
        $unused = $Subnets->find_unused_addresses($subnet, false, false);
        if ($unused !== false) {
            $unused_first = $Subnets->transform_to_decimal(explode(' - ', $unused['ip'])[0]);
            print '<tr class="th">'."\n";
            print "\t<td class='unused'><span data-sort-value='$unused_first' hidden></span>".$unused['ip'].' ('.$Subnets->reformat_number($unused['hosts']).')</td>';
            $print_row_pad($ip_table_columns, 'unused');
            print '</tr>'."\n";
        }
    }
}
// print IP address
else {
    $n = 0;     // count for IP addresses - $n++ per IP address
    $m = count($addresses) - 1;     // last address index
    $g = 0;     // count for compress consecutive class

    foreach ($addresses as $dummy) {
        //
        // first check for gaps from network to first host
        //

        // reset on every round, the gap check is conditional
        $unused = false;

        // check gap between network address and first IP address
        if ($n == 0) {
            $unused = $Subnets->find_unused_addresses($subnet, false, $addresses[$n]->ip_addr);
        }
        // check unused space between IP addresses
        else {
            // compressed and dhcp?
            if ($is_range_row($addresses[$n - 1])) {
                $unused = $Subnets->find_unused_addresses($subnet, $addresses[$n - 1]->stopIP, $addresses[$n]->ip_addr);
            }
            // ignore /31 networks and /127
            elseif ($subnet['mask'] != 31 && $subnet['mask'] != 127) {
                $unused = $Subnets->find_unused_addresses($subnet, $addresses[$n - 1]->ip_addr, $addresses[$n]->ip_addr);
            }
        }

        // if there is some result for unused print it - if sort == ip_addr
        if (! $hide_free_range && $subnet['isFull'] != '1') {
            if ($unused) {
                $unused_first = $Subnets->transform_to_decimal(explode(' - ', $unused['ip'])[0]);
                print "<tr class='th1'>";
                print "    <td class='unused'><span data-sort-value='$unused_first' hidden></span>$unused[ip] ($unused[hosts])</td>";
                $print_row_pad($ip_table_columns, 'unused');
                print '</tr>';
            }
        }

        //
        // print IP address
        //

        // ip - range
        if ($is_range_row($addresses[$n])) {
            print "<tr class='dhcp'>";
            print '<td>';
            print "<span data-sort-value='".$addresses[$n]->ip_addr."' hidden></span>";
            // status icon
            if ($subnet['pingSubnet'] == '1') {
                print "        <span class='status status-padded'></span>";
            }
            print $Subnets->transform_to_dotted($addresses[$n]->ip_addr).' - '.$Subnets->transform_to_dotted($addresses[$n]->stopIP).' ('.$addresses[$n]->numHosts.')';
            print $Addresses->address_type_format_tag($addresses[$n]->state);
            print '    </td>';
            print '    <td>'.$Addresses->address_type_index_to_type($addresses[$n]->state).' ('._('range').')</td>';
            if ($col_fw) {
                print "    <td class='fwzone'>".$addresses[$n]->firewallAddressObject.'</td>';
            }
            print '    <td>'.$addresses[$n]->description.'</td>';
            // hostname, the firewall object, description and the action cell are printed elsewhere.
            $print_row_pad($ip_table_columns, 'unused', ['hostname', 'firewallAddressObject', 'description', 'actions']);
            // tr ends after!
        }
        // ip - normal
        else {
            print '<tr>';

            // status icon
            if ($subnet['pingSubnet'] == '1') {
                // calculate
                $tDiff = ! is_null($addresses[$n]->lastSeen) > 0 ? time() - strtotime((string) $addresses[$n]->lastSeen) : time();
                if ($addresses[$n]->excludePing == '1') {
                    $hStatus = 'padded';
                    $hTooltip = '';
                } elseif (is_null($addresses[$n]->lastSeen)) {
                    $hStatus = 'neutral';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address was never online')."'";
                } elseif ($addresses[$n]->lastSeen == '0000-00-00 00:00:00') {
                    $hStatus = 'neutral';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address is offline').'<hr>'._('Last seen').': '._('Never')."'";
                } elseif ($addresses[$n]->lastSeen == '1970-01-01 00:00:01') {
                    $hStatus = 'neutral';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address is offline').'<hr>'._('Last seen').': '._('Never')."'";
                } elseif ($tDiff < $statuses[0]) {
                    $hStatus = 'success';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address is alive').'<hr>'._('Last seen').': '.$addresses[$n]->lastSeen."'";
                } elseif ($tDiff < $statuses[1]) {
                    $hStatus = 'warning';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address warning').'<hr>'._('Last seen').': '.$addresses[$n]->lastSeen."'";
                } elseif ($tDiff > $statuses[1]) {
                    $hStatus = 'error';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address is offline').'<hr>'._('Last seen').': '.$addresses[$n]->lastSeen."'";
                } else {
                    $hStatus = 'neutral';
                    $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Address status unknown')."'";
                }
            } else {
                $hStatus = 'hidden';
                $hTooltip = '';
            }

            // search for DNS records ; a share view must not write to the database.
            if (! $temp_share && $User->settings->enablePowerDNS == 1 && $subnet['DNSrecords'] == 1) {
                // for ajax-loaded subnets
                if (! isset($PowerDNS)) {
                    $PowerDNS = new PowerDNS($Database);
                }

                // search for hostname records
                $records = $PowerDNS->search_records('name', $addresses[$n]->hostname, 'name', true);
                $ptr = $PowerDNS->fetch_record($addresses[$n]->PTR);
                $ptr_name = $PowerDNS->get_ip_ptr_name($Tools->transform_to_dotted($addresses[$n]->ip_addr));
                if (! $ptr || $ptr_name != $ptr->name) {
                    $ptr = $PowerDNS->search_records('name', $ptr_name);
                    if ($ptr) {
                        $ptr = array_pop($ptr);
                        $Addresses->ptr_link($addresses[$n]->id, $ptr->id);
                    } else {
                        $Addresses->ptr_link($addresses[$n]->id, 0);
                    }
                }
                $dns_records = [];
                if (is_array($records) || $ptr !== false) {
                    $dns_records[] = '<br>';
                    $dns_records[] = "<ul class='submenu-dns text-muted'>";
                    if (is_array($records)) {
                        foreach ($records as $r) {
                            if ($r->type != 'SOA' && $r->type != 'NS') {
                                $dns_records[] = "<li><i class='icon-gray fa fa-gray fa-angle-right'></i> <span class='badge badge1 badge2 editRecord' data-action='edit' data-id='$r->id' data-domain_id='$r->domain_id'>$r->type</span> $r->content </li>";
                            }
                        }
                    }
                    if ($ptr !== false) {
                        $dns_records[] = "<li><i class='icon-gray fa fa-gray fa-angle-right'></i> <span class='badge badge1 badge2 editRecord' data-action='edit' data-id='$ptr->id' data-domain_id='$ptr->domain_id'>$ptr->type</span> $ptr->name </li>";
                    }
                    $dns_records[] = '</ul>';
                    // if none ignore
                    $dns_records_txt = count($dns_records) == 3 ? '' : implode(' ', $dns_records);
                } else {
                    $dns_records_txt = '';
                }

                // search for IP records
                $records2 = $PowerDNS->search_records('content', $addresses[$n]->ip, 'content', true);
                $dns_records2 = [];
                if (is_array($records2)) {
                    $dns_cname_unique = [];        // unique CNAME records to prevent multiple
                    $cname = [];
                    $dns_records2[] = '<br>';
                    $dns_records2[] = "<ul class='submenu-dns text-muted'>";
                    foreach ($records2 as $r) {
                        if ($r->type != 'SOA' && $r->type != 'NS') {
                            $dns_records2[] = "<li><i class='icon-gray fa fa-gray fa-angle-right'></i> <span class='badge badge1 badge2 editRecord' data-action='edit' data-id='$r->id' data-domain_id='$r->domain_id'>$r->type</span> $r->name </li>";
                        }
                        // search also for CNAME records
                        $dns_records_cname = $PowerDNS->seach_aliases($r->name);
                        if (is_array($dns_records_cname)) {
                            foreach ($dns_records_cname as $cn) {
                                if (! in_array($cn->name, $dns_cname_unique)) {
                                    $cname[] = "<li><i class='icon-gray fa fa-gray fa-angle-right'></i> <span class='badge badge1 badge2 editRecord' data-action='edit' data-id='$cn->id' data-domain_id='$cn->domain_id'>$cn->type</span> $cn->name </li>";
                                    $dns_cname_unique[] = $cn->name;
                                }
                            }
                        }
                    }
                    // merge cnames
                    if (is_array($cname)) {
                        foreach ($cname as $cna) {
                            $dns_records2[] = $cna;
                        }
                    }
                    $dns_records2[] = '</ul>';
                    // if none ignore
                    $dns_records2_txt = count($dns_records2) == 3 ? '' : implode(' ', $dns_records2);
                } else {
                    $dns_records2_txt = '';
                }
            }
            // disabled
            else {
                $dns_records_txt = '';
                $dns_records2_txt = '';
                $button = '';
            }
            // add button
            if (! $temp_share && $User->settings->enablePowerDNS == 1) {
                // add new button
                if ($Subnets->validate_hostname($addresses[$n]->hostname, false) && $User->check_module_permissions('pdns', User::ACCESS_RWA, false, false)) {
                    $button = "<i class='fa fa-plus-circle fa-gray fa-href editRecord' data-action='add' data-id='".$Addresses->transform_address($addresses[$n]->ip_addr, 'dotted')."' data-domain_id='".$addresses[$n]->hostname."'></i>";
                } else {
                    $button = '';
                }
            }

            // gateway
            $gw = $addresses[$n]->is_gateway == 1 ? 'gateway' : '';

            // a share view has no address-details route
            $address_link = $temp_share
                ? create_link('temp_share', $GET->section, $addresses[$n]->id)
                : create_link('subnets', $subnet['sectionId'], $GET->subnetId, 'address-details', $addresses[$n]->id);

            print "    <td class='ipaddress $gw'><span data-sort-value='".$addresses[$n]->ip_addr."' hidden></span><span class='status status-$hStatus' $hTooltip></span><a href='".$address_link."'>".$Subnets->transform_to_dotted($addresses[$n]->ip_addr).'</a>';
            if ($addresses[$n]->is_gateway == 1) {
                print " <i class='fa fa-info-circle fa-gateway' rel='tooltip' title='"._('Address is marked as gateway')."'></i>";
            }
            print $Addresses->address_type_format_tag($addresses[$n]->state);

            // set subnet nat
            if (! $temp_share && $User->get_module_permissions('nat') >= User::ACCESS_R) {
                $Addresses->print_nat_link($all_nats, $all_nats_per_object, $subnet, $addresses[$n], 'ipaddress', $User->user);
            }

            print $dns_records2_txt.'</td>';

            // resolve dns name
            $resolve = $DNS->resolve_address($addresses[$n]->ip_addr, $addresses[$n]->hostname, false, $subnet['nameserverId']);
            // update database - a share view never writes
            if (! $temp_share && $subnet['resolveDNS'] == '1' && $resolve['class'] == 'resolved') {
                $Addresses->update_address_hostname($addresses[$n]->ip_addr, $addresses[$n]->id, $resolve['name']);
                $addresses[$n]->hostname = $resolve['name'];
            }
            print "<td class='$resolve[class] hostname'>$resolve[name] $button $dns_records_txt</td>";

            // print firewall address object - mandatory if enabled
            if ($col_fw) {
                print "<td class='fwzone'>".$addresses[$n]->firewallAddressObject.'</td>';
            }

            // print description - mandatory
            print "<td class='description'>".$addresses[$n]->description.'</td>';
            // Print mac address icon!
            if ($col_mac) {
                // normalize MAC address
                if (! is_blank(@$addresses[$n]->mac)) {
                    if ($User->validate_mac($addresses[$n]->mac) !== false) {
                        $addresses[$n]->mac = $User->reformat_mac_address($addresses[$n]->mac, 1);
                    }
                }

                // multicast check
                if ($User->settings->enableMulticast == 1 && $Subnets->is_multicast($addresses[$n]->ip_addr)) {
                    $mtest = $Subnets->validate_multicast_mac($addresses[$n]->mac, $subnet['sectionId'], $subnet['vlanId'], MCUNIQUE, $addresses[$n]->id);
                    // if duplicate
                    if ($mtest !== true) {
                        // find duplicate
                        $duplicates = $Subnets->find_duplicate_multicast_mac($addresses[$n]->id, $addresses[$n]->mac);

                        $mclass = 'text-danger';
                        $minfo = "<i class='fa fa-exclamation-triangle' rel='tooltip' title='"._('Duplicate MAC')."'></i>";
                        // formulate object
                        if ($duplicates !== false) {
                            $mobjects = [];
                            $mobjects[] = "<hr><p class='muted' style='font-size:11px'>Duplicated addresses:</p>";
                            $mobjects[] = "<ul class='submenu-dns'> ";
                            foreach ($duplicates as $d) {
                                $type = $d->isFolder == 1 ? 'folder' : 'subnets';
                                $mobjects[] = "<li><i class='icon-gray fa fa-gray fa-angle-right'></i><span style='color:#999'> $d->name / $d->description: </span> <a href='".create_link($type, $d->sectionId, $d->subnetId)."'>".$Subnets->transform_address($d->ip_addr, 'dotted').'</a><br>';
                            }
                            $mobjects_txt = implode("\n", $mobjects);
                        } else {
                            $mobjects_txt = '';
                        }
                    } else {
                        $mclass = '';
                        $minfo = '';
                        $mobjects_txt = '';
                    }
                }
                // multicast ?
                if ($User->settings->enableMulticast == '1' && $Subnets->is_multicast($addresses[$n]->ip_addr)) {
                    print "<td class='$mclass' style='white-space:nowrap;'>".$addresses[$n]->mac." $minfo $mobjects_txt</td>";
                } elseif (! empty($addresses[$n]->mac)) {
                    print "<td class='narrow'><i class='info fa fa-gray fa-sitemap' rel='tooltip' data-container='body' data-html='true' title='".$User->show_mac_and_vendor($addresses[$n]->mac)."'></i></td>";
                } else {
                    print "<td class='narrow'></td>";
                }
            }

            // print info button for hover
            if ($col_note) {
                if (! empty($addresses[$n]->note)) {
                    print "<td class='narrow'><i class='fa fa-gray fa-comment-o' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', $addresses[$n]->note)."'></i></td>";
                } else {
                    print "<td class='narrow'></td>";
                }
            }

            // print device
            if ($col_device) {
                // get device details
                $device = $Tools->fetch_object('devices', 'id', $addresses[$n]->switch);
                if (is_object($device)) {
                    $rack = '';
                    if ($User->settings->enableRACK == '1' && $User->get_module_permissions('racks') >= User::ACCESS_R && $device->rack > 0) {
                        $rack = "<i class='btn btn-default btn-xs fa fa-server showRackPopup' data-rackid='".$device->rack."' data-deviceid='".$device->id."'></i>";
                    }
                    print "<td class='hidden-xs hidden-sm hidden-md'>$rack<a href='".create_link('tools', 'devices', $device->id)."'>".$device->hostname.'</a></td>';
                } else {
                    print "<td class='hidden-xs hidden-sm hidden-md'></td>";
                }
            }

            // print port
            if ($col_port) {
                print "<td class='hidden-xs hidden-sm hidden-md'>".$addresses[$n]->port.'</td>';
            }

            // print location
            if ($col_location) {
                $location_name = $Tools->fetch_object('locations', 'id', $addresses[$n]->location);
                print $location_name === false ? '<td></td>' : "<td class='hidden-xs hidden-sm hidden-md'>".$location_name->name.'</td>';
            }

            // print owner
            if ($col_owner) {
                print "<td class='hidden-xs hidden-sm'>".$addresses[$n]->owner.'</td>';
            }

            // customer_id
            if ($col_customer) {
                print $customer_cell($addresses[$n]->customer_id ?? null);
            }

            // print custom fields
            if (is_array($custom_fields)) {
                foreach ($custom_fields as $myField) {
                    if (! in_array($myField['name'], $hidden_cfields)) {
                        print "<td class='customField hidden-xs hidden-sm hidden-md'>";

                        // create html links
                        $addresses[$n]->{$myField['name']} = $Tools->create_links($addresses[$n]->{$myField['name']}, $myField['type']);

                        // booleans
                        if ($myField['type'] == 'tinyint(1)') {
                            if ($addresses[$n]->{$myField['name']} == '0') {
                                print _('No');
                            } elseif ($addresses[$n]->{$myField['name']} == '1') {
                                print _('Yes');
                            }
                        }
                        // text
                        elseif ($myField['type'] == 'text') {
                            if (! is_blank($addresses[$n]->{$myField['name']})) {
                                print "<i class='fa fa-gray fa-comment' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', (string) $addresses[$n]->{$myField['name']})."'>";
                            } else {
                                print '';
                            }
                        } else {
                            print $addresses[$n]->{$myField['name']};
                        }
                        print '</td>';
                    }
                }
            }
        }

        // print action links if user can edit ; a share view has no action column at all
        $print_actions = ! $temp_share;

        if ($print_actions) {
            print "<td class='btn-actions'>";
            print "    <div class='btn-group'>";
        }
        // orphaned
        if ($print_actions && @$orphaned && $subnet_permission > 1) {
            print "        <a class='move_ipaddress   btn btn-xs btn-default moveIPaddr' data-action='move'   data-subnetId='$subnet[id]' data-id='".$addresses[$n]->id."' href='#' rel='tooltip' title='"._('Move to different subnet')."'>      <i class='fa fa-gray fa-pencil'> </i></a>";
            print "        <a class='delete_ipaddress btn btn-xs btn-default modIPaddr'  data-action='delete' data-subnetId='$subnet[id]' data-id='".$addresses[$n]->id."' href='#' rel='tooltip' title='"._('Delete IP address')."'>              <i class='fa fa-gray fa-times'>  </i></a>";
        }
        // write permitted
        elseif ($print_actions && $subnet_permission > 1) {
            if ($is_range_row($addresses[$n])) {
                print "<a class='edit_ipaddress   btn btn-xs btn-default modIPaddr' data-action='edit'   data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' data-stopIP='".$addresses[$n]->stopIP."' href='#'>             <i class='fa fa-gray fa-pencil'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled' href='#'>                                                                                                                                                                   <i class='fa fa-gray fa-cogs'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled' href='#'>                                                                                                                                                                   <i class='fa fa-gray fa-search'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled' href='#'>                                                                                                                                                                   <i class='fa fa-gray fa-envelope-o'></i></a>";
                print "<a class='delete_ipaddress btn btn-xs btn-default modIPaddr' data-action='delete' data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' data-stopIP='".$addresses[$n]->stopIP."' href='#' id2='".$Subnets->transform_to_dotted($addresses[$n]->ip_addr)."'>      <i class='fa fa-gray fa-times'></i></a>";
            } else {
                print "<a class='edit_ipaddress   btn btn-xs btn-default modIPaddr' data-action='edit'   data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' href='#' >                                                            <i class='fa fa-gray fa-pencil'></i></a>";
                print "<a class='ping_ipaddress   btn btn-xs btn-default' data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' data-csrf_cookie='".$User->Crypto->csrf_session_token()."' href='#' rel='tooltip' data-container='body' title='"._('Check availability')."'>                  <i class='fa fa-gray fa-cogs'></i></a>";
                print "<a class='search_ipaddress btn btn-xs btn-default         ";
                if (is_blank($resolve['name'])) {
                    print 'disabled';
                } print "' href='".create_link('tools', 'search', $resolve['name'])."' ";
                if (! is_blank($resolve['name'])) {
                    print "rel='tooltip' data-container='body' title='"._('Search same hostnames in db')."'";
                } print ">   <i class='fa fa-gray fa-search'></i></a>";
                print "<a class='mail_ipaddress   btn btn-xs btn-default          ' href='#' data-id='".$addresses[$n]->id."' rel='tooltip' data-container='body' title='"._('Send mail notification')."'>                                                                                                                                      <i class='fa fa-gray fa-envelope-o'></i></a>";
                if ($zone) {
                    print "<a class='fw_autogen          btn btn-default btn-xs          ' href='#' data-csrf_cookie='".$User->Crypto->csrf_session_token()."' data-subnetid='".$addresses[$n]->subnetId."' data-action='adr' data-ipid='".$addresses[$n]->id."' data-dnsname='".$addresses[$n]->hostname."' rel='tooltip' data-container='body' title='"._('Generate or regenerate a firewall address object of this ip address.')."'><i class='fa fa-gray fa-repeat'></i></a>";
                }
                print "<a class='delete_ipaddress btn btn-xs btn-default modIPaddr' data-action='delete' data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' href='#' id2='".$Subnets->transform_to_dotted($addresses[$n]->ip_addr)."'>      <i class='fa fa-gray fa-times'>  </i></a>";
            }
        }
        // write not permitted
        elseif ($print_actions) {
            if ($is_range_row($addresses[$n])) {
                print "<a class='edit_ipaddress   btn btn-xs btn-default disabled' rel='tooltip' data-container='body' title='"._('Edit IP address details (disabled)')."'>  <i class='fa fa-gray fa-pencil'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled' href='#'>                                                                                   <i class='fa fa-gray fa-cogs'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled' href='#'>                                                                                   <i class='fa fa-gray fa-search'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled' href='#'>                                                                                   <i class='fa fa-gray fa-envelope-o'></i></a>";
                print "<a class='delete_ipaddress btn btn-xs btn-default disabled' rel='tooltip' data-container='body' title='"._('Delete IP address (disabled)')."'>          <i class='fa fa-gray fa-times'></i></a>";
            } else {
                print "<a class='edit_ipaddress   btn btn-xs btn-default disabled' rel='tooltip' data-container='body' title='"._('Edit IP address details (disabled)')."'>                                                  <i class='fa fa-gray fa-pencil'></i></a>";
                print "<a class='                 btn btn-xs btn-default disabled'  data-id='".$addresses[$n]->id."' href='#' rel='tooltip' data-container='body' title='"._('Check availability')."'>                  <i class='fa fa-gray fa-cogs'></i></a>";
                print "<a class='search_ipaddress btn btn-xs btn-default         ";
                if (is_blank($resolve['name'])) {
                    print 'disabled';
                } print "' href='".create_link('tools', 'search', $resolve['name'])."' ";
                if (! is_blank($resolve['name'])) {
                    print "rel='tooltip' data-container='body' title='"._('Search same hostnames in db')."'";
                } print ">   <i class='fa fa-gray fa-search'></i></a>";
                print "<a class='mail_ipaddress   btn btn-xs btn-default          ' href='#' data-id='".$addresses[$n]->id."' rel='tooltip' data-container='body' title='"._('Send mail notification')."'>              <i class='fa fa-gray fa-envelope-o'></i></a>";
                print "<a class='delete_ipaddress btn btn-xs btn-default disabled' rel='tooltip' data-container='body' title='"._('Delete IP address (disabled)')."'>                                                      <i class='fa fa-gray fa-times'></i></a>";
            }
        }
        if ($print_actions) {
            print '    </div>';
            print '</td>';
        }

        print '</tr>'."\n";

        // now search for similar addresses if chosen
        if (! $temp_share && ! is_blank($User->settings->link_field)) {
            // search
            $link_field = property_exists($addresses[$n], $User->settings->link_field) ? $addresses[$n]->{$User->settings->link_field} : null;
            $similar = $Addresses->search_similar_addresses($addresses[$n], $User->settings->link_field, $link_field);

            if ($similar !== false) {
                $link_field_print = $User->settings->link_field == 'ip_addr' ? $Subnets->transform_to_dotted($addresses[$n]->{$User->settings->link_field}) : $addresses[$n]->{$User->settings->link_field};

                print "<tr class='similar similar-title'>";
                print " <td colspan='".count($ip_table_columns)."'>"._('Addresses linked with').' '.$User->settings->link_field.' <strong>'.$link_field_print.'</strong>:</td>';
                print '</tr>';

                // check permissions on the subnets where each 'similar' is located
                foreach ($similar as $k => $s) {
                    if ($Subnets->check_permission($User->user, $s->subnetId) == User::ACCESS_NONE) {
                        unset($similar[$k]);
                    }
                }
                // reindexes the array because there might be gaps now; this is important to make the tree structure look correct
                $similar = array_values($similar);

                foreach ($similar as $k => $s) {
                    $last = count($similar) - 1 == $k ? 'similar-last' : '';

                    // fetch subnet
                    $sn = $Subnets->fetch_subnet('id', $s->subnetId);

                    print "<tr class='similar $last'>";
                    print "    <td class='ipaddress'><span data-sort-value='".$s->ip_addr."' hidden></span><i class='fa fa-angle-right'></i> <a href='".create_link('subnets', $sn->sectionId, $sn->id)."'>".$Subnets->transform_to_dotted($s->ip_addr).'</a>';
                    print $Addresses->address_type_format_tag($s->state);
                    print '</td>';

                    // resolve dns name
                    $resolve = $DNS->resolve_address($s->ip_addr, $s->hostname, false, $sn->nameserverId);
                    print "<td class='$resolve[class] hostname'>$resolve[name]</td>";
                    // print firewall address object - mandatory if enabled
                    if ($col_fw) {
                        print "<td class='fwzone'>".$s->firewallAddressObject.'</td>';
                    }
                    // print description - mandatory
                    print "<td class='description'>".$s->description.'</td>';
                    // Print mac address icon!
                    if ($col_mac) {
                        if (! empty($s->mac)) {
                            print "<td class='narrow'><i class='info fa fa-gray fa-sitemap' rel='tooltip' data-container='body' title='"._('MAC').': '.$s->mac."'></i></td>";
                        } else {
                            print "<td class='narrow'></td>";
                        }
                    }
                    // print info button for hover
                    if ($col_note) {
                        if (! empty($s->note)) {
                            print "<td class='narrow'><i class='fa fa-gray fa-comment-o' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', (string) $s->note)."'></i></td>";
                        } else {
                            print "<td class='narrow'></td>";
                        }
                    }
                    // print device
                    if ($col_device) {
                        // get device details
                        $device = (array) $Tools->fetch_object('devices', 'id', $s->switch);
                        // set rack
                        if ($User->settings->enableRACK == '1' && $User->get_module_permissions('racks') >= User::ACCESS_R) {
                            $rack = ($device['rack'] ?? 0) > 0 ? "<i class='btn btn-default btn-xs fa fa-server showRackPopup' data-rackid='".($device['rack'] ?? '')."' data-deviceid='".($device['id'] ?? '')."'></i>" : '';
                        } else {
                            $rack = '';
                        }
                        print "<td class='hidden-xs hidden-sm hidden-md'>$rack <a href='".create_link('tools', 'devices', @$device['id'])."'>".@$device['hostname'].'</a></td>';
                    }
                    // print port
                    if ($col_port) {
                        print "<td class='hidden-xs hidden-sm hidden-md'>".$s->port.'</td>';
                    }
                    // print location
                    if ($col_location) {
                        $location_name = $Tools->fetch_object('locations', 'id', $s->location);
                        print $location_name === false ? '<td></td>' : "<td class='hidden-xs hidden-sm hidden-md'>".$location_name->name.'</td>';
                    }
                    // print owner
                    if ($col_owner) {
                        print "<td class='hidden-xs hidden-sm'>".$s->owner.'</td>';
                    }
                    if ($col_customer) {
                        print $customer_cell($s->customer_id ?? null);
                    }
                    // print custom fields
                    if (is_array($custom_fields)) {
                        foreach ($custom_fields as $myField) {
                            if (! in_array($myField['name'], $hidden_cfields)) {
                                print "<td class='customField hidden-xs hidden-sm hidden-md'>";
                                $Tools->print_custom_field($myField['type'], $s->{$myField['name']});
                                print '</td>';
                            }
                        }
                    }
                    // actions
                    print ' <td></td>';
                    print '</tr>';
                }
            }
        }

        /*  if last one return ip address and broadcast IP
        ****************************************************/
        if ($n == $m) {
            if (! $hide_free_range && $subnet['isFull'] != '1') {
                // compressed?
                if (isset($addresses[$n]->stopIP)) {
                    $unused = $Subnets->find_unused_addresses($subnet, $addresses[$n]->stopIP, false);
                } else {
                    $unused = $Subnets->find_unused_addresses($subnet, $addresses[$n]->ip_addr, false);
                }

                if ($unused) {
                    $unused_first = $Subnets->transform_to_decimal(explode(' - ', $unused['ip'])[0]);
                    print '<tr>';
                    print "    <td class='unused success'><span data-sort-value='$unused_first' hidden></span>$unused[ip] ($unused[hosts])</td>";
                    $print_row_pad($ip_table_columns, 'unused success');
                    print '</tr>';
                }
            }
        }
        /* next IP address for free check */
        $n++;
    }
}
?>

</tbody>
</table>    <!-- end IP address table -->

<?php
// outside the table so that sorting cannot move it
if (($addresses === false || count($addresses) == 0) && $subnet['isFull'] == '1') {
    $Result->warn('info', '<i class="fa fa-info-circle"></i> '._(' Subnet is marked as full'));
}
