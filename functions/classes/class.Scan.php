<?php

/**
 *  phpIPAM SCAN and PING class
 */
class Scan extends Common_functions
{
    /**
     * (array of objects) to store addresses, address ID is array index
     *
     * @var mixed
     */
    public $addresses;

    /**
     * php executable file
     *
     * (default value: null)
     *
     * @var mixed
     */
    public $php_exec;

    /**
     * default icmp type
     *
     * (default value: "ping")
     *
     * @var string
     */
    public $icmp_type = 'ping';

    /**
     * Sets OS type
     *
     * @var string
     */
    public $os_type = 'default';

    /**
     * icmp timeout
     *
     * (default value: 1)
     *
     * @var int
     */
    protected $icmp_timeout = 1;

    /**
     * icmp retries
     *
     * (default value: 1)
     *
     * @var int
     */
    protected $icmp_count = 1;

    /**
     *  exit or return icmp status
     *
     * (default value: false)
     *
     * @var bool
     */
    protected $icmp_exit = false;

    /**
     * Scan type
     *
     * @var string
     */
    private $ping_type;

    /**
     * ping binary path
     *
     * @var string
     */
    private $ping_path;

    /**
     * fping binary path
     *
     * @var string
     */
    private $fping_path;

    /**
     * last fping result
     *
     * @var array
     */
    public $fping_result = [];

    /**
     * exit code of the last fping run
     *
     * @var int
     */
    public $fping_retval = -1;

    /**
     * number of hosts fping reported on during the last run, reachable or not.
     * It shows that the subnet was actually enumerated.
     *
     * @var int
     */
    public $fping_lines = 0;

    /**
     * Ping RTT
     *
     * @var int
     */
    public $rtt;

    /**
     * Database
     *
     * @var Database_PDO
     */
    protected $Database;

    /**
     * Subnets
     *
     * @var Subnets
     */
    protected $Subnets;

    /**
     * Addresses
     *
     * @var Addresses
     */
    protected $Addresses;

    /**
     * __construct function
     *
     * @param  mixed  $settings  (default: null)
     */
    public function __construct(Database_PDO $database, $settings = null)
    {
        parent::__construct();

        // Save database object
        $this->Database = $database;
        // initialize Result
        $this->Result = new Result;

        // fetch settings
        $settings = is_null($this->settings) ? $this->get_settings() : (object) $this->settings;

        $this->ping_type = $settings->scanPingType;
        $this->ping_path = $settings->scanPingPath;
        $this->fping_path = $settings->scanFPingPath;

        // set type
        $this->reset_scan_method($this->ping_type);
        // set OS type
        $this->set_os_type();
        // set php exec
        $this->set_php_exec();
        // Log object
        $this->Log = new Logging($this->Database, $settings);

        if ($this->icmp_type != 'none' && $errmsg = php_feature_missing(null, ['exec'])) {
            $this->Result->show('danger', $errmsg, true);
        }
    }

    /**
     * Returns all possible ping types / apps
     *
     * @return array
     */
    public function ping_fetch_types()
    {
        return ['none', 'ping', 'pear', 'fping'];
    }

    /**
     * This function resets the scan method, for cron scripts
     *
     * @param  mixed  $method
     * @return void
     */
    public function reset_scan_method($method)
    {
        // fetch possible methods
        $possible = $this->ping_fetch_types();
        // check
        if (! in_array($method, $possible)) {
            // die or print?
            if ($this->icmp_exit) {
                exit(json_encode(['status' => 1, 'error' => _('Invalid scan method.')]));
            }

            $this->Result->show('danger', _('Invalid scan method.'), true);
        } else {
            // ok
            $this->icmp_type = $method;
        }
    }

    /**
     * Sets php exec
     *
     * @return void
     */
    private function set_php_exec()
    {
        // Invoked via CLI, use current php-cli binary if known (>php5.3)
        if (PHP_SAPI === 'cli' && defined('PHP_BINARY')) {
            $this->php_exec = PHP_BINARY;

            return;
        }

        // Invoked via HTML (or php5.3)
        $php_cli_binary = Config::ValueOf('php_cli_binary');

        // Check for user specified php-cli binary (Multiple php versions installed)
        if (! empty($php_cli_binary)) {
            $this->php_exec = $php_cli_binary;

            return;
        }

        // Default: Use system default php version symlinked to php in PHP_BINDIR
        $this->php_exec = $this->os_type == 'Windows' ? PHP_BINARY : PHP_BINDIR.'/php';
    }

