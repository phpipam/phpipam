<?php

/**
 * Script to edit / add / delete groups
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('dhcp', User::ACCESS_R, true, false);

// get subnets
$leases4 = $DHCP->read_leases('IPv4');
$leases6 = $DHCP->read_leases('IPv6');

// this function returns single item as table item for subnets
function print_leases($s, $type)
{
    // get user class
    global $User;
    // cast
    $s = (object) $s;

    $html[] = '<tr>';

    $html[] = ' <td>'.($s->address ?? '').'</td>';
    // IPv4/IPv6 : the address family is a column, not a full-width caption row inside <tbody>
    $html[] = ' <td>'.$type.'</td>';
    $html[] = ' <td>'.$User->reformat_mac_address($s->hwaddr ?? '', 1).'</td>';
    $html[] = ' <td>'.($s->subnet_id ?? '').'</td>';
    $html[] = ' <td>'.($s->client_id ?? '').'</td>';
    $html[] = ' <td>'.($s->valid_lifetime ?? '').' s</td>';
    $html[] = ' <td>'.($s->expire ?? '').'</td>';
    $html[] = ' <td>'.($s->state ?? '').'</td>';
    $html[] = ' <td>'.($s->hostname ?? '').'</td>';

    $html[] = ' </td>';
    $html[] = '</tr>';

    // return
    return $html;
}
?>

<br>
<h4><?php print _('Active leases'); ?></h4><hr>

<!-- Manage -->
<!-- Manage -->
<?php if ($User->is_admin(false)) { ?>
    <?php if ($GET->page == 'administration') { ?>
    <a class='btn btn-sm btn-default btn-default btn-success dhcp-leases' data-action='add' data-id=''><i class='fa fa-plus'></i> <?php print _('Add'); ?></a>
    <?php } else { ?>
    <a class='btn btn-sm btn-default btn-default btn-success'  href="<?php print create_link('administration', 'dhcp', 'leases'); ?>"><i class='fa fa-pencil'></i> <?php print _('Manage'); ?></a>
    <?php } ?>
<?php } ?>
<br>

<!-- table -->
<table id="zonesPrint" class="table sortable sorted table-striped table-top table-td-top" data-cookie-id-table="dhcp_leases">

<!-- Headers -->
<thead>
<tr>
    <th data-field="address" data-sortable="true"><?php print _('Address'); ?></th>
    <th data-field="type" data-sortable="true"><?php print _('Type'); ?></th>
    <th data-field="mac" data-sortable="true"><?php print _('MAC'); ?></th>
    <th data-field="subnet_id" data-sortable="true"><?php print _('Subnet id'); ?></th>
    <th data-field="client_id" data-sortable="true"><?php print _('Client_id'); ?></th>
    <th data-field="valid_lifetime" data-sortable="true"><?php print _('Lifetime'); ?></th>
    <th data-field="expire" data-sortable="true"><?php print _('Expires'); ?></th>
    <th data-field="state" data-sortable="true"><?php print _('State'); ?></th>
    <th data-field="hostname" data-sortable="true"><?php print _('Hostname'); ?></th>
</tr>
</thead>
<tbody>

<!-- subnets -->
<?php
$notice = [];
// rows are collected here ; the IPv4/IPv6 group is the 'Type' column, there are no caption rows
$html = [];

// IPv4 not configured
if ($leases4 === false) {
    $notice[] = $Result->warn('info', _('IPv4 not configured on DHCP server'), false, true);
}
// no subnets found
elseif (count($leases4) == 0) {
    $notice[] = $Result->warn('info', _('No IPv4 leases'), false, true);
} else {
    foreach ($leases4 as $s) {
        $html = array_merge($html, print_leases($s, _('IPv4')));
    }
}

// v6
// IPv6 not configured
if ($leases6 === false) {
    $notice[] = $Result->warn('info', _('IPv6 not configured on DHCP server'), false, true);
}
// no subnets found
elseif (count($leases6) == 0) {
    $notice[] = $Result->warn('info', _('No IPv6 leases'), false, true);
} else {
    foreach ($leases6 as $s) {
        $html = array_merge($html, print_leases($s, _('IPv6')));
    }
}

// print table
print implode("\n", $html);
?>
</tbody>
</table>

<?php
foreach ($notice as $n) {
    print $n;
}
