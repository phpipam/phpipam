<?php

/**
 * print subnets
 */

// verify that user is logged in
$User->check_user_session();

// get all multicast subnets
$subnets = $Subnets->fetch_multicast_subnets();

// get custom fields
// the subnets only provide the captions, every printed row is an IP address, so the custom
// columns must come from the ipaddresses table - $Subnets->fetch_multicast_subnets() rows never
// carry them and no address owns the subnet ones.
$custom_fields = $Tools->fetch_custom_fields('ipaddresses');

// set hidden fields ; hiddenCustomFields is a json object keyed by table name, and the
// 'ipaddresses' key only appears once somebody has hidden an address field - so read it with ??
$hidden_cfields = db_json_decode($User->settings->hiddenCustomFields, true);
$hidden_cfields = is_array($hidden_cfields['ipaddresses'] ?? null) ? $hidden_cfields['ipaddresses'] : [];

// set selected address fields array
$selected_ip_fields = $Tools->explode_filtered(';', $User->settings->IPfilter);                                                                     // format to array
// if fw not set remove!  explode_filtered returns a list, so the value has to be searched for
if (($key = array_search('firewallAddressObject', $selected_ip_fields, true)) !== false) {
    unset($selected_ip_fields[$key]);
}
$selected_ip_fields = array_values($selected_ip_fields);

// set ping statuses for warning and offline, used by the status icon below
$statuses = explode(';', (string) $User->settings->pingStatus);

// the address actions further below offer the "generate or regenerate firewall address object" button,
// which is only valid for an address whose subnet belongs to a firewall zone.  firewallAddressObject is
// not printed as a column here, but it can still be selected in the IPfilter setting, so the zone is
// resolved per subnet below exactly like app/subnets/addresses/print-address-table.php does.
$Zones = null;
if (in_array('firewallAddressObject', $selected_ip_fields)) {
    $Zones = new FirewallZones($Database);
}
$zone = false;

// title
print '<h4>'._('Multicast networks').'</h4>';
print '<hr>';

$subnet_count = 0;
// headers ; identical for every subnet table, so build them once
$thead = " <tr class='th1'>";

// IP address - mandatory
$thead .= '<th data-field="ip_addr" data-sortable="true">'._('IP address').'</th>';
// hostname - mandatory
$thead .= '<th data-field="hostname" data-sortable="true">'._('Hostname').'</th>';
// Description - mandatory
$thead .= '<th data-field="description" data-sortable="true">'._('Description').'</th>';
// MAC address
if (in_array('mac', $selected_ip_fields)) {
    $thead .= '<th data-field="mac" data-sortable="true">'._('MAC address').'</th>';
}
// note
if (in_array('note', $selected_ip_fields)) {
    $thead .= '<th data-field="note" data-sortable="false" data-switchable="false"></th>';
}
// switch
if (in_array('switch', $selected_ip_fields)) {
    $thead .= "<th data-field='switch' data-sortable='true' class='hidden-xs hidden-sm hidden-md'>"._('Device').'</th>';
}
// port
if (in_array('port', $selected_ip_fields)) {
    $thead .= "<th data-field='port' data-sortable='true' class='hidden-xs hidden-sm hidden-md'>"._('Port').'</th>';
}
// owner
if (in_array('owner', $selected_ip_fields)) {
    $thead .= "<th data-field='owner' data-sortable='true' class='hidden-xs hidden-sm'>"._('Owner').'</th>';
}

// custom fields
if (is_array($custom_fields)) {
    foreach ($custom_fields as $myField) {
        $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $myField['name']));
        $thead .= "<th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm hidden-md'>".$Tools->print_custom_field_name($myField['name']).'</th>';
    }
}
// actions
$thead .= '<th data-field="actions" data-sortable="false" data-switchable="false" class="actions"></th>';
$thead .= '</tr>';

// a subnet without hosts gets a footer row instead of records ; it has to span every printed column,
// so the count is taken from the header itself - it cannot drift when a column is added or hidden
$colSpan = substr_count($thead, '<th');

