<?php

/*
 *  Send notification mail to user if selected
 ***********************************************/

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// only newly created and updated accounts are notified
if (! in_array($POST->action, ['add', 'edit'], true)) {
    $Result->die('danger', _('Invalid action'));
}

// fetch users to receive notification and filter
$users = $Admin->fetch_multiple_objects('users', 'role', 'Administrator');
foreach ($users as $k => $u) {
    if ($u->mailNotify != 'Yes') {
        unset($users[$k]);
    }
}

// fetch the account the mail is about
// the username field is rendered disabled when editing an existing user
// (public/app/admin/users/edit.php), so browsers do not submit it and it has
// to be taken from the database
$notify_user = false;
if (! is_blank($POST->userId)) {
    $notify_user = $Admin->fetch_object('users', 'id', $POST->userId);
}

// username to print in the mail
// values from the database are already HTML escaped by the PDO layer, values
// taken from the request must be escaped separately
$username = $POST->username;
if (is_blank($username)) {
    $username = is_object($notify_user) ? $notify_user->username : '';
    $username_html = $username;
} else {
    $username_html = escape_input($username);
}

// authentication method of the notified account
// edit-result.php provides it for the add/edit actions, resolve it from the
// account record when this file is included without it
$auth_method = $auth_method ?? $Admin->fetch_object('usersAuthMethod', 'id', $notify_user->authMethod ?? 0);
if (! is_object($auth_method)) {
    $Result->die('danger', _('Invalid authentication method'));
}

// try to send
try {
    // fetch mailer settings
    $mail_settings = $Admin->fetch_object('settingsMail', 'id', 1);

    // verify admin mail and name
    if (is_blank($mail_settings->mAdminMail) || is_blank($mail_settings->mAdminName)) {
        $Result->die('danger', _('Cannot send mail, mail settings are missing. Please set them under administration > Mail Settings !'));
    }

    // initialize mailer
    $phpipam_mail = new phpipam_mail($User->settings, $mail_settings);

    // set subject
    $subject = $POST->action === 'add' ? _('New ipam account created') : _('User ipam account updated');

    // set html content
    $content[] = "<table style='margin-left:10px;margin-top:5px;width:auto;padding:0px;border-collapse:collapse;'>";
    $content[] = "<tr><td style='padding:5px;color:#333;font-size:16px;text-shadow:1px 1px 1px white;border-bottom:1px solid #eeeeee;' colspan='2'>$User->mail_font_style <strong>$subject</font></td></tr>";
    $content[] = '<tr><td style="padding: 0px;padding-left:10px;border-top:1px solid white;">'.$User->mail_font_style.' &bull; '._('Name').'</font></td>        <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;padding-top:10px;">'.$User->mail_font_style.' '.escape_input($POST->real_name).'</font></td></tr>';
    // we dont need pass for domain account
    if ($auth_method->type == 'local') {
        $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;">'.$User->mail_font_style.' &bull; '._('Username').'</font></td>    <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;">'.$User->mail_font_style.' '.$username_html.'</font></td></tr>';
        // the account password itself is never sent by email, only a marker that one was set
        if (! is_blank($POST->password2)) {
            $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;">'.$User->mail_font_style.' &bull; '._('Password').'</font></td>    <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;">'.$User->mail_font_style.' * '._('not sent by email, please contact the administrator').'</font></td></tr>';
        }
    } else {
        $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;">'.$User->mail_font_style.' &bull; '._('Username').'</font></td>    <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;">'.$User->mail_font_style.' * '._('your domain username').' ('.$username_html.')</font></td></tr>';
        $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;">'.$User->mail_font_style.' &bull; '._('Password').'</font></td>    <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;">'.$User->mail_font_style.' * '._('your domain password').'</font></td></tr>';
    }

    $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;">'.$User->mail_font_style.' &bull; '._('Email').'</font></td>    <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;"><a href="mailto:'.escape_input($POST->email).'">'.$User->mail_font_style_href.''.escape_input($POST->email).'</font></a></td></tr>';
    $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;">'.$User->mail_font_style.' &bull; '._('Role').'</font></td>        <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;">'.$User->mail_font_style.' '.escape_input($POST->role).'</font></td></tr>';
    $content[] = '<tr><td style="padding: 0px;padding-left:10px;line-height:18px;text-align:left;border-bottom:1px solid #eeeeee;padding-bottom:10px;">'.$User->mail_font_style.' &bull; '._('WebApp').'</font></td>    <td style="padding: 0px;padding-left:15px;line-height:18px;text-align:left;border-bottom:1px solid #eeeeee;padding-bottom:10px;"><a href="'.$User->settings->siteURL.'">'.$User->mail_font_style_href.''.$User->settings->siteURL.'</font></a><td></tr>';
    $content[] = "<tr><td style='padding:5px;padding-left:15px;font-style:italic;padding-bottom:3px;text-align:right;' colspan='2'>$User->mail_font_style_light "._('Sent by user').' '.$User->user->real_name.' at '.date('Y/m/d H:i').'</font></td></tr>';
    $content[] = '</table>';

    // plain
    $content_plain = [];
    $content_plain[] = "$subject"."\r\n------------------------------\r\n";
    $content_plain[] = _('Name').': '.$POST->real_name;
    // we dont need pass for domain account
    if ($auth_method->type == 'local') {
        $content_plain[] = _('Username').': '.$username;
        // the account password itself is never sent by email, only a marker that one was set
        if (! is_blank($POST->password2)) {
            $content_plain[] = _('Password').': * '._('not sent by email, please contact the administrator');
        }
    } else {
        $content_plain[] = _('Username').': * your domain username ('.$username.')';
        $content_plain[] = _('Password').': * your domain password';
    }

    $content_plain[] = _('Email').': '.$POST->email;
    $content_plain[] = _('Role').': '.$POST->role;
    $content_plain[] = _('WebApp').': '.$User->settings->siteURL;
    $content_plain[] = "\r\n"._('Sent by user').' '.$User->user->real_name.' at '.date('Y/m/d H:i');

    // set content
    $content = $phpipam_mail->generate_message(implode("\r\n", $content));
    $content_plain = implode("\r\n", $content_plain);

    $phpipam_mail->Php_mailer->setFrom($mail_settings->mAdminMail, $mail_settings->mAdminName);
    $phpipam_mail->Php_mailer->addAddress(addslashes(trim((string) $POST->email)), addslashes(trim((string) $POST->real_name)));
    // add all admins to CC
    if (is_array($users)) {
        foreach ($users as $admin) {
            $phpipam_mail->Php_mailer->AddCC($admin->email);
        }
    }

    $phpipam_mail->Php_mailer->Subject = $subject;
    $phpipam_mail->Php_mailer->msgHTML($content);
    $phpipam_mail->Php_mailer->AltBody = $content_plain;
    // send
    $phpipam_mail->Php_mailer->send();
} catch (PHPMailer\PHPMailer\Exception $e) {
    $Result->die('danger', 'Mailer Error: '.$e->errorMessage());
} catch (Exception $e) {
    $Result->die('danger', 'Mailer Error: '.$e->getMessage());
}

// if error not sent print ok
$Result->die('success', _('Notification mail for new account sent').'!');