    /**
     * Sets OS type
     */
    private function set_os_type()
    {
        if (PHP_OS == 'FreeBSD' || PHP_OS == 'NetBSD') {
            $this->os_type = 'FreeBSD';
        } elseif (PHP_OS == 'Linux' || PHP_OS == 'OpenBSD') {
            $this->os_type = 'Linux';
        } elseif (in_array(PHP_OS, ['WIN32', 'Windows', 'WINNT'])) {
            $this->os_type = 'Windows';
        }
    }

    /**
     * Set weather the code should exit or return
     *
     *  Default is return
     *
     * @param  bool  $exit  (default: false)
     * @return void
     */
    public function ping_set_exit($exit = false)
    {
        $this->icmp_exit = $exit;
    }

    /**
     *  @ping @icmp methods
     *  --------------------------------
     */

    /**
     * Function that pings address and checks if it responds
     *
     *  any script can be used by extension, important are results
     *
     *  0 = Alive
     *  1 = Offline
     *  2 = Offline
     *
     *  all other codes can be explained in ping_exit_explain method
     *
     * @param  mixed  $address
     * @param  int  $count  (default: 1)
     * @param  int  $timeout  (default: 1)
     * @return int
     */
    public function ping_address($address, $count = 1, $timeout = 1)
    {
        // set parameters
        $this->icmp_timeout = $timeout;
        $this->icmp_count = $count;

        // make sure it is in right format
        $address = $this->transform_address($address, 'dotted');

        // ping with selected method
        switch ($this->icmp_type) {
            case 'ping':
                return $this->ping_address_method_ping($address);
            case 'pear':
                return $this->ping_address_method_pear($address);
            case 'fping':
                return $this->ping_address_method_fping($address);
            default:
                return $this->ping_address_method_none($address);
        }
    }

    /**
     * Null Ping method - return "Scanning disabled" (1001)
     */
    protected function ping_address_method_none($address)
    {
        if ($this->icmp_exit) {
            exit(1001);
        }

        return 1001;
    }

