<?php

/**
 * Script to print locations
 ***************************/

// verify that user is logged in
$User->check_user_session();

// perm check
if ($User->settings->enableLocations != '1') {
    $Result->die('danger', _('Locations module disabled.'));
}

// perm check
if ($User->get_module_permissions('locations') == User::ACCESS_NONE) {
    $Result->die('danger', _('You do not have permissions to access this module'));
}

if (@$title !== false) {
    print '<h4>'._('Locations Map').'</h4>';
    print '<hr>';
}

if (isset($admin) && ($admin && $User->settings->enableLocations == '1')) {
    if ($User->get_module_permissions('locations') >= User::ACCESS_RW) {
        include __DIR__.'/menu.php';
    }
    print '<br>';
}

// fetch all locations
$all_locations = $Tools->fetch_all_objects('locations', 'name');
$all_locations = is_array($all_locations) ? $all_locations : [];

$OSM = new OpenStreetMap($Database);
foreach ($all_locations as $l) {
    $OSM->add_location($l);
}
// map() renders the 600px tall div by itself, no height is picked on this page
$OSM->map();
