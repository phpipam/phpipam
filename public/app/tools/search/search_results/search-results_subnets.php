<?php

/*
 * Script to display search results
 **********************************/

// verify that user is logged in
$User->check_user_session();

// get all custom fields
$custom_subnet_fields = $GET->subnets == 'on' ? $Tools->fetch_custom_fields('subnets') : [];
$hidden_subnet_fields = $hidden_fields['subnets'] ?? [];

// search subnets
$result_subnets = $Tools->search_subnets($searchTerm, $searchTerm_edited['high'], $searchTerm_edited['low'], $GET->ip, $custom_subnet_fields);
?>

<!-- !subnets -->
<br>
<h4><?php print _('Search results (Subnet list)'); ?>:</h4>
<hr>

<table class="searchTable table sorted table-striped table-condensed table-top sortable" data-cookie-id-table="search_subnets">

<!-- headers -->
<thead>
<tr id="searchHeader">
    <th data-field="section" data-sortable="true"><?php print _('Section'); ?></th>
    <th data-field="subnet" data-sortable="true" data-sorter="sortUnsignedInteger"><?php print _('Subnet'); ?></th>
    <th data-field="description" data-sortable="true"><?php print _('Description'); ?></th>
    <th data-field="master_subnet" data-sortable="true" data-sorter="sortUnsignedInteger"><?php print _('Master subnet'); ?></th>
    <?php if ($User->get_module_permissions('vlan') >= User::ACCESS_R) { ?>
    <th data-field="vlan" data-sortable="true"><?php print _('VLAN'); ?></th>
    <?php } ?>
    <?php if ($User->get_module_permissions('vrf') >= User::ACCESS_R) { ?>
    <th data-field="vrf" data-sortable="true"><?php print _('VRF'); ?></th>
    <?php } ?>
    <th data-field="allowRequests" data-sortable="true"><?php print _('Requests'); ?></th>
    <?php
    if (is_array($custom_subnet_fields)) {
        foreach ($custom_subnet_fields as $field) {
            if (! in_array($field['name'], $hidden_subnet_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "    <th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
?>
    <th data-field="actions" data-sortable="false" data-switchable="false" style="width:5px;"></th>
</tr>
</thead>

<tbody>
<?php
$m = 0;     // number of subnets shown

/** subnet results **/
// search_subnets() only returns subnets the user has access to, so every row below is
// visible; the permission level it hands back still decides whether the edit button is
// a link or disabled.  IP address results are filtered separately in their own fragment.
if (count($result_subnets) > 0) {
    // loop
    foreach ($result_subnets as $line) {
        // cast
        $line = (array) $line;

        // permission - search_subnets() already checked access, so only the level is needed
        // here: it decides whether the edit button below is a link or disabled.  The row
        // carries permissions + sectionId, so hand it over and spare check_permission()
        // a re-read of the subnet.
        $subnet_permission = $Subnets->check_permission($User->user, $line['id'], (object) $line);

        $m++;

        // get section details
        $section = (array) $Sections->fetch_section(null, $line['sectionId']);
        // get vlan number
        $vlan = (array) $Tools->fetch_object('vlans', 'vlanId', $line['vlanId']);
        // get vrf name
        $vrf = (array) $Tools->fetch_object('vrf', 'vrfId', $line['vrfId']);
        // format requests
        $line['allowRequests'] = $line['allowRequests'] == 1 ? 'enabled' : 'disabled';

        // format master subnet
        $master_sort = '';
        if ($line['masterSubnetId'] == 0) {
            $master_text = '/';
        } else {
            $master_subnet = (array) $Subnets->fetch_subnet(null, $line['masterSubnetId']);
            // folder?
            if ($master_subnet['isFolder'] == 1) {
                $master_text = "<i class='fa fa-folder-o fa fa-gray'></i> $master_subnet[description]";
            } else {
                $master_text = "$master_subnet[ip]/$master_subnet[mask]";
                // sort key: first IP of the master subnet
                $master_sort = $master_subnet['subnet'];
            }
        }

        // tr
        print '<tr class="subnetSearch" subnetId="'.$line['id'].'" sectionName="'.$section['name'].'" sectionId="'.$section['id'].'" link="'.$section['name'].'|'.$line['id'].'">'."\n";

        // section
        print '    <td>'.$section['name'].'</td>'."\n";
        // folder?
        if ($line['isFolder'] == 1) {
            print '    <td><a href="'.create_link('subnets', $line['sectionId'], $line['id']).'"><i class="fa fa-folder-o fa fa-gray"></i> '.$line['description'].'</a></td>'."\n";
        } else {
            print '    <td><span data-sort-value="'.$line['subnet'].'" hidden></span><a href="'.create_link('subnets', $line['sectionId'], $line['id']).'">'.$Subnets->transform_to_dotted($line['subnet']).'/'.$line['mask'].'</a></td>'."\n";
        }
        print ' <td><a href="'.create_link('subnets', $line['sectionId'], $line['id']).'">'.$line['description'].'</a></td>'."\n";
        // master
        $master_sort_span = $master_sort === '' ? '' : "<span data-sort-value='$master_sort' hidden></span>";
        print ' <td>'.$master_sort_span.$master_text.'</td>'."\n";
        // vlan
        if ($User->get_module_permissions('vlan') >= User::ACCESS_R) {
            print ' <td>'.($vlan['number'] ?? '').'</td>'."\n";
        }
        // vrf
        if ($User->get_module_permissions('vrf') >= User::ACCESS_R) {
            print ' <td>'.($vrf['name'] ?? '').'</td>'."\n";
        }
        // requests
        print ' <td>'._($line['allowRequests']).'</td>'."\n";

        // custom fields
        if (is_array($custom_subnet_fields)) {
            foreach ($custom_subnet_fields as $field) {
                if (! in_array($field['name'], $hidden_subnet_fields)) {
                    $line[$field['name']] = $Tools->create_links($line[$field['name']], $field['type']);
                    print "    <td class='hidden-xs hidden-sm'>".$line[$field['name']].'</td>';
                }
            }
        }

        // locked for writing
        if ($subnet_permission > 1) {
            if (@$line['isFolder'] == '1') {
                print "    <td><button class='btn btn-xs btn-default add_folder' data-action='edit'  data-subnetId='$line[id]' data-sectionId='$line[sectionId]' href='#' rel='tooltip' data-container='body'  title='"._('Edit folder details')."'>      <i class='fa fa-gray fa fa-pencil'>  </i></a>";
            } else {
                print "    <td><button class='btn btn-xs btn-default edit_subnet' data-action='edit' data-subnetId='$line[id]' data-sectionId='$line[sectionId]' href='#' rel='tooltip' data-container='body'  title='"._('Edit subnet details')."'>      <i class='fa fa-gray fa fa-pencil'>  </i></a>";
            }
        } else {
            print "    <td><button class='btn btn-xs btn-default disabled' rel='tooltip' data-container='body'  title='"._('Edit subnet (disabled)')."'>  <i class='fa fa-gray fa fa-pencil'>  </i></button>";
        }
        print '</tr>'."\n";
    }
}
print '</tbody>';
print '</table>';

// show text if no results
if ($m == 0) {
    $Result->warn('info', _('No results'));
}
