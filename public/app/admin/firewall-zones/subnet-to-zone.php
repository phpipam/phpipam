<?php

/**
 *  subnet-to-zone.php
 *  add subnet (from detail view) to existing firewall zone
 *************************************************************/

// functions
require_once __DIR__.'/../../../../functions/functions.php';

// initialize classes
$Database = new Database_PDO;
$User = new User($Database);
$Result = new Result;
$Zones = new FirewallZones($Database);

$User->check_user_session();
// perm check
if ($User->get_module_permissions('fwzones') == User::ACCESS_NONE) {
    $Result->show('danger', _('You do not have permissions to access this module'), false);
}

// validate $POST->operation values
if ($POST->operation != 'subnet2zone') {
    $Result->show('danger', _('Invalid operation. Do not manipulate the POST values!'), true);
}

// validate $POST->subnetId values
if (! preg_match('/^[0-9]+$/i', (string) $POST->subnetId)) {
    $Result->show('danger', _('Invalid subnet ID. Do not manipulate the POST values!'), true);
}

// csrf cookie for the form
$csrf_cookie = $User->Crypto->csrf_session_token();

$firewallZones = $Zones->get_zones();

// no zones
if (! is_array($firewallZones)) {
    $Result->show('danger', _('No zones available'), true, true);
}
?>

<!-- header  -->
<div class="pHeader"><?php print _('Add this subnet to a firewall zone'); ?></div>
<!-- content -->
<div class="pContent">
<!-- form -->
<form id="subnet-to-zone-edit">
<input type="hidden" name="subnetId" value="<?php print escape_input($POST->subnetId); ?>">
<input type="hidden" name="action" value="add">
<input type="hidden" name="csrf_cookie" value="<?php print escape_input($csrf_cookie); ?>">
<!-- table -->
<table class="table table-noborder table-condensed">
    <!-- zone -->
    <tr>
        <td style="width:150px;">
            <?php print _('Zone name'); ?>
        </td>
        <td>
            <select name="zoneId" class="form-control input-sm input-w-auto input-max-200 checkMapping">
            <option value="0"><?php print _('Select a Zone'); ?></option>
            <?php
            foreach ($firewallZones as $firewallZone) {
                print '<option value="'.$firewallZone->id.'">'.$firewallZone->zone.' '.(($firewallZone->description) ? ' ('.$firewallZone->description.')' : '').'</option>';
            }
?>
            </select>
        </td>
    </tr>
</table>
<div class="mappingAdd"></div>
</div>
</form>
</div>
<!-- footer -->
<div class="pFooter">
    <div class="btn-group">
        <button class="btn btn-sm btn-default hidePopups"><?php print _('Cancel'); ?></button>
        <button class="btn btn-sm btn-default btn-success" id="subnet-to-zone-submit"><i class="fa fa-plus"></i> <?php print _('Add this subnet to a firewall zone'); ?></button>
    </div>
    <!-- result -->
    <div class="subnet-to-zone-result"></div>
</div>