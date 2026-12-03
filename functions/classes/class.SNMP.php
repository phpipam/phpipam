<?php

/**
 *  phpIPAM SNMP class to manage SNMP-related functions
 *
 *      http://php.net/manual/en/class.snmp.php
 */
class phpipamSNMP extends Common_functions
{
    /**
     * Saves last result value
     *
     * (default value: false)
     *
     * @var bool
     */
    public $last_result = false;

    /**
     * snmp session
     *
     * (default value: false)
     *
     * @var SNMP|bool
     */
    private $snmp_session = false;

    /**
     * snmp device host (ip address)
     *
     * (default value: false)
     *
     * @var bool
     */
    private $snmp_host = false;

    /**
     * Snmp device hostname
     *
     * (default value: false)
     *
     * @var bool
     */
    private $snmp_hostname = false;

    /**
     * snmp version (1, 2, 3)
     *
     * (default value: 1)
     *
     * @var int
     */
    private $snmp_version = 1;

    /**
     * Default snmp community
     *
     * (default value: 'public')
     *
     * @var string
     */
    private $snmp_community = 'public';

    /**
     * Default snmp port
     *
     * (default value: '161')
     *
     * @var string
     */
    private $snmp_port = '161';

    /**
     * Default snmp timeout in ms
     *
     * (default value: '1000')
     *
     * @var string
     */
    private $snmp_timeout = '1000';

    /**
     * Default snmp retries
     *
     * (default value: '3')
     *
     * @var string
     */
    private $snmp_retries = '3';

    /**
     * Object containing SNMPv3 Security session parameters
     *
     * (default value: false)
     *
     * @var mixed
     */
    private $snmpv3_security = false;

    /**
     * array of objects of SNMP methods
     *
     * (default value: false)
     *
     * @var mixed
     */
    public $snmp_queries = false;

    /**
     * array of text to numerical oid mappings.
     *
     * (default value: false)
     *
     * @var mixed
     */
    public $snmp_oids = false;

    /**
     * Device sysObjectID.
     *
     * (default value: "")
     *
     * @var string
     */
    public $snmp_sysObjectID = '';

    /**
     * VLAN number for MAC address fetching
     *
     * (default value: 1)
     *
     * @var int
     */
    public $vlan_number = 1;

    /**
     * __construct function.
     */
    public function __construct()
    {
        // set snmp methods from database
        $this->set_snmp_queries();
        // initialize Result
        $this->Result = new Result;
    }

