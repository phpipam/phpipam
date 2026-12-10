<?php

/**
 * Script to display devices
 */

// verify that user is logged in
$User->check_user_session();

// perm check
if ($User->get_module_permissions('devices') == User::ACCESS_NONE) {
    $Result->die('danger', _('You do not have permissions to access this module'));
}

// details
if (isset($GET->subnetId)) {
    // device by types ?
    if (
        in_array($GET->subnetId, ['type', 'section', 'rack', 'location'])
    ) {
        include __DIR__.'/all-devices.php';
    }
    // by id
    else {
        // check
        is_numeric($GET->subnetId) ?: $Result->die('danger', _('Invalid ID'));

        // fetch device
        $device = $Tools->fetch_object('devices', 'id', $GET->subnetId);
        if (! is_object($device)) {
            $Result->die('danger', _('Invalid ID'));
        }

        // count subnets and addresses
        $cnt_subnets = $Tools->count_database_objects('subnets', 'device', $device->id);
        $cnt_addresses = $Tools->count_database_objects('ipaddresses', 'switch', $device->id);
        if ($User->settings->enableNAT == '1') {
            $cnt_nat = $Tools->count_database_objects('nat', 'device', $device->id);
        }
        if ($User->settings->enablePSTN == '1') {
            $cnt_pstn = $Tools->count_database_objects('pstnPrefixes', 'deviceId', $device->id);
        }
        if ($User->settings->enableCircuits == '1') {
            $cnt_circuits = $Tools->count_database_objects('circuits', 'device1', $device->id);
            $cnt_circuits += $Tools->count_database_objects('circuits', 'device2', $device->id);
        }
        ?>

        <h4>
            <?php print _('Device').' '._((string) $device->hostname); ?></h4><hr>

        <!-- tabs -->
        <ul class='nav nav-tabs' style='margin-bottom:20px;'>
            <li role='presentation' <?php if (! isset($GET->sPage)) {
                print " class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id); ?>'><?php print _('Device details'); ?></a> </li>
            <?php if ($User->settings->enableLocations == 1 && $User->get_module_permissions('locations') >= User::ACCESS_R) { ?>
            <li role='presentation' <?php if ($GET->sPage == 'location') {
                print "class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id, 'location'); ?>'><?php print _('Location'); ?></a></li>
            <?php } ?>
            <li role='presentation' <?php if ($GET->sPage == 'subnets') {
                print "class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id, 'subnets'); ?>'><?php print _('Subnets'); ?> <span class='badge badge1 badge5' style="margin-left:5px;display:inline;"><?php print $cnt_subnets; ?></span></a></li>
            <li role='presentation' <?php if ($GET->sPage == 'addresses') {
                print "class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id, 'addresses'); ?>'><?php print _('Addresses'); ?> <span class='badge badge1 badge5' style="margin-left:5px;display:inline;"><?php print $cnt_addresses; ?></span></a></li>
            <?php if ($User->settings->enableNAT == 1 && $User->get_module_permissions('nat') >= User::ACCESS_R) { ?>
            <li role='presentation' <?php if ($GET->sPage == 'nat') {
                print "class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id, 'nat'); ?>'><?php print _('NAT'); ?> <span class='badge badge1 badge5' style="margin-left:5px;display:inline;"><?php print $cnt_nat; ?></span></a></li>
            <?php } ?>
            <?php if ($User->settings->enablePSTN == 1 && $User->get_module_permissions('pstn') >= User::ACCESS_R) { ?>
            <li role='presentation' <?php if ($GET->sPage == 'pstn-prefixes') {
                print "class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id, 'pstn-prefixes'); ?>'><?php print _('PSTN prefixes'); ?> <span class='badge badge1 badge5' style="margin-left:5px;display:inline;"><?php print $cnt_pstn; ?></span></a></li>
            <?php } ?>
            <?php if ($User->settings->enableCircuits == 1 && $User->get_module_permissions('circuits') >= User::ACCESS_R) { ?>
            <li role='presentation' <?php if ($GET->sPage == 'circuits') {
                print "class='active'";
            } ?>> <a href='<?php print create_link('tools', 'devices', $device->id, 'circuits'); ?>'><?php print _('Circuits'); ?> <span class='badge badge1 badge5' style="margin-left:5px;display:inline;"><?php print $cnt_circuits; ?></span></a></li>
            <?php } ?>
        </ul>

        <!-- details -->
        <?php
        if (! isset($GET->sPage)) {
            include __DIR__.'/device-details/device-details.php';
        } elseif ($GET->sPage == 'subnets') {
            include __DIR__.'/device-details/device-subnets.php';
        } elseif ($GET->sPage == 'addresses') {
            include __DIR__.'/device-details/device-addresses.php';
        } elseif ($User->settings->enableNAT == 1 && $GET->sPage == 'nat') {
            include __DIR__.'/device-details/device-nat.php';
        } elseif ($GET->sPage == 'location') {
            include __DIR__.'/device-details/device-location.php';
        } elseif ($GET->sPage == 'pstn-prefixes') {
            include __DIR__.'/device-details/device-pstn.php';
        } elseif ($GET->sPage == 'circuits') {
            include __DIR__.'/device-details/device-circuits.php';
        }
    }
} else {
    include __DIR__.'/all-devices.php';
}
