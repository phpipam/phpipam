<?php

/**
 * Print all vlans
 */

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('vlan', User::ACCESS_R, true, false);

// fetch l2 domain
$vlan_domain = $Tools->fetch_object('vlanDomains', 'id', $GET->subnetId);
if ($vlan_domain === false) {
    $Result->die('danger', _('Invalid ID'));
}

// Check user has read level permission to l2domain (or die with warning)
$User->check_l2domain_permissions($User->user, $vlan_domain);

// get all VLANs and subnet descriptions
$vlans = $Tools->fetch_vlans_and_subnets($vlan_domain->id);

// get custom VLAN fields
$custom_fields = (array) $Tools->fetch_custom_fields('vlans');

// set hidden fields
$hidden_fields = db_json_decode($User->settings->hiddenCustomFields, true);
$hidden_fields = is_array(@$hidden_fields['vlans']) ? $hidden_fields['vlans'] : [];

// size of custom fields
$csize = count($custom_fields) - count($hidden_fields);

// title
print '<h4>'._('Available VLANs in domain')." $vlan_domain->name</h4><hr>";
print "<div class='text-muted' style='padding-left:10px;'>".$vlan_domain->description.'</div>';
?>
<br>
<div class="btn-group" style="margin-bottom:10px;">
    <?php
    // back
    if (count($vlan_domains) > 1) {
        print "<a class='btn btn-sm btn-default' href='".create_link($GET->page, $GET->section)."'><i class='fa fa-angle-left'></i> "._('L2 Domains').'</a>';
        if ($User->get_module_permissions('vlan') >= User::ACCESS_RWA) {
            print "<a class='btn btn-sm btn-default open_popup' data-script='app/admin/vlans/edit.php' data-class='500' data-action='add' data-domain='".$vlan_domain->id."' data-number='1'><i class='fa fa-plus'></i>"._('Add VLAN').'</a>';
        }
    }
?>
    <?php
// l2 domains
if ($User->get_module_permissions('vlan') >= User::ACCESS_RWA && count($vlan_domains) == 1) { ?>
    <button class='btn btn-sm btn-default open_popup' data-script='app/admin/vlans/edit-domain.php' data-class='700' data-action='add'><i class='fa fa-plus'></i> <?php print _('Add L2 Domain'); ?></button>
    <?php } ?>
    <?php
// snmp
if ($User->is_admin(false) === true && $User->settings->enableSNMP == 1) { ?>
    <button class="btn btn-sm btn-default" id="snmp-vlan" data-action="add" data-domainid="<?php print $vlan_domain->id; ?>"><i class="fa fa-cogs"></i> <?php print _('Scan for VLANs'); ?></button>
    <?php } ?>
    <?php if ($User->get_module_permissions('vlan') >= User::ACCESS_RW && count($vlan_domains) == 1) { ?>
    <button class="btn btn-sm btn-default open_popup" data-script='app/admin/vlans/edit.php' data-action="add" data-domain="<?php print $vlan_domain->id; ?>" style="margin-bottom:10px;"><i class="fa fa-plus"></i> <?php print _('Add VLAN'); ?></button>
    <?php } ?>
</div>

