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
// errors array - any entry here means the requested tab must not be rendered or included
$errors = [];

// default tab
if (! isset($GET->subnetId)) {
    $GET->subnetId = 'mapping';
}

// check - collect, do not print: the markup is printed once below
if (! in_array($GET->subnetId, $tabs)) {
    $errors[] = $Result->warn('danger', 'Invalid request', false, true);
}

// print the tab bar only when the requested tab is valid
if ($errors === []) {
    foreach ($tabs as $t) {
        $class = $GET->subnetId == $t ? "class='active'" : '';
        print "<li role='presentation' $class><a href=".create_link('administration', 'firewall-zones', "$t").'>'._(ucwords($t)).'</a></li>';
    }
}
?>
</ul>

<div>
    <?php
// include content - only when nothing above already rejected the request
if ($errors === []) {
    if (! in_array($GET->subnetId, $tabs) || ! file_exists(__DIR__.'/'.$GET->subnetId.'.php')) {
        $errors[] = $Result->warn('danger', 'Invalid request', false, true);
    } else {
        include __DIR__.'/'.$GET->subnetId.'.php';
    }
}

// print any collected errors here so the page shell still closes
if ($errors !== []) {
    // headers are still open here, so keep the request non-2xx as the old exit() path did
    if (! headers_sent()) {
        http_response_code(400);
    }

    foreach ($errors as $error) {
        print $error;
    }
}
?>
</div>
</div>