    /**
     * Sets all supported SNMP queries
     *
     * @return void
     */
    public function set_snmp_queries()
    {
        // system info
        $this->snmp_queries['get_system_info'] = new StdClass;
        $this->snmp_queries['get_system_info']->id = 1;
        $this->snmp_queries['get_system_info']->oid = 'SNMPv2-MIB::sysDescr';
        $this->snmp_queries['get_system_info']->description = _('Displays device system info');

        // arp table
        $this->snmp_queries['get_arp_table'] = new StdClass;
        $this->snmp_queries['get_arp_table']->id = 2;
        $this->snmp_queries['get_arp_table']->oid = 'IP-MIB::ipNetToMediaEntry';
        $this->snmp_queries['get_arp_table']->description = _('Fetches ARP table');

        // mac address table
        $this->snmp_queries['get_mac_table'] = new StdClass;
        $this->snmp_queries['get_mac_table']->id = 3;
        $this->snmp_queries['get_mac_table']->oid = 'BRIDGE-MIB::dot1dTpFdbEntry';
        $this->snmp_queries['get_mac_table']->description = _('Fetches MAC address table');

        // interface ip addresses
        $this->snmp_queries['get_interfaces_ip'] = new StdClass;
        $this->snmp_queries['get_interfaces_ip']->id = 4;
        $this->snmp_queries['get_interfaces_ip']->oid = 'IP-MIB::ipAddrEntry';
        $this->snmp_queries['get_interfaces_ip']->description = _('Fetches interface ip addresses');

        // get_routing_table
        $this->snmp_queries['get_routing_table'] = new StdClass;
        $this->snmp_queries['get_routing_table']->id = 5;
        $this->snmp_queries['get_routing_table']->oid = 'IP-FORWARD-MIB::ipCidrRouteEntry';
        $this->snmp_queries['get_routing_table']->description = _('Fetches routing table');

        // get vlans
        $this->snmp_queries['get_vlan_table'] = new StdClass;
        $this->snmp_queries['get_vlan_table']->id = 6;
        $this->snmp_queries['get_vlan_table']->oid = 'CISCO-VTP-MIB::vtpVlanName';
        $this->snmp_queries['get_vlan_table']->description = _('Fetches VLAN table');

        // get vrfs
        $this->snmp_queries['get_vrf_table'] = new StdClass;
        $this->snmp_queries['get_vrf_table']->id = 7;
        $this->snmp_queries['get_vrf_table']->oid = 'MPLS-VPN-MIB::mplsVpnVrfDescription';
        $this->snmp_queries['get_vrf_table']->description = _('Fetches VRF table');

        // Text to numerical OID conversion table
        $this->snmp_oids = [
            'SNMPv2-MIB::sysDescr' => '.1.3.6.1.2.1.1.1',
            'SNMPv2-MIB::sysObjectID' => '.1.3.6.1.2.1.1.2',

            'IP-MIB::ipNetToMediaEntry' => '.1.3.6.1.2.1.4.22.1',
            'IP-MIB::ipNetToMediaIfIndex' => '.1.3.6.1.2.1.4.22.1.1',
            'IP-MIB::ipNetToMediaPhysAddress' => '.1.3.6.1.2.1.4.22.1.2',
            'IP-MIB::ipNetToMediaNetAddress' => '.1.3.6.1.2.1.4.22.1.3',
            'IP-MIB::ipAddrEntry' => '.1.3.6.1.2.1.4.20.1',
            'IP-MIB::ipAdEntAddr' => '.1.3.6.1.2.1.4.20.1.1',
            'IP-MIB::ipAdEntNetMask' => '.1.3.6.1.2.1.4.20.1.3',

            'IF-MIB::ifDescr' => '.1.3.6.1.2.1.2.2.1.2',
            'IF-MIB::ifName' => '.1.3.6.1.2.1.31.1.1.1.1',
            'IF-MIB::ifAlias' => '.1.3.6.1.2.1.31.1.1.1.18',

            'BRIDGE-MIB::dot1dBasePortIfIndex' => '.1.3.6.1.2.1.17.1.4.1.2',
            'BRIDGE-MIB::dot1dTpFdbEntry' => '.1.3.6.1.2.1.17.4.3.1',
            'BRIDGE-MIB::dot1dTpFdbAddress' => '.1.3.6.1.2.1.17.4.3.1.1',
            'BRIDGE-MIB::dot1dTpFdbPort' => '.1.3.6.1.2.1.17.4.3.1.2',

            'IP-FORWARD-MIB::ipCidrRouteEntry' => '.1.3.6.1.2.1.4.24.4.1',
            'IP-FORWARD-MIB::ipCidrRouteDest' => '.1.3.6.1.2.1.4.24.4.1.1',
            'IP-FORWARD-MIB::ipCidrRouteMask' => '.1.3.6.1.2.1.4.24.4.1.2',

            'CISCO-VTP-MIB::vtpVlanName' => '.1.3.6.1.4.1.9.9.46.1.3.1.1.4',

            'MPLS-VPN-MIB::mplsVpnVrfDescription' => '.1.3.6.1.3.118.1.2.2.1.2',
            'MPLS-VPN-MIB::mplsVpnVrfRouteDistinguisher' => '.1.3.6.1.3.118.1.2.2.1.3',
        ];
    }

    /**
     * Saves last snmp result
     *
     * @param  mixed  $result
     * @return void
     */
    private function save_last_result($result)
    {
        $this->last_result = $result;
    }