<?php
// no VLANS?
if (empty($vlans)) {
    $Result->warn('info', _('No VLANS configured'));
} else {
    // table
    print "<table class='table sortable sorted vlans table-condensed table-top' data-cookie-id-table='tools_vlan_2'>";

    // headers
    print '<thead>';
    print '<tr">'."\n";
    print ' <th data-field="number" data-sortable="true" data-sorter="sortUnsignedInteger">'._('Number').'</th>'."\n";
    print ' <th data-field="name" data-sortable="true">'._('Name').'</th>'."\n";
    print ' <th data-field="description" data-sortable="true">'._('Description').'</th>'."\n";
    if ($User->settings->enableCustomers == '1' && $User->get_module_permissions('customers') >= User::ACCESS_R) {
        print ' <th data-field="customer" data-sortable="true">'._('Customer').'</th>'."\n";
        $csize++;
    }
    if (is_array(@$custom_fields)) {
        foreach ($custom_fields as $field) {
            if (! in_array($field['name'], $hidden_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "    <th class='hidden-xs hidden-sm hidden-md' data-field='$cf_token' data-sortable='true'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
    print ' <th data-field="subnets" data-sortable="true">'._('Belonging subnets').'</th>'."\n";
    print ' <th data-field="sections" data-sortable="true">'._('Section').'</th>'."\n";
    print ' <th data-field="actions"></th>';
    print '</tr>';
    print '</thead>';

    // Free-range rows contain the add button in column 1, followed by empty cells for the
    // remaining columns. Keep the total cell count identical to the header, including optional columns.
    $free_vlan_padding = 5 + $csize;
    $print_free_vlan_row = function ($number, $label) use ($vlan_domain, $free_vlan_padding) {
        print "<tr class='success'>";
        print "<td><span data-sort-value='$number' hidden></span><btn class='btn btn-xs btn-default open_popup' data-script='app/admin/vlans/edit.php' data-action='add' data-domain='{$vlan_domain->id}' data-number='$number'><i class='fa fa-plus'></i></btn> $label</td>";
        for ($i = 0; $i < $free_vlan_padding; $i++) {
            print '<td></td>';
        }
        print '</tr>';
    };

    print '<tbody>';
    $m = 0;
    foreach ($vlans as $vlan) {
        // show free vlans - start
        if ($User->user->hideFreeRange != 1) {
            if ($m == 0 && $vlan[0]->number != 1) {
                $print_free_vlan_row(1, _('VLAN').' 1 - '.($vlan[0]->number).' ('.($vlan[0]->number - 1).' '._('free').')');
            }
            // show free vlans - before vlan
            if ($m > 0) {
                if ((($vlans[$m][0]->number) - ($vlans[$m - 1][0]->number) - 1) > 0) {
                    // only 1?
                    if ((($vlans[$m][0]->number) - ($vlans[$m - 1][0]->number) - 1) == 1) {
                        $print_free_vlan_row($vlan[0]->number - 1, _('VLAN').' '.($vlan[0]->number - 1).' ('.(($vlans[$m][0]->number) - ($vlans[$m - 1][0]->number) - 1).' '._('free').')');
                    } else {
                        $print_free_vlan_row($vlans[$m - 1][0]->number + 1, _('VLAN').' '.($vlans[$m - 1][0]->number + 1).' - '.($vlan[0]->number - 1).' ('.(($vlans[$m][0]->number) - ($vlans[$m - 1][0]->number) - 1).' '._('free').')');
                    }
                }
            }
        }

        // save first
        $first = $vlan[0];

        // unset if no permissions
        foreach ($vlan as $k => $v) {
            if ($v->subnetId != null) {
                $permission = $Subnets->check_permission($User->user, $v->subnetId);
                if ($permission == 0) {
                    unset($vlan[$k]);
                }
            }
        }

        // if none
        if (count($vlan) == 0) {
            $first->subnetId = null;
            $vlan[0] = $first;
        }

        // subnets
        if (is_array($vlan)) {
            foreach ($vlan as $k => $v) {
                // first?
                if ($k == 0) {
                    // set odd / even
                    $n = @$n == 1 ? 0 : 1;
                    $class = $n == 0 ? 'odd' : 'even';
                    // start - VLAN details
                    print "<tr class='$class change'>";
                    print "    <td><span data-sort-value='{$vlan[0]->number}' hidden></span><a class='btn btn-xs btn-default' href='".create_link($GET->page, $GET->section, $vlan_domain->id, $vlan[0]->vlanId)."'><i class='fa fa-cloud prefix'></i> ".$vlan[0]->number.'</a></td>';
                    print "    <td><a href='".create_link($GET->page, $GET->section, $vlan_domain->id, $vlan[0]->vlanId)."'>".$vlan[0]->name.'</a></td>';
                    print '    <td>'.$vlan[0]->description.'</td>';
                    if ($User->settings->enableCustomers == '1' && $User->get_module_permissions('customers') >= User::ACCESS_R) {
                        $customer = $Tools->fetch_object('customers', 'id', $vlan[0]->customer_id);
                        print $customer === false ? '<td></td>' : "<td>{$customer->title} <a target='_blank' href='".create_link('tools', 'customers', unescape_input($customer->title))."'><i class='fa fa-external-link'></i></a></td>";
                    }
                    // custom fields - no subnets
                    if (is_array(@$custom_fields)) {
                        foreach ($custom_fields as $field) {
                            // hidden
                            if (! in_array($field['name'], $hidden_fields)) {
                                print "<td class='hidden-xs hidden-sm hidden-md'>";
                                $Tools->print_custom_field($field['type'], $v->{$field['name']});
                                print '</td>';
                            }
                        }
                    }
                } else {
                    print "<tr class='$class'>";
                    print '<td><span data-sort-value="'.$vlan[0]->number.'" hidden></span></td>';
                    print '<td></td>';
                    print '<td></td>';
                    if ($User->settings->enableCustomers == '1') {
                        print '<td></td>';
                    }
                    if (is_array(@$custom_fields)) {
                        foreach ($custom_fields as $field) {
                            // hidden
                            if (! in_array($field['name'], $hidden_fields)) {
                                print '<td></td>';
                            }
                        }
                    }
                }
                // subnet?
                if ($v->subnetId != null) {
                    // section
                    $section = $Sections->fetch_section(null, $v->sectionId);
                    print " <td><a href='".create_link('subnets', $section->id, $v->subnetId)."'>".$Subnets->transform_to_dotted($v->subnet)."/$v->mask</a></td>";
                    print " <td><a href='".create_link('subnets', $section->id)."'>$section->name</a></td>";

                    // actions
                    if ($k == 0 && $User->get_module_permissions('vlan') >= User::ACCESS_RW) {
                        print "<td class='actions'>";
                        $links = [];
                        $links[] = ['type' => 'header', 'text' => _('Manage')];
                        $links[] = ['type' => 'link', 'text' => _('Edit VLAN'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/vlans/edit.php' data-action='edit' data-vlanid='$v->vlanId'", 'icon' => 'pencil'];

                        if ($User->get_module_permissions('vlan') >= User::ACCESS_RWA) {
                            $links[] = ['type' => 'divider'];
                            $links[] = ['type' => 'link', 'text' => _('Move VLAN'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/vlans/move-vlan.php' data-action='delete' data-vlanid='$v->vlanId'", 'icon' => 'external-link'];
                            $links[] = ['type' => 'link', 'text' => _('Delete VLAN'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/vlans/edit.php' data-action='delete' data-vlanid='$v->vlanId'", 'icon' => 'times'];
                        }
                        // print links
                        print $User->print_actions($User->user->compress_actions, $links);
                        print '</td>';
                    } else {
                        print '<td></td>';
                    }
                    print '</tr>';
                }
                // no subnets
                else {
                    print '    <td>/</td>';
                    print '    <td>/</td>';
                    // actions
                    if ($k == 0 && $User->get_module_permissions('vlan') >= User::ACCESS_RW) {
                        print "<td class='actions'>";
                        $links = [];
                        $links[] = ['type' => 'header', 'text' => _('Manage')];
                        $links[] = ['type' => 'link', 'text' => _('Edit VLAN'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/vlans/edit.php' data-action='edit' data-vlanid='$v->vlanId'", 'icon' => 'pencil'];

                        if ($User->get_module_permissions('vlan') >= User::ACCESS_RWA) {
                            $links[] = ['type' => 'divider'];
                            $links[] = ['type' => 'header', 'text' => _('Administer')];
                            $links[] = ['type' => 'link', 'text' => _('Move VLAN'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/vlans/move-vlan.php' data-action='delete' data-vlanid='$v->vlanId'", 'icon' => 'external-link'];
                            $links[] = ['type' => 'link', 'text' => _('Delete VLAN'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "data-script='app/admin/vlans/edit.php' data-action='delete' data-vlanid='$v->vlanId'", 'icon' => 'times'];
                        }
                        // print links
                        print $User->print_actions($User->user->compress_actions, $links);
                        print '</td>';
                    } else {
                        print '    <td>/</td>';
                    }

                    print '</tr>';
                }
            }
        }

        // show free vlans - last
        if ($User->user->hideFreeRange != 1) {
            if ($m == (count($vlans) - 1)) {
                if ($User->settings->vlanMax > $vlan[0]->number) {
                    $print_free_vlan_row($vlan[0]->number + 1, _('VLAN').' '.($vlan[0]->number + 1).' - '.$User->settings->vlanMax.' ('.(($User->settings->vlanMax) - ($vlan[0]->number)).' '._('free').')');
                }
            }
        }
        // next index
        $m++;
    }
    print '</tbody>';

    print '</table>';
}
