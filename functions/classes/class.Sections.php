<?php

/**
 *  phpIPAM Section class
 */
class Sections extends Common_functions
{
    /**
     * (array of objects) to store sections, section ID is array index
     *
     * @var array
     */
    public $sections;

    /**
     * id of last insert
     *
     * (default value: null)
     *
     * @var int
     */
    public $lastInsertId;

    /**
     * (object) for User profile
     *
     * (default value: null)
     *
     * @var mixed
     */
    protected $user;

    /**
     * __construct function.
     */
    public function __construct(Database_PDO $database)
    {
        // Save database object
        $this->Database = $database;
        // initialize Result
        $this->Result = new Result;
        // Log object
        $this->Log = new Logging($this->Database);
    }

    /**
     *  @update section methods
     *  --------------------------------
     */

    /**
     * Modify section
     *
     * @param  mixed  $action
     * @param  mixed  $values
     * @return bool
     */
    public function modify_section($action, $values)
    {
        // strip tags
        $values = $this->strip_input_tags($values);
        // execute based on action
        if ($action == 'add') {
            return $this->section_add($values);
        }

        if ($action == 'edit') {
            return $this->section_edit($values);
        }

        if ($action == 'delete') {
            return $this->section_delete($values);
        }

        if ($action == 'reorder') {
            return $this->section_reorder($values);
        }

        return $this->Result->show('danger', _('Invalid action'), true);
    }

    /**
     * Creates new section
     *
     * @param  mixed  $values
     * @return bool
     */
    private function section_add($values)
    {
        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);

        // unset id
        unset($values['id']);

        // execute
        try {
            $this->Database->insertObject('sections', $values);
        } catch (Exception $exception) {
            $this->Result->show('danger', _('Error: ').$exception->getMessage(), false);
            // write log and changelog
            $this->Log->write(_('Sections create'), _('Failed to create new section').'.<hr>'.$exception->getMessage().'<hr>'.$this->array_to_log($this->reformat_empty_array_fields($values, 'NULL')), 2);

            return false;
        }

        // save id
        $this->lastInsertId = $this->Database->lastInsertId();

        // a new section changes the section list and every derived verdict
        $this->cache_reset();
        // ok
        $values['id'] = $this->lastInsertId;
        $this->Log->write(_('Sections create'), _('New section created').'.<hr>'.$this->array_to_log($this->reformat_empty_array_fields($values, 'NULL')), 0);
        // write changelog
        $this->Log->write_changelog('section', 'add', 'success', [], $values);

