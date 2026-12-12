<?php

/**
 *  Site settings
 **************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Result = new Result;
$Log = new Logging($Database, $User->settings);

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// check if site is demo
$User->is_demo();

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// check 2fa_provider
$providers = ['none', 'Google_Authenticator'];
if (! in_array($POST->{'2fa_provider'}, $providers)) {
    $Result->show('danger', _('Invalid provider'), true);
}

// verify name
if (strlen((string) $POST->{'2fa_name'}) > 32 || is_blank($POST->{'2fa_name'})) {
    $Result->show('danger', _('Invalid application name'), true);
}

// change
$POST->{'2fa_userchange'} = $POST->{'2fa_userchange'} ?? 0;

// set update values
$values = [
    'id' => 1,
    '2fa_name' => $POST->{'2fa_name'},
    '2fa_provider' => $POST->{'2fa_provider'},
    '2fa_userchange' => $POST->{'2fa_userchange'},
];
// update
if (! $Admin->object_modify('settings', 'edit', 'id', $values)) {
    $Result->show('danger', _('Cannot update settings'), false);
} else {
    $Result->show('success', _('Settings updated successfully'), false);
}

// force ?
if (isset($POST->{'2fa_force'})) {
    if ($POST->{'2fa_force'} == 'On') {
        $new_status = $POST->{'2fa_provider'} == 'none' ? 0 : 1;
        $old_status = $new_status == 1 ? 0 : 1;
        // update, capturing the number of affected accounts
        $affected = 0;
        $updated = $Database->runQuery('update `users` set `2fa` = ? where `2fa` = ?', [$new_status, $old_status], $affected);

        if ($updated === false) {
            $Result->warn('danger', _('Failed to update all users!'));
            $Log->write(_('2fa force update'), _('Failed to update 2fa for all users'), 1);
        } else {
            // record the bulk change : it affects every account
            $Log->write(_('2fa force update'), _('2fa set to')." $new_status for all users ($affected "._('accounts').')', 0);
        }
    }
}
