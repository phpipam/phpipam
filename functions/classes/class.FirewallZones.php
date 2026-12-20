<?php

/**
 *  phpIPAM firewall zone management class
 */
class FirewallZones extends Common_functions
{
    /**
     * Private Addresses object
     *
     * @var Addresses
     */
    private $Addresses;

    /**
     * private Subnets object
     *
     * @var Subnets
     */
    private $Subnets;

    /**
     * connection error string
     *
     * (default value: false)
     *
     * @var bool
     */
    public $error = false;

    /**
     * number of results
     *
     * @var int
     */
    public $limit;

    /**
     * orderby
     *
     * @var mixed
     */
    public $orderby;

    /**
     * orderdir
     *
     * @var mixed
     */
    public $orderdir;

    /**
     * firewallZoneSettings
     *
     * @var mixed
     */
    public $firewallZoneSettings;

    /**
     * __construct function.
     */
    public function __construct(Database_PDO $Database)
    {
        // initialize Result
        $this->Result = new Result;
        // initialize object
        $this->Database = $Database;
        // Log object
        $this->Log = new Logging($this->Database);
        // get settings
        $this->get_settings();
        // subnet object
        $this->Subnets = new Subnets($this->Database);
    }

    /**
     * convert zone name from decimal to hex (only for display reasons)
     *
     * @param  mixed  $zone
     * @return string
     */
    public function zone2hex($zone)
    {
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);
        if ($firewallZoneSettings['padding'] == 'on') {
            return str_pad(dechex($zone), $firewallZoneSettings['zoneLength'], '0', STR_PAD_LEFT);
        }