    /**
     * Ping selected address and return response
     *
     *  timeout value: for miliseconds multiply by 1000
     *
     * @param  string  $address  // IPv4/IPv6
     * @return int
     */
    protected function ping_address_method_ping($address)
    {
        // if ipv6 append 6
        $ping_path = ($this->identify_address($address) == 'IPv6') ? $this->ping_path.'6' : $this->ping_path;

        // verify ping path
        $this->ping_verify_path($ping_path);

        $icmp_count = filter_var($this->icmp_count, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1, 'max_range' => 5]]);
        $icmp_timeout = filter_var($this->icmp_timeout, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1, 'max_range' => 2]]);

        // set ping command based on OS type
        if ($this->os_type == 'FreeBSD') {
            $cmd = sprintf('%s -c %d -W %d %s 1>/dev/null 2>&1', escapeshellcmd($ping_path), $icmp_count, $icmp_timeout * 1000, escapeshellarg($address));
        } elseif ($this->os_type == 'Linux') {
            $cmd = sprintf('%s -c %d -W %d %s 1>/dev/null 2>&1', escapeshellcmd($ping_path), $icmp_count, $icmp_timeout, escapeshellarg($address));
        } elseif ($this->os_type == 'Windows') {
            $cmd = sprintf('%s -n %d -w %d %s', escapeshellcmd($ping_path), $icmp_count, $icmp_timeout * 1000, escapeshellarg($address));
        } else {
            $cmd = sprintf('%s -c %d -n %s 1>/dev/null 2>&1', escapeshellcmd($ping_path), $icmp_count, escapeshellarg($address));
        }

        // for IPv6 remove wait
        if ($this->identify_address($address) == 'IPv6') {
            $cmd = explode(' ', $cmd);
            unset($cmd[3], $cmd[4]);
            $cmd = implode(' ', $cmd);
        }

        // execute command, return $retval
        exec($cmd, $output, $retval);

        // return result for web or cmd
        if ($this->icmp_exit) {
            exit($retval);
        }

        return $retval;
    }

    /**
     * Ping selected address with PEAR ping package
     *
     * @param  string  $address
     * @return int
     */
    protected function ping_address_method_pear($address)
    {
        // we need pear ping package
        require_once __DIR__.'/../PEAR/Net/Ping.php';
        $ping = Net_Ping::factory();

        // ipv6 not supported
        if (! is_object($ping) || $this->identify_address($address) == 'IPv6') {
            // return result for web or cmd
            if ($this->icmp_exit) {
                exit(255);
            }

            return 255;
        }

        // Check for PEAR_Error
        if ($ping instanceof PEAR_Error) {
            // return result for web or cmd
            if ($this->icmp_exit) {
                exit($ping->code);
            }

            return $ping->code;
        }

        // check for errors
        if ($ping->pear->isError($ping)) {
            if ($this->icmp_exit) {
                exit($ping->getMessage());
            }

            return $ping->getMessage();
        }

        // set count and timeout
        $ping->setArgs(['count' => $this->icmp_timeout, 'timeout' => $this->icmp_timeout]);
        // execute
        $ping_response = $ping->ping($address);
        // check response for error
        if ($ping->pear->isError($ping_response)) {
            $result['code'] = 2;
        } else {
            // all good
            if ($ping_response->_transmitted == $ping_response->_received) {
                $result['code'] = 0;
                $this->rtt = 'RTT: '.strstr((string) $ping_response->_round_trip['avg'], '.', true);
            } elseif ($ping_response->_received == 0) {
                // ping loss
                $result['code'] = 1;
            } else {
                // failed
                $result['code'] = 3;
            }
        }

        // return result for web or cmd
        if ($this->icmp_exit) {
            exit($result['code']);
        }

        return $result['code'];
    }

    /**
     * Ping selected address with fping function
     *
     *  Exit status is:
     *      0 if all the hosts are reachable,
     *      1 if some hosts were unreachable,
     *      2 if any IP addresses were not found,
     *      3 for invalid command line arguments,
     *      4 for a system call failure.
     *
     *  fping cannot be run from web, it needs root privileges to be able to open raw socket :/
     *
     * @param  mixed  $address  // IPv4/IPv6
     * @return int
     */
    public function ping_address_method_fping($address)
    {
        $this->ping_verify_path($this->fping_path);

        // set command
        $type = ($this->identify_address($address) == 'IPv6') ? '--ipv6' : '--ipv4';
        $icmp_count = filter_var($this->icmp_count, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1, 'max_range' => 5]]);
        $icmp_timeout = filter_var($this->icmp_timeout, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1, 'max_range' => 2]]);

        $cmd = sprintf('%s %s -c %d -t %d %s', escapeshellcmd($this->fping_path), $type, $icmp_count, $icmp_timeout * 1000, escapeshellarg($address));
        // execute command, return $retval
        exec($cmd, $output, $retval);

        // save result
        if ($retval == 0) {
            $this->save_fping_rtt($output[0]);
        }

        // return result for web or cmd
        if ($this->icmp_exit) {
            exit($retval);
        }

        return $retval;
    }

    /**
     * Saves RTT for fping
     *
     * @param  mixed  $line
     * @return void
     */
    private function save_fping_rtt($line)
    {
        // 173.192.112.30 : xmt/rcv/%loss = 1/1/0%, min/avg/max = 160/160/160
        $tmp = explode(' ', (string) $line);

        // save rtt
        if (is_array($tmp) && isset($tmp[7])) {
            $this->rtt = 'RTT: '.str_replace('(', '', $tmp[7]);
        }
    }

    /**
     * Ping selected address with fping function
     *
     *  Exit status is:
     *      0 if all the hosts are reachable,
     *      1 if some hosts were unreachable,
     *      2 if any IP addresses were not found,
     *      3 for invalid command line arguments,
     *      4 for a system call failure.
     *
     *  fping cannot be run from web, it needs root privileges to be able to open raw socket :/
     *
     * @param  mixed  $subnet_cidr  //CIDR
     * @param  bool  $return_result
     * @return array|int - array of reachable addresses if $return_result is true, fping exit code otherwise
     */
    public function ping_address_method_fping_subnet($subnet_cidr, $return_result = false)
    {
        $this->ping_verify_path($this->fping_path);
        $out = [];
        // set command
        $cmd = sprintf('%s -c %s -t %s -Agq %s 2>&1', escapeshellcmd($this->fping_path), escapeshellarg($this->icmp_count), escapeshellarg($this->icmp_timeout * 1000), escapeshellarg((string) $subnet_cidr));
        // execute command, return $retval
        exec($cmd, $output, $retval);

        // save exit code, it is not returned when the addresses are returned
        $this->fping_retval = $retval;

        // save result
        $lines = 0;
        if (is_array($output)) {
            foreach ($output as $line) {
                $match = preg_match('/xmt\/rcv\/%loss = \d+\/\d+\/(\d+)%/', $line, $matches);

                // count every host fping reported on, reachable or not: it is the only
                // proof that the subnet was enumerated and not just rejected
                if ($match) {
                    $lines++;
                }

                // no match or 100% packet loss
                if (! $match || $matches[1] == 100) {
                    continue;
                }

                $tmp = explode(' ', $line);
                $out[] = $tmp[0];
            }
        }

        // save to var
        $this->fping_result = $out;
        $this->fping_lines = $lines;

        // return result?
        if ($return_result) {
            return $out;
        }

        // return result for web or cmd
        if ($this->icmp_exit) {
            exit($retval);
        }

        return $retval;
    }

    /**
     * Verifies that ping file exists
     *
     * @param  mixed  $path
     * @return void
     */
    private function ping_verify_path($path)
    {
        // Windows
        if ($this->os_type == 'Windows') {
            if (! file_exists('"'.preg_replace('`(?<!^) `', '^ ', escapeshellcmd($path)).'"')) {
                if ($this->icmp_exit) {
                    exit($this->ping_exit_explain(1000));
                }

                return $this->Result->show('danger', _($this->ping_exit_explain(1000)), true);
            }
        } else {
            if (! file_exists(escapeshellcmd($path))) {
                if ($this->icmp_exit) {
                    exit($this->ping_exit_explain(1000));
                }

                return $this->Result->show('danger', _($this->ping_exit_explain(1000)), true);
            }
        }
    }

    /**
     * Explains invalid error codes
     *
     * @param  mixed  $code
     * @return string
     */
    public function ping_exit_explain($code)
    {
        // fetch explain codes
        $explain_codes = $this->ping_set_exit_code_explains();

        // return code
        return $explain_codes[$code] ?? '';
    }

    /**
     * This function sets ping exit code and message mappings
     *
     *  http://www.freebsd.org/cgi/man.cgi?query=sysexits&apropos=0&sektion=0&manpath=FreeBSD+4.3-RELEASE&arch=default&format=ascii
     *
     *  extend if needed for future scripts
     *
     * @return array
     */
    public function ping_set_exit_code_explains()
    {
        return [
            0 => 'SUCCESS',
            1 => 'OFFLINE',
            2 => 'ERROR',
            3 => 'UNKNOWN ERROR',
            64 => 'EX_USAGE',
            65 => 'EX_DATAERR',
            68 => 'EX_NOHOST',
            70 => 'EX_SOFTWARE',
            71 => 'EX_OSERR',
            72 => 'EX_OSFILE',
            73 => 'EX_CANTCREAT',
            74 => 'EX_IOERR',
            75 => 'EX_TEMPFAIL',
            77 => 'EX_NOPERM',
            255 => 'EX_NOT_SUPPORTED',
            1000 => _('Invalid ping path'),
            1001 => _('Scanning disabled'),
        ];
    }

    /**
     * Update lastseen field for specific IP address
     *
     * @param  int  $id
     * @param  datetime|null  $datetime
     * @param  string|null  $mac
     * @return bool - true on success, false if the address could not be updated
     */
    public function ping_update_lastseen($id, $datetime = null, $mac = null)
    {
        // set datetime
        $datetime = $datetime ?? date('Y-m-d H:i:s');
        // execute
        $update_ipaddress = ['id' => $id, 'lastSeen' => $datetime];
        if (! is_null($mac)) {
            $update_ipaddress['mac'] = $mac;
        }

        try {
            $this->Database->updateObject('ipaddresses', $update_ipaddress, 'id');
        } catch (Exception $exception) {
            // log - do not print anything, callers decide how to report the failure
            try {
                $this->Log->write(_('Status update'), _('Failed to update address status.').' Id: '.$id, 2);
            } catch (Exception $log_exception) {
                // the database is probably the part that failed, do not fail over the log entry
            }

            // only print when debugging is on
            if ($this->debugging === true) {
                $this->Result->warn('danger', _('Failed to update address status.'));
            }

            return false;
        }

        return true;
    }

    /**
     * Update last check time for agent
     *
     * @param  int  $id
     * @param  false|datetime  $datetime
     * @return void
     */
    public function ping_update_scanagent_checktime($id, $datetime = false)
    {
        // set date
        $datetime = $datetime === false ? date('Y-m-d H:i:s') : $datetime;
        // execute
        try {
            $this->Database->updateObject('scanAgents', ['id' => $id, 'last_access' => $datetime], 'id');
        } catch (Exception $exception) {
        }
    }

    /**
     * Updates last time that subnet was scanned
     *
     * @param  int  $subnet_id
     * @param  false|datetime  $datetime
     * @return void
     */
    public function update_subnet_scantime($subnet_id, $datetime = false)
    {
        // set date
        $datetime = $datetime === false ? date('Y-m-d H:i:s') : $datetime;
        // update
        try {
            $this->Database->updateObject('subnets', ['id' => $subnet_id, 'lastScan' => $datetime], 'id');
        } catch (Exception $exception) {
        }
    }

    /**
     * Updates last time discovery check was run on subnet
     *
     * @param  int  $subnet_id
     * @param  false|datetime  $datetime
     * @return void
     */
    public function update_subnet_discoverytime($subnet_id, $datetime = false)
    {
        // set date
        $datetime = $datetime === false ? date('Y-m-d H:i:s') : $datetime;
        // update
        try {
            $this->Database->updateObject('subnets', ['id' => $subnet_id, 'lastDiscovery' => $datetime], 'id');
        } catch (Exception $exception) {
        }
    }

    /**
     * Updates address tag if state changes
     *
     * @param  int  $address_id
     * @param  int  $tag_id  (default: 2)
     * @param  int  $old_tag_id  (default: null)
     * @param  string  $last_seen_date  (default: false)
     * @return bool
     */
    public function update_address_tag($address_id, $tag_id = 2, $old_tag_id = null, $last_seen_date = false)
    {
        if (is_numeric($address_id)) {
            // don't update statuses for never seen addresses !
            if ($last_seen_date !== false && ! is_null($last_seen_date) && strlen($last_seen_date) > 2 && $last_seen_date != '0000-00-00 00:00:00' && $last_seen_date != '1970-01-01 00:00:01' && $last_seen_date != '1970-01-01 01:00:00') {
                // don't update reserved to offline
                if ($tag_id != 1 || $old_tag_id != 3) {
                    try {
                        $this->Database->updateObject('ipaddresses', ['id' => $address_id, 'state' => $tag_id], 'id');
                    } catch (Exception $e) {
                        return false;
                    }
                } else {
                    return false;
                }
            } else {
                return false;
            }
        } else {
            return false;
        }

        // ok
        return true;
    }

    /**
     * Opens socket connection on specified TCP ports, if at least one is available host is alive
     *
     * @param  mixed  $address
     * @param  mixed  $port
     * @return void
     */
    public function telnet_address($address, $port)
    {
        // set all ports
        $ports = explode(',', str_replace(';', ',', (string) $port));
        // default response is dead
        $retval = 1;
        // try each port until one is alive
        foreach ($ports as $p) {
            // open socket
            $conn = @fsockopen($address, $p, $errno, $errstr, $this->icmp_timeout);
            if ($conn !== false) {
                $retval = 0;    // set return as port if alive
                fclose($conn);
                break;          // end foreach if success
            }
        }

        // exit with result
        exit($retval);
    }

    /**
     *  @prepare addresses methods
     *  --------------------------------
     */

    /**
     * Returns all addresses to be scanned or updated
     *
     * @param  mixed  $type  //discovery, update
     * @param  mixed  $subnet
     * @param  bool  $type
     * @return array
     */
    public function prepare_addresses_to_scan($type, $subnet, $die = true)
    {
        // discover new addresses
        if ($type == 'discovery') {
            return is_numeric($subnet) ? $this->prepare_addresses_to_discover_subnetId($subnet, $die) : $this->prepare_addresses_to_discover_subnet($subnet);
        }

        // update addresses statuses
        if ($type == 'update') {
            return $this->prepare_addresses_to_update($subnet);
        }

        exit(json_encode(['status' => 1, 'error' => _('Invalid scan type provided.')]));
    }

    /**
     * Returns array of all addresses to be scanned inside subnet defined with subnetId
     *
     * @param  mixed  $subnetId
     * @param  bool  $die
     * @return array
     */
    public function prepare_addresses_to_discover_subnetId($subnetId, $die)
    {
        // initialize classes
        $Subnets = new Subnets($this->Database);

        // subnet ID is provided, fetch subnet
        $subnet = $Subnets->fetch_subnet(null, $subnetId);
        if ($subnet === false) {
            if ($die) {
                exit(json_encode(['status' => 1, 'error' => _('Invalid subnet ID provided.')]));
            }

            return [];
        }

        // we should support only up to 4094 hosts!
        if ($Subnets->max_hosts($subnet) > 4096 && PHP_SAPI != 'cli') {
            if ($die) {
                exit(json_encode(['status' => 1, 'error' => _('Scanning from GUI is only available for subnets up to /20 or 4096 hosts!')]));
            }

            return [];
        }

        // set array of addresses to scan, exclude existing!
        $ip = $Subnets->get_all_possible_subnet_addresses($subnet);

        // remove existing
        $ip = $this->remove_existing_subnet_addresses($ip, $subnetId);

        // none to scan?
        if (count($ip) == 0) {
            if ($die) {
                exit(json_encode(['status' => 1, 'error' => "Didn't find any address to scan!"]));
            }

            return [];
        }

        // return
        return $ip;
    }

    /**
     * Removes existing addresses from
     *
     * @param  mixed  $ip  //array of ip addresses in decimal format
     * @param  mixed  $subnetId  //id of subnet
     * @return array
     */
    private function remove_existing_subnet_addresses($ip, $subnetId)
    {
        // first fetch all addresses
        $Addresses = new Addresses($this->Database);
        // get all existing IP addresses in subnet
        $addresses = $Addresses->fetch_subnet_addresses($subnetId);
        // if some exist remove them
        if (is_array($addresses) && is_array($ip) && $ip != []) {
            foreach ($addresses as $a) {
                $key = array_search($a->ip_addr, $ip);
                if ($key !== false) {
                    unset($ip[$key]);
                }
            }

            // reindex array for pinging
            $ip = array_values(@$ip);
        }

        // return
        return is_array(@$ip) ? $ip : [];
    }

    /**
     * Returns array of all addresses in subnet
     *
     * @param  mixed  $subnet
     * @return array
     */
    public function prepare_addresses_to_discover_subnet($subnet)
    {
        // initialize classes
        $Subnets = new Subnets($this->Database);

        // result
        $ip = $Subnets->get_all_possible_subnet_addresses($subnet);
        // none to scan?
        if (count($ip) == 0) {
            exit(json_encode(['status' => 1, 'error' => _("Didn't find any address to scan!")]));
        }

        // result
        return $ip;
    }

    /**
     * Returns array of all addresses to be scanned
     *
     * @param  mixed  $subnetId
     * @return array
     */
    public function prepare_addresses_to_update($subnetId)
    {
        // first fetch all addresses
        $Addresses = new Addresses($this->Database);
        // get all existing IP addresses in subnet
        $subnet_addresses = $Addresses->fetch_subnet_addresses($subnetId);
        // create array
        if (is_array($subnet_addresses) && $subnet_addresses != []) {
            foreach ($subnet_addresses as $a) {
                $scan_addresses[$a->id] = $a->ip_addr;
            }

            // reindex
            $scan_addresses = array_values(@$scan_addresses);

            // return
            return $scan_addresses;
        }

        return [];
    }
}

