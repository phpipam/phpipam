<?php

/**
 * Script to display temporary shares
 */

// verify that user is logged in
$User->check_user_session();

$csrf = $User->Crypto->csrf_session_token();

// fetch all shares
$temp_shares = db_json_decode($User->settings->tempAccess);
?>

<h4><?php print _('List of temporary shared objects'); ?></h4>
<hr>

<?php
// module disabled
if ($User->settings->tempShare != 1) {
    $Result->warn('warning alert-absolute', _('Temporary sharing disabled'));
}
// none
elseif (! is_object($temp_shares)) {
    $Result->warn('info alert-absolute', _('No temporary shares available'));
} else {
    ?>
<table class="table sortable sorted table-striped table-hover table-top" data-cookie-id-table="shares">

<thead>
<tr>
    <th data-field="type" data-sortable="true"><?php print _('Share type'); ?></th>
    <th data-field="details" data-sortable="true"><?php print _('Details'); ?></th>
    <th data-field="code" data-sortable="true"><?php print _('Code'); ?></th>
    <th data-field="validity" data-sortable="true"><?php print _('Valid until'); ?></th>
    <th data-field="created_by" data-sortable="true"><?php print _('Created by'); ?></th>
    <th data-field="access_log" data-sortable="true"><?php print _('Access log'); ?></th>
    <th data-field="actions" data-switchable="false"></th>
</tr>
</thead>

<tbody>
    <?php
    $cnt = 0;
    // loop
    foreach ($temp_shares as $s) {
        if (! in_array($s->type, ['subnets', 'ipaddresses'])) {
            continue;
        }

        $object = $Tools->fetch_object($s->type, 'id', $s->id);
        if (! is_object($object)) {
            continue;
        }

        $user = $Tools->fetch_object('users', 'id', $s->userId);
        if (! is_object($user)) {
            continue;
        }

        $s->type_text = $s->type == 'subnets' ? 'Subnet' : 'IP address';
        $s->permissionId = $s->type === 'subnets' ? $object->id : $object->subnetId;

        if ($Subnets->check_permission($User->user, $s->permissionId) >= User::ACCESS_R) {
            $cnt++;
            // set details
            unset($tmp);
            if ($s->type == 'subnets') {
                $tmp[] = _('Share type: subnet').'<hr>'."<a href='".create_link('subnets', $object->sectionId, $object->id)."'>".$Subnets->transform_to_dotted($object->subnet)."/$object->mask</a>";
                $tmp[] = $object->description;
            } else {
                $tmp[] = _('Share type: IP address').'<hr>'.$Subnets->transform_to_dotted($object->ip_addr);
                $tmp[] = $object->description;
            }
            $s->details = implode('<br>', $tmp);

            // validity
            $class = time() > $s->validity ? 'alert-danger' : 'alert-success';

            // access logs
            $logText = [];
            $logs = $Tools->fetch_multiple_objects('logs', 'details', $s->code, 'date', false);
            if (is_array($logs)) {
                foreach ($logs as $l) {
                    $logText[] = $l->date." <span class='text-muted'>(IP $l->ipaddr)</span>";
                }
            }
            if ($logText === []) {
                $logText[] = "<span class='text-muted'>"._('No access').'</span>';
            }
            $logText = implode('<br>', $logText);

            print "<tr class='text-top'>";
            print "    <td>$s->type_text</td>";
            print "    <td>$s->details</td>";
            print "    <td><a href='".$Tools->createURL().BASE.'temp_share/'.escape_input($s->code)."/'>".escape_input($s->code).'</a></td>';
            print "    <td class='$class'>".date('Y-m-d H:i:s', $s->validity).'</td>';
            print "    <td>$user->real_name ($user->username)</td>";
            print "    <td>$logText</td>";
            // remove
            print "    <td class='actions'>";
            print "    <div class='btn-group'>";
            print "        <button class='btn btn-xs btn-default removeSharedTemp' data-csrf='$csrf' data-code='".escape_input($s->code)."' ><i class='fa fa-times'></i></button>";
            print '    </div>';
            print '</td>';

            print '</tr>';
        }
    }
    $notice = [];
    if ($cnt === 0) {
        $notice[] = $Result->warn('info', _('No temporary shares available'), false, true);
    }

    ?>
</tbody>
</table>
<?php
    foreach ($notice as $n) {
        print $n;
    }
} ?>