// print multicast subnets ; both multicast ranges (ipv4 224.0.0.0/4 and ipv6 ff00::/8) are fetched
// by Subnets::fetch_multicast_subnets().  Each subnet gets its own table, and that table holds only
// address rows: it is sorted+sortable+searchable, so a subnet title, a notice or an add-address row
// inside <tbody> is parsed by bootstrap-table as an ordinary record - it is counted by the pager,
// matched by the search box, and a single header click moves it away from the addresses it belongs
// to.  bootstrap-table never reads <tfoot>, so the notice of a subnet without hosts goes there.
if ($subnets !== false) {
    // loop
    $sp = [];
    foreach ($subnets as $subnet) {
        // check permission
        $permission = $Subnets->check_permission($User->user, $subnet->id);
        // if it has slaves don't print it, slaves will be printed automatically
        if ($permission > 0 && ($Subnets->has_slaves($subnet->id) === false || $subnet->isFolder == '1')) {
            // add to count
            $subnet_count++;

            // set values for permissions
            if ($permission == 1) {
                $sp['addip'] = false;       // add ip address
            } elseif ($permission == 2) {
                $sp['addip'] = true;        // add ip address
            } elseif ($permission == 3) {
                $sp['addip'] = true;        // add ip address
            }

            // calculate usage
            $addresses = $Addresses->fetch_subnet_addresses($subnet->id);
            // firewall zone this subnet belongs to, used by the address actions below
            $zone = $Zones instanceof FirewallZones ? $Zones->get_zone_subnet_info($subnet->id) : false;
            // save count
            $addresses_cnt = gmp_strval(count($addresses));
            $subnet_usage = $Subnets->calculate_subnet_usage($subnet);        // Calculate free/used etc

            // description
            if ($subnet->isFolder == '1') {
                $subnet->description = ! is_blank($subnet->description) ? $subnet->description : '';
            } else {
                $subnet->description = ! is_blank($subnet->description) ? '['.$subnet->description.']' : '';
            }

            // section names ; heading above the table, linked to the subnet or folder
            print "<div class='subnets-title'>";
            print '<h4>';
            if ($subnet->isFolder == '1') {
                print "<a href='".create_link('folder', $subnet->sectionId, $subnet->id)."'><i class='fa fa-folder-o fa-gray'></i> ".(! is_blank($subnet->description) ? $subnet->description : _('Folder')).'</a>';
            } else {
                print "<a href='".create_link('subnets', $subnet->sectionId, $subnet->id)."'>".$Subnets->transform_address($subnet->subnet, 'dotted')."/$subnet->mask $subnet->description</a>";
            }
            // if full prevent new
            if ($subnet_usage['freehosts'] > 0 && $sp['addip']) {
                print "<a class='modIPaddr btn btn-sm btn-default pull-right' href='' data-subnetId='$subnet->id' data-action='add' data-id=''>    <i class='fa fa-plus'> "._('Add new address').'</i></a> ';
            }
            print "<span class='clearfix'></span>";
            print '</h4>';
            print '</div>';

            // print addresses ; one table per subnet
            if (count($addresses) == 0) {
                // a subnet without hosts keeps its own table, with the notice as a footer row : a row
                // inside <tbody> would be parsed by bootstrap-table as a record, but <tfoot> is never
                // read by it, so the notice spans the table and stays put.  This table is not made
                // sortable or searchable - there is nothing to sort or filter, and the plugin would
                // only add its own "no records" row to the body above the notice.
                print "<table class='ipaddresses multicast table table-condensed table-full table-top'>";
                print '<thead>';
                print $thead;
                print '</thead>';
                print '<tfoot>';
                // $inline = true returns the <div class='alert alert-info'> instead of printing it, so
                // it can go inside the footer cell
                print "\t<tr><td colspan='$colSpan' class='text-center'>".$Result->warn('info', _('Subnets has no hosts'), false, true).'</td></tr>';
                print '</tfoot>';
                print '</table>';
            } else {
                print "<table class='ipaddresses multicast sorted sortable table table-condensed table-full table-top' data-cookie-id-table='multicast_networks_$subnet->id'>";
                print '<thead>';
                print $thead;
                print '</thead>';
                print '<tbody>';
                foreach ($addresses as $address) {
                    print '<tr>';

                    // status icon
                    if ($subnet->pingSubnet == '1') {
                        // calculate
                        $tDiff = time() - strtotime((string) $address->lastSeen);
                        if ($address->excludePing == '1') {
                            $hStatus = 'padded';
                            $hTooltip = '';
                        } elseif ($address->lastSeen == '0000-00-00 00:00:00') {
                            $hStatus = 'neutral';
                            $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Device is offline').'<hr>'._('Last seen').': '._('Never')."'";
                        } elseif ($address->lastSeen == '1970-01-01 00:00:01') {
                            $hStatus = 'neutral';
                            $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Device is offline').'<hr>'._('Last seen').': '._('Never')."'";
                        } elseif ($tDiff < $statuses[0]) {
                            $hStatus = 'success';
                            $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Device is alive').'<hr>'._('Last seen').': '.$address->lastSeen."'";
                        } elseif ($tDiff < $statuses[1]) {
                            $hStatus = 'warning';
                            $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Device warning').'<hr>'._('Last seen').': '.$address->lastSeen."'";
                        } elseif ($tDiff < 2592000) {
                            $hStatus = 'error';
                            $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Device is offline').'<hr>'._('Last seen').': '.$address->lastSeen."'";
                        } else {
                            $hStatus = 'neutral';
                            $hTooltip = "rel='tooltip' data-container='body' data-html='true' data-placement='left' title='"._('Device status unknown')."'";
                        }
                    } else {
                        $hStatus = 'hidden';
                        $hTooltip = '';
                    }

                    print "    <td class='ipaddress'><span class='status status-$hStatus' $hTooltip></span><a href='".create_link('subnets', $subnet->sectionId, $subnet->id, 'address-details', $address->id)."'>".$Subnets->transform_to_dotted($address->ip_addr).'</a>';
                    print $Addresses->address_type_format_tag($address->state);
                    print '</td>';

                    // resolve dns name
                    print "<td class='hostname'>$address->hostname</td>";

                    // print description - mandatory
                    print "<td class='description'>".$address->description.'</td>';
                    // Print mac address icon!
                    if (in_array('mac', $selected_ip_fields)) {
                        // multicast check
                        if ($User->settings->enableMulticast == 1 && $Subnets->is_multicast($address->ip_addr)) {
                            $mtest = $Subnets->validate_multicast_mac($address->mac, $subnet->sectionId, $subnet->vlanId, MCUNIQUE, $address->id);
                            // if duplicate
                            if ($mtest !== true) {
                                // find duplicate
                                $duplicates = $Subnets->find_duplicate_multicast_mac($address->id, $address->mac);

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
                        if ($User->settings->enableMulticast == '1' && $Subnets->is_multicast($address->ip_addr)) {
                            print "<td class='$mclass' style='white-space:nowrap;'>".$address->mac." $minfo $mobjects_txt</td>";
                        } elseif (! empty($address->mac)) {
                            print "<td class='narrow'><i class='info fa fa-gray fa-sitemap' rel='tooltip' data-container='body' title='"._('MAC').': '.$address->mac."'></i></td>";
                        } else {
                            print "<td class='narrow'></td>";
                        }
                    }

                    // print info button for hover
                    if (in_array('note', $selected_ip_fields)) {
                        if (! empty($address->note)) {
                            print "<td class='narrow'><i class='fa fa-gray fa-comment-o' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', (string) $address->note)."'></i></td>";
                        } else {
                            print "<td class='narrow'></td>";
                        }
                    }

                    // print device
                    if (in_array('switch', $selected_ip_fields)) {
                        // get device details
                        $device = (array) $Tools->fetch_object('devices', 'id', $address->switch);
                        print "<td class='hidden-xs hidden-sm hidden-md'><a href='".create_link('tools', 'devices', @$device['id'])."'>".@$device['hostname'].'</a></td>';
                    }

                    // print port
                    if (in_array('port', $selected_ip_fields)) {
                        print "<td class='hidden-xs hidden-sm hidden-md'>".$address->port.'</td>';
                    }

                    // print owner
                    if (in_array('owner', $selected_ip_fields)) {
                        print "<td class='hidden-xs hidden-sm'>".$address->owner.'</td>';
                    }

                    // print custom fields
                    if (is_array($custom_fields)) {
                        foreach ($custom_fields as $myField) {
                            if (! in_array($myField['name'], $hidden_cfields)) {
                                print "<td class='customField hidden-xs hidden-sm hidden-md'>";

                                // create html links
                                $address->{$myField['name']} = $Tools->create_links($address->{$myField['name']}, $myField['type']);

                                // booleans
                                if ($myField['type'] == 'tinyint(1)') {
                                    if ($address->{$myField['name']} == '0') {
                                        print _('No');
                                    } elseif ($address->{$myField['name']} == '1') {
                                        print _('Yes');
                                    }
                                }
                                // text
                                elseif ($myField['type'] == 'text') {
                                    if (! is_blank($address->{$myField['name']})) {
                                        print "<i class='fa fa-gray fa-comment' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', (string) $address->{$myField['name']})."'>";
                                    } else {
                                        print '';
                                    }
                                } else {
                                    print $address->{$myField['name']};
                                }
                                print '</td>';
                            }
                        }
                    }

                    // print action links if user can edit
                    print "<td class='btn-actions'>";
                    print "    <div class='btn-group'>";
                    // write permitted
                    if ($permission > 1) {
                        print "<a class='edit_ipaddress   btn btn-xs btn-default modIPaddr' data-action='edit'   data-subnetId='".$address->subnetId."' data-id='".$address->id."' href='#' >                                                            <i class='fa fa-gray fa-pencil'></i></a>";
                        print "<a class='ping_ipaddress   btn btn-xs btn-default' data-subnetId='".$address->subnetId."' data-id='".$address->id."' data-csrf_cookie='".$User->Crypto->csrf_session_token()."' href='#' rel='tooltip' data-container='body' title='"._('Check availability')."'>                  <i class='fa fa-gray fa-cogs'></i></a>";
                        print "<a class='search_ipaddress btn btn-xs btn-default         ";
                        if (is_blank($address->hostname)) {
                            print 'disabled';
                        } print "' href='".create_link('tools', 'search', $address->hostname)."' ";
                        if (! is_blank($address->hostname)) {
                            print "rel='tooltip' data-container='body' title='"._('Search same hostnames in db')."'";
                        } print ">   <i class='fa fa-gray fa-search'></i></a>";
                        print "<a class='mail_ipaddress   btn btn-xs btn-default          ' href='#' data-id='".$address->id."' rel='tooltip' data-container='body' title='"._('Send mail notification')."'>                                                                                                                                      <i class='fa fa-gray fa-envelope-o'></i></a>";
                        if (in_array('firewallAddressObject', $selected_ip_fields)) {
                            if ($zone) {
                                print "<a class='fw_autogen          btn btn-default btn-xs          ' href='#' data-csrf_cookie='".$User->Crypto->csrf_session_token()."' data-subnetid='".$address->subnetId."' data-action='adr' data-ipid='".$address->id."' data-dnsname='".$address->hostname."' rel='tooltip' data-container='body' title='"._('Generate or regenerate a firewall address object of this ip address.')."'><i class='fa fa-gray fa-repeat'></i></a>";
                            }
                        }
                        print "<a class='delete_ipaddress btn btn-xs btn-default modIPaddr' data-action='delete' data-subnetId='".$address->subnetId."' data-id='".$address->id."' href='#' id2='".$Subnets->transform_to_dotted($address->ip_addr)."'>      <i class='fa fa-gray fa-times'>  </i></a>";
                    }
                    // write not permitted
                    else {
                        print "<a class='edit_ipaddress   btn btn-xs btn-default disabled' rel='tooltip' data-container='body' title='"._('Edit IP address details (disabled)')."'>                                                  <i class='fa fa-gray fa-pencil'></i></a>";
                        print "<a class='                 btn btn-xs btn-default disabled'  data-id='".$address->id."' href='#' rel='tooltip' data-container='body' title='"._('Check availability')."'>                  <i class='fa fa-gray fa-cogs'></i></a>";
                        print "<a class='search_ipaddress btn btn-xs btn-default         ";
                        if (is_blank($address->hostname)) {
                            print 'disabled';
                        } print "' href='".create_link('tools', 'search', $address->hostname)."' ";
                        if (! is_blank($address->hostname)) {
                            print "rel='tooltip' data-container='body' title='"._('Search same hostnames in db')."'";
                        } print ">   <i class='fa fa-gray fa-search'></i></a>";
                        print "<a class='mail_ipaddress   btn btn-xs btn-default          ' href='#' data-id='".$address->id."' rel='tooltip' data-container='body' title='"._('Send mail notification')."'>              <i class='fa fa-gray fa-envelope-o'></i></a>";
                        print "<a class='delete_ipaddress btn btn-xs btn-default disabled' rel='tooltip' data-container='body' title='"._('Delete IP address (disabled)')."'>                                                      <i class='fa fa-gray fa-times'></i></a>";
                    }

                    print '    </div>';
                    print '</td>';

                    print '</tr>'."\n";
                }
                print '</tbody>';
                print '</table>';
            }
            print '<hr>';
        }
    }
}

?>

<?php
if ($subnet_count === 0) {
    $Result->warn('info', _('No multicast subnets available'));
}
?>