/**
 *  @scan helper functions
 * ------------------------
 */

/**
 *  Ping address helper for CLI threading
 *
 *  used for:
 *      - icmp status update (web > ping, pear)
 *      - icmp subnet discovery (web > ping, pear)
 *      - icmp status update (cli)
 *      - icmp discovery (cli)
 *
 * @param  string  $address
 * @return int
 */
function ping_address($address)
{
    //  $Database = new Database_PDO;
    //  $Scan = new Scan ($Database);
    global $Scan;

    // scan
    return $Scan->ping_address($address);
}

/**
 *  Telnet address helper for CLI threading
 *
 * @param  string  $address
 * @param  int  $port
 * @return int
 */
function telnet_address($address, $port)
{
    global $Scan;

    // scan
    return $Scan->telnet_address($address, $port);
}

/**
 *  fping subnet helper for fping threading, all methods
 *
 *  The addresses, the fping exit code and the number of hosts fping reported on are returned
 *  together: the scan runs in a child process that is killed once this callback returns, so the
 *  parent cannot read the exit code from the process status (see PingThread::getExitCode()).
 *
 * @param  string  $subnet_cidr
 * @return array - ['retval' => int, 'lines' => int, 'results' => array]
 */
function fping_subnet($subnet_cidr)
{
    global $Scan;

    // scan
    $results = $Scan->ping_address_method_fping_subnet($subnet_cidr, true);

    return ['retval' => (int) $Scan->fping_retval, 'lines' => (int) $Scan->fping_lines, 'results' => $results];
}