        return dechex($zone);
    }

    /**
     * Generate unique zone names by generator type
     *
     * @param  mixed  $values
     * @return void
     */
    public function generate_zone_name($values = null)
    {
        // get settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);
        // execute based on action
        if ($firewallZoneSettings['zoneGenerator'] == 0 || $firewallZoneSettings['zoneGenerator'] == 1) {
            return $this->generate_numeric_zone_name($firewallZoneSettings['zoneLength'], $firewallZoneSettings['zoneGenerator']);
        }

        if ($firewallZoneSettings['zoneGenerator'] == 2) {
            return $this->validate_text_zone_name($values);
        }

        return $this->Result->die('danger', _('Invalid generator ID'));
    }

    /**
     * Create decimal zone name
     *
     * @param  mixed  $zoneLength
     * @param  mixed  $zoneGenerator
     * @return string|false
     */
    private function generate_numeric_zone_name($zoneLength, $zoneGenerator)
    {

        // execute
        try {
            $maxZone = $this->Database->getObjectsQuery('firewallZones', 'SELECT MAX(CAST(zone as UNSIGNED)) as zone FROM firewallZones WHERE generator NOT LIKE 2;');
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        if ($maxZone[0]->zone) {
            // add 1 to the zone name
            $zoneName = ++$maxZone[0]->zone;
            if ($zoneGenerator == 0) {
                if (strlen($zoneName) > $zoneLength) {
                    return $this->Result->die('danger', _('Maximum zone name length reached! Consider to change your settings in order to generate larger zone names.'));
                }
            } elseif ($zoneGenerator == 1) {
                // the highest convertable integer value for dechex() is Subnets::MAX_DECIMAL_IPv4!
                if ($zoneName > Subnets::MAX_DECIMAL_IPv4) {
                    return $this->Result->die('danger', _('The maximum convertable value is reached. Consider to switch to decimal or text mode and change the zone name length value.'));
                }

                if (strlen(dechex($zoneName)) > $zoneLength) {
                    return $this->Result->die('danger', _('Maximum zone name length reached! Consider to change your settings in order to generate larger zone names.'));
                }
            }
        } else {
            // set the initial zone name to "1"
            $zoneName = 1;
        }

        // return the values
        return $zoneName > 0 ? $zoneName : false;
    }

    /**
     * validate text zone names
     *
     * @param  mixed  $values
     * @return void
     */
    private function validate_text_zone_name($values)
    {
        // get settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);

        if ($values[1]) {
            $query = 'SELECT zone FROM firewallZones WHERE zone = ? AND id NOT LIKE ?;';
            $params = $values;
        } else {
            $query = 'SELECT zone FROM firewallZones WHERE zone = ?;';
            $params = $values[0];
        }

        // execute
        try {
            $uniqueZone = $this->Database->getObjectsQuery('firewallZones', $query, $params);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        if (! empty($uniqueZone) && $uniqueZone[0]->zone && $firewallZoneSettings['strictMode'] == 'on') {
            $this->Result->warn('danger', _('Error: The zone name').' '.$uniqueZone[0]->zone.' '._('is not unique').'!');
        } else {
            // set the initial zone name to "1"
            $zoneName = $values[0];
        }

        // return the values
        return ! empty($zoneName) ? $zoneName : false;
    }

    /**
     * Fetches zone mappings from database
     *
     * @return void
     */
    public function get_zone_mappings()
    {
        // try to fetch all zone mappings
        try {
            $mappings = $this->Database->getObjectsQuery('firewallZoneMapping', 'SELECT
                        firewallZones.id AS id,
                        firewallZones.generator AS generator,
                        firewallZones.length AS length,
                        firewallZones.padding AS padding,
                        firewallZoneMapping.id AS mappingId,
                        firewallZones.zone AS zone,
                        firewallZones.indicator AS indicator,
                        firewallZoneMapping.alias AS alias,
                        firewallZones.description AS description,
                        firewallZoneMapping.deviceId AS deviceId,
                        devices.hostname AS deviceName,
                        devices.description AS deviceDescription,
                        firewallZoneMapping.interface AS interface
                        FROM firewallZoneMapping
                        RIGHT JOIN firewallZones ON zoneId = firewallZones.id
                        LEFT JOIN devices ON deviceId = devices.id
                        having  deviceId is not NULL order by firewallZones.id ASC;');
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // try to fetch all subnet and vlan informations for all zones
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT
                        firewallZoneSubnet.zoneId AS zoneId,
                        firewallZoneSubnet.subnetId AS subnetId,
                        subnets.sectionId AS sectionId,
                        subnets.subnet AS subnet,
                        subnets.mask AS subnetMask,
                        subnets.description AS subnetDescription,
                        subnets.isFolder AS subnetIsFolder,
                        vlans.vlanId AS vlanId,
                        vlans.domainId AS domainId,
                        vlans.number AS vlan,
                        vlans.name AS vlanName,
                        case when subnets.id is null then 1 else 0 end as staleBinding
                        FROM firewallZoneSubnet
                        LEFT JOIN subnets ON subnetId = subnets.id
                        LEFT JOIN vlans ON subnets.vlanId = vlans.vlanId ORDER BY subnet ASC;');
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // permissions - only networks in sections the user has access to
        $networkInformation = $this->filter_zone_networks($networkInformation, $this->get_session_user());

        // modify the zone output values
        foreach ($mappings as $key => $val) {
            // transform the zone name from decimal to hex
            if ($mappings[$key]->generator == 1) {
                $mappings[$key]->zone = dechex($mappings[$key]->zone);
            }

            // add some padding if it is activated and the zone generator is not text
            if ($mappings[$key]->padding == 1 && $mappings[$key]->generator != 2) {
                // remove leading zeros (padding) and raise the value in case of any zone name length changes
                // add some padding to reach the maximum zone name length
                $mappings[$key]->zone = str_pad(ltrim((string) $mappings[$key]->zone, 0), $mappings[$key]->length, '0', STR_PAD_LEFT);
            }

            // init network array, consumers can always expect an array
            $mappings[$key]->network = [];

            // inject network informations
            foreach ($networkInformation as $nkey => $nval) {
                if ($mappings[$key]->id == $nval->zoneId) {
                    // add each network and vlan information to the object
                    $mappings[$key]->network[] = $networkInformation[$nkey];
                }
            }
        }

        // return the values
        return count($mappings) > 0 ? $mappings : false;
    }

    /**
     * Fetches zone mapping from database, depending on id
     *
     * @param  mixed  $id
     * @return object|false
     */
    public function get_zone_mapping($id)
    {
        // try to fetch id specific zone mapping
        try {
            $mapping = $this->Database->getObjectsQuery('firewallZoneMapping', 'SELECT
                        firewallZones.id AS id,
                        firewallZones.generator AS generator,
                        firewallZones.length AS length,
                        firewallZones.padding AS padding,
                        firewallZoneMapping.id AS mappingId,
                        firewallZones.zone AS zone,
                        firewallZones.indicator AS indicator,
                        firewallZoneMapping.alias AS alias,
                        firewallZones.description AS description,
                        firewallZoneMapping.deviceId AS deviceId,
                        devices.hostname AS deviceName,
                        firewallZoneMapping.interface AS interface
                        FROM firewallZoneMapping
                        RIGHT JOIN firewallZones ON zoneId = firewallZones.id
                        LEFT JOIN devices ON deviceId = devices.id
                        having  deviceId is not NULL AND mappingId = ?;', $id);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // try to fetch all subnet and vlan informations for all zones
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT
                        firewallZoneSubnet.zoneId AS zoneId,
                        firewallZoneSubnet.subnetId AS subnetId,
                        subnets.sectionId AS sectionId,
                        subnets.subnet AS subnet,
                        subnets.mask AS subnetMask,
                        subnets.description AS subnetDescription,
                        subnets.isFolder AS subnetIsFolder,
                        vlans.vlanId AS vlanId,
                        vlans.domainId AS domainId,
                        vlans.number AS vlan,
                        vlans.name AS vlanName,
                        case when subnets.id is null then 1 else 0 end as staleBinding
                        FROM firewallZoneSubnet
                        LEFT JOIN subnets ON subnetId = subnets.id
                        LEFT JOIN vlans ON subnets.vlanId = vlans.vlanId
                        HAVING zoneId = ? ORDER BY subnet ASC;', $mapping[0]->id);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // permissions - only networks in sections the user has access to
        $networkInformation = $this->filter_zone_networks($networkInformation, $this->get_session_user());

        // modify the zone output values
        foreach ($mapping as $key => $val) {
            // transform the zone name from decimal to hex
            if ($mapping[$key]->generator == 1) {
                $mapping[$key]->zone = dechex($mapping[$key]->zone);
            }

            // add some padding if it is activated and the zone generator is not text
            if ($mapping[$key]->padding == 1 && $mapping[$key]->generator != 2) {
                // remove leading zeros (padding) and raise the value in case of any zone name length changes
                // add some padding to reach the maximum zone name length
                $mapping[$key]->zone = str_pad(ltrim((string) $mapping[$key]->zone, 0), $mapping[$key]->length, '0', STR_PAD_LEFT);
            }

            // init network array, consumers can always expect an array
            $mapping[$key]->network = [];

            // inject network informations
            foreach ($networkInformation as $nkey => $nval) {
                if ($mapping[$key]->id == $nval->zoneId) {
                    // remove the zoneId, we don't need it anymore
                    unset($networkInformation[$nkey]->zoneId);
                    // add each network and vlan information to the object
                    $mapping[$key]->network[] = $networkInformation[$nkey];
                }
            }
        }

        // return the values
        return count($mapping) > 0 ? $mapping[0] : false;
    }

    /**
     * Checks if there is any mapping for a specific zone
     *
     * @param  mixed  $zoneId
     * @return void
     */
    public function check_zone_mapping($zoneId)
    {
        // try to fetch id specific zone mapping
        try {
            $mapping = $this->Database->getObjectsQuery('firewallZoneMapping', 'SELECT id FROM firewallZoneMapping WHERE zoneId = ?;', $zoneId);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // return the values
        return count($mapping) > 0 ? $mapping[0] : false;
    }

    /**
     * Fetches zone mapping informations for subnet detail from database, depending on id
     *
     * @param  mixed  $id
     * @return object|false
     */
    public function get_zone_subnet_info($id)
    {
        // try to fetch id specific zone information
        try {
            $info = $this->Database->getObjectsQuery('firewallZoneMapping', 'SELECT
                        firewallZones.zone as zone,
                        firewallZones.padding as padding,
                        firewallZones.length as length,
                        firewallZones.indicator as indicator,
                        firewallZones.generator as generator,
                        firewallZoneMapping.alias as alias,
                        firewallZones.description as description,
                        firewallZoneSubnet.subnetId as subnetId,
                        subnets.subnet as subnet,
                        subnets.mask as mask,
                        subnets.description as subnetDescription,
                        subnets.firewallAddressObject as firewallAddressObject,
                        firewallZoneMapping.interface as interface,
                        devices.hostname as deviceName
                        FROM firewallZoneMapping
                        RIGHT JOIN firewallZones on firewallZoneMapping.zoneId = firewallZones.id
                        LEFT JOIN firewallZoneSubnet on firewallZoneMapping.zoneId = firewallZoneSubnet.zoneId
                        LEFT JOIN devices ON firewallZoneMapping.deviceId = devices.id
                        LEFT JOIN subnets ON firewallZoneSubnet.subnetId = subnets.id
                        HAVING firewallZoneSubnet.subnetId = ?;', $id);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        if ($info) {
            // modify the zone output values
            foreach ($info as $key => $val) {
                // transform the zone name from decimal to hex
                if ($info[$key]->generator == 1) {
                    $info[$key]->zone = dechex($info[$key]->zone);
                }

                // add some padding if it is activated and the zone generator is not text
                if ($info[$key]->padding == 1 && $info[$key]->generator != 2) {
                    // remove leading zeros (padding) and raise the value in case of any zone name length changes
                    // add some padding to reach the maximum zone name length
                    $info[$key]->zone = str_pad(ltrim((string) $info[$key]->zone, 0), $info[$key]->length, '0', STR_PAD_LEFT);
                }
            }
        }

        // return the values
        return count($info) > 0 ? $info[0] : false;
    }

    /**
     * Fetches all zones from database
     *
     * @return array|false
     */
    public function get_zones()
    {
        // try to fetch all zones
        try {
            $zones = $this->Database->getObjectsQuery('firewallZones', 'SELECT * FROM firewallZones;');
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // try to fetch all subnet and vlan informations for all zones
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT
                        firewallZoneSubnet.zoneId AS zoneId,
                        firewallZoneSubnet.subnetId AS subnetId,
                        subnets.sectionId AS sectionId,
                        subnets.subnet AS subnet,
                        subnets.mask AS subnetMask,
                        subnets.description AS subnetDescription,
                        subnets.isFolder AS subnetIsFolder,
                        vlans.vlanId AS vlanId,
                        vlans.domainId AS domainId,
                        vlans.number AS vlan,
                        vlans.name AS vlanName,
                        case when subnets.id is null then 1 else 0 end as staleBinding
                        FROM firewallZoneSubnet
                        LEFT JOIN subnets ON firewallZoneSubnet.subnetId = subnets.id
                        LEFT JOIN vlans ON subnets.vlanId = vlans.vlanId ORDER BY subnet ASC;');
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // permissions - only networks in sections the user has access to
        $networkInformation = $this->filter_zone_networks($networkInformation, $this->get_session_user());

        // modify the zone output values
        foreach ($zones as $key => $val) {
            // transform the zone name from decimal to hex
            if ($zones[$key]->generator == 1) {
                $zones[$key]->zone = dechex($zones[$key]->zone);
            }

            // add some padding if it is activated and the zone generator is not text
            if ($zones[$key]->padding == 1 && $zones[$key]->generator != 2) {
                // remove leading zeros (padding) and raise the value in case of any zone name length changes
                // add some padding to reach the maximum zone name length
                $zones[$key]->zone = str_pad(ltrim((string) $zones[$key]->zone, 0), $zones[$key]->length, '0', STR_PAD_LEFT);
            }

            // init network array, consumers can always expect an array
            $zones[$key]->network = [];

            // inject network informations
            foreach ($networkInformation as $nkey => $nval) {
                if ($zones[$key]->id == $nval->zoneId) {
                    // remove the zoneId, we don't need it anymore
                    unset($networkInformation[$nkey]->zoneId);
                    // add each network and vlan information to the object
                    $zones[$key]->network[] = $networkInformation[$nkey];
                }
            }
        }

        // return the values
        return count($zones) > 0 ? $zones : false;
    }

    /**
     * Fetches single zone from database, depending on zone id
     *
     * @param  mixed  $id
     * @return object|false
     */
    public function get_zone($id)
    {
        // try to fetch zone with ID $id
        try {
            $zone = $this->Database->getObjectsQuery('firewallZones', 'SELECT * FROM firewallZones WHERE id = ?;', $id);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // try to fetch all subnet and vlan informations for this zone
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT
                        firewallZoneSubnet.zoneId AS zoneId,
                        firewallZoneSubnet.subnetId AS subnetId,
                        subnets.sectionId AS sectionId,
                        subnets.subnet AS subnet,
                        subnets.mask AS subnetMask,
                        subnets.description AS subnetDescription,
                        subnets.isFolder AS subnetIsFolder,
                        vlans.vlanId AS vlanId,
                        vlans.domainId AS domainId,
                        vlans.number AS vlan,
                        vlans.name AS vlanName,
                        case when subnets.id is null then 1 else 0 end as staleBinding
                        FROM firewallZoneSubnet
                        LEFT JOIN subnets ON firewallZoneSubnet.subnetId = subnets.id
                        LEFT JOIN vlans ON subnets.vlanId = vlans.vlanId HAVING zoneId = ? ORDER BY subnet ASC;', $id);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // permissions - only networks in sections the user has access to
        $networkInformation = $this->filter_zone_networks($networkInformation, $this->get_session_user());

        // modify the zone output values
        foreach ($zone as $key => $val) {
            // transform the zone name from decimal to hex
            if ($zone[$key]->generator == 1) {
                $zone[$key]->zone = dechex($zone[$key]->zone);
            }

            // add some padding if it is activated and the zone generator is not text
            if ($zone[$key]->padding == 1 && $zone[$key]->generator != 2) {
                // remove leading zeros (padding) and raise the value in case of any zone name length changes
                // add some padding to reach the maximum zone name length
                $zone[$key]->zone = str_pad(ltrim((string) $zone[$key]->zone, 0), $zone[$key]->length, '0', STR_PAD_LEFT);
            }

            // init network array, consumers can always expect an array
            $zone[$key]->network = [];

            // inject network informations
            foreach ($networkInformation as $nkey => $nval) {
                if ($zone[$key]->id == $nval->zoneId) {
                    // remove the zoneId, we don't need it anymore
                    unset($networkInformation[$nkey]->zoneId);
                    // add each network and vlan information to the object
                    $zone[$key]->network[] = $networkInformation[$nkey];
                }
            }
        }

        // return the values
        return count($zone) > 0 ? $zone[0] : false;
    }

    /**
     * Filter list of zone networks - networks in sections the user has no access to are removed.
     * Bindings to an already deleted subnet are kept, so stale bindings can still be removed.
     *
     * @param  mixed  $networks
     * @param  bool|object  $user  (default: false) - user to check permissions for, defaults to the current session user
     * @return array
     */
    private function filter_zone_networks($networks, $user = false)
    {
        // no networks
        if (! is_array($networks)) {
            return [];
        }

        // user
        if ($user === false) {
            $user = $this->get_session_user();
        }

        // no user, no networks
        if (! is_object($user)) {
            return [];
        }

        return array_values(array_filter($networks, function ($network) use ($user) {
            // stale binding - the subnet no longer exists, so there is nothing left to disclose.
            // Keep it, the binding must still be removable.
            if (! empty($network->staleBinding)) {
                return true;
            }

            return $this->Subnets->check_permission($user, $network->subnetId) > User::ACCESS_NONE;
        }));
    }

    /**
     * display formatted zone data
     *
     * @param  mixed  $id
     * @return void
     */
    public function get_zone_detail($id)
    {
        // get zone informations
        $zoneInformation = $this->get_zone($id);

        // build html output
        print '<table class="table table-auto table-condensed" style="margin-bottom:0px;">';
        print "<tr><td colspan='2'><h4>"._('Zone details').'</h4><hr></td></tr>';
        print '<tr>';
        print '<td style="width:110px;">'._('Zone Name').'</td>';
        print '<td>'.$zoneInformation->zone.'</td>';
        print '</tr>';
        print '<tr>';
        print '<td>'._('Indicator').'</td>';
        $title = $zoneInformation->indicator == 0 ? _('Own Zone') : _('Customer Zone');
        print '<td><span class="fa fa-home"  title="'._($title).'"></span></td>';
        print '</tr>';
        print '<tr>';
        print '<td>'._('Description').'</td>';
        print '<td>'.$zoneInformation->description.'</td>';
        print '</tr>';
        print '</table>';
        // networks
        if ($zoneInformation->network) {
            print "<table class='table table-condensed' style='margin-bottom:30px;'>";
            print "<tr><td colspan='2'><br><h4>"._('Subnets').'</h4><hr></td></tr>';
            print '<tr>';
            print '<th>'._('Subnet').'</th>';
            print '<th>'._('VLAN').'</th>';
            print '</tr>';
            foreach ($zoneInformation->network as $network) {
                print '<tr>';
                // description fix
                $network->subnetDescription = $network->subnetDescription ? ' ('.$network->subnetDescription.')' : '/';
                $network->vlanName = $network->vlanName ? '('.$network->vlanName.')' : '';

                if (! $network->subnetIsFolder) {
                    print '<td>'.$this->Subnets->transform_to_dotted($network->subnet).'/'.$network->subnetMask.$network->subnetDescription.'</td>';
                } else {
                    print '<td>Folder '.$network->subnetDescription.'</td>';
                }

                print '<td>'.$network->vlan.$network->vlanName.'</td>';
                print '</tr>';
            }
        }
    }

    /**
     * display formatted zone network(s)
     *
     * @param  mixed  $id
     * @return void
     */
    public function get_zone_network($id)
    {
        // try to fetch all subnet and vlan informations for this zone
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT
                        firewallZoneSubnet.zoneId AS zoneId,
                        firewallZoneSubnet.subnetId AS subnetId,
                        subnets.sectionId AS sectionId,
                        subnets.subnet AS subnet,
                        subnets.mask AS subnetMask,
                        subnets.description AS subnetDescription,
                        subnets.isFolder AS subnetIsFolder,
                        vlans.vlanId AS vlanId,
                        vlans.domainId AS domainId,
                        vlans.number AS vlan,
                        vlans.name AS vlanName,
                        case when subnets.id is null then 1 else 0 end as staleBinding
                        FROM firewallZoneSubnet
                        LEFT JOIN subnets ON firewallZoneSubnet.subnetId = subnets.id
                        LEFT JOIN vlans ON subnets.vlanId = vlans.vlanId HAVING zoneId = ? ORDER BY subnet ASC;', $id);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // permissions - only networks in sections the user has access to
        $networkInformation = $this->filter_zone_networks($networkInformation, $this->get_session_user());

        $rowspan = count($networkInformation);
        $i = 1;
        print '<table class="table table-noborder table-condensed" style="padding-bottom:20px;">';
        foreach ($networkInformation as $network) {
            print '<tr>';
            if ($i === 1) {
                print '<td rowspan="'.$rowspan.'" style="width:150px;">Network</td>';
            }

            print '<td>';
            print '<a class="btn btn-xs btn-danger editNetwork" style="margin-right:5px;" alt="'._('Delete Network').'" title="'._('Delete Network').'" data-action="delete" data-zoneId="'.$id.'" data-subnetId="'.$network->subnetId.'">';
            print '<span><i class="fa fa-close"></i></span>';
            print '</a>';

            if (! empty($network->staleBinding)) {
                print _('Deleted network');
            } elseif ($network->subnetIsFolder == 1) {
                print _('Folder').': '.$network->subnetDescription;
            } else {
                // display network information with or without description
                if ($network->subnetDescription) {
                    print $this->Subnets->transform_to_dotted($network->subnet).'/'.$network->subnetMask.' ('.$network->subnetDescription.')</td>';
                } else {
                    print $this->Subnets->transform_to_dotted($network->subnet).'/'.$network->subnetMask.'</td>';
                }
            }

            print '</tr>';
            $i++;
        }

        print '</table>';
    }

    /**
     * validate if a network is suitable to map to a zone
     *
     * @param  mixed  $subnetId
     * @return bool
     */
    public function check_zone_network($subnetId)
    {
        // check if the subnet is already bound to this or any other zone
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT * FROM firewallZoneSubnet WHERE subnetId = ?;', $subnetId);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        if (! count($networkInformation) > 0) {
            // return dummy value
            return 'success';
        }

        $this->Result->warn('danger', '<strong>'._('Error').':</strong><br>'._('This network is already bound to this or another zone.').'<br>'._('The binding must be unique.'));

        return false;
    }

    /**
     * add a network to a zone
     *
     * @param  mixed  $zoneId
     * @param  mixed  $subnetId
     * @return false|string
     */
    public function add_zone_network($zoneId, $subnetId)
    {
        // check if the subnet is already bound to this or any other zone
        try {
            $networkInformation = $this->Database->getObjectsQuery('firewallZoneSubnet', 'SELECT * FROM firewallZoneSubnet WHERE subnetId = ?;', $subnetId);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        if (! count($networkInformation) > 0) {
            $params = ['zoneId' => $zoneId, 'subnetId' => $subnetId];

            // try to fetch all subnet and vlan informations for this zone
            try {
                $this->Database->insertObject('firewallZoneSubnet', $params);
            } catch (Exception $e) {
                $this->Result->die('danger', _('Database error: '));
            }
        } else {
            $this->Result->warn('danger', '<strong>'._('Error').':</strong><br>'._('This network is already bound to this or another zone.').'<br>'._('The binding must be unique.'));

            return false;
        }

        // return dummy value
        return 'success';
    }

    /**
     * delete a network of a zone
     *
     * @param  mixed  $zoneId
     * @param  mixed  $subnetId
     * @return string|false
     */
    public function delete_zone_network($zoneId, $subnetId)
    {
        // try to fetch all subnet and vlan informations for this zone
        try {
            $deleteRow = $this->Database->deleteRow('firewallZoneSubnet', 'zoneId', $zoneId, 'subnetId', $subnetId);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        // return dummy value or false
        if ($deleteRow) {
            return 'success';
        }

        return false;
    }

    /**
     * Modify zone details main method
     *
     * @param  mixed  $action
     * @param  mixed  $values
     * @return void
     */
    public function modify_zone($action, $values)
    {
        // initialize user
        $this->User = new User($this->Database);

        // separate network informations if available
        $network = $values['network'];
        unset($values['network']);

        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);
        if ($network) {
            $network = $this->reformat_empty_array_fields($network, null);
        }

        // execute based on action
        if ($action == 'add') {
            return $this->zone_add($values, $network);
        }

        if ($action == 'edit') {
            return $this->zone_edit($values);
        }

        if ($action == 'delete') {
            return $this->zone_delete($values['id']);
        }

        return $this->Result->die('danger', _('Invalid action'));
    }

    /**
     * Create new zone method
     *
     * @param  mixed  $values
     * @param  mixed  $network
     * @return bool
     */
    private function zone_add($values, $network)
    {
        // get the settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);

        // push the zone name length into the values array
        $values['length'] = $firewallZoneSettings['zoneLength'];

        // execute insert
        try {
            $this->Database->insertObject('firewallZones', $values);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());
            $this->Log->write(_('Firewall zone create'), _('Failed to add new firewall zone').'.<hr>'.$exception->getMessage(), 2, $this->User->username);

            return false;
        }

        // fetch the highest inserted id, matching the zone name
        try {
            $lastId = $this->Database->getObjectsQuery('firewallZones', 'SELECT MAX(id) AS id FROM firewallZones WHERE zone = ? ;', $values['zone']);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        if ($network) {
            foreach ($network as $subnetId) {
                $values = ['zoneId' => $lastId[0]->id, 'subnetId' => $subnetId];
                // add the network bindings if there are any
                try {
                    $this->Database->insertObject('firewallZoneSubnet', $values);
                } catch (Exception $e) {
                    $this->Result->die('danger', _('Database error: '));
                }
            }

            // ok
            return true;
        }

        // ok
        return true;
    }

    /**
     * Edit zone
     *
     * @param  mixed  $values
     * @return bool
     */
    private function zone_edit($values)
    {
        // execute
        try {
            $this->Database->updateObject('firewallZones', $values, 'id');
        } catch (Exception $exception) {
            $this->Log->write(_('Firewall zone edit'), _('Failed to edit firewall zone').'.<hr>'.$exception->getMessage(), 2, $this->User->username);
            $this->Result->die('danger', _('Database error: '));
        }

        // ok
        $this->Log->write(_('Firewall zone edit'), _('Firewall zone edited').'.<hr>'.$this->array_to_log($values), 0, $this->User->username);

        return true;
    }

    /**
     * Deletes zone and all corresponding mappings
     *
     * @param  string  $id
     * @return bool
     */
    private function zone_delete($id)
    {
        // save old values
        $old_zone = $this->get_zone($id);

        // delete mappings
        try {
            $this->Database->deleteRow('firewallZoneMapping', 'zoneId', $id);
        } catch (Exception $exception) {
            $this->Log->write(_('Firewall zone and mappings delete'), _('Failed to delete firewall zone mappings of')." $old_zone->zone<hr>".$exception->getMessage(), 2, $this->User->username);
            $this->Result->die('danger', _('Error: '));
        }

        // delete zone
        try {
            $this->Database->deleteRow('firewallZones', 'id', $id);
        } catch (Exception $exception) {
            $this->Log->write(_('Firewall zone delete'), _('Failed to delete firewall zone')." $old_zone->zone<hr>".$exception->getMessage(), 2, $this->User->username);
            $this->Result->die('danger', _('Error: '));
        }

        // ok
        $this->Log->write(_('Firewall zone delete'), _('Firewall zone').' '.$old_zone->zone.' '._('deleted').'.<hr>'.$this->array_to_log($old_zone), 0, $this->User->username);

        return true;
    }

    /**
     * Modify mapping - main method
     *
     * @param  mixed  $action
     * @param  mixed  $values
     * @return void
     */
    public function modify_mapping($action, $values)
    {
        // initialize user
        $this->User = new User($this->Database);

        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);
        // execute based on action
        if ($action == 'add') {
            return $this->mapping_add($values);
        }

        if ($action == 'edit') {
            return $this->mapping_edit($values);
        }

        if ($action == 'delete') {
            return $this->mapping_delete($values['id']);
        }

        return $this->Result->die('danger', _('Invalid action'));
    }

    /**
     * Create new mapping
     *
     * @param  mixed  $values
     * @return bool
     */
    private function mapping_add($values)
    {
        // execute
        try {
            $this->Database->insertObject('firewallZoneMapping', $values);
        } catch (Exception $exception) {
            $this->Log->write(_('Firewall zone mapping create'), _('Failed to add new firewall zone mapping').'.<hr>'.$exception->getMessage(), 2, $this->User->username);
            $this->Result->die('danger', _('Error: '));
        }

        // ok
        $this->Log->write(_('Firewall zone mapping create'), _('New firewall zone mapping created').'.<hr>'.$this->array_to_log($values), 0, $this->User->username);

        return true;
    }

    /**
     * Edit mapping
     *
     * @param  mixed  $values
     * @return bool
     */
    private function mapping_edit($values)
    {
        // execute
        try {
            $this->Database->updateObject('firewallZoneMapping', $values, 'id');
        } catch (Exception $exception) {
            $this->Log->write(_('Firewall zone mapping edit'), _('Failed to edit firewall zone mapping').'.<hr>'.$exception->getMessage(), 2, $this->User->username);
            $this->Result->die('danger', _('Error: '));
        }

        // ok
        $this->Log->write(_('Firewall zone mapping edit'), _('Firewall zone mapping edited').'.<hr>'.$this->array_to_log($values), 0, $this->User->username);

        return true;
    }

    /**
     * Deletes single mapping
     *
     * @param  string  $id
     * @return bool
     */
    private function mapping_delete($id)
    {
        // save old values
        $old_mapping = $this->get_zone_mapping($id);

        // delete mapping
        try {
            $this->Database->deleteRow('firewallZoneMapping', 'id', $id);
        } catch (Exception $exception) {
            $this->Log->write(_('Firewall zone mapping delete'), _('Failed to delete firewall zone mapping').' '.$old_mapping->zone.'.<hr>'.$exception->getMessage(), 2, $this->User->username);
            $this->Result->die('danger', _('Error: '));
        }

        // ok
        $this->Log->write(_('Firewall zone mapping delete'), _('Firewall zone mapping').' '.$old_mapping->zone.' '._('deleted').'.<hr>'.$this->array_to_log($old_mapping), 0, $this->User->username);

        return true;
    }

    /**
     * generate a firewall subnet object
     *
     * @param  mixed  $id
     * @return bool
     */
    public function generate_subnet_object($id)
    {
        // fetch the settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);

        // fetch zone informations
        $zone = $this->get_zone_subnet_info($id);
        $firewallAddressObject = '';

        // build the object name prefix
        foreach ($firewallZoneSettings['pattern'] as $pattern) {
            switch ($pattern) {
                case 'patternIndicator':
                    if ($zone->indicator == 0) {
                        $firewallAddressObject .= $firewallZoneSettings['indicator'][0];
                    } else {
                        $firewallAddressObject .= $firewallZoneSettings['indicator'][1];
                    }

                    break;
                case 'patternZoneName':
                    $firewallAddressObject .= $zone->zone;
                    break;
                case 'patternIPType':
                    // check if the subnet is v4 or v6
                    if (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $firewallAddressObject .= $firewallZoneSettings['ipType'][0];
                    } elseif (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                        $firewallAddressObject .= $firewallZoneSettings['ipType'][1];
                    }

                    break;
                case 'patternSeparator':
                    $firewallAddressObject .= $firewallZoneSettings['separator'];
                    break;
            }
        }

        // build the object name
        if ($firewallZoneSettings['subnetPatternValues'][$firewallZoneSettings['subnetPattern']] == 'network') {
            // check if the subnet is v4 or v6
            if (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $firewallAddressObject = $firewallAddressObject.$this->Subnets->transform_to_dotted($zone->subnet).'-'.$zone->mask;
            } elseif (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $firewallAddressObject = $firewallAddressObject.str_replace(':', (string) $firewallZoneSettings['separator'], (string) $this->Subnets->transform_to_dotted($zone->subnet)).'-'.$zone->mask;
            }
        } elseif ($firewallZoneSettings['subnetPatternValues'][$firewallZoneSettings['subnetPattern']] == 'description') {
            $firewallAddressObject .= str_replace(' ', (string) $firewallZoneSettings['separator'], strtolower((string) $zone->subnetDescription));
        }

        // get subnet information to compare against the changes
        $subnet = (array) $this->Subnets->fetch_subnet('id', $id);

        // compare both versions, if there is no difference, just do nothing
        if ($zone->firewallAddressObject != $firewallAddressObject) {
            // update field in database
            $values = ['id' => $id, 'firewallAddressObject' => $firewallAddressObject];
            try {
                $this->Database->updateObject('subnets', $values, 'id');
            } catch (Exception $e) {
                $this->Result->die('danger', _('Error: '));
            }

            // clone the address_old obj and replace the firewallAddressObject field to get a diff for logging
            $subnet_old = $subnet;
            $subnet['firewallAddressObject'] = $firewallAddressObject;

            // write changelog
            $this->Log->write_changelog('subnet', 'edit', 'success', $subnet_old, $subnet);

            return true;
        }

        return false;
    }

    /**
     * generate a firewall address object
     *
     * @param  mixed  $id
     * @param  mixed  $dnsName
     * @return string
     */
    public function generate_address_object($id, $dnsName)
    {
        // fetch the settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);

        // fetch zone informations
        $zone = $this->get_zone_subnet_info($id);
        if (! is_object($zone)) {
            $zone = new Params;
        }

        $firewallAddressObject = '';

        foreach ($firewallZoneSettings['pattern'] as $pattern) {
            switch ($pattern) {
                case 'patternIndicator':
                    if ($zone->indicator == 0) {
                        $firewallAddressObject .= $firewallZoneSettings['indicator'][0];
                    } else {
                        $firewallAddressObject .= $firewallZoneSettings['indicator'][1];
                    }

                    break;
                case 'patternZoneName':
                    $firewallAddressObject .= $zone->zone;
                    break;
                case 'patternIPType':
                    // check if the subnet is v4 or v6
                    if (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $firewallAddressObject .= $firewallZoneSettings['ipType'][0];
                    } elseif (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                        $firewallAddressObject .= $firewallZoneSettings['ipType'][1];
                    }

                    break;
                case 'patternHost':
                    $hostName = explode('.', (string) $dnsName);
                    $firewallAddressObject .= $hostName[0];
                    break;
                case 'patternFQDN':
                    $firewallAddressObject .= $dnsName;
                    break;
                case 'patternSeparator':
                    $firewallAddressObject .= $firewallZoneSettings['separator'];
                    break;
            }
        }

        return $firewallAddressObject;
    }

    /**
     * update a firewall address object
     *
     * @param  mixed  $subnetId
     * @param  mixed  $IPId
     * @param  mixed  $dnsName
     * @return bool
     */
    public function update_address_object($subnetId, $IPId, $dnsName)
    {
        // Addresses object
        $this->Addresses = new Addresses($this->Database);

        // fetch old details for logging
        $address_old = $this->Addresses->fetch_address(null, $IPId);

        // fetch the settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);

        // fetch zone informations
        $zone = $this->get_zone_subnet_info($subnetId);
        $firewallAddressObject = '';

        foreach ($firewallZoneSettings['pattern'] as $pattern) {
            switch ($pattern) {
                case 'patternIndicator':
                    if ($zone->indicator == 0) {
                        $firewallAddressObject .= $firewallZoneSettings['indicator'][0];
                    } else {
                        $firewallAddressObject .= $firewallZoneSettings['indicator'][1];
                    }

                    break;
                case 'patternZoneName':
                    $firewallAddressObject .= $zone->zone;
                    break;
                case 'patternIPType':
                    // check if the subnet is v4 or v6
                    if (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $firewallAddressObject .= $firewallZoneSettings['ipType'][0];
                    } elseif (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                        $firewallAddressObject .= $firewallZoneSettings['ipType'][1];
                    }

                    break;
                case 'patternHost':
                    $hostName = explode('.', (string) $dnsName);
                    $firewallAddressObject .= $hostName[0];
                    break;
                case 'patternFQDN':
                    $firewallAddressObject .= $dnsName;
                    break;
                case 'patternSeparator':
                    $firewallAddressObject .= $firewallZoneSettings['separator'];
                    break;
            }
        }

        if ($address_old->firewallAddressObject != $firewallAddressObject) {
            // update field in database
            $values = ['id' => $IPId, 'subnetId' => $subnetId, 'firewallAddressObject' => $firewallAddressObject];
            try {
                $this->Database->updateObject('ipaddresses', $values, 'id', 'subnetId');
            } catch (Exception $e) {
                $this->Result->die('danger', _('Error: '));
            }

            // clone the address_old obj and replace the firewallAddressObject field to get a diff for logging
            $address = clone $address_old;
            $address->firewallAddressObject = $firewallAddressObject;

            // write changelog
            $this->Log->write_changelog('ip_addr', 'edit', 'success', (array) $address_old, (array) $address);

            return true;
        }

        return false;
    }

    /**
     * update a firewall address objects for a whole network
     *
     * @param  mixed  $subnetId
     * @return bool
     */
    public function update_address_objects($subnetId)
    {
        // Addresses object
        $this->Addresses = new Addresses($this->Database);

        // fetch the settings
        $firewallZoneSettings = db_json_decode($this->settings->firewallZoneSettings, true);

        // fetch zone informations
        $zone = $this->get_zone_subnet_info($subnetId);

        try {
            $ipaddresses = $this->Database->getObjectsQuery('ipaddresses', 'SELECT id, hostname FROM ipaddresses WHERE subnetId = ? ', $subnetId);
        } catch (Exception $exception) {
            $this->Result->die('danger', _('Database error: '));
        }

        foreach ($ipaddresses as $ipaddress) {
            $firewallAddressObject = '';

            // fetch old details for logging
            $address_old = $this->Addresses->fetch_address(null, $ipaddress->id);

            foreach ($firewallZoneSettings['pattern'] as $pattern) {
                switch ($pattern) {
                    case 'patternIndicator':
                        if ($zone->indicator == 0) {
                            $firewallAddressObject .= $firewallZoneSettings['indicator'][0];
                        } else {
                            $firewallAddressObject .= $firewallZoneSettings['indicator'][1];
                        }

                        break;
                    case 'patternZoneName':
                        $firewallAddressObject .= $zone->zone;
                        break;
                    case 'patternIPType':
                        // check if the subnet is v4 or v6
                        if (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                            $firewallAddressObject .= $firewallZoneSettings['ipType'][0];
                        } elseif (filter_var($this->Subnets->transform_to_dotted($zone->subnet), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                            $firewallAddressObject .= $firewallZoneSettings['ipType'][1];
                        }

                        break;
                    case 'patternHost':
                        $hostName = explode('.', (string) $ipaddress->hostname);
                        $firewallAddressObject .= $hostName[0];
                        break;
                    case 'patternFQDN':
                        $firewallAddressObject .= $ipaddress->hostname;
                        break;
                    case 'patternSeparator':
                        $firewallAddressObject .= $firewallZoneSettings['separator'];
                        break;
                }
            }

            if ($address_old->firewallAddressObject != $firewallAddressObject) {
                // update field in database
                $values = ['id' => $ipaddress->id, 'subnetId' => $subnetId, 'firewallAddressObject' => $firewallAddressObject];
                try {
                    $this->Database->updateObject('ipaddresses', $values, 'id', 'subnetId');
                } catch (Exception $e) {
                    $this->Result->die('danger', _('Database error: '));
                }

                // clone the address_old obj and replace the firewallAddressObject field to get a diff for logging
                $address = clone $address_old;
                $address->firewallAddressObject = $firewallAddressObject;

                // write changelog
                $this->Log->write_changelog('ip_addr', 'edit', 'success', (array) $address_old, (array) $address);
            }
        }

        return true;
    }
}
