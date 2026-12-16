<?php

/**
 *  L2 Domain export
 */

// include required scripts
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$Tools = new Tools($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// admin check
$User->is_admin();

// validate csrf cookie
$User->Crypto->csrf_validate($GET->csrf) === false ? $Result->die('danger', _('Invalid CSRF cookie')) : '';

// prepare HTML variables
$custom_fields_names = '';
$custom_fields_boxes = '';

?>

<!-- header -->
<div class="pHeader"><?php print _('Select types fields to export'); ?></div>

<!-- content -->
<div class="pContent" style="overflow:auto;">

<?php

// print
print '<form id="selectExportFields">';

// table
print "    <table class='table table-striped table-condensed'>";

print '    <tr>';
print '    <th>'._('id').'</th>';
print '    <th>'._('Name').'</th>';
print '    <th>'._('Description').'</th>';
print '    </tr>';

print '    <tr>';
print "    <td><input type='checkbox' name='tid' checked title='"._('Mandatory')."'></td>";
print "    <td><input type='checkbox' name='tname' checked title='"._('Mandatory')."'></td>";
print "    <td><input type='checkbox' name='tdescription' checked> </td>";
print '    </tr>';

print '</table>';
print '</form>';

?>

</div>

<!-- footer -->
<div class="pFooter">
    <div class="btn-group">
        <button class="btn btn-sm btn-default hidePopups"><?php print _('Cancel'); ?></button>
        <button class="btn btn-sm btn-success" id="dataExportSubmit" data-type="devtype" csrf="<?php print escape_input($GET->csrf); ?>"><i class="fa fa-upload"></i> <?php print _('Export'); ?></button>
    </div>
</div>
