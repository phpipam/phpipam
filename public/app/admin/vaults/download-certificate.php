<?php

/**
 * Script to print add / edit / delete vault item
 *************************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database, false);
$Tools = new Tools($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// check maintaneance mode
$User->check_maintaneance_mode(true);

// make sure user has access. Downloading a certificate is a read operation, so
// ACCESS_R is enough; creating, editing and deleting items require ACCESS_RW.
if ($User->get_module_permissions('vaults') < User::ACCESS_R) {
    $Result->show('danger', _('Insufficient privileges').'.', true, true);
}

// this popup decrypts and lists vault item contents, so require the CSRF token
// supplied with the open_popup request.
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'), true);
}

// fetch vault
$vault = $Tools->fetch_object('vaults', 'id', $POST->vaultid);
if (! is_object($vault)) {
    $Result->show('danger', _('Invalid ID'), true, true);
}
// the session must hold a secret that decrypts this vault
$vault_secret = $User->Crypto->vault_session_secret($vault);
if ($vault_secret === false) {
    $Result->show('danger', _('Cannot unlock vault'), true, true);
}

// create csrf token for the download-execute iframe
$csrf = $User->Crypto->csrf_session_token();

// fetch item - it must belong to the supplied vault, and only certificate items
// carry a certificate; password items are edited through their own popup instead.
$vault_item = $Tools->fetch_object('vaultItems', 'id', $POST->id);
if (! is_object($vault_item) || (int) $vault_item->vaultId !== (int) $vault->id) {
    $Result->die('danger', _('Invalid ID'), true);
} elseif ($vault_item->type !== 'certificate') {
    $Result->die('danger', _('This vault item has no certificate'), true);
}
$vault_item_values = db_json_decode($User->Crypto->decrypt($vault_item->values, $vault_secret));
?>

<!-- header -->
<div class="pHeader"><?php print _('Select certificate type'); ?>:</div>

<!-- content -->
<div class="pContent">

    <form id="vaultItemEdit" name="vaultItemEdit" autocomplete="off">
    <table class="groupEdit table table-noborder table-condensed table-striped">

    <?php

    // set options
    $options = [];
$options['crt'] = 'Download PEM encoded public certificate (ASCII) - crt';
// $options['cer']   = "Download DER encoded public certificate (binary) - cer";

// private key
if (openssl_get_privatekey(base64_decode((string) ($vault_item_values->certificate ?? ''))) !== false) {
    $options['pem'] = 'Download PEM encoded certificate (ASCII) with private key - pem';
    // $options['der']   = "Download DER encoded certificate (Binary) with private key - der";
    $options['p12'] = 'Download PKCS#12 encoded certificate (Binary) with private key - p12';
}
// print options
foreach ($options as $ext => $text) {
    // pkey
    $pkey = $ext == 'p12' || $ext == 'pem' ? 'yes' : 'no';

    print '<tr>';
    print ' <td>'._($text).'</td>';
    print " <td class='text-right'><a class='btn btn-xs btn-default certdownload' data-certtype='$ext' data-vaultid='{$vault->id}' data-id='{$vault_item->id}' data-pkey='$pkey'><i class='fa fa-download'></i> "._('Download').'</a></td>';
    print '</tr>';
    print '<tr>';
    print " <td colspan='2'><hr></td>";
    print '</tr>';
}
?>

    </tbody>

</table>
</form>

</div>


<!-- footer -->
<div class="pFooter">
    <div class="btn-group">
        <button class="btn btn-sm btn-default hidePopups"><?php print _('Cancel'); ?></button>
    </div>
</div>


<script type="text/javascript">
//download
$(document).on("click", ".certdownload", function() {
    // remove old innerDiv
    $("div.dl").remove();

    // pkey password check
    if($(this).attr('data-pkey')=="yes") {
        var pkey_pass = prompt(<?php print '"Enter password for private key export"'; ?>);
    }
    else {
        var pkey_pass = "";
    }

    // $('.pFooter').load("app/admin/vaults/download-certificate-execute.php?certtype="+$(this).attr('data-certtype')+"&vaultid="+$(this).attr('data-vaultid')+"&id="+$(this).attr('data-id')+"&key="+pkey_pass+"");

    // execute
    $('div.exportDIV').append("<div style='display:none' class='dl'><iframe src='app/admin/vaults/download-certificate-execute.php?certtype="+$(this).attr('data-certtype')+"&vaultid="+$(this).attr('data-vaultid')+"&id="+$(this).attr('data-id')+"&key="+pkey_pass+"&csrf=<?php print $csrf; ?>'></iframe></div>");
    return false;
});
</script>