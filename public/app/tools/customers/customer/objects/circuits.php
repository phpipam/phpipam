<h4><?php print _('Circuits'); ?></h4>
<hr>
<span class="text-muted"><?php print _('All Circuits belonging to customer'); ?>.</span>

<script>
/* fix for ajax-loading tooltips */
$('body').tooltip({ selector: '[rel=tooltip]' });
</script>


<?php

// only if set
if (isset($objects['circuits'])) {
    // get all VLANs and subnet descriptions
    $circuits = $objects['circuits'];

    // get custom fields
    $custom_fields = $Tools->fetch_custom_fields('circuits');

    // get hidden fields
    $hidden_circuit_fields = db_json_decode($User->settings->hiddenCustomFields, true);
    $hidden_circuit_fields = is_array(@$hidden_circuit_fields['circuits']) ? $hidden_circuit_fields['circuits'] : [];

    // filter circuits or fetch print all?
    $circuit_types = $Tools->fetch_all_objects('circuitTypes', 'ctname');
    $circuit_types = is_array($circuit_types) ? $circuit_types : [];
    $type_hash = [];
    foreach ($circuit_types as $t) {
        $type_hash[$t->id] = $t->ctname;
    }

    // table
    print '<table id="circuitManagement" class="table sortable sorted table-striped table-top" data-cookie-id-table="customer_circuits">';

    // headers
    print '<thead>';
    print '<tr>';
    print "    <th data-sortable='true' data-field='cid'><span rel='tooltip' data-container='body' title='"._('Sort by Id')."'>"._('Circuit ID').'</span></th>';
    print "    <th data-sortable='true' data-field='provider'><span rel='tooltip' data-container='body' title='"._('Sort by Provider')."'>"._('Provider').'</span></th>';
    print "    <th data-sortable='true' data-field='type'><span rel='tooltip' data-container='body' title='"._('Sort by type')."'>"._('Type').'</span></th>';
    print "    <th data-sortable='true' data-field='capacity'><span rel='tooltip' data-container='body' title='"._('Sort by Capacity')."' class='hidden-sm hidden-xs'>"._('Capacity').'</span></th>';
    print "    <th data-sortable='true' data-field='status'><span rel='tooltip' data-container='body' title='"._('Sort by Capacity')."' class='hidden-sm hidden-xs'>"._('Status').'</span></th>';
    print "    <th data-sortable='true' data-field='location1'><span rel='tooltip' data-container='body' title='"._('Sort by location A')."' class='hidden-sm hidden-xs'>"._('Point A').'</span></th>';
    print "    <th data-sortable='true' data-field='location2'><span rel='tooltip' data-container='body' title='"._('Sort by location B')."' class='hidden-sm hidden-xs'>"._('Point B').'</span></th>';
    if (is_array(@$custom_fields)) {
        foreach ($custom_fields as $field) {
            if (! in_array($field['name'], $hidden_circuit_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "<th data-sortable='true' data-field='$cf_token' class='hidden-sm hidden-xs hidden-md'><span rel='tooltip' data-container='body' title='"._('Sort by').' '.$Tools->print_custom_field_name($field['name'])."'>".$Tools->print_custom_field_name($field['name']).'</th>';
                $colspanCustom++;
            }
        }
    }
    print '    <th class="actions" data-field="actions" data-switchable="false"></th>';
    print '</tr>';
    print '</thead>';

    print '<tbody>';
    // result
    if ($circuits !== false) {
        foreach ($circuits as $circuit) {
            // reformat locations
            $locationA = $Tools->reformat_circuit_location($circuit->device1, $circuit->location1);
            $locationA_html = "<span class='text-muted'>"._('Not set').'</span>';
            if ($locationA !== false) {
                $locationA_html = "<a href='".create_link($GET->page, $locationA['type'], $locationA['id'])."'>$locationA[name]</a> <i class='fa fa-gray $locationA[icon]'></i>";
            }

            $locationB = $Tools->reformat_circuit_location($circuit->device2, $circuit->location2);
            $locationB_html = "<span class='text-muted'>"._('Not set').'</span>';
            if ($locationB !== false) {
                $locationB_html = "<a href='".create_link($GET->page, $locationB['type'], $locationB['id'])."'>$locationB[name]</a> <i class='fa fa-gray $locationB[icon]'></i>";
            }

            // provider
            $provider = $Tools->fetch_object('circuitProviders', 'id', $circuit->provider);

            // print details
            print '<tr>'."\n";
            print "    <td><a class='btn btn-xs btn-default' href='".create_link($GET->page, 'circuits', $circuit->id)."'><i class='fa fa-random prefix'></i> $circuit->cid</a></td>";
            print "    <td class='description'><a href='".create_link($GET->page, 'circuits', 'providers', $circuit->provider)."'>$provider->name</a></td>";
            print '    <td>'.($type_hash[$circuit->type] ?? '').'</td>';
            print " <td class='hidden-xs hidden-sm'>$circuit->capacity</td>";
            print " <td class='hidden-xs hidden-sm'>$circuit->status</td>";
            print "    <td class='hidden-xs hidden-sm'>$locationA_html</td>";
            print "    <td class='hidden-xs hidden-sm'>$locationB_html</td>";
            // custom
            if (is_array(@$custom_fields)) {
                foreach ($custom_fields as $field) {
                    if (! in_array($field['name'], $hidden_circuit_fields)) {
                        // create html links
                        $circuit->{$field['name']} = $User->create_links($circuit->{$field['name']}, $field['type']);

                        print "<td class='hidden-xs hidden-sm hidden-md'>".$circuit->{$field['name']}.'</td>';
                    }
                }
            }

            // actions
            print "<td class='actions'>";
            $links = [];
            if ($User->get_module_permissions('circuits') >= User::ACCESS_R) {
                $links[] = ['type' => 'header', 'text' => _('Show circuit')];
                $links[] = ['type' => 'link', 'text' => _('View'), 'href' => create_link($GET->page, 'circuits', $circuit->id), 'icon' => 'eye', 'visible' => 'dropdown'];
            }
            if ($User->get_module_permissions('circuits') >= User::ACCESS_RW) {
                $links[] = ['type' => 'divider'];
                $links[] = ['type' => 'header', 'text' => _('Manage circuit')];
                $links[] = ['type' => 'link', 'text' => _('Edit circuit'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/circuits/edit-circuit.php' data-class='700' data-action='edit' data-circuitid='$circuit->id'", 'icon' => 'pencil'];
            }
            if ($User->get_module_permissions('circuits') >= User::ACCESS_RWA) {
                $links[] = ['type' => 'link', 'text' => _('Delete circuit'), 'href' => '', 'class' => 'open_popup', 'dataparams' => "  data-script='app/admin/circuits/edit-circuit.php' data-class='700' data-action='delete' data-circuitid='$circuit->id'", 'icon' => 'times'];
            }
            if ($User->get_module_permissions('customers') >= User::ACCESS_RW) {
                $links[] = ['type' => 'divider'];
                $links[] = ['type' => 'header', 'text' => _('Unlink')];
                $links[] = ['type' => 'link', 'text' => _('Unlink object'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/customers/unlink.php' data-class='700' data-object='circuits' data-id='$circuit->id' data-csrf_cookie='".$User->Crypto->csrf_session_token()."'", 'icon' => 'unlink'];
            }
            // print links
            print $User->print_actions($User->user->compress_actions, $links);
            print '</td>';

            print '</tr>'."\n";
        }
    }
    print '</tbody>';
    print '</table>';

    if ($circuits === false) {
        $Result->warn('info', _('No results').'!');
    }
} else {
    $Result->warn('info', _('No objects'));
}
