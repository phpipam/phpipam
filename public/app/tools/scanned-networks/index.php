<?php

/**
 * List of scanned networks
 */

// verify that user is logged in
$User->check_user_session();

// fetch all agents
$agents = $Subnets->fetch_scanning_agents();

// title
print '<h4>'._('Scanned subnets summary').'</h4>';
print '<hr>';

// none
if ($agents === false) {
    $Result->warn('info', _('No agents available'));
}
// print
else {
    // table
    print "<table class='table sortable sorted table-striped table-condensed table-top' data-cookie-id-table='scanned'>";

    print '<thead>';
    print '<tr>';
    print '    <th data-field="subnet" data-sortable="true">'._('Subnet').'</th>';
    print '    <th data-field="description" data-sortable="true">'._('Description').'</th>';
    print '    <th data-field="section" data-sortable="true">'._('Section').'</th>';
    print '    <th data-field="agent" data-sortable="true">'._('Scan agent').'</th>';
    print '    <th data-field="pingSubnet" data-sortable="true">'._('Hosts check').'</th>';
    print '    <th data-field="discoverSubnet" data-sortable="true">'._('Discover').'</th>';
    print '    <th data-field="resolveDNS" data-sortable="true">'._('Resolve DNS names').'</th>';
    print '    <th data-field="actions" data-switchable="false"></th>';
    print '</tr>';
    print '</thead>';

    // rows carry their scan agent in a column instead of a full-width caption row, which
    // bootstrap-table would parse as an ordinary record and sorting would scatter
    $notice = [];

    print '<tbody>';
    foreach ($agents as $a) {
        // fetch all scanned subnets
        $subnets = $Subnets->fetch_scanned_subnets($a->id);

        // count
        $cnt = 0;

        // loop
        if ($subnets !== false) {
            foreach ($subnets as $subnet) {
                // fetch section
                $section = $Sections->fetch_section(null, $subnet->sectionId);
                // set hosts check
                $status_check = $subnet->pingSubnet == 1 ? "<i class='fa fa-check'></i>" : '';
                // set discovery
                $discovery = $subnet->discoverSubnet == 1 ? "<i class='fa fa-check'></i>" : '';
                // set dns
                $dns = $subnet->resolveDNS == 1 ? "<i class='fa fa-check'></i>" : '';

                // check permission
                $permission = $Subnets->check_permission($User->user, $subnet->id);

                // permission
                if ($permission > 0) {
                    $cnt++;
                    // print
                    print '<tr>';
                    print "    <td><a href='".create_link('subnets', $section->id, $subnet->id)."'>".$Subnets->transform_to_dotted($subnet->subnet)."/$subnet->mask</a></td>";
                    print "    <td>$subnet->description</td>";
                    print "    <td>$section->name ($section->description)</td>";
                    print "    <td>$a->name</td>";
                    print "    <td>$status_check</td>";
                    print "    <td>$discovery</td>";
                    print "    <td>$dns</td>";

                    print "    <td class='actions' style='padding:0px;'>";
                    print "    <div class='btn-group'>";
                    print "        <button class='btn btn-xs btn-default editSubnet'     data-action='edit'   data-subnetid='".$subnet->id."'  data-sectionid='".$section->id."'><i class='fa fa-gray fa-pencil'></i></button>";
                    print "        <button class='btn btn-xs btn-default editSubnet'     data-action='delete' data-subnetid='".$subnet->id."'  data-sectionid='".$section->id."'><i class='fa fa-gray fa-times'></i></button>";
                    print '    </div>';
                    print '    </td>';
                    print '</tr>';
                }
            }

            // none available
            if ($cnt === 0) {
                $notice[] = $Result->warn('info', _('No subnets available for scan agent').' '.$a->name, false, true);
            }
        } else {
            $notice[] = $Result->warn('info', _('No subnets for scan agent').' '.$a->name, false, true);
        }
    }

    print '</tbody>';
    print '</table>';

    foreach ($notice as $n) {
        print $n;
    }
}
