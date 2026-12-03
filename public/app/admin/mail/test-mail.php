<?php

/**
 *  Mail settings
 **************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// check if site is demo
$User->is_demo();

// this handler sends mail out, verify the request
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

// try to send
try {
    // fetch mailer settings
    $mail_settings = $Admin->fetch_object('settingsMail', 'id', 1);

    // verify admin mail and name
    if (is_blank($mail_settings->mAdminMail) || is_blank($mail_settings->mAdminName)) {
        $Result->show('danger', _('Mail settings are missing. Please set admin mail and name!'), true);
    }

    // the test is sent with the posted (not yet saved) settings, so they must be valid too
    if (is_blank($POST->mAdminMail) || is_blank($POST->mAdminName)) {
        $Result->die('danger', _('Mail settings are missing. Please set admin mail and name!'));
    }

    // initialize mailer
    $phpipam_mail = new phpipam_mail($User->settings, $mail_settings);
    // override settings
    $phpipam_mail->override_settings($POST->as_array());
    // debugging
    $phpipam_mail->set_debugging(2);

    // set content
    $content = $phpipam_mail->generate_message('phpIPAM test HTML message');
    $content_plain = 'phpIPAM test text message';

    $phpipam_mail->Php_mailer->setFrom($POST->mAdminMail, $POST->mAdminName);
    $phpipam_mail->Php_mailer->addAddress($User->settings->siteAdminMail, $User->settings->siteAdminName);
    $phpipam_mail->Php_mailer->Subject = 'phpIPAM localhost mail test';
    $phpipam_mail->Php_mailer->msgHTML($content);
    $phpipam_mail->Php_mailer->AltBody = $content_plain;
    // send
    $phpipam_mail->Php_mailer->send();
} catch (PHPMailer\PHPMailer\Exception $e) {
    $Result->show('danger', 'Mailer Error: '.$e->errorMessage(), true);
} catch (Exception $e) {
    $Result->show('danger', 'Mailer Error: '.$e->getMessage(), true);
}

// if error not sent print ok
$Result->show('success alert-absolute', 'Message sent to site admin ('.$User->settings->siteAdminMail.')!', true);
