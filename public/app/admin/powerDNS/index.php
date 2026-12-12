<div class="powerDNS">
<?php

/**
 * Script to edit / add / delete groups
 *************************************************/

// verify that user is logged in
$User->check_user_session();

if ($User->settings->enablePowerDNS != 1) {
    $Result->die('info', _('Please enable powerDNS module under server management'));
}

if ($User->get_module_permissions('pdns') == User::ACCESS_NONE) {
    $Result->die('danger', _('You do not have permissions to access this module'));
}
?>

<!-- display existing groups -->
<h4><?php print _('PowerDNS management'); ?></h4>
<hr><br>

    <?php
// powerDNS class
    $PowerDNS = new PowerDNS($Database);

// check connection
$test = $PowerDNS->db_check();
// save settings for powerDNS default
$pdns = $PowerDNS->db_settings;

// check if TTL is set
if ($test !== false) {
    $test_ttl = db_json_decode($User->settings->powerDNS);
    if (is_null($test_ttl->ttl)) {
        $Result->warn('warning', "Please set <a href='".create_link('administration', 'powerDNS', 'defaults')."'>default powerDNS values</a>!");
    }
}
// errors
if (isset($PowerDNS->db_check_error)) {
    foreach ($PowerDNS->db_check_error as $err) {
        // the error carries the host name straight from the powerDNS blob
        $Result->warn('warning', escape_input($err));
    }
}
?>
<!-- tabs -->
<ul class="nav nav-tabs">
    <?php
// tabs
$tabs = ['domains', 'host_records', 'reverse_v4', 'reverse_v6', 'settings', 'defaults'];
// errors array - any entry here means the requested tab must not be rendered or included
$errors = [];

// default tab
if (! isset($GET->subnetId)) {
    if (! $test) {
        $GET->subnetId = 'settings';
    } else {
        $GET->subnetId = 'domains';
    }
}

// check - collect, do not print: the markup is printed once below
if (! in_array($GET->subnetId, $tabs)) {
    $errors[] = $Result->warn('danger', 'Invalid request', false, true);
}

// print the tab bar only when the requested tab is valid
if ($errors === []) {
    foreach ($tabs as $t) {
        $title = str_replace('_', ' ', $t);
        $class = $GET->subnetId == $t ? "class='active'" : '';
        print "<li role='presentation' $class><a href=".create_link('administration', 'powerDNS', "$t").'>'._(ucwords($title)).'</a></li>';
    }
}
?>
</ul>

<div>
    <?php
// include content
$pdns_section = $GET->subnetId;
if (preg_match('/reverse_/', $pdns_section)) {
    $filename = 'domains.php';
} else {
    $filename = $GET->subnetId.'.php';
}

// include file - only when nothing above already rejected the request
if ($errors === []) {
    if (! in_array($GET->subnetId, $tabs) || ! file_exists(__DIR__.'/'.$filename)) {
        $errors[] = $Result->warn('danger', 'Invalid request', false, true);
    } else {
        include __DIR__.'/'.$filename;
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
