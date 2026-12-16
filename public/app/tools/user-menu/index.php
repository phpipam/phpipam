<?php

/**
 * Usermenu - user can change password and email
 */

// verify that user is logged in
$User->check_user_session();

// create csrf token
$csrf = $User->Crypto->csrf_session_token();

// fetch all languages
$langs = $User->fetch_langs();

/* print hello */
print '<h4>'.$User->user->real_name.', '._('here you can change your account details').':</h4>';
print '<hr><br>';

?>

<ul class="nav nav-tabs">
    <?php
    /* Include subpage */
    $subpages = [
        'account' => 'Account details',
        'widgets' => 'Widgets',
    ];

// module permisisons
$subpages['permissions'] = 'Module permissions';

// 2fa
if ($User->settings->{'2fa_provider'} !== 'none') {
    $subpages['2fa'] = 'Two-factor authentication';
}

// Passkeys
if ($User->settings->dbversion >= 40 && $User->settings->passkeys == 1) {
    $subpages['passkeys'] = 'Passwordless authentication';
}

// errors array - any entry here means the requested subpage must not be rendered or included
$errors = [];

// default tab
if (! isset($GET->subnetId)) {
    $GET->subnetId = 'account';
}

// check - collect, do not print: the markup is printed once below
if (! array_key_exists($GET->subnetId, $subpages)) {
    $errors[] = $Result->warn('danger', 'Invalid request', false, true);
}

// print the tab bar only when the requested subpage is valid
if ($errors === []) {
    foreach ($subpages as $href => $t) {
        $class = $GET->subnetId == $href ? "class='active'" : '';
        print "<li role='presentation' $class><a href=".create_link('tools', 'user-menu', "$href").'>'._($t).'</a></li>';
    }
}
?>
</ul>

<div class="container-fluid" style="margin-top: 10px;">
    <?php
// include - only when nothing above already rejected the request
if ($errors === []) {
    if (! array_key_exists($GET->subnetId, $subpages)) {
        $errors[] = $Result->warn('danger', 'Invalid request', false, true);
    } else {
        include $GET->subnetId.'.php';
    }
}

// print any collected errors here so the page shell still closes
if ($errors !== []) {
    // headers are still open here, so keep the request non-2xx as the old exit() path did
    if (! headers_sent()) {
        http_response_code(400);
    }

    foreach ($errors as $error) {
        print $error;
    }
}
?>
</div>
