<?php

/**
 * Print IP addresses of a subnet shared through a temporary share link
 ***********************************************************************/

/*
 * The address table itself is the shared one : app/subnets/addresses/print-address-table.php.
 * Only the read-only context that fragment needs is set up below.
 */

// The fragment adds an action column and links into the normal UI unless it is told otherwise.
$temp_share = true;

// The fragment expects the page to provide the NAT objects it links to ; a share shows none.
$all_nats = [];
$all_nats_per_object = [];

require_once __DIR__.'/../subnets/addresses/print-address-table.php';
