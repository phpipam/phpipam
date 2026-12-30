<?php

// verify that user is logged in
$User->check_user_session();

// get all custom fields
$custom_address_fields = $GET->addresses == 'on' ? $Tools->fetch_custom_fields('ipaddresses') : [];
$hidden_address_fields = $hidden_fields['ipaddresses'] ?? [];

// search addresses
$result_addresses = $Tools->search_addresses($searchTerm, $searchTerm_edited['high'], $searchTerm_edited['low'], $custom_address_fields);
?>

<br>
<h4> <?php print _('Search results (IP address list)'); ?>:</h4>
<hr>

<!-- search result table -->
<table class="searchTable table sorted table-striped table-condensed table-top sortable" data-cookie-id-table="search_addresses">

<!-- headers -->
<thead>
<tr id="searchHeader">
<?php
print '<th data-field="ip_addr" data-sortable="true" data-sorter="sortUnsignedInteger">'._('IP address').'</th>'."\n";
// subnet each address belongs to. This column replaces the "section :: subnet" caption rows that
// used to sit inside <tbody>, where they were parsed as records and sorting scattered them.
print '<th data-sortable="true" data-field="subnet">'._('Subnet').'</th>'."\n";
// description
print '<th data-field="description" data-sortable="true">'._('Description').'</th>'."\n";
print '<th data-field="hostname" data-sortable="true">'._('Hostname').'</th>'."\n";
// mac
if (in_array('mac', $selected_ip_fields)) {
    print '<th data-field="mac" data-sortable="false" data-switchable="false"></th>'."\n";
}
// switch
if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
    if (in_array('switch', $selected_ip_fields)) {
        print '<th data-field="switch" data-sortable="true" class="hidden-sm hidden-xs">'._('Device').'</th>'."\n";
    }
}
// port
if (in_array('port', $selected_ip_fields)) {
    print '<th data-field="port" data-sortable="true">'._('Port').'</th>'."\n";
}
// location
if ($User->get_module_permissions('locations') >= User::ACCESS_R) {
    if (in_array('location', $selected_ip_fields)) {
        print '<th data-field="location" data-sortable="true">'._('Location').'</th>'."\n";
    }
}
// owner and note
if ((in_array('owner', $selected_ip_fields)) && (in_array('note', $selected_ip_fields))) {
    print '<th data-field="owner" data-sortable="true" class="hidden-sm hidden-xs">'._('Owner').'</th><th data-field="note" data-sortable="false" data-switchable="false"></th>'."\n";
} elseif (in_array('owner', $selected_ip_fields)) {
    print '<th data-field="owner" data-sortable="true" class="hidden-sm hidden-xs">'._('Owner').'</th>'."\n";
} elseif (in_array('note', $selected_ip_fields)) {
    print '<th data-field="note" data-sortable="false" data-switchable="false"></th>'."\n";
}

// custom fields
if (is_array($custom_address_fields)) {
    foreach ($custom_address_fields as $field) {
        if (! in_array($field['name'], $hidden_address_fields)) {
            $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
            print "<th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm'>".$Tools->print_custom_field_name($field['name']).'</th>';
        }
    }
}

// actions
print '<th data-field="actions" data-sortable="false" data-switchable="false" class="actions"></th>';
?>
</tr>
</thead>


<tbody>
<!-- IP addresses -->
<?php

$n = 0;     // for permission and result count

