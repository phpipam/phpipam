<?php

/**
 *  remove item from nat
 ************************************************/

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
// validate permissions
$User->check_module_permissions('nat', User::ACCESS_RW, true, true);

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// length
if (is_blank($POST->ip)) {
    $Result->show('danger', _('Please enter IP address'), true);
}

// id
if (! is_numeric($POST->id)) {
    $Result->show('danger', _('Invalid NAT item ID'), true);
}

// type
if ($POST->type !== 'src' && $POST->type !== 'dst') {
    $Result->show('danger', _('Invalid NAT direction'), true);
}

// set searchterm
if (isset($POST->ip)) {
    // trim
    $POST->ip = trim($POST->ip);
    // escape
    $POST->ip = htmlspecialchars($POST->ip);

    $search_term = @$search_term == 'search' ? '' : $POST->ip;
}

// change * to % for database wildchar
$search_term = trim((string) $search_term);
$search_term = str_replace('*', '%', $search_term);

// fetch old details
$nat = $Tools->fetch_object('nat', 'id', $POST->id);
$nat->src = db_json_decode($nat->src, true);
$nat->dst = db_json_decode($nat->dst, true);

// objects already mapped to this NAT, they are not offered again
$src_subnets = is_array($nat->src) && isset($nat->src['subnets']) ? (array) $nat->src['subnets'] : [];
$dst_subnets = is_array($nat->dst) && isset($nat->dst['subnets']) ? (array) $nat->dst['subnets'] : [];
$src_addresses = is_array($nat->src) && isset($nat->src['ipaddresses']) ? (array) $nat->src['ipaddresses'] : [];
$dst_addresses = is_array($nat->dst) && isset($nat->dst['ipaddresses']) ? (array) $nat->dst['ipaddresses'] : [];

// identify
$type = $Admin->identify_address($search_term); // identify address type

// reformat if IP address for search
if ($type == 'IPv4') {
    $search_term_edited = $Tools->reformat_IPv4_for_search($search_term);
}  // reformat the IPv4 address!
elseif ($type == 'IPv6') {
    $search_term_edited = $Tools->reformat_IPv6_for_search($search_term);
}  // reformat the IPv4 address!

// search addresses
$result_addresses = $Tools->search_addresses($search_term, $search_term_edited['high'], $search_term_edited['low'], []);
// search subnets
$result_subnets = $Tools->search_subnets($search_term, $search_term_edited['high'], $search_term_edited['low'], $POST->ip, []);

// if some found print
if (count($result_addresses) > 0 || count($result_subnets) > 0) {
    // init arrays
    $html1 = [];
    $html2 = [];

    if (count($result_subnets) > 0) {
        $html1[] = '<h4>Subnets</h4>';
        foreach ($result_subnets as $s) {
            // skip subnets in sections the user has no access to
            if ($Subnets->check_permission($User->user, $s->id) == User::ACCESS_NONE) {
                continue;
            }

            // skip subnets already mapped to this NAT
            if (in_array($s->id, $src_subnets) || in_array($s->id, $dst_subnets)) {
                continue;
            }

            $html1[] = "<a class='btn btn-xs btn-success addNatObjectFromSearch' data-id='".escape_input($POST->id)."' data-object-id='".$s->id."' data-object-type='subnets' data-type='".escape_input($POST->type)."' data-csrf='".escape_input($POST->csrf_cookie)."'><i class='fa fa-plus'></i></a> ".$Tools->transform_address($s->subnet, 'dotted').'/'.$s->mask.' ('.$s->description.')<br>';
        }

        if (count($html1) == 1) {
            $html1 = [];
        }
    }

    if (count($result_addresses) > 0) {
        $html2[] = '<h4>Addresses</h4>';
        foreach ($result_addresses as $a) {
            // skip addresses in sections the user has no access to
            if ($Subnets->check_permission($User->user, $a->subnetId) == User::ACCESS_NONE) {
                continue;
            }

            // skip addresses already mapped to this NAT
            if (in_array($a->id, $src_addresses) || in_array($a->id, $dst_addresses)) {
                continue;
            }

            $html2[] = "<a class='btn btn-xs btn-success addNatObjectFromSearch' data-id='".escape_input($POST->id)."' data-object-id='".$a->id."' data-object-type='ipaddresses' data-type='".escape_input($POST->type)."' data-csrf='".escape_input($POST->csrf_cookie)."'><i class='fa fa-plus'></i></a> ".$Tools->transform_address($a->ip_addr, 'dotted').' ('.$a->description.')<br>';
        }

        if (count($html2) == 1) {
            $html2 = [];
        }
    }

    // print
    print implode("\n", $html1);
    print implode("\n", $html2);
} else {
    $Result->show('info', _('No results found'), false);
}
