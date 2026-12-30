<?php

/*
 * Script to display search results
 **********************************/

// verify that user is logged in
$User->check_user_session();

// get all custom fields
$custom_customers_fields = $GET->customers == 'on' ? $Tools->fetch_custom_fields('customers') : [];
$hidden_customers_fields = is_array(@$hidden_fields['customers']) ? $hidden_fields['customers'] : [];

// search cusotmers
$result_customers = $Tools->search_customers($searchTerm, $custom_customers_fields);
?>

<br>
<h4><?php print _('Search results (Customers)'); ?>:</h4>
<hr>

<table class="searchTable table sorted table-striped table-top sortable" data-cookie-id-table="search_customers">

<!-- headers -->
<thead>
<tr>
    <th data-field="title" data-sortable="true"><?php print _('Title'); ?></th>
    <th data-field="address" data-sortable="true"><?php print _('Address'); ?></th>
    <th data-field="contact" data-sortable="true"><?php print _('Contact'); ?></th>
    <?php
    if (is_array(@$custom_customers_fields)) {
        foreach ($custom_customers_fields as $field) {
            if (! in_array($field['name'], $hidden_customers_fields)) {
                $cf_token = 'cf_'.escape_input(preg_replace('/[^A-Za-z0-9_]/', '_', $field['name']));
                print "<th data-field='$cf_token' data-sortable='true' class='hidden-sm hidden-xs hidden-md'>".$Tools->print_custom_field_name($field['name']).'</th>';
            }
        }
    }
?>
    <th data-field="actions" data-sortable="false" data-switchable="false" class="actions"></th>
</tr>
</thead>
<tbody>

<?php

// result
if (is_array($result_customers)) {
    foreach ($result_customers as $customer) {
        // print details
        print '<tr>'."\n";
        print "    <td><strong><a class='btn btn-sm btn-default' href='".create_link($GET->page, 'customers', unescape_input($customer->title))."'>$customer->title</a></strong></td>";
        print "    <td>$customer->address, $customer->postcode $customer->city, $customer->state</td>";
        // contact
        if (! is_blank($customer->contact_person)) {
            print " <td><a href='mailto:$customer->contact_mail'>$customer->contact_person</a> ($customer->contact_phone)</td>";
        } else {
            print " <td><span class='muted'>/</span></td>";
        }
        // custom
        if (is_array(@$custom_customers_fields)) {
            foreach ($custom_customers_fields as $field) {
                if (! in_array($field['name'], $hidden_customers_fields)) {
                    // create html links
                    $customer->{$field['name']} = $User->create_links($customer->{$field['name']}, $field['type']);

                    print "<td class='hidden-sm hidden-xs hidden-md'>";
                    $Tools->print_custom_field($field['type'], $customer->{$field['name']});
                    print '</td>';
                }
            }
        }

        // actions
        print "<td class='actions'>";
        $links = [];
        if ($User->get_module_permissions('customers') >= User::ACCESS_R) {
            $links[] = ['type' => 'header', 'text' => _('Show')];
            $links[] = ['type' => 'link', 'text' => _('Show customer'), 'href' => create_link($GET->page, 'customers', unescape_input($customer->title)), 'icon' => 'eye', 'visible' => 'dropdown'];
            $links[] = ['type' => 'divider'];
        }
        if ($User->get_module_permissions('customers') >= User::ACCESS_RW) {
            $links[] = ['type' => 'header', 'text' => _('Manage')];
            $links[] = ['type' => 'link', 'text' => _('Edit customer'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/customers/edit.php' data-class='700' data-action='edit' data-id='$customer->id'", 'icon' => 'pencil'];
        }
        if ($User->get_module_permissions('customers') >= User::ACCESS_RWA) {
            $links[] = ['type' => 'link', 'text' => _('Delete customer'), 'href' => '', 'class' => 'open_popup', 'dataparams' => " data-script='app/admin/customers/edit.php' data-class='700' data-action='delete' data-id='$customer->id'", 'icon' => 'times'];
        }
        // print links
        print $User->print_actions($User->user->compress_actions, $links);
        print '</td>';

        print '</tr>';
    }
}
?>
</tbody>
</table>

<?php
// no customers
if (count($result_customers) == 0) {
    $Result->warn('info', _('No results'));
}
