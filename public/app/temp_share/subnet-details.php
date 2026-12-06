<?php

/**
 * Print subnet details for a subnet shared through a temporary share link
 ***********************************************************************/

/*
 * The details table itself is the shared one : app/subnets/subnet-details/subnet-details.php.
 * Only the read-only context that fragment needs is set up below, so a shared subnet shows the
 * same attributes as the authenticated subnet page instead of drifting away from it.
 */

// The fragment prints action buttons and links into the normal UI unless it is told otherwise.
$temp_share = true;

// The fragment expects the page to provide NAT objects ; a share shows none.
$all_nats = [];
$all_nats_per_object = [];

// Breadcrumbs are normally taken from the request, but on a share link the request carries the
// share key in place of the section and subnet ids.
$breadcrumb_params = ['page' => 'subnets', 'section' => $subnet['sectionId'], 'subnetId' => $subnet['id']];

print '<h4>'._('Subnet details')."</h4>\n<hr>\n";

require __DIR__.'/../subnets/subnet-details/subnet-details.php';
