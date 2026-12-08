<?php

/**
 *    phpIPAM PowerDNS class to work with PowerDNS
 *
 *    https://wiki.powerdns.com/trac/wiki/fields
 */
class PowerDNS extends Common_functions
{
    /**
     * connection error string
     *
     * (default value: false)
     *
     * @var bool|string
     */
    public $error = false;

    /**
     * Database settings
     *
     * @var array|object
     */
    public $db_settings;

    /**
     * Array of DB errors
     *
     * @var array|null
     */
    public $db_check_error;

    /**
     * Active DB connection
     *
     * @var mixed
     */
    public $active_db = false;

    /**
     * Default settings
     *
     * @var object
     */
    public $defaults;

    /**
     * Number of results
     *
     * @var int
     */
    public $limit;

    /**
     * Order field
     *
     * @var string
     */
    public $orderby;

    /**
     * Order direction
     *
     * @var string
     */
    public $orderdir;

    /**
     * Domain types
     *
     * @var object
     */
    public $domain_types;

    /**
     * Record types
     *
     * @var mixed
     */
    public $record_types;

    /**
     * ttl value
     *
     * @var object
     */
    public $ttl;

    /**
     * Last insert id
     *
     * @var int|string
     */
    public $lastId;

    /**
     * array of domains - index = id
     *
     * (default value: array())
     *
     * @var array
     */
    private $domains_cache = [];

    /**
     * Database class - phpipam
     *
     * @var Database_PDO
     */
    protected $Database;

    /**
     * Database class - pdns
     *
     * @var Database_PDO
     */
    protected $Database_pdns;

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
        // set database
        $this->db_set();