    /**
     * snmp_get
     *
     * @param  string  $oid
     * @param  string  $index  (default: "")
     * @return mixed
     */
    private function snmp_get($oid, $index = '')
    {
        return $this->snmp_poll('get', $oid, $index);
    }

    /**
     * snmp_walk
     *
     * @param  string  $oid
     * @param  string  $index  (default: "")
     * @return mixed
     */
    private function snmp_walk($oid, $index = '')
    {
        return $this->snmp_poll('walk', $oid, $index);
    }

    /**
     * snmp_poll
     *
     * @param  string  $type
     * @param  string  $oid
     * @param  string  $index  (default: "")
     * @return mixed
     */
    private function snmp_poll($type, $oid, $index)
    {
        // Convert to numerical OIDs.
        $oid_num = $this->snmp_oids[$oid] ?? $oid;
        $query = is_blank($index) ? $oid : $oid.'.'.$index;
        $query_num = is_blank($index) ? $oid_num : $oid_num.'.'.$index;

        // try
        try {
            $res = $this->snmp_session->{$type}($query_num);

            // A reused SNMP session can return false with no error set on later
            // queries (e.g. the 2nd/3rd walk in get_arp_table). Reconnect and retry once.
            if ($res === false && $this->snmp_session->getErrno() == 0) {
                $this->connection_close();
                $this->connection_open();
                $res = $this->snmp_session->{$type}($query_num);
            }
        } catch (Exception $exception) {
            // $this->snmp_hostname is a database value (already HTML escaped by the PDO layer),
            // the library message and the OID are not -> escape those, keep the markup intact
            throw new Exception("<strong>$this->snmp_hostname</strong>: ".escape_input($exception->getMessage()).'<br> oid: '.$query, $exception->getCode(), $exception);
        }

        // check for errors
        if ($this->snmp_session->getErrno() != 0) {
            throw new Exception("<strong>$this->snmp_hostname</strong>: ".escape_input($this->snmp_session->getError()).'<br> oid: '.$query);
        }

        return $res;
    }

    /**
     * @save current device details methods
     * ------------------------------------
     */

    /**
     * Sets snmp device details
     *
     * @param  array|object|bool  $device  (default: false)
     * @param  int  $vlan_number  (default: false)
     * @return void
     */
    public function set_snmp_device($device = false, $vlan_number = false)
    {
        // clear connection if it exists
        $this->connection_close();
        // if false exit
        if ($device === false) {
            return false;
        }

        // cast as object
        $device = (object) $device;

        // host
        $this->set_snmp_host($device->ip_addr);
        // hostname = za debugging
        $this->set_snmp_hostname($device->hostname);
        // set community
        $this->set_snmp_community($device->snmp_community, $vlan_number);
        // set version
        $this->set_snmp_version($device->snmp_version);
        // set port
        $this->set_snmp_port($device->snmp_port);
        // set timeout
        $this->set_snmp_timeout($device->snmp_timeout);
        // set SNMPv3 security
        $this->set_snmpv3_security($device);

        return null;
    }

    /**
     * Sets snmp host to query
     *
     * @param  mixed  $ip
     * @return void
     */
    private function set_snmp_host($ip)
    {
        if ($this->validate_ip($ip)) {
            $this->snmp_host = $ip;
        } else {
            $this->Result->die('danger', _('Invalid device IP address'), true, false, true);
        }
    }

    /**
     * Sets snmp hostname for debugging
     *
     * @param  mixed  $hostname
     * @return void
     */
    private function set_snmp_hostname($hostname)
    {
        if (! is_blank($hostname)) {
            $this->snmp_hostname = $hostname;
        }
    }

    /**
     * Sets SNMP community
     *
     * @param  mixed  $community
     * @param  mixed  $vlan_number
     * @return void
     */
    private function set_snmp_community($community, $vlan_number)
    {
        if (! is_blank($community)) {
            // vlan ?
            if ($vlan_number !== false && is_numeric($vlan_number)) {
                $this->snmp_community = $community.'@'.$vlan_number;
                $this->vlan_number = $vlan_number;
            } else {
                $this->snmp_community = $community;
            }
        }
    }

