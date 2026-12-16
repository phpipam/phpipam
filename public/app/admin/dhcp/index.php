<?php
// verify that user is logged in
$User->check_user_session();

// check that DHCP support is enabled
if ($User->settings->enableDHCP != 1) {
    $Result->die('info', _('Please enable DHCP module under server management'));
}

if ($User->get_module_permissions('dhcp') == User::ACCESS_NONE) {
    $Result->die('danger', _('You do not have permissions to access this module'));
}

// valid tabs
$tabs = ['subnets', 'leases', 'reservations', 'settings', 'config'];
// errors array - any entry here means the requested tab must not be rendered or included
$errors = [];
?>
<div class="DHCP">

<!-- display existing groups -->
<h4><?php print _('DHCP management'); ?></h4>
<hr><br>
    <?php
    // validate DHCP settings - JSON
    if ($Tools->validate_json_string($User->settings->DHCP) === false) {
        $Result->warn('danger', 'Error parsing DHCP settings: '.$Tools->json_error);

        // settings
        include __DIR__.'/settings.php';
    } else {
        // parse and verify settings
        $dhcp_db = db_json_decode($User->settings->DHCP, true);

        // DHCP wrapper class
        $DHCP = new DHCP($dhcp_db['type'], $dhcp_db['settings']);

        // read config
        $config = $DHCP->read_config();
        ?>
        <!-- tabs -->
        <ul class="nav nav-tabs">
            <?php
            // default tab
            if (! isset($GET->subnetId)) {
                $GET->subnetId = 'subnets';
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
                print "<li role='presentation' $class><a href=".create_link('administration', 'dhcp', "$t").'>'._(ucwords(str_replace('_', ' ', $title))).'</a></li>';
            }
        }
        ?>
        </ul>

        <div>
        <?php
        // include file - only when nothing above already rejected the request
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
        <?php
    }
?>
</div>