        // set domain types
        $this->set_domain_types();
        // set record types
        $this->set_record_types();
        // set query values
        $this->set_query_values();
        // set ttl values
        $this->set_ttl_values();
    }

    /* @database settings ---------- */

    /**
     * Sets database connection
     */
    private function db_set()
    {
        // decode values form powerDNS
        $this->db_settings = strlen((string) $this->settings->powerDNS) > 10 ? db_json_decode($this->settings->powerDNS) : db_json_decode($this->db_set_db_settings());

        // if comma delimited host
        if (strpos((string) $this->db_settings->host, ';') !== false) {
            // get all databases
            $this->db_settings->host = explode(';', (string) $this->db_settings->host);
            // set active index
            $this->active_db = false;
            // check each, use first we are able to connect to
            foreach ($this->db_settings->host as $key => $host) {
                // set connection
                unset($this->Database_pdns);
                $this->Database_pdns = new Database_PDO($this->db_settings->username, $this->db_settings->password, $host, $this->db_settings->port, $this->db_settings->name);
                // check connection, try untill it fails
                if (! $this->db_check()) {
                    $this->db_check_error[] = $this->error.' :: '.$host;
                } else {
                    if ($this->active_db == false) {
                        $this->active_db = $key;
                    }
                }
            }

            // connect to active
            $this->Database_pdns = new Database_PDO($this->db_settings->username, $this->db_settings->password, $this->db_settings->host[$this->active_db], $this->db_settings->port, $this->db_settings->name);
        } else {
            // set connection
            $this->Database_pdns = new Database_PDO($this->db_settings->username, $this->db_settings->password, $this->db_settings->host, $this->db_settings->port, $this->db_settings->name);
        }
    }

    /**
     * Sets default values for database connection and other parameters
     *
     * @return string
     */
    private function db_set_db_settings()
    {
        // init
        $this->defaults = new StdClass;
        // database
        $this->defaults->host = '127.0.0.1';
        $this->defaults->name = 'pdns';
        $this->defaults->username = 'pdns';
        $this->defaults->password = 'pdns';
        $this->defaults->port = 3306;
        $this->defaults->autoserial = 'No';
        // default values
        $this->defaults->ns = 'localhost';
        $this->defaults->hostmaster = $this->settings->siteAdminMail;
        $this->defaults->refresh = 180;
        $this->defaults->retry = 3600;
        $this->defaults->expire = 604800;
        $this->defaults->nxdomain_ttl = 180;
        $this->defaults->ttl = 86400;

        // return
        return json_encode($this->defaults);
    }

    /**
     * Checks database connection with given parameters
     *
     * @return bool
     */
    public function db_check()
    {
        try {
            $this->Database_pdns->connect();
        } catch (Exception $exception) {
            // error
            $this->error = $exception->getMessage();

            return false;
        }

        // ok
        return true;
    }

    /**
     * Returns Id of last insert
     *
     * @return int
     */
    public function get_last_db_id()
    {
        return $this->Database_pdns->lastInsertId();
    }

    /**
     * Returns domain types
     */
    private function set_domain_types()
    {
        $types = [
            'NATIVE',
            'MASTER',
            'SLAVE',
            'SUPERSLAVE',
        ];
        // save
        $this->domain_types = (object) $types;
    }

    /**
     * Sets array of record types
     *
     *    https://doc.powerdns.com/md/types/
     *
     * $record_types[] = "DS";
     * $record_types[] = "SSHFP";
     * $record_types[] = "SRV";
     * $record_types[] = "DNSKEY";
     * $record_types[] = "NSEC";
     * $record_types[] = "RRSIG";
     * $record_types[] = "AFSDB";
     * $record_types[] = "CERT";
     * $record_types[] = "HINFO";
     * $record_types[] = "KEY";
     * $record_types[] = "LOC";
     * $record_types[] = "NAPTR";
     * $record_types[] = "RP";
     * $record_types[] = "TLSA";
     *
     *
     *    For now only basic record types are available because of validations.
     *    If some other record is required uncomment it, note that input will not be validated
     */
    private function set_record_types()
    {
        // init
        $record_types = [];
        // set array
        $record_types[] = 'A';
        $record_types[] = 'AAAA';
        $record_types[] = 'MX';
        $record_types[] = 'CAA';
        $record_types[] = 'CNAME';
        $record_types[] = 'PTR';
        $record_types[] = 'TXT';
        $record_types[] = 'NS';
        $record_types[] = 'SOA';
        $record_types[] = 'SPF';
        $record_types[] = 'SRV';
        $record_types[] = 'LUA';
        $record_types[] = 'TLSA';

        // save
        $this->record_types = (object) $record_types;
    }

    /**
     * Sets default values for TTL
     */
    private function set_ttl_values()
    {
        // init
        $ttl = [];
        // set array
        $ttl[60] = '1 minute';
        $ttl[180] = '3 minutes';
        $ttl[300] = '5 minutes';
        $ttl[600] = '10 minutes';
        $ttl[900] = '15 minutes';
        $ttl[1800] = '30 minutes';
        $ttl[2700] = '45 minutes';
        $ttl[3600] = '1 hour';
        $ttl[7200] = '2 hours';
        $ttl[10800] = '3 hours';
        $ttl[21600] = '6 hours';
        $ttl[43200] = '12 hours';
        $ttl[86400] = '24 hours';
        $ttl[604800] = '1 week';
        // save
        $this->ttl = (object) $ttl;
    }

    /**
     * set_query_values function.
     *
     * @param  int|string  $limit  (default: 1000000)
     * @param  string  $orderby  (default: "id")
     * @param  string  $orderdir  (default: "asc")
     */
    public function set_query_values($limit = 1000000, $orderby = 'id', $orderdir = 'asc')
    {
        $this->limit = $limit;           // number of results
        $this->orderby = $orderby;         // order field
        $this->orderdir = $orderdir;        // $order direction
    }

    /* @domains ---------- */

    /**
     * Edit domain wrapper
     *
     * @param  string  $action
     * @param  object|array  $values
     * @return void
     */
    public function domain_edit($action, $values)
    {
        // strip tags
        $values = $this->strip_input_tags($values);
        // execute based on action
        if ($action == 'add') {
            return $this->domain_add($values);
        }

        if ($action == 'edit') {
            return $this->domain_change($values);
        }

        if ($action == 'delete') {
            return $this->domain_delete($values);
        }

        return $this->Result->die('danger', _('Invalid action'));
    }

    /**
     * Creates new domain
     *
     * @param  object|array  $values
     * @return bool
     */
    private function domain_add($values)
    {
        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);

        // execute
        try {
            $this->Database_pdns->insertObject('domains', $values);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS domain create'), _('Failed to create PowerDNS domain').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $values), 2);
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS domain create'), _('New PowerDNS domain created').'.<hr>'.$this->array_to_log((array) $values), 0);

        // ok
        return true;
    }

    /**
     * Edits domain
     *
     * @param  object|array  $values
     * @return bool
     */
    private function domain_change($values)
    {
        // null empty values
        $values = $this->reformat_empty_array_fields($values, null);

        // execute
        try {
            $this->Database_pdns->updateObject('domains', $values);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS domain edit'), _('Failed to edit PowerDNS domain').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $values), 2);
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS domain edit'), _('PowerDNS domain edited').'<hr>'.$this->array_to_log((array) $values), 0);

        // ok
        return true;
    }

    /**
     * Deletes domain
     *
     * @param  object|array  $values
     * @return bool
     */
    private function domain_delete($values)
    {
        // save old
        $old_domain = $this->fetch_domain($values['id']);
        // execute
        try {
            $this->Database_pdns->deleteRow('domains', 'id', $values['id']);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS domain delete'), _('Failed to delete PowerDNS domain').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $old_domain), 2);
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS domain delete'), _('PowerDNS domain deleted').'.<hr>'.$this->array_to_log((array) $old_domain), 0);

        return true;
    }

    /**
     * Fetches all domains
     *
     * @return bool|array|object
     */
    public function fetch_all_domains()
    {
        // fetch
        try {
            $res = $this->Database_pdns->getObjects('domains', 'id');
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // cache
        if (is_array($res)) {
            foreach ($res as $r) {
                $this->domains_cache[$r->id] = $r;
            }
        }

        // result
        return count($res) > 0 ? $res : false;
    }

    /**
     * Fetches all forward domains
     *
     * @return bool|array|object
     */
    public function fetch_all_forward_domains()
    {
        // fetch
        try {
            $res = $this->Database_pdns->findObjects('domains', 'name', '%.arpa', 'name', true, true, true);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // cache
        if (is_array($res)) {
            foreach ($res as $r) {
                $this->domains_cache[$r->id] = $r;
            }
        }

        // result
        return count($res) > 0 ? $res : false;
    }

    /**
     * Fetches all reverse IPv4 domains
     *
     * @return bool|array|object
     */
    public function fetch_reverse_v4_domains()
    {
        // fetch
        try {
            $res = $this->Database_pdns->findObjects('domains', 'name', '%.in-addr.arpa', 'name', true, true);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // cache
        if (is_array($res)) {
            foreach ($res as $r) {
                $this->domains_cache[$r->id] = $r;
            }
        }

        // result
        return count($res) > 0 ? $res : false;
    }

    /**
     * Fetches all reverse IPv6 domains
     *
     * @return bool|array|object
     */
    public function fetch_reverse_v6_domains()
    {
        // fetch
        try {
            $res = $this->Database_pdns->findObjects('domains', 'name', '%.ip6.arpa', 'name', true, true);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // cache
        if (is_array($res)) {
            foreach ($res as $r) {
                $this->domains_cache[$r->id] = $r;
            }
        }

        // result
        return count($res) > 0 ? $res : false;
    }

    /**
     * Fetches domain record by id (numberic) of name (varchar)
     *
     * @param  string|int  $id
     * @return bool|array|object
     */
    public function fetch_domain($id)
    {
        // numeric of hostname
        return is_numeric($id) ? $this->fetch_domain_by_id($id) : $this->fetch_domain_by_name($id);
    }

    /**
     * Fetches domain details by id
     *
     * @param  int|string  $id
     * @return bool|array|object
     */
    public function fetch_domain_by_id($id)
    {
        // check cache
        if (array_key_exists($id, $this->domains_cache)) {
            return $this->domains_cache[$id];
        }

        // fetch
        try {
            $domain = $this->Database_pdns->getObject('domains', $id);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // cache
        $this->domains_cache[$domain->id] = $domain;

        // result
        return $domain ?? false;
    }

    /**
     * Fetches domain details by name
     *
     * @param  mixed  $name
     * @return object|false
     */
    public function fetch_domain_by_name($name)
    {
        // fetch
        try {
            $domain = $this->Database_pdns->findObjects('domains', 'name', $name);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        if (! is_array($domain) || $domain === []) {
            return false;
        }

        // cache
        $this->domains_cache[$domain[0]->id] = $domain[0];

        return $domain[0];
    }

    /**
     * Returns number of records for domain
     *
     * @param  mixed  $domain_id
     * @return void
     */
    public function count_domain_records($domain_id)
    {
        // query
        $query = 'SELECT COUNT(*) AS `cnt` FROM `records` WHERE `domain_id` = ? AND `type` IS NOT NULL;';
        // fetch
        try {
            $records = $this->Database_pdns->getObjectsQuery('records', $query, [$domain_id]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return $records[0]->cnt;
    }

    /**
     * Conts number of records types
     *
     * @param  mixed  $domain_id
     * @param  string  $type  (default: "PTR")
     * @return int|false
     */
    public function count_domain_records_by_type($domain_id, $type = 'PTR')
    {
        // query
        $query = 'select count(*) as `cnt` from `records` where `domain_id` = ? and `type` = ?;';
        // fetch
        try {
            $records = $this->Database_pdns->getObjectsQuery('records', $query, [$domain_id, $type]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return $records[0]->cnt;
    }

    /* records -------------------- */

    /**
     * Fetches all records for some domain
     *
     * @param  mixed  $domain_id
     * @return array|false
     */
    public function fetch_all_domain_records($domain_id)
    {
        $query = "SELECT * FROM `records` WHERE `domain_id` = ? AND `type` IS NOT NULL ORDER BY $this->orderby $this->orderdir LIMIT $this->limit;";
        // fetch
        try {
            $records = $this->Database_pdns->getObjectsQuery('records', $query, [$domain_id]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Fetches all records by type.
     *
     * @param  mixed  $domain_id
     * @param  mixed  $type
     * @return array|false
     */
    public function fetch_domain_records_by_type($domain_id, $type)
    {
        // query
        $query = "select * from `records` where `domain_id` = ? and `type` = ? order by $this->orderby $this->orderdir limit $this->limit;";
        // fetch
        try {
            $records = $this->Database_pdns->getObjectsQuery('records', $query, [$domain_id, $type]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Fetches record from database
     *
     * @param  int|string  $record_id
     * @return object|bool
     */
    public function fetch_record($record_id)
    {
        // validate int
        $this->validate_integer($record_id);
        // fetch
        try {
            $record = $this->Database_pdns->getObject('records', $record_id);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return $record ?? false;
    }

    /**
     * Searches domains referencing a hostname or ip
     *
     * @param  mixed  $hostname
     * @param  mixed  $ip
     * @return array|bool
     */
    public function search_domains_by_hostname_or_ip($hostname, $ip)
    {
        // query
        $query = "select DISTINCT(`domain_id`) from `records` where `name` = ? or `content` = ? and `type` != 'NS' and `type` != 'SOA';";
        // fetch
        try {
            $records = $this->Database_pdns->getObjectsQuery('records', $query, [$hostname, $ip]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Searches records for specific domainid for type and name values
     *
     * @param  mixed  $domain_id
     * @param  mixed  $type
     * @param  mixed  $name
     * @return object|array|bool
     */
    public function search_record_domain_type_name($domain_id, $type, $name)
    {
        // query
        $query = 'select * from `records` where `domain_id` = ? and `type` = ? and `name` = ? limit 1;';
        // fetch
        try {
            $records = $this->Database_pdns->getObjectQuery('records', $query, [$domain_id, $type, $name]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Searches for domain record
     *
     * @param  string  $field  (default: "content")
     * @param  mixed  $value  (default: null)
     * @param  string  $sortField  (default: 'id')
     * @param  bool  $sortAsc  (default: true)
     * @return array|false
     */
    public function search_records($field = 'content', $value = null, $sortField = 'id', $sortAsc = true)
    {
        // fetch
        try {
            $records = $this->Database_pdns->findObjects('records', $field, $value, $sortField, $sortAsc);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Search aliases for specific hostname
     *
     * @param  mixed  $hostname
     * @return array|false
     */
    public function seach_aliases($hostname)
    {
        // fetch
        try {
            $records = $this->Database_pdns->findObjects('records', 'content', $hostname, 'content', 'asc');
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // remove not CNAME
        if (is_array($records)) {
            foreach ($records as $k => $r) {
                if ($r->type !== 'CNAME') {
                    unset($records[$k]);
                }
            }
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Returns unique IP addresses from content field in pdns table
     *
     * @return void
     */
    public function search_unique_ips()
    {
        // query
        $query = "select DISTINCT(`content`) from records WHERE INET_ATON(`content`) IS NOT NULL or `content` LIKE '%:%';";
        // search
        try {
            $records = $this->Database_pdns->getObjectsQuery('records', $query);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return count($records) > 0 ? $records : false;
    }

    /**
     * Edit PowerDNS record
     *
     * @param  mixed  $action
     * @param  array  $values
     * @return bool
     */
    public function record_edit($action, $values)
    {
        // strip tags
        $values = $this->strip_input_tags($values);
        // execute based on action
        if ($action == 'add') {
            return $this->add_domain_record($values);
        }

        if ($action == 'edit') {
            return $this->update_domain_record($values['domain_id'], $values);
        }

        if ($action == 'delete') {
            return $this->remove_domain_record($values['domain_id'], $values['id']);
        }

        return $this->Result->die('danger', _('Invalid action'));
    }

    /**
     * Create new record
     *
     * @param  array|object  $record
     * @param  bool  $print_success
     * @return bool
     */
    public function add_domain_record($record, $print_success = true)
    {
        // null empty values
        $record = $this->reformat_empty_array_fields($record, null);

        // checks
        $this->validate_record_content($record);

        // execute
        try {
            $this->Database_pdns->insertObject('records', $record);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS record create'), _('Failed to create PowerDNS domain record').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $record), 2);
            $this->Result->die('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS record create'), _('New PowerDNS domain record created').'.<hr>'.$this->array_to_log((array) $record), 0);

        // print ?
        if ($print_success) {
            if ($this->api !== true) {
                $this->Result->warn('success', _('Record created'));
            }
        }

        // save id
        $this->lastId = $this->Database_pdns->lastInsertId();
        // soa update
        $this->update_soa_serial($record['domain_id']);

        // ok
        return true;
    }

    /**
     * Updates domain record and SOA serial
     *
     * @param  mixed  $domain_id
     * @param  mixed  $content
     * @param  bool  $print_success
     * @return bool
     */
    public function update_domain_record($domain_id, $content, $print_success = true)
    {
        // validate domain
        if ($this->fetch_domain($domain_id) === false) {
            $this->Result->die('danger', _('Invalid domain id'));
        }

        // checks
        $this->validate_record_content($content);

        // remove domain_id if set !
        unset($content->domain_id);

        // remove record
        $this->update_domain_record_content($content);
        // save id
        $this->lastId = $this->Database_pdns->lastInsertId();

        // update SOA serial
        $this->update_soa_serial($domain_id);

        // print ?
        if ($print_success) {
            if ($this->api !== true) {
                $this->Result->warn('success', _('Record updated'));
            }
        }

        // ok
        return true;
    }

    /**
     * Removes domain record
     *
     * @param  mixed  $domain_id
     * @param  mixed  $record_id
     * @param  bool  $print_success
     * @return bool
     */
    public function remove_domain_record($domain_id, $record_id, $print_success = true)
    {
        // validate domain
        if ($this->fetch_domain($domain_id) === false) {
            $this->Result->die('danger', _('Invalid domain id'));
        }

        // remove record
        $this->remove_domain_record_by_id($record_id);
        // update SOA serial
        $this->update_soa_serial($domain_id);

        // print ?
        if ($print_success) {
            if ($this->api !== true) {
                $this->Result->warn('success', _('Record deleted'));
            }
        }

        // ok
        return true;
    }

    /**
     * Removes specified domain record by id
     *
     * @param  mixed  $id
     * @return bool
     */
    public function remove_domain_record_by_id($id)
    {
        // fetch old records
        $old_record = $this->fetch_record($id);
        // execute
        try {
            $this->Database_pdns->deleteRow('records', 'id', $id);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS record delete'), _('Failed to delete PowerDNS domain record').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $old_record), 2);
            $this->Result->die('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS record delete'), _('PowerDNS domain record deleted').'.<hr>'.$this->array_to_log((array) $old_record), 0);

        // ok
        return true;
    }

    /**
     * Remove all records for IP address and hostname.
     *
     * @param  mixed  $hostname
     * @param  mixed  $ip
     * @return void
     */
    public function pdns_remove_ip_and_hostname_records($hostname, $ip)
    {
        // find out which domains are going to need an soa serial update
        $domains_records = $this->search_domains_by_hostname_or_ip($hostname, $ip);

        // set query
        $query = "delete from `records` where (`name` = ? or `content` = ?) and `type` != 'NS' and `type` != 'SOA';";

        // run
        try {
            $this->Database_pdns->runQuery($query, [$hostname, $ip]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // update soa serial for impacted domains
        if ($domains_records !== false) {
            foreach ($domains_records as $d) {
                $this->update_soa_serial($d->domain_id);
            }
        }

        // result
        return true;
    }

    /**
     * Updates content of specific record
     *
     * @param  array|object  $content
     * @return bool
     */
    public function update_domain_record_content($content)
    {
        // execute
        try {
            $this->Database_pdns->updateObject('records', $content);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS record update'), _('Failed to update PowerDNS domain record').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $content), 2);
            $this->Result->die('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS record update'), _('PowerDNS domain record updated').'.<hr>'.$this->array_to_log((array) $content), 0);

        // ok
        return true;
    }

    /**
     * Updates SOA serial
     *
     * @param  int|string  $domain_id
     * @param  mixed  $serial
     * @param  string|null  $autoserial
     * @return bool|null
     */
    private function update_soa_serial($domain_id, $serial = false, $autoserial = null)
    {
        // fetch record
        $soa = $this->fetch_domain_records_by_type($domain_id, 'SOA');
        // if not set exit
        if ($soa === false) {
            return false;
        }

        $soa = $soa[0];

        // parse SOA fields (primary hostmaster serial refresh retry expire minimum)
        $soa_serial = explode(' ', (string) $soa->content);
        if (! isset($soa_serial[2])) {
            return false;
        }

        // update serial if not using PowerDNS legacy autoserial (0)
        $use_autoserial = $autoserial ?? ($this->db_settings->autoserial ?? 'No');
        if ($serial !== false) {
            $soa_serial[2] = $serial;
        } elseif ($use_autoserial === 'Yes') {
            $soa_serial[2] = 0;
        } else {
            $today_serial = (int) (date('Ymd').'01');
            $soa_serial[2] = max((int) $soa_serial[2] + 1, $today_serial);
        }

        // set update content
        $content = [
            'id' => $soa->id,
            'content' => implode(' ', $soa_serial),
        ];
        // update
        $this->update_domain_record_content($content);

        return null;
    }

    /**
     * Updates all SOA serials when autoserial setting changes
     *
     * @param  string  $autoserial  (Default : No)
     * @return void
     */
    public function update_all_soa_serials($autoserial = 'No')
    {
        // fetch all domains
        $all_domains = $this->fetch_all_domains();
        // update serials for all domains
        if ($all_domains !== false) {
            foreach ($all_domains as $d) {
                $this->update_soa_serial($d->id, false, $autoserial);
            }
        }
    }

    /**
     * Create default records for domain if requested
     *
     *    - SOA record (primary hostmaster serial refresh retry expire default_ttl)
     *    - One entry for each NS
     *
     * @param  array  $values
     * @param  bool  $checkOnly
     * @return bool
     */
    public function create_default_records($values, $checkOnly = false)
    {
        // get last id
        $this->lastId = $checkOnly ? 0 : $this->Database_pdns->lastInsertId();
        // set defaults
        $this->db_set_db_settings();

        // content
        $soa = [];
        $ns_exploded = explode(';', (string) $values['ns']);
        $soa[] = array_shift($ns_exploded);
        $soa[] = str_replace('@', '.', (string) $values['hostmaster']);
        $soa[] = date('Ymd').'00';
        $soa[] = $this->validate_refresh($values['refresh']);
        $soa[] = $this->validate_integer($values['retry']);
        $soa[] = $this->validate_integer($values['expire']);
        $soa[] = $this->validate_nxdomain_ttl($values['nxdomain_ttl']);

        // formulate SOA value
        $records[] = $this->formulate_new_record($this->lastId, $values['name'], 'SOA', implode(' ', $soa), $values['ttl'], null, 0, $checkOnly);

        // formulate NS records
        $ns = explode(';', (string) $values['ns']);
        if (is_array($ns)) {
            foreach ($ns as $s) {
                // validate
                if ($this->validate_hostname($s) === false) {
                    $this->Result->die('danger', _('Invalid NS')." $s");
                }

                // save
                $records[] = $this->formulate_new_record($this->lastId, $values['name'], 'NS', $s, $values['ttl'], null, 0, $checkOnly);
            }
        }

        // if only check return true
        if ($checkOnly) {
            return true;
        }

        // create records
        foreach ($records as $r) {
            $this->add_domain_record($r, false);
        }

        // all good, print it !
        $this->Result->warn('success', _('Default records created'));

        return true;
    }

    /**
     * Creates object with values for new record
     *
     * @param  mixed  $domain_id
     * @param  mixed  $name
     * @param  mixed  $type
     * @param  mixed  $content
     * @param  mixed  $ttl
     * @param  mixed  $prio  (default: null)
     * @param  int|string  $disabled  (default: 0)
     * @param  bool  $dont_validate_domain  (default: false)
     * @return array
     */
    public function formulate_new_record($domain_id, $name, $type, $content, $ttl, $prio = null, $disabled = 0, $dont_validate_domain = false)
    {
        // initiate class
        $record = new StdClass;
        // set record details
        $record->domain_id = $dont_validate_domain ? $domain_id : $this->validate_record_domain_id($domain_id);      // sets domain id
        $record->name = $this->validate_record_name($name, $type);                                                     // record name
        $record->type = $this->validate_record_type($type);                                                     // record type
        $record->content = $content;                                                                                // record content
        $record->ttl = $this->validate_ttl($ttl);                                                              // ttl validation
        $record->prio = $this->validate_prio($prio);                                                            // priority, default NULL
        $record->disabled = $disabled;                                                                               // enables of disables record

        // return record
        return (array) $record;
    }

    /**
     * Validates edit of record
     *
     * @param  mixed  $name  (default: null)
     * @param  mixed  $type  (default: null)
     * @param  mixed  $content  (default: null)
     * @param  mixed  $ttl  (default: null)
     * @param  mixed  $prio  (default: null)
     * @param  int|string  $disabled  (default: 0)
     * @param  mixed  $old_date  (default: null)
     * @return array
     */
    public function formulate_update_record($name = null, $type = null, $content = null, $ttl = null, $prio = null, $disabled = null, $old_date = null)
    {
        // initiate class
        $record = new StdClass;
        // set record details
        if (! is_null($name)) {
            $record->name = $this->validate_record_name($name, $type);               // record name
        }

        if (! is_null($type)) {
            $record->type = $this->validate_record_type($type);               // record type
        }

        if (! is_null($content)) {
            $record->content = $content;                                          // record content
        }

        if (! is_null($ttl)) {
            $record->ttl = $this->validate_ttl($ttl);                        // ttl validation
        }

        if (! is_null($prio)) {
            $record->prio = $this->validate_prio($prio);                      // priority, default NULL
        }

        if (! is_null($disabled)) {
            $record->disabled = $disabled;                                         // enables of disables record
        }

        // return record
        return (array) $record;
    }

    /**
     * Validates record content.
     *
     * @param  mixed  $record
     * @return void
     */
    private function validate_record_content($record)
    {
        // to object
        $record = (object) $record;

        // a record check
        if ($record->type == 'A') {
            if (filter_var($record->content, FILTER_VALIDATE_IP) === false) {
                $this->Result->die('danger', _('A record must be an IP address'));
            }
        } elseif ($record->type == 'AAAA') {
            // AAA records check
            if (filter_var($record->content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                $this->Result->die('danger', _('AAAA record must be an IP address'));
            }
        }
    }

    /**
     * Validate domain id
     *
     *    - must be an integer
     *    - domain must already exist
     *
     * @param  mixed  $domain_id
     * @return void
     */
    private function validate_record_domain_id($domain_id)
    {
        // integer
        if (! is_numeric($domain_id)) {
            $this->Result->die('danger', _('Domain id must be an integer'));
        }

        // check for domain record
        if ($this->fetch_domain($domain_id) === false) {
            $this->Result->die('danger', _('Domain does not exist'));
        }

        // ok
        return $domain_id;
    }

    /**
     * Validates record name
     *
     *    - if not null validate hostname
     *
     * @param  string  $name
     * @return string
     */
    private function validate_record_name($name, $type = null)
    {
        // certain record types allow forbidden characters in record name
        // when using reserved words
        if ($type == 'TXT') {
            if (
                preg_match('/^_dmarc.*$/', (string) $name)
                && preg_match('/^.{1,253}$/', (string) $name)                               // overall length check
                && preg_match("/^[^\.]{1,63}(\.[^\.]{1,63})*$/", (string) $name)
            ) {           // length of each label)
                return $name;
            }

            if (
                preg_match('/^.*_domainkey.*$/', (string) $name)
                && preg_match('/^.{1,253}$/', (string) $name)                               // overall length check
                && preg_match("/^[^\.]{1,63}(\.[^\.]{1,63})*$/", (string) $name)
            ) {           // length of each label)
                return $name;
            }
        }

        // DNS wildcard records are OK (https://tools.ietf.org/html/rfc4592#section-2.1.1)
        if (preg_match("/^\*\..*$/", (string) $name) && $this->validate_hostname(substr((string) $name, 2))) {
            return $name;
        }

        // for all other record types null is ok, otherwise URI is required
        if (! is_blank($name) && ! $this->validate_hostname($name)) {
            $this->Result->die('danger', _('Invalid record name'));
        }

        // ok
        return $name;
    }

    /**
     * Validates record type
     *
     *    - check against permitted record types
     *
     * @param  string  $type
     * @return string
     */
    private function validate_record_type($type)
    {
        // if set check, otherwise ignore
        if (isset($type)) {
            // check record type
            if (! in_array($type, (array) $this->record_types)) {
                $this->Result->die('danger', _('Invalid record type'));
            }
        }

        // ok
        return $type;
    }

    /**
     * Validate TTL value
     *
     *    - numeric
     *    - between 0 and 2147483647
     *
     * @param  int  $ttl
     * @return int
     */
    private function validate_ttl($ttl)
    {
        // check numberfic
        if (! is_numeric($ttl)) {
            $this->Result->die('danger', _('Invalid TTL'));
        }

        // check range
        if ($ttl < 0 || $ttl > 2147483647) {
            $this->Result->die('danger', _('TTL range is from 0 to 2147483647'));
        }

        // ok
        return $ttl;
    }

    /**
     * Validates nxdomain ttl
     *
     * @param  int  $ttl
     * @return int
     */
    private function validate_nxdomain_ttl($ttl)
    {
        // check numberfic
        if (! is_numeric($ttl)) {
            $this->Result->die('danger', _('Invalid NXDOMAIN TTL'));
        }

        // check range
        if ($ttl < 0 || $ttl > 10800) {
            $this->Result->die('danger', _('NXDOMAIN TTL range is from 0 to 10800'));
        }

        // ok
        return $ttl;
    }

    /**
     * Validate refresh SOA value
     *
     * @param  int  $refresh
     * @return int
     */
    private function validate_refresh($refresh)
    {
        // check numberfic
        if (! is_numeric($refresh)) {
            $this->Result->die('danger', _('Invalid refresh TTL'));
        }

        // check range
        if ($refresh < 1200 || $refresh > 2147483647) {
            $this->Result->die('danger', _('Refresh TTL range is from 1200 to 2147483647'));
        }

        // ok
        return $refresh;
    }

    /**
     * Validates priority
     *
     * @param  int  $prio
     * @return int
     */
    private function validate_prio($prio)
    {
        // validate numbric
        if (! is_null($prio) && ! is_blank($prio)) {
            if (! is_numeric($prio)) {
                $this->Result->die('danger', _('Invalid priority value'));
            }

            // range
            if ($prio < 0 || $prio > 1000) {
                $this->Result->die('danger', _('Priority range is from 0 to 1000'));
            }
        }

        // ok
        return $prio;
    }

    /**
     * Validates integer
     *
     * @param  int  $int
     * @return int
     */
    private function validate_integer($int)
    {
        // validate numbric
        if (! is_blank($int) && ! is_null($int) && $int !== false) {
            if (! is_numeric($int)) {
                $this->Result->die('danger', _('Invalid integer value'));
            }
        }

        // ok
        return $int;
    }

    /**
     * Updates all existing domain records if domain name changes !
     *
     * @param  mixed  $domain_id
     * @param  mixed  $old_name
     * @param  mixed  $name
     * @return bool
     */
    public function update_all_records($domain_id, $old_name, $name)
    {
        // execute
        try {
            $this->Database_pdns->runQuery('update `records` set `name` = replace(`name`, ?, ?) where where `domain_id` = ?;', [$old_name, $name, $domain_id]);
        } catch (Exception $exception) {
            // write log
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Removes all domain records
     *
     * @param  mixed  $domain_id
     * @return bool
     */
    public function remove_all_records($domain_id)
    {
        // execute
        try {
            $this->Database_pdns->runQuery('delete from `records` where `domain_id` = ?;', [$domain_id]);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS domain truncate'), _('Failed to remove all PowerDNS domain records').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $domain_id), 2);
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS domain truncate'), _('PowerDNS domain records truncated').'.<hr>'.$this->array_to_log((array) $domain_id), 0);

        // ok
        $this->Result->warn('success', _('All records for domain removed'));

        return true;
    }

    /* @PTR reverse functions -------------------- */

    /**
     * Returns PTR zone from ip address / subnet based on IP version
     *
     * @param  string  $ip
     * @param  int  $mask
     * @return string
     */
    public function get_ptr_zone_name($ip, $mask)
    {
        return $this->identify_address($ip) == 'IPv4' ? $this->get_ptr_zone_name_v4($ip, $mask) : $this->get_ptr_zone_name_v6($ip, $mask);
    }

    /**
     * Returns PTR zone for IPv4 records
     *
     * @param  string  $ip
     * @param  int  $mask
     * @return string
     */
    private function get_ptr_zone_name_v4($ip, $mask)
    {
        // check mask to see how many IP bits to remove
        $bits = $mask < 24 ? 2 : 1;

        // to array
        $zone = explode('.', (string) $ip);

        // create name
        if ($bits == 1) {
            return $zone[2].'.'.$zone[1].'.'.$zone[0].'.in-addr.arpa';
        }

        return $zone[1].'.'.$zone[0].'.in-addr.arpa';
    }

    /**
     * Returns PTR zone for IPv6 record
     *
     * @param  string  $ip
     * @param  int  $mask
     * @return string
     */
    private function get_ptr_zone_name_v6($ip, $mask)
    {
        $ipp = inet_pton($ip);
        $maskbin = str_repeat('1', $mask).str_repeat('0', 128 - $mask);
        $maskhex = '';
        foreach (str_split($maskbin, 4) as $chunk) {
            $maskhex .= base_convert($chunk, 2, 16);
        }

        $maskp = inet_pton(substr(chunk_split($maskhex, 4, ':'), 0, -1));

        $networkp = $ipp & $maskp;
        $ipt = '';
        foreach (str_split($networkp) as $char) {
            $ipt .= str_pad(dechex(ord($char[0])), 2, '0', STR_PAD_LEFT);
        }

        $prefixnibbles = floor($mask / 4);
        $network = substr($ipt, 0, $prefixnibbles);
        $zone = array_reverse(str_split($network));

        return implode('.', $zone).'.ip6.arpa';
    }

    /**
     * Set name for PTR host record
     *
     * @param  string  $ip
     * @return string
     */
    public function get_ip_ptr_name($ip)
    {
        // set zone prefix and reverse content
        if ($this->identify_address($ip) == 'IPv4') {
            $prefix = '.in-addr.arpa';
            $zone = array_reverse(explode('.', (string) $ip));
        } else {
            // PEAR for IPv6
            $this->initialize_pear_net_IPv6();
            // uncompress and remove netmask
            $ip = $this->Net_IPv6->uncompress($ip);
            $ip = $this->Net_IPv6->removeNetmaskSpec($ip);

            // to array
            $ip = explode(':', $ip);

            // if 0 than add 4 nulls
            foreach ($ip as $k => $i) {
                $ip[$k] = str_pad($i, 4, '0', STR_PAD_LEFT);
            }

            $ip = str_split(implode('', $ip));
            $prefix = '.ip6.arpa';
            $zone = array_reverse($ip);
        }

        // return
        return implode('.', $zone).$prefix;
    }

    /**
     * Checks if record exists
     *
     * @param  mixed  $domain_id
     * @param  mixed  $name
     * @param  mixed  $type
     * @param  mixed  $content
     * @return bool
     */
    public function record_exists($domain_id, $name, $type, $content)
    {
        // execute
        try {
            $res = $this->Database_pdns->getObjectQuery('records', 'select count(*) as `cnt` from `records` where `domain_id` = ? and `name`=? and `type`=? and `content`=?;', [$domain_id, $name, $type, $content]);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // ok
        return $res->cnt > 0;
    }

    /**
     * Checks if record exists by id
     *
     * @param  mixed  $ptr_id  (default: 0)
     * @return bool
     */
    public function record_id_exists($ptr_id = 0)
    {
        // 0 or false
        if (@$ptr_id == 0 || $ptr_id === false) {
            return false;
        }

        // fetch
        try {
            $count = $this->Database_pdns->numObjectsFilter('records', 'id', $ptr_id);
        } catch (Exception $exception) {
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // result
        return $count != 0;
    }

    /**
     * Removes all PTR records for subnet
     *
     * @param  mixed  $domain_id
     * @param  mixed  $indexes  (array of PTR indexes)
     * @return bool
     */
    public function remove_all_ptr_records($domain_id, $indexes = [])
    {
        // if false return ok and don't execute
        // is_array() first: ptr_get_subnet_indexes() returns false on a DB error, and
        // count(false) is a fatal TypeError on PHP 8
        if (! is_array($indexes) || count($indexes) == 0) {
            return true;
        }

        // set parameters - default
        $params = [$domain_id];
        // set query - start
        $query = "delete from `records` where `domain_id` = ? and `type` = 'PTR'";
        // loop
        if (is_array($indexes) && $indexes != []) {
            $q_tmp = [];
            $query .= ' and (';
            foreach ($indexes as $i) {
                $q_tmp[] = ' `id` = ? ';
                $params[] = $i;
            }

            // add to query
            $query .= implode(' or ', $q_tmp);
            $query .= ');';
        }

        // execute
        try {
            $this->Database_pdns->runQuery($query, $params);
        } catch (Exception $exception) {
            // write log
            $this->Log->write(_('PowerDNS records delete'), _('Failed to delete all PowerDNS domain PTR records').': '.$exception->getMessage().'<hr>'.$this->array_to_log((array) $domain_id), 2);
            $this->Result->warn('danger', _('Error: ').$exception->getMessage());

            return false;
        }

        // write log
        $this->Log->write(_('PowerDNS records delete'), _('All PTR records for PowerDNS removed').'.<hr>'.$this->array_to_log((array) $domain_id), 0);

        // ok
        return true;
    }
}
