<h4><?php print _('IP addresses'); ?></h4>
<hr>
<span class="text-muted"><?php print _('All IP addresses belonging to customer'); ?>.</span>

<script>
/* fix for ajax-loading tooltips */
$('body').tooltip({ selector: '[rel=tooltip]' });
</script>




<?php

/**
 * Print IP addresses
 *******************/

// set addresses
$addresses = [];

// only if set
if (isset($objects['ipaddresses'])) {
    // set addresses - only in sections the user has access to
    $addresses = array_values(array_filter($objects['ipaddresses'], function ($address) use ($Subnets, $User) {
        return $Subnets->check_permission($User->user, $address->subnetId) > User::ACCESS_NONE;
    }));
}

// only if any are visible
if ($addresses !== []) {
    // reset custom fields to ip addresses
    $custom_fields = $Tools->fetch_custom_fields('ipaddresses');
    // set hidden custom fields
    $hidden_cfields = db_json_decode($User->settings->hiddenCustomFields, true);
    $hidden_cfields = is_array($hidden_cfields['ipaddresses']) ? $hidden_cfields['ipaddresses'] : [];

    // set selected address fields array
    $selected_ip_fields = $Tools->explode_filtered(';', $User->settings->IPfilter);                                                                     // format to array

    // set size
    $selected_ip_fields_size = in_array('state', $selected_ip_fields) ? count($selected_ip_fields) - 1 : count($selected_ip_fields);    // set size of selected fields
    if ($selected_ip_fields_size == 1 && is_blank($selected_ip_fields[0])) {
        $selected_ip_fields_size = 0;
    }                               // fix for 0

    // set ping statuses for warning and offline
    $statuses = explode(';', (string) $User->settings->pingStatus);
    ?>

<!-- table -->
<table class="ipaddresses sortable sorted normalTable table table-condensed table-full table-top" data-cookie-id-table="ipaddresses_customers">

<!-- headers -->
<thead>
<tr class="th">
    <?php
    print "<th data-sortable='true' data-field='ip_addr' class='s_ipaddr'>"._('IP address').'</th>';
    print "<th data-sortable='true' data-field='subnet' class='s_ipaddr'>"._('Subnet').'</th>';
    print '<th data-sortable="true" data-field="hostname">'._('Hostname').'</th>';
    print '<th data-sortable="true" data-field="description">'._('Description').'</th>';
    if (in_array('mac', $selected_ip_fields)) {
        print '<th data-sortable="true" data-field="mac">'._('MAC').'</th>';
    }
    if (in_array('note', $selected_ip_fields)) {
        print '<th data-sortable="true" data-field="note">'._('Note').'</th>';
    }
    if (in_array('switch', $selected_ip_fields)) {
        print "<th data-sortable='true' data-field='switch' class='hidden-xs hidden-sm hidden-md'>"._('Device').'</th>';
    }
    if (in_array('port', $selected_ip_fields)) {
        print "<th data-sortable='true' data-field='port' class='hidden-xs hidden-sm hidden-md'>"._('Port').'</th>';
    }
    if (in_array('owner', $selected_ip_fields)) {
        print "<th data-sortable='true' data-field='owner' class='hidden-xs hidden-sm'>"._('Owner').'</th>';
    }
    ?>
    <!-- actions -->
    <th data-sortable="false" data-field="actions" data-switchable="false" class="actions"></th>
</tr>
</thead>

<tbody>
    <?php

/* Addresses content print */
    // print
    foreach ($addresses as $n => $dummy) {
        // get permission and subnet
        $subnet = (array) $Tools->fetch_object('subnets', 'id', $dummy->subnetId);
        $subnet_permission = $Subnets->check_permission($User->user, $dummy->subnetId);                        // subnet permission

        print '<tr>';

        // status icon
        if ($subnet['pingSubnet'] == '1') {
            // calculate
            $tDiff = time() - strtotime((string) $addresses[$n]->lastSeen);
            if ($addresses[$n]->excludePing == '1') {
                $hStatus = 'padded';
                $hTooltip = '';
            }
            if (is_null($addresses[$n]->lastSeen)) {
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

        // gateway
        $gw = $addresses[$n]->is_gateway == 1 ? 'gateway' : '';

        // ip address
        print "    <td class='ipaddress $gw'><span class='status status-$hStatus' $hTooltip></span><a href='".create_link('subnets', $subnet['sectionId'], $dummy->subnetId, 'address-details', $dummy->id)."'>".$Subnets->transform_to_dotted($addresses[$n]->ip_addr).'</a>';
        if ($addresses[$n]->is_gateway == 1) {
            print " <i class='fa fa-info-circle fa-gateway' rel='tooltip' title='"._('Address is marked as gateway')."'></i>";
        }
        print $Addresses->address_type_format_tag($addresses[$n]->state);
        print '    </td>';

        // subnet
        print "    <td><a href='".create_link('subnets', $subnet['sectionId'], $subnet['id'])."' rel='tooltip' title='".$subnet['description']."'>".$Tools->transform_to_dotted($subnet['subnet']).'/'.$subnet['mask'].'</a></td>';

        // hostname
        print "<td class='hostname'>{$addresses[$n]->hostname}</td>";

        // print description - mandatory
        print "<td class='description'>".$addresses[$n]->description.'</td>';

        // Print mac address icon
        if (in_array('mac', $selected_ip_fields)) {
            // normalize MAC address
            if (! is_blank(@$addresses[$n]->mac)) {
                if ($User->validate_mac($addresses[$n]->mac) !== false) {
                    $addresses[$n]->mac = $User->reformat_mac_address($addresses[$n]->mac, 1);
                }
            }
            if (! empty($addresses[$n]->mac)) {
                print "<td class='narrow'><i class='info fa fa-gray fa-sitemap' rel='tooltip' data-container='body' data-html='true' title='".$User->show_mac_and_vendor($addresses[$n]->mac)."'></i></td>";
            } else {
                print "<td class='narrow'></td>";
            }
        }

        // print info button for hover
        if (in_array('note', $selected_ip_fields)) {
            if (! empty($addresses[$n]->note)) {
                print "<td class='narrow'><i class='fa fa-gray fa-comment-o' rel='tooltip' data-container='body' data-html='true' title='".str_replace("\n", '<br>', (string) $addresses[$n]->note)."'></i></td>";
            } else {
                print "<td class='narrow'></td>";
            }
        }

        // print device
        if (in_array('switch', $selected_ip_fields)) {
            // get device details
            $device = (array) $Tools->fetch_object('devices', 'id', $addresses[$n]->switch);
            // set rack
            $rack = '';
            if ($User->settings->enableRACK == '1' && ($device['rack'] ?? 0) > 0) {
                $rack = "<i class='btn btn-default btn-xs fa fa-server showRackPopup' data-rackid='".(int) $device['rack']."' data-deviceid='".(int) ($device['id'] ?? 0)."'></i>";
            }

            print "<td class='hidden-xs hidden-sm hidden-md'>$rack <a href='".create_link('tools', 'devices', $device['id'] ?? '')."'>".($device['hostname'] ?? '').'</a></td>';
        }

        // print port
        if (in_array('port', $selected_ip_fields)) {
            print "<td class='hidden-xs hidden-sm hidden-md'>".$addresses[$n]->port.'</td>';
        }

        // print owner
        if (in_array('owner', $selected_ip_fields)) {
            print "<td class='hidden-xs hidden-sm'>".$addresses[$n]->owner.'</td>';
        }

        // edit
        print "    <td class='actions'>";
        $links = [];

        $links[] = ['type' => 'header', 'text' => _('View')];
        $links[] = ['type' => 'link', 'text' => _('Show address'), 'href' => create_link('subnets', $subnet['sectionId'], $dummy->subnetId, 'address-details', $dummy->id), 'icon' => 'eye', 'visible' => 'dropdown'];

        if ($subnet_permission > 1) {
            // manage
            $links[] = ['type' => 'divider'];
            $links[] = ['type' => 'header', 'text' => _('Manage')];
            $links[] = ['type' => 'link', 'text' => _('Edit address'), 'href' => '', 'class' => 'modIPaddr', 'dataparams' => " data-action='edit'  data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."'", 'icon' => 'pencil'];
            $links[] = ['type' => 'link', 'text' => _('Delete address'), 'href' => '', 'class' => 'modIPaddr', 'dataparams' => " data-action='delete' data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' href='#' id2='".$Subnets->transform_to_dotted($addresses[$n]->ip_addr)."'", 'icon' => 'times'];
            // ping
            $links[] = ['type' => 'divider'];
            $links[] = ['type' => 'header', 'text' => _('Status check')];
            $links[] = ['type' => 'link', 'text' => _('Check availability'), 'href' => '', 'class' => 'ping_ipaddress', 'dataparams' => " data-subnetId='".$addresses[$n]->subnetId."' data-id='".$addresses[$n]->id."' data-csrf_cookie='".$User->Crypto->csrf_session_token()."'", 'icon' => 'cogs'];
        }
        if ($User->get_module_permissions('customers') >= User::ACCESS_RW) {
            $links[] = ['type' => 'divider'];
            $links[] = ['type' => 'header', 'text' => _('Unlink')];
            $links[] = ['type' => 'link', 'text' => _('Unlink object'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/customers/unlink.php' data-class='700' data-object='ipaddresses' data-id='{$addresses[$n]->id}' data-csrf_cookie='".$User->Crypto->csrf_session_token()."'", 'icon' => 'unlink'];
        }
        // print links
        print $User->print_actions($User->user->compress_actions, $links);
        print '</td>';

        print '</tr>'."\n";
    }
    ?>

</tbody>
</table>    <!-- end IP address table -->

    <?php
} else {
    $Result->warn('info', _('No objects'));
}
?>
