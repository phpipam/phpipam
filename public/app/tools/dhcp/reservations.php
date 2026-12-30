<?php

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('dhcp', User::ACCESS_R, true, false);

// get reservations for both address families
$leases4 = $DHCP->read_reservations('IPv4');
$leases6 = $DHCP->read_reservations('IPv6');

// this function returns single item as table item for subnets
function print_leases($s, $type)
{
    // get user class
    global $User;
    // cast
    $s = (object) $s;

    $html[] = '<tr>';

    $html[] = ' <td>'.($s->{'subnet'} ?? '').'</td>';
    // IPv4/IPv6 : the address family is a column, not a full-width caption row inside <tbody>
    $html[] = ' <td>'.$type.'</td>';
    $html[] = ' <td>'.$User->transform_address($s->{'ip-address'} ?? '', 'dotted').'</td>';
    $html[] = ' <td>'.$User->reformat_mac_address($s->{'hw-address'} ?? '', 1).'</td>';
    $html[] = ' <td>'.($s->hostname ?? '').'</td>';
    $html[] = ' <td>'.($s->location ?? '').'</td>';

    // options
    $html[] = ' <td>';
    if (is_array($s->{'options'} ?? []) && ($s->{'options'} ?? []) != []) {
        foreach ($s->{'options'} as $k => $v) {
            $html[] = $k.': '.$v.'<br>';
        }
    } else {
        $html[] = '/';
    }
    $html[] = ' </td>';

    // classes
    $html[] = ' <td>';
    if (is_array($s->{'classes'} ?? []) && ($s->{'classes'} ?? []) != []) {
        foreach ($s->{'classes'} as $v) {
            $html[] = $v.'<br>';
        }
    } else {
        $html[] = '/';
    }

    $html[] = ' </td>';
    $html[] = '</tr>';

    // return
    return $html;
}
?>

<br>
<h4><?php print _('Reservations'); ?></h4><hr>

<!-- Manage -->
<?php if ($User->is_admin(false)) { ?>
    <?php if ($GET->page == 'administration') { ?>
    <a class='btn btn-sm btn-default btn-default btn-success dhcp-leases' data-action='add' data-id=''><i class='fa fa-plus'></i> <?php print _('Add'); ?></a>
    <?php } else { ?>
    <a class='btn btn-sm btn-default btn-default btn-success'  href="<?php print create_link('administration', 'dhcp', 'reservations'); ?>"><i class='fa fa-pencil'></i> <?php print _('Manage'); ?></a>
    <?php } ?>
<?php } ?>

<br>

<!-- table -->
<table id="zonesPrint" class="table sortable sorted table-striped table-top table-td-top" data-cookie-id-table="dhcp_reservations">

<!-- Headers -->
<thead>
<tr>
    <th data-field="subnet" data-sortable="true"><?php print _('Subnet'); ?></th>
    <th data-field="type" data-sortable="true"><?php print _('Type'); ?></th>
    <th data-field="ip_address" data-sortable="true"><?php print _('Address'); ?></th>
    <th data-field="mac" data-sortable="true"><?php print _('MAC'); ?></th>
    <th data-field="hostname" data-sortable="true"><?php print _('Hostname'); ?></th>
    <th data-field="location" data-sortable="true"><?php print _('Reserved in'); ?></th>
    <th data-field="options" data-sortable="true"><?php print _('Options'); ?></th>
    <th data-field="classes" data-sortable="true"><?php print _('Classes'); ?></th>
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
// no reservations found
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
// no reservations found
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
