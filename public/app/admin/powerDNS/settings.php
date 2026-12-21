<?php

/**
 * Script to edit / add / delete groups
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// perm check : this page renders the backend password, so require the same tier as settings-save.php
$User->check_module_permissions('pdns', User::ACCESS_RWA, true, false);

// create csrf token
$csrf = $User->Crypto->csrf_session_token();

// if hostname is array implode to ; separated values
// the powerDNS blob is a __no_html_escape__ column (db/SCHEMA.sql), so none of these values were escaped by the database layer.
if (is_array($pdns->host)) {
    $pdns->host = implode(';', $pdns->host);
}
?>

<script>
$(document).ready(function() {
    /* bootstrap switch */
    var switch_options = {
        onColor: 'default',
        offColor: 'default',
        size: "mini"
    };
    $(".input-switch").bootstrapSwitch(switch_options);
});
</script>


<!-- database settings -->
<form name="pdns" id="pdns-settings">
<table id="settings" class="table table-hover table-condensed table-auto">

<!-- site settings -->
<tr class="settings-title">
    <th colspan="3"><h4><?php print _('Database settings'); ?></h4></th>
</tr>

<!-- host -->
<tr>
    <td><?php print _('Host'); ?></th>
    <td style="width:300px;">
        <input type="text" class="form-control input-sm" name="host" value="<?php print escape_input($pdns->host); ?>">
        <input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">
    </td>
</tr>
<!-- db -->
<tr>
    <td><?php print _('Database'); ?></th>
    <td>
        <input type="text" class="form-control input-sm" name="name" value="<?php print escape_input($pdns->name); ?>">
    </td>
</tr>
<!-- user -->
<tr>
    <td><?php print _('Username'); ?></th>
    <td>
        <input type="text" class="form-control input-sm" name="username" value="<?php print escape_input($pdns->username); ?>">
    </td>
</tr>
<!-- pass -->
<tr>
    <td><?php print _('Password'); ?></th>
    <td>
        <input type="password" class="form-control input-sm" name="password" value="<?php print escape_input($pdns->password); ?>">
    </td>
</tr>
<!-- port -->
<tr>
    <td><?php print _('Port'); ?></th>
    <td>
        <input type="text" class="form-control input-sm" name="port" value="<?php print escape_input($pdns->port); ?>">
    </td>
</tr>
<!-- autoserial -->
<tr>
    <td><?php print _('Autoserial'); ?></th>
    <td>
        <input type="checkbox" class="input-switch" value="Yes" name="autoserial" <?php if (@$pdns->autoserial == 'Yes') {
            print 'checked';
        } ?>>
        <div class="text-muted" style="margin-top:4px;"><?php print _('Enable legacy PowerDNS autoserial (sets SOA serial to 0; removed in PowerDNS 4.2+). Disable to let phpIPAM automatically update SOA serials in YYYYMMDDnn format.'); ?></div>
    </td>
</tr>
<!-- submit -->
<tr>
    <td></td>
    <td style="text-align: right">
        <input type="submit" class="btn btn-default btn-sm submit_popup" data-script="app/admin/powerDNS/settings-save.php" data-result_div="settingsEdit" data-form='pdns-settings' value="<?php print _('Save'); ?>">
    </td>
</tr>

</table>
</form>


<!-- save holder -->
<div id="settingsEdit"></div>

<!-- check -->
<div class="check" style="height:60px;width:auto;position:absolute;">
    <hr>
    <?php
    // multiple databases
    if (strpos((string) $pdns->host, ';') !== false) {
        // multiple ?
        if (isset($PowerDNS->db_check_error)) {
            foreach ($PowerDNS->db_check_error as $err) {
                // the error carries the host name straight from the powerDNS blob
                $Result->warn('warning', escape_input($err));
            }
            // none
            if ($PowerDNS->active_db === false) {
                $Result->warn('danger', 'All database connections failed');
            }
            // print active
            else {
                // set to array
                $active_db = explode(';', (string) $PowerDNS->db_settings->host);
                // print
                $Result->warn('success ', 'Database connection ok'.'. '._('Active database').': '.escape_input($active_db[$PowerDNS->active_db] ?? ''));
            }
        }
        // none selected
        elseif ($PowerDNS->active_db === false) {
            $Result->warn('danger', 'All database connections failed');
        }
        // else
        else {
            print "<div class='clearfix'></div>";
            $Result->warn('success ', 'All database connections ok');
        }
    } else {
        // connection to selected database
        if ($test == false) {
            $Result->warn('danger ', 'Failed to connect to database:<hr> '.$PowerDNS->error);
        } else {
            $Result->warn('success ', 'Database connection ok'.'.');
        }
    }

?>
</div>