    /**
     * Sets SNMP version
     *
     * @param  int  $version  (default: 1)
     * @return void
     */
    private function set_snmp_version($version = 1)
    {
        if (in_array($version, [1, 2, 3])) {
            $this->snmp_version = $version;
        }
    }

    /**
     * Sets snmp port
     *
     * @param  mixed  $port
     * @return void
     */
    private function set_snmp_port($port)
    {
        if (is_numeric($port)) {
            $this->snmp_port = $port;
        }
    }

    /**
     * Sets snmp timeout
     *
     * @param  mixed  $timeout
     * @return void
     */
    private function set_snmp_timeout($timeout)
    {
        if (is_numeric($timeout) && $timeout > 0) {
            $this->snmp_timeout = $timeout < 10000 ? $timeout : 10000;
        } else {
            $this->snmp_timeout = 1000;
        }
    }

    /**
     * Sets SNMPv3 Security parameters
     *
     * @param  mixed  $device
     * @return void
     */
    private function set_snmpv3_security($device)
    {
        // only for v3
        if ($device->snmp_version == '3') {
            $this->snmpv3_security = new StdClass;
            $this->snmpv3_security->sec_level = $device->snmp_v3_sec_level;
            $this->snmpv3_security->auth_proto = $device->snmp_v3_auth_protocol;
            $this->snmpv3_security->auth_pass = $device->snmp_v3_auth_pass;
            $this->snmpv3_security->priv_proto = $device->snmp_v3_priv_protocol;
            $this->snmpv3_security->priv_pass = $device->snmp_v3_priv_pass;
            $this->snmpv3_security->contextName = $device->snmp_v3_ctx_name;
            $this->snmpv3_security->contextEngineID = $device->snmp_v3_ctx_engine_id;
        }
    }

    /**
     *  @SNMP connection methods
     *  --------------------------------
     */

