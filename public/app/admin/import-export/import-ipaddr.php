<?php
/*
 * IP Addresses Import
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
include __DIR__.'/import-ipaddr-check.php';

?>

<!-- header -->
<div class="pHeader"><?php print _('IP Addresses import'); ?></div>

<!-- content -->
<div class="pContent">

<?php

$msg = '';
$rows = '';

// import IP Addresses
foreach ($data as &$cdata) {
    if (($cdata['action'] == 'add') || ($cdata['action'] == 'edit')) {
        // # set update array

        $values = [
            'id' => $cdata['id'],
            'ip_addr' => $Addresses->transform_address($cdata['ip_addr'], 'decimal'),
            'subnetId' => $cdata['subnetId'],
            'hostname' => $cdata['hostname'],
            'description' => $cdata['description'],
            'mac' => $cdata['mac'],
            'owner' => $cdata['owner'],
            'switch' => $cdata['switch'],
            'state' => $cdata['state'],
            'note' => $cdata['note'],
            'port' => $cdata['port'],
            'location' => $cdata['location'],
            'is_gateway' => $cdata['is_gateway'],
        ];

        // add custom fields
        if (is_array($custom_fields)) {
            foreach ($custom_fields as $myField) {
                if (isset($cdata[$myField['name']])) {
                    $values[$myField['name']] = $cdata[$myField['name']];
                }
            }
        }

        // update
        $cdata['result'] = $Admin->object_modify('ipaddresses', $cdata['action'], 'id', $values);

        if ($cdata['result']) {
            $trc = $colors[$cdata['action']];
            $msg = 'IP Address '.$cdata['action'].' successful.';
        } else {
            $trc = 'danger';
            $msg = 'IP Address '.$cdata['action'].' failed.';
        }

        $rows .= "<tr class='".$trc."'><td><i class='fa ".$icons[$action]."' rel='tooltip' data-placement='bottom' title='"._($msg)."'></i></td>";
        foreach ($expfields as $cfield) {
            $rows .= '<td>'.$cdata[$cfield].'</td>';
        }
        $rows .= '<td>'._($msg).'</td></tr>';
    }
}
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
