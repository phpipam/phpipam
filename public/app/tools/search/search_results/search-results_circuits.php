<?php

/*
 * Script to display search results
 **********************************/

// verify that user is logged in
$User->check_user_session();

// get all custom fields
$custom_circuit_fields = $GET->circuits == 'on' ? $Tools->fetch_custom_fields('circuits') : [];
$custom_circuit_p_fields = $GET->circuits == 'on' ? $Tools->fetch_custom_fields('circuitProviders') : [];

$hidden_circuit_fields = is_array(@$hidden_fields['circuits']) ? $hidden_fields['circuits'] : [];
$hidden_circuit_p_fields = is_array(@$hidden_fields['circuitProviders']) ? $hidden_fields['circuitProviders'] : [];

// search circuits
$result_circuits = $Tools->search_circuits($searchTerm, $custom_circuit_fields);
$result_circuits_p = $Tools->search_circuit_providers($searchTerm, $custom_circuit_p_fields);

$circuit_types = $Tools->fetch_all_objects('circuitTypes', 'ctname');
$circuit_types = is_array($circuit_types) ? $circuit_types : [];
$type_hash = [];
foreach ($circuit_types as $t) {
    $type_hash[$t->id] = $t->ctname;
}
?>


<!-- search result table -->
<br>
<h4><?php print _('Search results (Circuits)'); ?>:</h4>
<hr>

<table class="searchTable table sorted table-striped table-condensed table-top sortable" data-cookie-id-table="search_circuits">

<!-- headers -->
<thead>
<tr id="searchHeader">
    <th data-field="cid" data-sortable="true"><?php print _('Circuit ID'); ?></th>
    <th data-field="provider" data-sortable="true"><?php print _('Provider'); ?></th>
    <th data-field="type" data-sortable="true"><?php print _('Type'); ?></th>
    <th data-field="capacity" data-sortable="true"><?php print _('Capacity'); ?></th>
    <th data-field="status" data-sortable="true"><?php print _('Status'); ?></th>
    <th data-field="comment" data-sortable="true"><?php print _('Comment'); ?></th>
    <?php
    if (is_array($custom_circuit_fields)) {
        foreach ($custom_circuit_fields as $field) {
            if (! in_array($field['name'], $hidden_circuit_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "    <th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
?>
    <th data-field="actions" data-sortable="false" data-switchable="false"></th>
</tr>
</thead>

<tbody>
<?php
if (count($result_circuits) > 0) {
    // print vlans
    foreach ($result_circuits as $circuit) {
        print "<tr class='nolink'>";
        print " <td><dd><a class='btn btn-xs btn-default' href='".create_link('tools', 'circuits', $circuit->id)."'><i class='fa fa-random prefix'></i> $circuit->cid</a></dd></td>";
        print " <td><dd><a href='".create_link('tools', 'circuits', 'providers', $circuit->pid)."'>$circuit->name</a></dd></td>";
        print ' <td><dd>'.($type_hash[$circuit->type] ?? '').'</dd></td>';
        print " <td><dd>$circuit->capacity</dd></td>";
        print " <td><dd>$circuit->status</dd></td>";
        print " <td><dd>$circuit->comment</dd></td>";
        // custom fields
        if (is_array($custom_circuit_fields)) {
            foreach ($custom_circuit_fields as $field) {
                if (! in_array($field['name'], $hidden_circuit_fields)) {
                    $circuit->{$field['name']} = $Tools->create_links($circuit->{$field['name']}, $field['type']);
                    print "    <td class='hidden-xs hidden-sm'>".$circuit->{$field['name']}.'</td>';
                }
            }
        }
        // for admins print link
        print " <td class='actions'>";
        if ($User->is_admin(false)) {
            print '<div class="btn-group">';
            print "        <a class='btn btn-xs btn-default open_popup' data-script='app/admin/circuits/edit-circuit.php' data-class='700' data-action='edit' data-circuitid='$circuit->id'><i class='fa fa-pencil'></i></a>";
            print "        <a class='btn btn-xs btn-default open_popup' data-script='app/admin/circuits/edit-circuit.php' data-class='700' data-action='delete' data-circuitid='$circuit->id'><i class='fa fa-times'></i></a>";
            print '</div>';
        }
        print '</td>';
        print '</tr>'."\n";
    }
}
?>
</tbody>
</table>
<?php
if (count($result_circuits) == 0) {
    $Result->warn('info', _('No results'));
}
?>




<!-- search result table -->
<br>
<h4><?php print _('Search results (Circuit Providers)'); ?>:</h4>
<hr>

<table class="searchTable sorted table table-striped table-condensed table-top sortable" data-cookie-id-table="search_circuit_providers">

<!-- headers -->
<thead>
<tr id="searchHeader">
    <th data-field="name" data-sortable="true"><?php print _('Name'); ?></th>
    <th data-field="description" data-sortable="true"><?php print _('Description'); ?></th>
    <th data-field="contact" data-sortable="true"><?php print _('Contact'); ?></th>
    <?php
    if (is_array($custom_circuit_p_fields)) {
        foreach ($custom_circuit_p_fields as $field) {
            if (! in_array($field['name'], $hidden_circuit_p_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "    <th data-field='$cf_token' data-sortable='true' class='hidden-xs hidden-sm'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
?>
</tr>
</thead>

<tbody>
<?php
if (count($result_circuits_p) > 0) {
    // print vlans
    foreach ($result_circuits_p as $provider) {
        print "<tr class='nolink'>";
        print " <td><dd><a class='btn btn-xs btn-default' href='".create_link('tools', 'circuits', 'providers', $provider->id)."'>$provider->name</a></dd></td>";
        print " <td><dd>$provider->description</dd></td>";
        print " <td><dd>$provider->contact</dd></td>";
        // custom fields
        if (is_array($custom_circuit_p_fields)) {
            foreach ($custom_circuit_p_fields as $field) {
                if (! in_array($field['name'], $hidden_circuit_p_fields)) {
                    $provider->{$field['name']} = $Tools->create_links($provider->{$field['name']}, $field['type']);
                    print "    <td class='hidden-xs hidden-sm'>".$provider->{$field['name']}.'</td>';
                }
            }
        }
        print '</tr>'."\n";
    }
}
?>
</tbody>
</table>
<?php
if (count($result_circuits_p) == 0) {
    $Result->warn('info', _('No results'));
}
