<?php

/**
 * Script to verify posted data for mail notif
 *************************************************/

// include required scripts
require_once __DIR__.'/../../../../functions/functions.php';

// initialize required objects
$Database = new Database_PDO;
$Result = new Result;
$User = new User($Database);
$Tools = new Tools($Database);

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->show('danger', _('Invalid CSRF cookie'), true);
}

// verify that user is logged in
$User->check_user_session();

// verify each recipient
foreach (explode(',', (string) $POST->recipients) as $rec) {
    if (! filter_var(trim($rec), FILTER_VALIDATE_EMAIL)) {
        $Result->show('danger', _('Invalid email address').' - '.$rec, true);
    }
}

// subject and content are composed by the user, keep them HTML safe in the
// html part ; the bullet markers used by the pre-filled form (&bull;) are the
// only markup we let through
$subject = $POST->subject;
$subject_html = escape_input($subject);
$content_lines_html = [];
foreach (explode("\r\n", (string) $POST->content) as $line) {
    $content_lines_html[] = str_replace(['&amp;bull;', '&amp;middot;'], ['&bull;', '&middot;'], escape_input($line));
}

// try to send
try {
    // fetch mailer settings
    $mail_settings = $Tools->fetch_object('settingsMail', 'id', 1);

    // initialize mailer
    $phpipam_mail = new phpipam_mail($User->settings, $mail_settings);

    // set html content
    $content[] = "<table style='margin-left:10px;margin-top:5px;width:auto;padding:0px;border-collapse:collapse;'>";
    $content[] = "<tr><td style='padding:5px;margin:0px;border-bottom:1px solid #eeeeee;'>$User->mail_font_style<strong>$subject_html</strong></font></td></tr>";
    foreach ($content_lines_html as $c) {
        $content[] = "<tr><td style='padding-left:15px;margin:0px;'>$User->mail_font_style $c</font></td></tr>";
    }

    $content[] = "<tr><td style='padding-left:15px;padding-top:20px;margin:0px;font-style:italic;'>$User->mail_font_style_light Sent by user ".$User->user->real_name.' at '.date('Y/m/d H:i').'</font></td></tr>';
    // set al content
    $content_plain = [];
    $content_plain[] = "$subject"."\r\n------------------------------\r\n";
    // the pre-filled form separates the fields with a &bull; entity
    $content_plain[] = str_replace(['&bull;', '&middot;'], "\t - ", (string) $POST->content);
    $content_plain[] = "\r\n\r\n"._('Sent by user').' '.$User->user->real_name.' at '.date('Y/m/d H:i');
    $content[] = '</table>';

    // set alt content
    $content = $phpipam_mail->generate_message(implode("\r\n", $content));
    $content_plain = implode("\r\n", $content_plain);

    $phpipam_mail->Php_mailer->setFrom($mail_settings->mAdminMail, $mail_settings->mAdminName);
    foreach (explode(',', (string) $POST->recipients) as $r) {
        $phpipam_mail->Php_mailer->addAddress(addslashes(trim($r)));
    }

    $phpipam_mail->Php_mailer->Subject = $subject;
    $phpipam_mail->Php_mailer->msgHTML($content);
    $phpipam_mail->Php_mailer->AltBody = $content_plain;
    // send
    $phpipam_mail->Php_mailer->send();
} catch (PHPMailer\PHPMailer\Exception $e) {
    $Result->show('danger', 'Mailer Error: '.$e->errorMessage(), true);
} catch (Exception $e) {
    $Result->show('danger', 'Mailer Error: '.$e->getMessage(), true);
}

// all good
$Result->show('success', _('Sending mail succeeded').'!', true);
