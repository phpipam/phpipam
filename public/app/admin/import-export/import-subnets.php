<?php
/*
 * Subnets Import
 ************************************************/

// include required scripts
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Result = new Result;

// verify that user is logged in, to guard against direct access of page and possible exploits
$User->check_user_session();
// admin check
$User->is_admin();

// validate csrf token
if ($User->Crypto->csrf_validate($GET->csrf) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'), true);
}

// load data from uploaded file
include __DIR__.'/import-load-data.php';
// check data and mark the entries to import/update
include __DIR__.'/import-subnets-check.php';

?>

<!-- header -->
<div class="pHeader"><?php print _('Subnets import'); ?></div>

<!-- content -->
<div class="pContent">

<?php

$msg = '';
$rows = '';
$created_ids = [];
$master_rows = '';

// import Subnets
foreach ($data as &$cdata) {
    if (($cdata['action'] == 'add') || ($cdata['action'] == 'edit')) {
        // # set update array

        $values = ['id' => $cdata['id'],
            'sectionId' => $cdata['sectionId'],
            'subnet' => $Subnets->transform_to_decimal($cdata['subnet']),
            'mask' => $cdata['mask'],
            'description' => @$cdata['description'],
            'vlanId' => $cdata['vlanId'],
            'vrfId' => $cdata['vrfId'],
            'masterSubnetId' => $cdata['masterSubnetId'],
            'permissions' => $cdata['permissions'],
            'isFolder' => 0,
        ];

        // set device only if one was provided, otherwise keep the existing one
        if (isset($cdata['deviceId'])) {
            $values['device'] = $cdata['deviceId'];
        }

        // set showName only if one was provided, otherwise keep the existing one
        if (isset($cdata['showNameValue'])) {
            $values['showName'] = $cdata['showNameValue'];
        }

        // set master subnet if it already exists; masters added by this import are set below
        if (isset($cdata['masterRef']['id'])) {
            $values['masterSubnetId'] = $cdata['masterRef']['id'];
        }

        // add custom fields
        if (is_array($custom_fields)) {
            foreach ($custom_fields as $myField) {
                if (isset($cdata[$myField['name']])) {
                    $values[$myField['name']] = $cdata[$myField['name']];
                }
            }
        }

        // update
        $cdata['result'] = $Admin->object_modify('subnets', $cdata['action'], 'id', $values);

        if ($cdata['result']) {
            $trc = $colors[$cdata['action']];
            $msg = 'Subnets '.$cdata['action'].' successful.';
            // remember ids of added subnets, for masters added by this import
            if ($cdata['action'] == 'add') {
                $created_ids[$cdata['sectionId'].'|'.$cdata['subnet'].'|'.$cdata['mask']] = $Admin->lastId;
            }
        } else {
            $trc = 'danger';
            $msg = 'Subnets '.$cdata['action'].' failed.';
        }

        $rows .= "<tr class='".$trc."'><td><i class='fa ".$icons[$action]."' rel='tooltip' data-placement='bottom' title='"._($msg)."'></i></td>";
        foreach ($expfields as $cfield) {
            $rows .= '<td>'.$cdata[$cfield].'</td>';
        }
        $rows .= '<td>'._($msg).'</td></tr>';
    }
}

// second pass: link subnets to masters that were added by this import
unset($cdata);
foreach ($data as $cdata) {
    if (empty($cdata['result']) || ! isset($cdata['masterRef']['pending'])) {
        continue;
    }

    $subnet_id = $cdata['action'] == 'add' ? ($created_ids[$cdata['sectionId'].'|'.$cdata['subnet'].'|'.$cdata['mask']] ?? null) : $cdata['id'];
    $master_id = $created_ids[$cdata['masterRef']['pending']] ?? null;

    if ($subnet_id && $master_id && $Admin->object_modify('subnets', 'edit', 'id', ['id' => $subnet_id, 'masterSubnetId' => $master_id])) {
        continue;
    }

    $master_rows .= '<li>'.escape_input($cdata['subnet'].'/'.$cdata['mask']).': '._('could not set master subnet').' '.escape_input($cdata['master']).'</li>';
}

if ($master_rows !== '') {
    $Result->show('warning', _('Some master subnets could not be set:').'<ul>'.$master_rows.'</ul>', false);
}

print _('Master subnets from the import file were applied. Use the Recompute button after you close this window only if you want phpIPAM to rebuild the master/nested relations itself.');
print "<table class='table table-condensed table-hover' id='resultstable'><tbody>";
print "<tr class='active'>".$hrow.'<th>Result</th></tr>';
print $rows;
print '</tbody></table><br>';
?>

</div>

<!-- footer -->
<div class="pFooter">
    <button class="btn btn-sm btn-default hidePopups"><?php print _('Close'); ?></button>
</div>
