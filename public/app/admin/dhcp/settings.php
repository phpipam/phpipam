<?php

/**
 * Script to edit / add / delete groups
 *************************************************/

// verify that user is logged in
$User->check_user_session();
// perm check
$User->check_module_permissions('dhcp', User::ACCESS_R, true, false);
?>

<br>
<h4><?php print _('DHCP settings'); ?></h4><hr>

<?php
// the DHCP blob is a __no_html_escape__ column (db/SCHEMA.sql), so its keys and values were never escaped by the database layer
foreach ($dhcp_db as $k => $s) {
    if (is_array($s)) {
        print escape_input($k).'<br>';
        foreach ($s as $k2 => $s2) {
            print '&nbsp;&nbsp; '.escape_input($k2).': '.escape_input($s2).'<br>';
        }
    } else {
        print escape_input($k).': '.escape_input($s).'<br>';
    }
}
