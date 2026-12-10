<?php

/**
 * Script to print BGP
 ***************************/

// verify that user is logged in
$User->check_user_session();

if ($User->settings->enableRouting != '1') {
    $Result->die('danger', _('Routing module disabled.'));
}

// verify module permissions
$User->check_module_permissions('routing', User::ACCESS_R, true);

// check that rack support is enabled
$Result->warn('danger', _('Not implemented.'));
