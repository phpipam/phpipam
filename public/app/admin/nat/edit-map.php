<?php

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Tools = new Tools($Database);
$Subnets = new Subnets($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();

// perm check popup
if ($POST->action == 'edit') {
    $User->check_module_permissions('nat', User::ACCESS_RW, true, true);
} else {
    $User->check_module_permissions('nat', User::ACCESS_RWA, true, true);
}

// validations
if ($POST->object_type !== 'subnets' && $POST->object_type !== 'ipaddresses') {
    $Result->show('danger', _('Invalid type'), true, true);
}

$nat = $Admin->fetch_object('nat', 'id', $POST->id);
if ($nat === false) {
    $Result->show('danger', _('Invalid Id'), true, true);
}

$object = $Admin->fetch_object($POST->object_type, 'id', $POST->object_id);
if ($object === false) {
    $Result->show('danger', _('Invalid object Id'), true, true);
}

// check permission - only objects in sections the user has access to can be mapped
$permission_subnet_id = ($POST->object_type === 'subnets') ? $object->id : $object->subnetId;
if ($Subnets->check_permission($User->user, $permission_subnet_id) === User::ACCESS_NONE) {
    $Result->die('danger', _('You do not have permissions to access this object'), true);
}

$n = $nat;

// csrf cookie for the 'add' links
$csrf_cookie = $User->Crypto->csrf_session_token();

// translate json to array, links etc - only objects the user has access to, bold the object being mapped
$sources = $Tools->translate_nat_objects_for_display($n->src, false, false, $POST->object_type, $object->id, $User->user);
$destinations = $Tools->translate_nat_objects_for_display($n->dst, false, false, $POST->object_type, $object->id, $User->user);

// no src/dst
if ($sources === false) {
    $sources = ["<span class='badge badge1 badge5 alert-danger'>"._('None').'</span>'];
}
if ($destinations === false) {
    $destinations = ["<span class='badge badge1 badge5 alert-danger'>"._('None').'</span>'];
}

// description
$n->description = ! is_blank($n->description) ? "($n->description)" : '';

// device
if (strlen((string) $n->device)) {
    if ($n->device !== 0) {
        $device = $Tools->fetch_object('devices', 'id', $n->device);
        $description = ! is_blank($device->description) ? "($device->description)" : '';
        $n->device = $device === false ? '/' : "<a href='".create_link('tools', 'devices', $device->id)."'>$device->hostname</a> ($device->ip_addr), <span class='text-muted'>$description</span>";
    }
} else {
    $n->device = '/';
}

// port
if (is_blank($n->src_port)) {
    $n->src_port = '/';
}
if (is_blank($n->dst_port)) {
    $n->dst_port = '/';
}

// icon
$icon = $n->type == 'static' ? 'fa-arrows-h' : 'fa-long-arrow-right';
?>

<!-- header -->
<div class="pHeader"><?php print _('Map object to NAT'); ?></div>

<!-- content -->
<div class="pContent">
    <h4><?php print _('Existing NAT'); ?></h4>
    <hr>

    <table class='table table-condensed table-td-top table-auto table-noborder'>
    <?php
    // print
    print '<tr>';
print " <td colspan='4'>";
print " <span class='badge badge1 badge5'>".ucwords((string) $n->type)."</span> <strong>$n->name</strong> <span class='text-muted'>$n->description</span>";
print '</td>';
print '</tr>';

print '<tr>';
print " <td style='width:80px;'></td>";
print ' <td>'.implode('<br>', $sources).'</td>';
print " <td><i class='fa $icon'></i></td>";
print ' <td>'.implode('<br>', $destinations).'</td>';
print '</tr>';

print '<tr>';
print ' <td></td>';
print " <td colspan='3'>";
print _('Device').": $n->device";
if ($n->type == 'static' || $n->type == 'destination') {
    print _('Port');
}
print '</td>';
print '</tr>';

?>
    </table>


    <!-- New object -->
    <div style="margin-top: 40px;margin-bottom: 20px;">

    <h4><?php print _('New object'); ?>
    <?php
if ($POST->object_type == 'subnets') {
    print $Tools->transform_address($object->subnet, 'dotted').'/'.$object->mask;
} else {
    print $Tools->transform_address($object->ip_addr, 'dotted');
}
?>
    </h4>
    <hr>

    <?php print _('Add new object to NAT as'); ?>:
    <div class="btns-group">
        <?php
print "<a class='btn btn-sm btn-success addNatObjectFromSearch' data-id='".escape_input($POST->id)."' data-object-id='$object->id' data-object-type='".escape_input($POST->object_type)."' data-type='src' data-csrf='".escape_input($csrf_cookie)."' data-reload='true'><i class='fa fa-plus'></i> "._('Source').'</a> ';
print "<a class='btn btn-sm btn-success addNatObjectFromSearch' data-id='".escape_input($POST->id)."' data-object-id='$object->id' data-object-type='".escape_input($POST->object_type)."' data-type='dst' data-csrf='".escape_input($csrf_cookie)."' data-reload='true'><i class='fa fa-plus'></i> "._('Destination').'</a>';
?>
    </div>

    </div>
</div>

<!-- footer -->
<div class="pFooter">
    <div class="btn-group">
        <button class="btn btn-sm btn-default hidePopups"><?php print _('Cancel'); ?></button>
    </div>

    <div id="nat_search_results_commit"></div>
</div>
