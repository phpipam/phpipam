<?php

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('circuits', User::ACCESS_R, true, false);

// title
print '<h4>'._('Map').'</h4>';

// fetch and reorder circuit types
$circuit_types = $Tools->fetch_all_objects('circuitTypes', 'ctname');
$circuit_types = is_array($circuit_types) ? $circuit_types : [];

$type_hash = [];
foreach ($circuit_types as $t) {
    $type_hash[$t->id] = $t;
}

$locations = $Tools->fetch_all_objects('locations');
$locations = is_array($locations) ? $locations : [];

$all_locations = [];
foreach ($locations as $l) {
    $all_locations[$l->id] = $l;
}

$OSM = new OpenStreetMap($Database);

// get all
foreach ($all_locations as $k => $l) {
    if (is_blank($l->long) && is_blank($l->lat) && is_blank($l->address)) {
        // map not used
        unset($all_locations[$k]);
    }
    // recode
    elseif (is_blank($l->long) && is_blank($l->lat) && ! is_blank($l->address)) {
        $latlng = $OSM->get_latlng_from_address($l->address);
        if ($latlng['lat'] == null || $latlng['lng'] == null) {
            unset($all_locations[$k]);
        } else {
            // save
            $Tools->update_latlng($l->id, $latlng['lat'], $latlng['lng']);
            $all_locations[$k]->lat = $latlng['lat'];
            $all_locations[$k]->long = $latlng['lng'];
        }
    }
}

foreach ($member_circuits as $circuit) {
    // Reformat circuit location
    // result will be false or array
    $rcl1 = $Tools->reformat_circuit_location($circuit->device1, $circuit->location1);
    $rcl2 = $Tools->reformat_circuit_location($circuit->device2, $circuit->location2);

    if (! is_array($rcl1) || ! is_array($rcl2)) {
        continue;
    }

    // Convert location id to location object ; a location without coordinates was dropped from
    // $all_locations above, and reformat_circuit_location() happily returns an id for such a location,
    // so the circuit simply cannot be drawn and is skipped.
    if (! isset($all_locations[$rcl1['location']]) || ! isset($all_locations[$rcl2['location']])) {
        continue;
    }

    $circuit_l1 = $all_locations[$rcl1['location']];
    $circuit_l2 = $all_locations[$rcl2['location']];

    $OSM->add_circuit($circuit_l1, $circuit_l2, $type_hash[$circuit->type] ?? null);
}

$OSM->map();

print '<hr>';
print "<div class='text-right'>";
print '<h5>'._('Circuit Type Legend').'</h5>';
foreach ($circuit_types as $t) {
    print "<span class='badge badge1'  style='color:white;background:$t->ctcolor !important'></i>$t->ctname ($t->ctpattern Line)</span>";
}

print '</div>';
