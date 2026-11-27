<?php

//  /app/subnets/mastersubnet-dropdown.php?section=<integer>&cidr=<string>&prev=<integer>

/* functions */
require_once __DIR__.'/../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Sections = new Sections($Database);
$Subnets = new Subnets($Database);

// verify that user is logged in
$User->check_user_session();

/**
 * Return array of valid subnets satisfying strict subnet requirements
 *
 * @param  Subnets  $Subnets
 * @param  int  $sectionId
 * @param  string  $cidr
 * @param  array|string  $result_fields
 * @return array
 */
function get_strict_subnets($Subnets, $sectionId, $cidr, $result_fields = '*')
{
    $strict_subnets = $Subnets->fetch_overlapping_subnets($cidr, 'sectionId', $sectionId, $result_fields);
    if (! is_array($strict_subnets)) {
        return [];
    }

    [, $cidr_mask] = $Subnets->cidr_network_and_mask($cidr);

    foreach ($strict_subnets as $i => $subnet) {
        if ($subnet->mask >= $cidr_mask) {
            unset($strict_subnets[$i]);
        } else {
            break;
        }
    }

    return $strict_subnets;
}

$sectionId = isset($GET->section) ? (int) $GET->section : 0;
$cidr = $GET->cidr ?? '';
$previously_selected = isset($GET->prev) ? (int) $GET->prev : -1;

$section = $Sections->fetch_section('id', $sectionId);
if (! is_object($section)) {
    return '';
}

// permissions - only subnets in sections the user has access to
if ($Sections->check_permission($User->user, $sectionId) == User::ACCESS_NONE) {
    return '';
}

// Don't fetch all fields
$fields = ['id', 'masterSubnetId', 'isFolder', 'subnet', 'mask', 'description'];

$strict_subnets = get_strict_subnets($Subnets, $sectionId, $cidr, $fields);

// permissions - only subnets the user has access to
$strict_subnets = array_values(array_filter($strict_subnets, function ($subnet) use ($Subnets, $User) {
    return $Subnets->check_permission($User->user, $subnet->id) > User::ACCESS_NONE;
}));

$folders = $Subnets->fetch_section_subnets($sectionId, 'isFolder', '1', $fields);
if (! is_array($folders)) {
    $folders = [];
}

// Generate HTML <options> dropdown menu
$foldersTree = new SubnetsTree($Subnets, $User->user);
$subnetsTree = new SubnetsTree($Subnets, $User->user);
$dropdown = new SubnetsMasterDropDown($Subnets, $previously_selected);

// Show overlapping subnets (possible parents)
if ($strict_subnets !== []) {
    $dropdown->optgroup_open(_('Strict Subnets'));
    foreach ($strict_subnets as $subnet) {
        $dropdown->add_option($subnet);
    }
}

// Show folders
$dropdown->optgroup_open(_('Folders'));
foreach ($folders as $folder) {
    $foldersTree->add($folder);
}

$foldersTree->walk(true);
$dropdown->subnetsTree($foldersTree);

if ($section->strictMode == 0) {
    // Strict mode is disabled, allow nested chaos....
    $all_subnets = $Subnets->fetch_section_subnets($sectionId, false, false, $fields);
    if (! is_array($all_subnets)) {
        $all_subnets = [];
    }

    foreach ($all_subnets as $subnet) {
        if ($subnet->isFolder) {
            $subnet->disabled = 1;
        } else {
            break;
        }
    }

    // Show all subnets
    $dropdown->optgroup_open(_('Subnets'));
    foreach ($all_subnets as $subnet) {
        $subnetsTree->add($subnet);
    }

    $subnetsTree->walk(false);
    $dropdown->subnetsTree($subnetsTree);
}

print $dropdown->html();