        return true;
    }

    /**
     * Edit existing section
     *
     * @param  mixed  $values
     * @return bool
     */
    private function section_edit($values)
    {
        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);

        // save old values
        $old_section = $this->fetch_section('id', $values['id']);

        // execute
        try {
            $this->Database->updateObject('sections', $values, 'id');
        } catch (Exception $exception) {
            $this->Result->show('danger', _('Error: ').$exception->getMessage(), false);
            $this->Log->write(_('Section').' '.$old_section->name.' '._('edit'), _('Failed to edit section').' '.$old_section->name.'.<hr>'.$exception->getMessage().'<hr>'.$this->array_to_log($this->reformat_empty_array_fields($values, 'NULL')), 2);

            return false;
        }

        // drop the cached rows before the changelog below reads them
        $this->cache_reset();

        // write changelog
        $this->Log->write_changelog('section', 'edit', 'success', $old_section, $values);
        // ok
        $this->Log->write(_('Section').' '.$old_section->name.' '._('edit'), _('Section').' '.$old_section->name.' '._('edited').'.<hr>'.$this->array_to_log($this->reformat_empty_array_fields($values, 'NULL')), 0);

        return true;
    }

    /**
     * Delete section, subsections, subnets and ip addresses
     *
     * @param  mixed  $values
     * @return bool
     */
    private function section_delete($values)
    {
        // subnets class
        $Subnets = new Subnets($this->Database);

        // save old values
        $old_section = $this->fetch_section('id', $values['id']);

        // check for subsections and store all ids
        $all_ids = $this->get_all_section_and_subsection_ids($values['id']);       // array of section + all subsections

        // truncate and delete all subnets in all sections, than delete sections
        foreach ($all_ids as $id) {
            $section_subnets = $Subnets->fetch_section_subnets($id);
            if (is_array($section_subnets) && $section_subnets != []) {
                foreach ($section_subnets as $ss) {
                    // delete subnet
                    $Subnets->modify_subnet('delete', ['id' => $ss->id]);
                }
            }

            // delete all sections
            try {
                $this->Database->deleteRow('sections', 'id', $id);
            } catch (Exception $e) {
                $this->Log->write(_('Section').' '.$old_section->name.' '._('delete'), _('Failed to delete section').' '.$old_section->name.'.<hr>'.$e->getMessage().'<hr>'.$this->array_to_log($this->reformat_empty_array_fields($values, 'NULL')), 2);
                $this->Result->show('danger', _('Error: ').$e->getMessage(), false);

                // the earlier sections and all their subnets are already gone
                $this->cache_reset();

                return false;
            }
        }

        // the section list and everything derived from it is gone
        $this->cache_reset();

        // write changelog
        $this->Log->write_changelog('section', 'delete', 'success', $old_section, []);
        // log
        $this->Log->write(_('Section').' '.$old_section->name.' '._('delete'), _('Section').' '.$old_section->name.' '._('deleted').'.<hr>'.$this->array_to_log($this->reformat_empty_array_fields((array) $old_section)), 0);

        return true;
    }

    /**
     * Updates section order
     *
     * @param  mixed  $order
     * @return bool
     */
    private function section_reorder($order)
    {
        // update each section
        foreach ($order as $key => $o) {
            // execute
            try {
                $this->Database->updateObject('sections', ['order' => $o, 'id' => $key], 'id');
            } catch (Exception $e) {
                $this->Result->show('danger', _('Error: ').$e->getMessage(), false);

                return false;
            }
        }

        // every cached section list is now in the wrong order
        $this->cache_reset();

        return true;
    }

    /**
     *  @fetch section methods
     *  --------------------------------
     */

    /**
     * fetches all available sections
     *
     * @param  string  $order_by  (default: "order")
     * @param  bool  $sort_asc  (default: true)
     * @return array|bool
     */
    public function fetch_all_sections($order_by = 'order', $sort_asc = true)
    {
        return $this->fetch_all_objects('sections', $order_by, $sort_asc);
    }

    /**
     * Alias for fetch_all_sections
     *
     * @param  string  $order_by  (default: "order")
     * @param  bool  $sort_asc  (default: true)
     * @return array|bool
     */
    public function fetch_sections($order_by = 'order', $sort_asc = true)
    {
        return $this->fetch_all_objects('sections', $order_by, $sort_asc);
    }

    /**
     * fetches section by specified method
     *
     * @param  string  $method
     * @param  mixed  $value
     * @return object|bool
     */
    public function fetch_section($method, $value)
    {
        if (is_null($method)) {
            $method = 'id';
        }

        return $this->fetch_object('sections', $method, $value);
    }

    /**
     * Fetch subsections for specified sectionid
     *
     * @param  mixed  $sectionId
     * @return array|false
     */
    public function fetch_subsections($sectionId)
    {
        $subsections = [];

        try {
            $subsections = $this->Database->getObjectsQuery('sections', 'SELECT * FROM `sections` where `masterSection` = ?;', [$sectionId]);
        } catch (Exception $exception) {
            $this->Result->show('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return is_array($subsections) ? $subsections : [];
    }

    /**
     * Fetches ids of section and possible subsections for deletion
     *
     * @param  int  $id
     * @return array
     */
    private function get_all_section_and_subsection_ids($id)
    {
        $subsections_ids = [];

        // check for subsections and store all ids
        $subsections = $this->fetch_subsections($id);
        if (is_array($subsections)) {
            foreach ($subsections as $ss) {
                $subsections_ids[] = $ss->id;
            }
        }

        // array of section + all subsections
        return array_filter(array_merge($subsections_ids, [$id]));
    }

    /**
     * Fetches all vlans in section
     *
     * @param  mixed  $sectionId
     * @return array|bool
     */
    public function fetch_section_vlans($sectionId)
    {
        // set query
        $query = 'select distinct(`v`.`vlanId`),`v`.`name`,`v`.`number`,`v`.`domainId`, `v`.`description` from `subnets` as `s`,`vlans` as `v` where `s`.`sectionId` = ? and `s`.`vlanId`=`v`.`vlanId` order by `v`.`number` asc;';
        // fetch
        try {
            $vlans = $this->Database->getObjectsQuery('subnets', $query, [$sectionId]);
        } catch (Exception $exception) {
            $this->Result->show('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($vlans) > 0 ? $vlans : false;
    }

    /**
     * Fetches all vrfs in section
     *
     * @param  mixed  $sectionId
     * @return array|bool
     */
    public function fetch_section_vrfs($sectionId)
    {
        // set query
        $query = 'select distinct(`v`.`vrfId`),`v`.`name`,`v`.`description` from `subnets` as `s`,`vrf` as `v` where `s`.`sectionId` = ? and `s`.`vrfId`=`v`.`vrfId` order by `v`.`name` asc;';
        // fetch
        try {
            $vrfs = $this->Database->getObjectsQuery('subnets', $query, [$sectionId]);
        } catch (Exception $exception) {
            $this->Result->show('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($vrfs) > 0 ? $vrfs : false;
    }

    /**
     * Fetches section domains
     *
     * @param  mixed  $sectionId
     * @return array
     */
    public function fetch_section_domains($sectionId)
    {
        // first fetch all domains
        $Admin = new Admin($this->Database, false);
        $domains = $Admin->fetch_all_objects('vlanDomains', 'name');
        // loop and check
        $permitted = [];
        foreach ($domains as $d) {
            // default
            if ($d->id == 1) {
                $permitted[] = $d->id;
            } else {
                // array
                if (in_array($sectionId, explode(';', (string) $d->permissions))) {
                    $permitted[] = $d->id;
                }
            }
        }

        // return permitted
        return $permitted;
    }

    /**
     * Fetches nameserver sets to belong to section
     *
     * @param  mixed  $sectionId
     * @return array|bool
     */
    public function fetch_section_nameserver_sets($sectionId)
    {
        // first fetch all nameserver sets
        $Admin = new Admin($this->Database, false);
        $nameservers = $Admin->fetch_all_objects('nameservers', 'name');
        // loop and check
        if ($nameservers !== false) {
            $permitted = [];
            foreach ($nameservers as $n) {
                // default
                if ($n->id == 1) {
                    $permitted[] = $n->id;
                } else {
                    // array
                    if (in_array($sectionId, explode(';', (string) $n->permissions))) {
                        $permitted[] = $n->id;
                    }
                }
            }

            // return permitted
            return $permitted;
        }

        return false;
    }

    /**
     *  @permission section methods
     *  --------------------------------
     */

    /**
     * Checks section permissions and returns group privilege for each section
     *
     * @param  mixed  $permissions
     * @return array
     */
    public function parse_section_permissions($permissions)
    {
        $out = [];

        // save to array
        $permissions = db_json_decode($permissions, true);
        // start Tools object
        $Tools = new Tools($this->Database);
        if (is_array($permissions)) {
            foreach ($permissions as $key => $p) {
                $group = $Tools->fetch_object('userGroups', 'g_id', $key);
                if (is_object($group)) {
                    $out[$group->g_id] = $p;
                }
            }
        }

        // return array of groups
        return $out;
    }

    /**
     * returns permission level for specified section
     *
     *  3 = read/write/admin
     *  2 = read/write
     *  1 = read
     *  0 = no access
     *
     * @param  stdClass  $user
     * @param  int  $sectionid
     * @return int
     */
    public function check_permission($user, $sectionid)
    {
        // decode groups user belongs to
        $groups = db_json_decode($user->groups, true);

        // admins always has permission rwa
        if ($user->role == 'Administrator') {
            return 3;
        }

        // fetch section details and check permissions
        $section = $this->fetch_section('id', $sectionid);
        $sectionP = db_json_decode($section->permissions, true);
        // default permission is no access
        $out = 0;
        // for each group check permissions, save highest to $out
        if (is_array($sectionP)) {
            foreach ($sectionP as $sk => $sp) {
                // check each group if user is in it and if so check for permissions for that group
                if (is_array($groups)) {
                    foreach ($groups as $uk => $up) {
                        if ($uk == $sk) {
                            if ($sp > $out) {
                                $out = $sp;
                            }
                        }
                    }
                }
            }
        }

        // return permission level
        return $out;
    }

    /**
     * This function returns permissions of group_id for each section
     *
     * @param  int  $gid  //id of group to verify permissions
     * @param  bool  $name  (default: true)    //should index be name or id?
     * @return array
     */
    public function get_group_section_permissions($gid, $name = true)
    {
        // fetch all sections
        $sections = $this->fetch_all_sections();

        // init result
        $out = [];

        // loop through sections and check if group_id in permissions
        if ($sections !== false) {
            foreach ($sections as $section) {
                $p = db_json_decode($section->permissions, true);
                $p = is_array($p) ? $p : [];
                if (count($p) > 0) {
                    if ($name) {
                        if (array_key_exists($gid, $p)) {
                            $out[$section->name] = $p[$gid];
                        }
                    } else {
                        if (array_key_exists($gid, $p)) {
                            $out[$section->id] = $p[$gid];
                        }
                    }
                } else {
                    // no permissions
                    $out[$section->name] = 0;
                }
            }
        }

        // return
        return $out;
    }

    /*
     *  @Section Subnet menu & table functions
     *  --------------------------------
     */

    /**
     * Output subnet bootstrap-table html, JSON populated.
     *
     * @param  User  $User
     * @param  int  $sectionId
     * @param  bool  $showSupernetOnly  (default: false)
     * @return string
     */
    public function print_section_subnets_table($User, $sectionId, $showSupernetOnly = false)
    {
        $html = [];

        // create csrf token
        $csrf_ffss = $User->Crypto->csrf_session_token();

        // set custom fields
        $Tools = new Tools($this->Database);
        $custom = $Tools->fetch_custom_fields('subnets');

        // set hidden fields
        $hidden_fields = db_json_decode($User->settings->hiddenCustomFields, true) ?: ['subnets' => null];
        $hidden_fields = is_array($hidden_fields['subnets']) ? $hidden_fields['subnets'] : [];

        // check permission
        $permission = $this->check_permission($User->user, $sectionId);

        $showSupernetOnly = $showSupernetOnly ? '1' : '0';

        // permitted
        if ($permission != 0) {
            // add
            if ($permission > 1) {
                $html[] = "<div class='btn-group'>";
                $html[] = '<button class="btn btn-sm btn-default btn-success editSubnet" data-action="add" data-sectionid="'.$sectionId.'" data-subnetId="" rel="tooltip" data-placement="left" title="'._('Add new subnet to section').'"><i class="fa fa-plus"></i> '._('Add subnet').'</button>';
                $html[] = "<button class='btn btn-sm btn-default btn-success open_popup' data-script='app/admin/subnets/find_free_section_subnets.php' data-csrf_cookie='$csrf_ffss' data-class='700' rel='tooltip' data-container='body'  data-placement='top' title='"._('Search for free subnets in section ')."'  data-sectionId='$sectionId'><i class='fa fa-sm fa-search'></i> "._('Find subnet').'</button>';
                $html[] = '</div>';
            }

            $html[] = '<table id="manageSubnets" class="table sorted-new table-striped table-condensed table-top table-no-bordered" data-pagination="true" data-cookie-id-table="sectionSubnets"  data-side-pagination="server" data-search="true" data-toggle="table" data-url="app/json/section/subnets.php?sectionId='.$sectionId.'&showSupernetOnly='.$showSupernetOnly.'">';
            $html[] = '<thead><tr>';

            $html[] = '<th data-field="subnet">'._('Subnet').'</th>';
            $html[] = '<th data-field="description">'._('Description').'</th>';
            if ($User->get_module_permissions('vlan') >= User::ACCESS_R) {
                $html[] = '<th data-field="vlan">'._('VLAN').'</th>';
            }

            if ($User->settings->enableVRF == 1 && $User->get_module_permissions('vrf') >= User::ACCESS_R) {
                $html[] = '<th data-field="vrf">'._('VRF').'</th>';
            }

            $html[] = '<th data-field="masterSubnet">'._('Master Subnet').'</th>';
            if ($User->get_module_permissions('devices') >= User::ACCESS_R) {
                $html[] = '<th data-field="device">'._('Device').'</th>';
            }

            if ($User->settings->enableCustomers == 1 && $User->get_module_permissions('customers') >= User::ACCESS_R) {
                $html[] = '<th data-field="customer" class="hidden-xs hidden-sm">'._('Customer').'</th>';
            }

            if (is_array($custom)) {
                foreach ($custom as $field) {
                    if (! in_array($field['name'], $hidden_fields)) {
                        $html[] = '<th data-field="'.urlencode((string) $field['name']).'" class="hidden-xs hidden-sm">'.$Tools->print_custom_field_name($field['name']).'</th>';
                    }
                }
            }

            $html[] = '<th data-field="buttons" class="actions" data-width="140"></th>';
            $html[] = '</tr></thead></table>';

            if ($showSupernetOnly === '1') {
                $html[] = "<div class='alert alert-info'><i class='fa fa-info'></i> "._('Only master subnets are shown').'</div>';
            }
        } else {
            $html[] = "<div class='alert alert-danger'>"._('You do not have permission to access this network').'!</div>';
        }

        return implode("\n", $html);
    }
}