    /**
     * Sets new SNMP session
     *
     * @return void
     */
    private function connection_open()
    {
        // IPv6 needs to be surrounded with brackets when specifying port  => [::1]:1161
        $host_with_port = filter_var($this->snmp_host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$this->snmp_host.']' : $this->snmp_host;
        // include port with host
        $host_with_port = $host_with_port.':'.$this->snmp_port;

        // init connection
        if ($this->snmp_session === false) {
            if ($this->snmp_version == '1') {
                $this->snmp_session = new SNMP(SNMP::VERSION_1, $host_with_port, $this->snmp_community, $this->snmp_timeout * 1000, $this->snmp_retries);
            } elseif ($this->snmp_version == '2') {
                $this->snmp_session = new SNMP(SNMP::VERSION_2c, $host_with_port, $this->snmp_community, $this->snmp_timeout * 1000, $this->snmp_retries);
            } elseif ($this->snmp_version == '3') {
                $this->snmp_session = new SNMP(SNMP::VERSION_3, $host_with_port, $this->snmp_community, $this->snmp_timeout * 1000, $this->snmp_retries);
                $this->snmp_session->setSecurity(
                    $this->snmpv3_security->sec_level,
                    $this->snmpv3_security->auth_proto,
                    $this->snmpv3_security->auth_pass,
                    $this->snmpv3_security->priv_proto,
                    $this->snmpv3_security->priv_pass,
                    $this->snmpv3_security->contextName,
                    $this->snmpv3_security->contextEngineID
                );
            } else {
                throw new Exception(_('Invalid SNMP version'));
            }
        }

        // set parameters
        $this->snmp_session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;

        // Fetch device sysObjectID.  TODO: Customise queries based on vendor sysObjectID (HP, FortiGate, ...)
        // $this->snmp_sysObjectID = $this->snmp_get( 'SNMPv2-MIB::sysObjectID', '0' );
    }

    /**
     * Closes current snmp connection.
     *
     * @return void
     */
    public function connection_close()
    {
        // if object
        if (is_object($this->snmp_session)) {
            $this->snmp_session->close();
        }

        // to default
        $this->snmp_session = false;
    }

    /**
     *  @SNMP fetch methods
     *  --------------------------------
     */

    /**
     * Wrapper that executes snmp fetch / walk
     *
     * @param  mixed  $query
     * @return mixed
     */
    public function get_query($query)
    {
        if (method_exists($this, $query)) {
            return $this->{$query}();
        }

        throw new Exception(_('Invalid query'));
    }

    /**
     * Fetches system info
     *
     * @return void
     */
    private function get_system_info()
    {
        // init
        $this->connection_open();

        // try
        $sysdescr = $this->snmp_get('SNMPv2-MIB::sysDescr', '0');

        // save result
        $this->save_last_result($sysdescr);

        // return
        return $this->last_result;
    }

    /**
     * Fetch ARP table from device.
     *
     * @return void
     */
    private function get_arp_table()
    {
        // init
        $this->connection_open();

        // fetch
        $res1 = $this->snmp_walk('IP-MIB::ipNetToMediaNetAddress');      // ip
        $res2 = $this->snmp_walk('IP-MIB::ipNetToMediaPhysAddress');     // mac
        $res3 = $this->snmp_walk('IP-MIB::ipNetToMediaIfIndex');         // interface index

        // parse IP
        $n = 0;
        foreach ($res1 as $r) {
            $res[$n]['ip'] = $this->parse_snmp_result_value($r);
            $n++;
        }

        // parse MAC
        $n = 0;
        foreach ($res2 as $r) {
            $res[$n]['mac'] = $this->format_snmp_mac_value($r);
            $n++;
        }

        $interface_indexes = [];       // to avoid fetching if multiple times
        // fetch interface name
        $n = 0;
        foreach ($res3 as $r) {
            $index = $this->parse_snmp_result_value($r);
            // if already fetched
            if (array_key_exists($index, $interface_indexes)) {
                $res[$n]['port'] = $interface_indexes[$index];
            } else {
                try {
                    $res1 = $this->snmp_get('IF-MIB::ifName', $index);  // if description
                    $res2 = $this->snmp_get('IF-MIB::ifDescr', $index);     // if port

                    // parse and save
                    $res[$n]['port'] = $this->parse_snmp_result_value($res1);
                    $res[$n]['portname'] = $this->parse_snmp_result_value($res2);
                    $interface_indexes[$index] = $res[$n]['port'];
                } catch (Exception $e) {
                    $res[$n]['port'] = '';
                    $res[$n]['portname'] = '';
                }
            }

            $n++;
        }

        // save result
        $this->save_last_result($res);

        // return response
        return $res ?? false;
    }

    /**
     * Fetch MAC address table from device for specified VLAN.
     *
     *
     *  First we fetch MAC address and bridgeport
     *  Than we fetch interface index from bridgeport index
     *  Than we fetch interface description
     *
     *
     * @return void
     */
    private function get_mac_table()
    {
        // init
        $this->connection_open();

        // fetch
        $res1 = $this->snmp_walk('BRIDGE-MIB::dot1dTpFdbAddress');    // mac
        $res2 = $this->snmp_walk('BRIDGE-MIB::dot1dTpFdbPort');       // bridge port index

        // parse MAC
        $n = 0;
        foreach ($res1 as $r) {
            $res[$n]['mac'] = $this->format_snmp_mac_value($r);
            $n++;
        }

        // parse bridgeport index and fetch if description
        $n = 0;
        foreach ($res2 as $r) {
            $res[$n]['bridgeportindex'] = $this->parse_snmp_result_value($r);
            // fetch interface
            try {
                $res3 = $this->snmp_get('BRIDGE-MIB::dot1dBasePortIfIndex', $res[$n]['bridgeportindex']);         // bridge port to interface index
                $res4 = $this->snmp_get('IF-MIB::ifDescr', $this->parse_snmp_result_value($res3));  // interface description
                $res5 = $this->snmp_get('IF-MIB::ifAlias', $this->parse_snmp_result_value($res3));

                // parse and save
                $res[$n]['vlan_number'] = $this->vlan_number;
                // $res[$n]['portindex'] = $this->parse_snmp_result_value ($res3);
                $res[$n]['port'] = $this->parse_snmp_result_value($res4);
                $res[$n]['port_alias'] = $this->parse_snmp_result_value($res5);
            } catch (Exception $e) {
                $res[$n]['port'] = '';
                $res[$n]['error'] = $e->getMessage();
            }

            $n++;
        }

        // save result
        $this->save_last_result($res);

        // return response
        return $res ?? false;
    }

    /**
     * Fetch ARP table from device.
     *
     * @return void
     */
    private function get_interfaces_ip()
    {
        // init
        $this->connection_open();

        // fetch
        $res1 = $this->snmp_walk('IP-MIB::ipAdEntAddr');
        $res2 = $this->snmp_walk('IP-MIB::ipNetToMediaPhysAddress');

        // parse result
        $n = 0;
        foreach ($res1 as $r) {
            $res[$n]['ip'] = $this->parse_snmp_result_value($r);
            $n++;
        }

        $n = 0;
        foreach ($res2 as $r) {
            $res[$n]['mac'] = $this->format_snmp_mac_value($r);
            $n++;
        }

        // save result
        $this->save_last_result($res);

        // return response
        return $res ?? false;
    }

    /**
     * Fetch routing table from device.
     *
     * @return void
     */
    private function get_routing_table()
    {
        // init
        $this->connection_open();

        // fetch
        $res1 = $this->snmp_walk('IP-FORWARD-MIB::ipCidrRouteDest');
        $res2 = $this->snmp_walk('IP-FORWARD-MIB::ipCidrRouteMask');

        // parse result
        $n = 0;
        foreach ($res1 as $r) {
            $res[$n]['subnet'] = $this->parse_snmp_result_value($r);
            $n++;
        }

        $n = 0;
        foreach ($res2 as $r) {
            $res[$n]['mask'] = $this->parse_snmp_result_value($r);
            $n++;
        }

        // save result
        $this->save_last_result($res);

        // return response
        return $res ?? false;
    }

    /**
     * Fetch vlan table from device.
     *
     * @return void
     */
    private function get_vlan_table()
    {
        // init
        $this->connection_open();

        // fetch
        $res1 = $this->snmp_walk('CISCO-VTP-MIB::vtpVlanName', '1');

        // parse result
        foreach ($res1 as $k => $r) {
            // set number
            $k = str_replace($this->snmp_oids['CISCO-VTP-MIB::vtpVlanName'].'.1.', '', (string) $k);
            $exploded_k = explode('.', $k);
            $k = array_pop($exploded_k);
            // set value
            $r = trim(str_replace('"', '', substr((string) $r, strpos((string) $r, ':') + 2)));
            $res[$k] = $r;
        }

        // save result
        $this->save_last_result($res);

        // return response
        return $res ?? false;
    }

    /**
     * Decode mplsVpnVrfName oid to ASCII
     *
     * @param  string  $oid
     * @return string
     */
    private function decode_mplsVpnVrfName($oid)
    {
        // mplsVpnVrfName. When this object is used as an index to a table,
        // the first octet is the string length, and subsequent octets are
        // the ASCII codes of each character.
        // For example, “vpn1” is represented as 4.118.112.110.49.
        $a = array_values(array_filter(explode('.', $oid)));
        if (($a[0] + 1) != count($a)) {
            return $oid;
        }

        $mplsVpnVrfName = '';

        foreach ($a as $i => $v) {
            if ($i == 0) {
                continue;
            }

            $mplsVpnVrfName .= chr($v);
        }

        return $mplsVpnVrfName;
    }

    /**
     * Fetch vrf table from device.
     *
     * @return void
     */
    private function get_vrf_table()
    {
        // init
        $this->connection_open();

        // fetch
        $res = [];
        $res1 = $this->snmp_walk('MPLS-VPN-MIB::mplsVpnVrfRouteDistinguisher');
        $res2 = $this->snmp_walk('MPLS-VPN-MIB::mplsVpnVrfDescription');

        // parse results
        foreach ($res1 as $k => $r) {
            // set name
            $k = str_replace($this->snmp_oids['MPLS-VPN-MIB::mplsVpnVrfRouteDistinguisher'].'.', '', (string) $k);
            $k = str_replace('"', '', (string) $k);
            $k = $this->decode_mplsVpnVrfName($k);
            // set rd
            $r = $this->parse_snmp_result_value($r);
            $res[$k]['rd'] = $r;
        }

        foreach ($res2 as $k => $r) {
            // set name
            $k = str_replace($this->snmp_oids['MPLS-VPN-MIB::mplsVpnVrfDescription'].'.', '', (string) $k);
            $k = str_replace('"', '', (string) $k);
            $k = $this->decode_mplsVpnVrfName($k);
            // set descr
            $r = $this->parse_snmp_result_value($r);
            $res[$k]['descr'] = $r;
        }

        // save result
        $this->save_last_result($res);

        // return response
        return $res ?? false;
    }

    /**
     * Extract TYPE: VALUE from SNMP output
     *  IPADDRESS: 1.2.3.4
     *  STRING:  255.255.255.0
     *
     * @param  mixed  $input
     * @return array
     */
    private function extract_type_and_value($input)
    {
        if (! is_string($input)) {
            throw new Exception(_('SNMP response is not a valid string'));
        }

        $input = stripslashes($input);

        // extract "TYPE: VALUE"
        preg_match('/^"?([^ ]+:)(.*)"?$/', $input, $matches);

        if (count($matches) != 3) {
            throw new Exception(_('Unable to parse "type: value" from SNMP response'));
        }

        // return array($type, $value)
        return [trim($matches[1]), trim($matches[2])];
    }

    /**
     * Standardise SNMP MACs  -> 0:1:fe   >> 00:01:fe
     *                        -> 0-1-fe   >> 00:01:fe
     *                        -> 00 01 fe >> 00:01:fe
     *
     * @param  string  $input
     * @return string
     */
    private function format_snmp_mac_value($input)
    {
        try {
            $mac_parts = [];
            [$type, $mac] = $this->extract_type_and_value($input);

            if (strlen((string) $mac) == 6) {
                // 6 byte binary string (Cisco bug?), try unpacking to hex string.
                $mac = unpack('H*mac', (string) $mac)['mac'];
            }

            if (preg_match('/^[0-9a-fA-F]{12}$/', (string) $mac)) {
                // hex string "0011223344AA"
                $mac_parts = str_split((string) $mac, 2);
            } elseif (preg_match('/^([0-9a-fA-F]{1,2})[ :-]([0-9a-fA-F]{1,2})[ :-]([0-9a-fA-F]{1,2})[ :-]([0-9a-fA-F]{1,2})[ :-]([0-9a-fA-F]{1,2})[ :-]([0-9a-fA-F]{1,2})$/', (string) $mac, $matches)) {
                // separated MAC address, 0:1b:c:55:7
                unset($matches[0]);
                foreach ($matches as $i => $v) {
                    $mac_parts[$i] = str_pad($v, 2, '0', STR_PAD_LEFT);
                }
            }

            if (count($mac_parts) != 6) {
                throw new Exception(_('Unable to process SNMP value'));
            }

            return strtoupper(implode(':', $mac_parts));
        } catch (Exception $exception) {
            if (Config::ValueOf('debugging')) {
                $this->Result->warn('info', $exception->getMessage().': "'.escape_input($input).'"');
            }

            return '';
        }
    }

    /**
     * Parses result - removes STRING:
     *
     * @param  string  $input
     * @return string
     */
    private function parse_snmp_result_value($input)
    {
        try {
            [$type, $value] = $this->extract_type_and_value($input);

            return escape_input($value);
        } catch (Exception $exception) {
            if (Config::ValueOf('debugging')) {
                $this->Result->warn('info', $exception->getMessage().': "'.escape_input($input).'"');
            }

            return '';
        }
    }
}