/* if no result print nothing found */
if (is_array($result_addresses)) {
    /* print content */
    foreach ($result_addresses as $line) {
        // cast
        $line = (array) $line;

        // permission - search_addresses() already dropped addresses the user cannot access,
        // so only the level is needed here: it gates the write actions below.
        $subnet_permission = $Subnets->check_permission($User->user, $line['subnetId']);
        if ($Addresses->validate_address($line['ip_addr'])) {
            $n++;

            // get the Subnet details
            $subnet = (array) $Subnets->fetch_subnet(null, $line['subnetId']);
            // get section
            $section = (array) $Sections->fetch_section(null, $subnet['sectionId']);

            // print table
            print '<tr class="ipSearch" id="'.$line['id'].'" subnetId="'.$line['subnetId'].'" sectionId="'.$subnet['sectionId'].'" link="'.$section['name'].'|'.$subnet['id'].'">'."\n";
            // address
            print ' <td class="ip"><span data-sort-value="'.$line['ip_addr'].'" hidden></span><a href="'.create_link('subnets', $subnet['sectionId'], $subnet['id'], 'address-details', $line['id']).'">'.$Subnets->transform_to_dotted($line['ip_addr']).'</a>';
            // tag
            print $Addresses->address_type_format_tag($line['state']);
            print ' </td>'."\n";
            // subnet each address belongs to
            print ' <td>'.$section['name'].' :: <a href="'.create_link('subnets', $subnet['sectionId'], $subnet['id']).'" style="font-weight:300">'.($subnet['isFolder'] ? $subnet['description'] : $subnet['description'].' ('.$Subnets->transform_to_dotted($subnet['subnet']).'/'.$subnet['mask'].')').'</a></td>'."\n";
            // description
            print ' <td>'.$Addresses->shorten_text($line['description'], $chars = 50).'</td>'."\n";
            // dns
            print ' <td>'.$line['hostname'].'</td>'."\n";
            // mac
            if (in_array('mac', $selected_ip_fields)) {
                print '    <td>'."\n";
                if (! is_blank($line['mac'])) {
                    print "<i class='info fa fa-gray fa-sitemap' rel='tooltip' data-container='body' data-html='true' title='".$User->show_mac_and_vendor($line['mac'])."'></i>";
                }
                print '    </td>'."\n";
            }
            // device
            if (in_array('switch', $selected_ip_fields) && $User->get_module_permissions('devices') >= User::ACCESS_R) {
                // get device details
                $device = $Tools->fetch_object('devices', 'id', $line['switch']);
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
            // port
            if (in_array('port', $selected_ip_fields)) {
                print ' <td>'.$line['port'].'</td>'."\n";
            }
            // location
            if (in_array('location', $selected_ip_fields) && $User->get_module_permissions('locations') >= User::ACCESS_R) {
                $location_name = $Tools->fetch_object('locations', 'id', $line['location']);
                print ' <td>'.(is_object($location_name) ? $location_name->name : '').'</td>'."\n";
            }
            // owner and note
            if ((in_array('owner', $selected_ip_fields)) && (in_array('note', $selected_ip_fields))) {
                print ' <td class="hidden-sm hidden-xs">'.$line['owner'].'</td>'."\n";
                print ' <td class="note hidden-sm hidden-xs">'."\n";
                if (! empty($line['note'])) {
                    $line['note'] = str_replace("\n", '<br>', (string) $line['note']);
                    print '<i class="fa fa-gray fa fa-comment-o" rel="tooltip" title="'.$line['note'].'"></i>'."\n";
                }
                print '</td>'."\n";
            }
            // owner only
            elseif (in_array('owner', $selected_ip_fields)) {
                print ' <td class="hidden-sm hidden-xs">'.$line['owner'].'</td>'."\n";
            }
            // note only
            elseif (in_array('note', $selected_ip_fields)) {
                print '<td class="note">'."\n";
                if (! empty($line['note'])) {
                    $line['note'] = str_replace("\n", '<br>', (string) $line['note']);
                    print '    <i class="fa fa-gray fa fa-comment-o" rel="tooltip" title="'.$line['note'].'"></i>'."\n";
                }
                print '</td>'."\n";
            }
            // custom fields
            if (is_array($custom_address_fields)) {
                foreach ($custom_address_fields as $field) {
                    if (! in_array($field['name'], $hidden_address_fields)) {
                        $line[$field['name']] = $Tools->create_links($line[$field['name']], $field['type']);
                        print '<td class="customField hidden-sm hidden-xs hidden-md">'.$line[$field['name']].'</td>'."\n";
                    }
                }
            }

            // print action links if user can edit
            print "<td class='actions'>";
            print "    <div class='btn-group'>";

            if ($subnet_permission > 1) {
                print "        <a class='edit_ipaddress   btn btn-xs btn-default modIPaddr' data-action='edit'   data-subnetId='$subnet[id]' data-id='".$line['id']."' href='#'  rel='tooltip' data-container='body'  title='"._('Edit IP address details')."'>      <i class='fa fa-gray fa fa-pencil'>  </i></a>";
                print "        <a class='mail_ipaddress   btn btn-xs btn-default          ' href='#' data-id='".$line['id']."' rel='tooltip' data-container='body'  title='"._('Send mail notification')."'>                                                      <i class='fa fa-gray fa fa-envelope-o'></i></a>";
                print "        <a class='delete_ipaddress btn btn-xs btn-default modIPaddr' data-action='delete' data-subnetId='$subnet[id]' data-id='".$line['id']."' href='#'  rel='tooltip' data-container='body'  title='"._('Delete IP address')."'>          <i class='fa fa-gray fa fa-times'>  </i></a>";
            }
            // unlocked
            else {
                print "        <a class='edit_ipaddress   btn btn-xs btn-default disabled' rel='tooltip' data-container='body'  title='"._('Edit IP address details (disabled)')."'>                                      <i class='fa fa-gray fa fa-pencil'>  </i></a>";
                print "        <a class='mail_ipaddress   btn btn-xs btn-default          ' href='#' data-id='".$line['id']."' rel='tooltip' data-container='body'  title='"._('Send mail notification')."'>              <i class='fa fa-gray fa fa-envelope'></i></a>";
                print "        <a class='delete_ipaddress btn btn-xs btn-default disabled' rel='tooltip' data-container='body'  title='"._('Delete IP address (disabled)')."'>                                              <i class='fa fa-gray fa fa-times'>  </i></a>";
            }
            print '    </div>';
            print '</td>';

            print '</tr>'."\n";
        }
    }
}
?>
</tbody>
</table>
<?php
if ($n == 0) {
    $Result->warn('info', _('No results'));
}
