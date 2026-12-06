<?php
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

if (array_key_exists('2fa', $subpages)) { ?>
    <?php
// verify that user is logged in
    $User->check_user_session();

    // init class
    $ga = new Google2FA;

    // secret
    if ((string) $User->user->{'2fa_secret'} === '' && $User->user->{'2fa'}) {
        // create secret
        $User->user->{'2fa_secret'} = $ga->generateSecretKey(User::TOTP_SECRET_LEN);
        // admin class
        $Admin = new Admin($Database, false);
        // update user
        if ($Admin->object_modify('users', 'edit', 'id', ['id' => $User->user->id, '2fa' => 2, '2fa_secret' => $User->user->{'2fa_secret'}]) === false) {
            $Result->die('danger', _('Failed to activate 2fa for user'), true, false, false, true);
        }
    }

    // get QR code
    $username = strtolower((string) $User->user->username).'@'.$User->settings->{'2fa_name'};

    // passkey only
    if ($User->settings->dbversion >= 40 && $User->settings->passkeys == 1) {
        // get user passkeys
        $user_passkeys = $User->get_user_passkeys($User->user->id);
        // set passkey_only flag
        $passkey_only = count($user_passkeys) > 0 && $User->user->passkey_only == 1;
    }
    ?>



<h4><?php print _('Two-factor authentication'); ?></h4>
<hr>
<span class="info2"><?php print _('Here you can change settings for two-factor authentication and get your 2fa secret.'); ?></span>
<br><br>

    <?php if (! $passkey_only) { ?>
<div class="panel panel-default" style="max-width:300px;min-width:350px;">
<ul class="list-group">
<div class="panel-heading"><?php print _('2fa account status'); ?></div>
<li class="list-group-item">
<form name="2fa_user" id="2fa_user">
<table id="userModSelf" class="table table-condensed" style='margin-bottom:0px;width:100%'>
<tr>
    <td class="title"><?php print _('2fa status'); ?></td>
        <?php if ($User->settings->{'2fa_userchange'}) { ?>
    <td>
        <input type="checkbox" value="1" class="input-switch" name="2fa" <?php if ($User->user->{'2fa'}) {
            print 'checked';
        } ?>>
    </td>
    <td class="text-right">
        <input type="submit" class="btn btn-default btn-success btn-sm submit_popup" data-script="app/tools/user-menu/2fa_save.php" data-result_div="userModSelf2faResult" data-form='2fa_user' value="<?php print _('Save'); ?>">
    </td>
        <?php } else { ?>
    <td>
            <?php
            print $User->user->{'2fa'} ? _('Enabled') : _('Disabled');
            ?>
    </td>
        <?php }  ?>
</tr>
</table>
<input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">
</form>
</li>
</ul>
</div>
    <?php } ?>


<!-- result -->
<div id="userModSelf2faResult" style="margin-bottom:90px;display:none"></div>

    <?php
    $html = [];

    if ($passkey_only) {
        $Result->warn('warning alert-absolute', _('You can only login to your account using passkeys').'.');
    } elseif ((string) $User->user->{'2fa_secret'} !== '' && (int) $User->user->{'2fa'} === 1) {
        $html[] = '<hr><br>';
        $html[] = '<div style="width:500px;">';
        $html[] = '        '._('2FA Activated').'.';
        $html[] = '        <hr>'._('You can reset your 2fa token in Administration -> Server Management -> 2FA').':<br><br>';
        $html[] = '</div>';
    } elseif ((string) $User->user->{'2fa_secret'} !== '' && (int) $User->user->{'2fa'} === 2) {
        $qrCodeWriter = new Writer(new ImageRenderer(new RendererStyle(300), new SvgImageBackEnd));

        $html[] = '<hr><br>';
        $html[] = '<div class="loginForm row" style="width:500px;">';
        $html[] = '        '._('Details for your preferred authenticator application are below. Please write down your details, otherwise you will not be able to login to phpipam').'.';
        $html[] = '        <div style="border: 2px dashed red;margin:20px;padding: 10px" class="text-center row">';
        $html[] = '            <div class="col-xs-12" style="padding:5px 10px 3px 20px;"><strong>'._('Account').':<br> <span style="color:red; font-size: 16px">'.$username.'</span></strong><hr></div>';
        $html[] = '            <div class="col-xs-12" style="padding:0px 10px 3px 20px;"><strong>'._('Secret').' :<br> <span style="color:red; font-size: 16px">'.$User->user->{'2fa_secret'}.'</span></strong></div>';
        $html[] = '        </div>';
        $html[] = '        <div class="text-center">';
        $html[] = '        <hr>'._('You can also scan following QR code with your preferred authenticator application').':<br><br>';
        $html[] = $qrCodeWriter->writeString("otpauth://totp/phpIPAM:$username?secret=".$User->user->{'2fa_secret'});
        $html[] = '        </div><br>';
        $html[] = '</div>';
    }

    print implode("\n", $html);
    ?>


    <?php
} else {
    $Result->warn('warning', _('Two-factor authentication').' '._('disabled'));
}
