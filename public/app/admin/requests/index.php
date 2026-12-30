<?php

/**
 * Script to get all active IP requests
 ****************************************/

// verify that user is logged in
$User->check_user_session();

$User->is_admin();

// fetch all Active requests
$active_requests = $Tools->fetch_multiple_objects('requests', 'processed', 0, 'id', false);
$inactive_requests = $Tools->fetch_multiple_objects('requests', 'processed', 1, 'id', false);
// set hidden custom fields
$hidden_cfields = db_json_decode($User->settings->hiddenCustomFields, true);
$hidden_cfields = $hidden_cfields['requests'] ?? [];
?>

<h4><?php print _('List of all active IP addresses requests'); ?></h4>
<hr><br>

<?php
// none
if ($active_requests === false) {
    print "<div class='alert alert-info'>"._('No IP address requests available').'!</div>';
} else {
    ?>
<table id="requestedIPaddresses" class="table sortable sorted table-striped table-condensed table-hover table-top" data-cookie-id-table="admin_requests">

<!-- headers -->
<thead>
<tr>
    <th style="width:50px;" data-field="actions_edit" data-switchable="false"></th>
    <th data-field="ip_addr" data-sortable="true"><?php print _('IP'); ?></th>
    <th data-field="subnet" data-sortable="true"><?php print _('Subnet'); ?></th>
    <th data-field="hostname" data-sortable="true"><?php print _('Hostname'); ?></th>
    <th data-field="description" data-sortable="true"><?php print _('Description'); ?></th>
    <th data-field="requester" data-sortable="true"><?php print _('Requested by'); ?></th>
    <th data-field="comment" data-sortable="true"><?php print _('Comment'); ?></th>
    <!-- Custom fields -->
    <?php
    $custom_fields = $Tools->fetch_custom_fields('requests');
    // hidden custom
    if (is_array($custom_fields)) {
        foreach ($custom_fields as $ck => $myField) {
            if (in_array($myField['name'], $hidden_cfields)) {
                unset($custom_fields[$ck]);
            }
        }
    }
    // print custom field
    if (is_array($custom_fields)) {
        foreach ($custom_fields as $field) {
            $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
            print "<th class='hidden-xs hidden-sm hidden-md' data-field='$cf_token' data-sortable=\"true\">".$Tools->print_custom_field_name($field['name']).'</th>';
            if (! in_array($myField['name'], $hidden_cfields)) {
                print '<td>'.ucwords((string) $Tools->print_custom_field_name($field['name'])).'</td>';
            }
        }
    }
    ?>
</tr>
</thead>

<tbody>
    <?php
    // print requests
    foreach ($active_requests as $k => $request) {
        // cast
        $request = (array) $request;
        // get subnet details
        $subnet = (array) $Subnets->fetch_subnet(null, $request['subnetId']);
        // valid
        if (count($subnet) == 0 || @$subnet[0] === false) {
            unset($active_requests[$k]);
        } else {
            // ip not provided
            $request['ip_addr'] = ! is_blank($request['ip_addr']) ? $request['ip_addr'] : _('Automatic');

            print '<tr>'."\n";
            print "    <td><button class='btn btn-xs btn-default open_popup' data-script='app/admin/requests/edit.php' data-class='700' data-action='edit' data-requestid='$request[id]'><i class='fa fa-pencil' rel='tooltip' data-title=' "._('Process')."'></i></td>";
            print '    <td>'.$request['ip_addr'].'</td>'."\n";
            print '    <td>'.$Subnets->transform_to_dotted($subnet['subnet']).'/'.$subnet['mask'].' ('.$subnet['description'].')</td>'."\n";
            print '    <td>'.$request['hostname'].'</td>'."\n";
            print '    <td>'.$request['description'].'</td>'."\n";
            print '    <td>'.$request['requester'].'</td>'."\n";
            print '    <td>'.$request['comment'].'</td>'."\n";
            // custom fields
            if (is_array($custom_fields)) {
                foreach ($custom_fields as $field) {
                    print '<td>'.$request[$field['name']].'</td>';
                }
            }
            print '</tr>'."\n";
        }
    }
    ?>
</tbody>
</table>
    <?php
}
// print resolved if present
if ($inactive_requests !== false && ! isset($tools)) { ?>
<h4 style="margin-top:50px;"><?php print _('List of all processes IP addresses requests'); ?></h4>
<hr><br>

<table id="requestedIPaddresses" class="table sortable sorted table-striped table-condensed table-hover" data-cookie-id-table="admin_requests_2">

<!-- headers -->
<thead>
<tr>
    <th data-field="subnet" data-sortable="true"><?php print _('Subnet'); ?></th>
    <th data-field="hostname" data-sortable="true"><?php print _('Hostname'); ?></th>
    <th data-field="description" data-sortable="true"><?php print _('Description'); ?></th>
    <th data-field="requester" data-sortable="true"><?php print _('Requested by'); ?></th>
    <th data-field="comment" data-sortable="true"><?php print _('Comment'); ?></th>
    <th data-field="adminComment" data-sortable="true"><?php print _('Admin comment'); ?></th>
    <th data-field="accepted" data-sortable="true"><?php print _('Accepted'); ?></th>
</tr>
</thead>

<tbody>
    <?php
    // print requests
    foreach ($inactive_requests as $k => $request) {
        // cast
        $request = (array) $request;

        // get subnet details
        $subnet = (array) $Subnets->fetch_subnet(null, $request['subnetId']);

        // valid
        if (count($subnet) == 0 || @$subnet[0] === false) {
            unset($inactive_requests[$k]);
        } else {
            print '<tr>'."\n";
            print '    <td>'.$Subnets->transform_to_dotted($subnet['subnet']).'/'.$subnet['mask'].' ('.$subnet['description'].')</td>'."\n";
            print '    <td>'.$request['hostname'].'</td>'."\n";
            print '    <td>'.$request['description'].'</td>'."\n";
            print '    <td>'.$request['requester'].'</td>'."\n";
            print '    <td>'.$request['comment'].'</td>'."\n";
            print '    <td>'.$request['adminComment'].'</td>'."\n";
            print '    <td>';
            print $request['accepted'] == 1 ? 'Yes' : 'No';
            print '</td>'."\n";
            print '</tr>'."\n";
        }
    }
    ?>
</tbody>
</table>

<?php } ?>