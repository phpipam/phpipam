<?php

/**
 * Script to edit / add / delete groups
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('dhcp', User::ACCESS_R, true, false);

// get subnets
$subnets4 = $DHCP->read_subnets('IPv4');
$subnets6 = $DHCP->read_subnets('IPv6');

// this function returns single item as table item for subnets
function print_subnets($s, $type)
{
    // cast
    $s = (object) $s;
    // printed option to add defaults
    $printed_options = [];
    // get config
    global $config;

    $html[] = '<tr>';
    // subnet
    $html[] = ' <td>'.($s->subnet ?? '').'</td>';
    // IPv4/IPv6 : the address family is a column, not a full-width caption row inside <tbody>
    $html[] = ' <td>'.$type.'</td>';
    $html[] = ' <td>'.($s->id ?? '').'</td>';
    // pools
    $html[] = ' <td>';
    if (is_array($s->pools ?? []) && ($s->pools ?? []) != []) {
        foreach ($s->pools as $p) {
            $html[] = ($p['pool'] ?? '').'<br>';
        }
    } else {
        $html[] = _('No pools configured');
    }
    $html[] = ' </td>';
    // options
    $html[] = ' <td>';
    if (is_array($s->{'option-data'} ?? []) && ($s->{'option-data'} ?? []) != []) {
        foreach ($s->{'option-data'} as $p) {
            $html[] = ($p['name'] ?? '').': '.($p['data'] ?? '').'<br>';
            // save to printed options vas
            $printed_options[] = $p['name'] ?? '';
        }
    } else {
        $html[] = '/';
    }
    // add defaults
    $m = 0;
    if (isset($config['Dhcp4']['option-data'])) {
        foreach ($config['Dhcp4']['option-data'] as $d) {
            // if more specific parameter is already set for subnet ignore, otherwise show
            if (! in_array($d['name'] ?? '', $printed_options)) {
                $hr = $m == 0 ? "<hr><span class='text-muted'>"._('Defaults').':</span><br>' : '<br>';
                $html[] = $hr.($d['name'] ?? '').': '.($d['data'] ?? '');
                // next index
                $m++;
            }
        }
    }

    $html[] = ' </td>';
    $html[] = '</tr>';

    // return
    return $html;
}
?>

<br>
<h4><?php print _('Subnets and pools'); ?></h4><hr>

<!-- Manage -->
<?php if ($User->is_admin(false)) { ?>
    <?php if ($GET->page == 'administration') { ?>
    <a class='btn btn-sm btn-default btn-default btn-success dhcp-subnet' data-action='add' data-id=''><i class='fa fa-plus'></i> <?php print _('Add'); ?></a>
    <?php } else { ?>
    <a class='btn btn-sm btn-default btn-default btn-success'  href="<?php print create_link('administration', 'dhcp'); ?>"><i class='fa fa-pencil'></i> <?php print _('Manage'); ?></a>
    <?php } ?>
<?php } ?>
<br>

<!-- table -->
<table id="zonesPrint" class="table sortable sorted table-striped table-top table-td-top" data-cookie-id-table="dhcp_subnets">

<!-- Headers -->
<thead>
<tr>
    <th data-field="subnet" data-sortable="true"><?php print _('Subnet'); ?></th>
    <th data-field="type" data-sortable="true"><?php print _('Type'); ?></th>
    <th data-field="id" data-sortable="true"><?php print _('id'); ?></th>
    <th data-field="pools" data-sortable="true"><?php print _('Pools'); ?></th>
    <th data-field="options" data-sortable="true"><?php print _('Options'); ?></th>
</tr>
</thead>
<tbody>

<!-- subnets -->
<?php
$notice = [];
// rows are collected here ; the IPv4/IPv6 group is the 'Type' column, there are no caption rows
$html = [];

// IPv4 not configured
if ($subnets4 === false) {
    $notice[] = $Result->warn('info', _('IPv4 not configured on DHCP server'), false, true);
}
// no subnets found
elseif (count($subnets4) == 0) {
    $notice[] = $Result->warn('info', _('No IPv4 subnets'), false, true);
} else {
    foreach ($subnets4 as $s) {
        $html = array_merge($html, print_subnets($s, _('IPv4')));
    }
}

// v6
// IPv6 not configured
if ($subnets6 === false) {
    $notice[] = $Result->warn('info', _('IPv6 not configured on DHCP server'), false, true);
}
// no subnets found
elseif (count($subnets6) == 0) {
    $notice[] = $Result->warn('info', _('No IPv6 subnets'), false, true);
} else {
    foreach ($subnets6 as $s) {
        $html = array_merge($html, print_subnets($s, _('IPv6')));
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
