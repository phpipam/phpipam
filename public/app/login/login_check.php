<?php

/**
 * Script to verify userentered input and verify it against database
 *
 * If successful write values to session and go to main page!
 */

/* functions */
require_once __DIR__.'/../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Result = new Result;
$Log = new Logging($Database);

// Authenticate
if (! empty($POST->ipamusername) && ! empty($POST->ipampassword)) {
    // initialize array
    $ipampassword = [];

    // check failed table
    $cnt = $User->block_check_ip();

    // check for failed logins and proof-of-work challenge
    $challenge_required = $cnt !== false && $cnt >= $User->blocklimit;
    if (! $challenge_required) {
        // all good
    }
    // count set, challenge required
    elseif (! isset($POST->altcha)) {
        $Log->write(_('Login IP blocked'), _('Login from IP address').' '.$User->get_user_ip().' '._('was blocked because of 5 minute block after 5 failed 2fa attempts'), 1);
        $Result->die('danger', _('You have been blocked for 5 minutes due to authentication failures'));
    }
    // proof-of-work check
    else {
        if (! (new Altcha_challenge)->verify($POST->altcha)) {
            $Result->die('danger', _('Please complete the security challenge'));
        }
    }

    // all good, try to authenticate user
    $User->authenticate($POST->ipamusername, $POST->ipampassword);
}
// Username / pass not provided
else {
    $Result->die('danger', _('Please enter your username and password'));
}
