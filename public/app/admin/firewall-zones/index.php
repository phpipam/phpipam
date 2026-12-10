<?php

/**
 *  firewall zone index.php
 *  list firewall zone to device mappings
 ******************************************/

// validate session parameters
$User->check_user_session();

if ($User->settings->enableFirewallZones != 1) {
    $Result->die('info', _('Please enable the firewall zone module under server management'));
}

if ($User->get_module_permissions('fwzones') == User::ACCESS_NONE) {
    $Result->die('danger', _('You do not have permissions to access this module'));
}
?>

<h4><?php print _('Firewall zone management'); ?></h4>
<hr><br>
<!-- tabs -->
<ul class="nav nav-tabs">
    <?php
    // tabs
    $tabs = ['mapping', 'zones', 'settings'];

// default tab
if (! isset($GET->subnetId)) {
    $GET->subnetId = 'mapping';
}

// check
if (! in_array($GET->subnetId, $tabs)) {
    $Result->die('danger', 'Invalid request');
}

// print
foreach ($tabs as $t) {
    $class = $GET->subnetId == $t ? "class='active'" : '';
    print "<li role='presentation' $class><a href=".create_link('administration', 'firewall-zones', "$t").'>'._(ucwords($t)).'</a></li>';
}
?>
</ul>

<div>
    <?php
// include content
if (! file_exists(__DIR__.'/'.$GET->subnetId.'.php')) {
    $Result->die('danger', 'Invalid request');
} else {
    include __DIR__.'/'.$GET->subnetId.'.php';
}
?>
</div>
</div>
