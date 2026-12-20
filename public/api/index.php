<?php

/**
 *  phpIPAM API
 *
 *      please visit http://phpipam.net/api-documentation/ on how to use API
 *
 *      To implement:
 *
 *      http://www.restapitutorial.com/resources.html
 *          Querying, Filtering and Pagination
 *          Limiting Results
 *          Pagination
 *          Filtering
 *          Sorting
 *          versioning
 */

// include functions
require_once __DIR__.'/../../functions/functions.php';    // functions and objects from phpipam

// include common API controllers
require_once __DIR__.'/../../functions/api/controllers/Common.php';           // common methods
require_once __DIR__.'/../../functions/api/controllers/Responses.php';        // exception, header and response handling
require_once __DIR__.'/../../functions/api/controllers/User.php';             // authentication and token handling

// Don't corrupt output with php errors!
disable_php_errors();

// settings
$time_response = true;          // adds [time] to response
$lock_file = '';            // (optional) file to write lock to

// database and exceptions/result object
$Database = new Database_PDO;
$Tools = new Tools($Database);
$User = new User($Database);
$Response = new Responses;
$Params = new API_params;

// Disable automatic HTML escaping of strings for API calls
$Database->html_escape_enabled = false;

// get phpipam settings
$settings = $Tools->get_settings();

$request_method = strtoupper((string) $_SERVER['REQUEST_METHOD']);

// set empty controller for options
if ($request_method == 'OPTIONS') {
    if (! isset($_GET['controller']) || $_GET['controller'] == '') {
        $_GET['controller'] = 'Tools';
    }
}

/* wrap in a try-catch block to catch exceptions */
try {
    // start measuring
    $start = microtime(true);

    /***
     * PHP8.1 - Integers and floats in result sets will now be returned using native PHP types instead of strings when using emulated prepared statements.
     * Add option to restore prior behaviour for API consumers.
     */
    if (isset($_SERVER['HTTP_API_STRINGIFY_RESULTS']) ? filter_var($_SERVER['HTTP_API_STRINGIFY_RESULTS'], FILTER_VALIDATE_BOOLEAN) : Config::ValueOf('api_stringify_results')) {
        $Database->setStringifyFetches();
    }

    /* Validate application ---------- */

    // verify that API is enabled on server
    if ($settings->api != 1) {
        $Response->throw_exception(503, 'API server disabled');
    }

    // fetch app
    $app = $Tools->fetch_object('api', 'app_id', $_GET['app_id']);

    // verify app_id
    if (! is_object($app)) {
        $Response->throw_exception(400, 'Invalid application id');
    }

    // check that app is enabled
    if ($app->app_permissions == 0) {
        $Response->throw_exception(503, 'Application disabled');
    }

    /* Check app security and prepare request parameters ---------- */
    $content_type = $_SERVER['CONTENT_TYPE'] ?? '';

    // crypt check
    if ($app->app_security == 'crypt') {
        $encryption_method = Config::ValueOf('api_crypt_encryption_library', 'openssl-128-cbc');

        // decrypt request - form_encoded
        if (strpos((string) $content_type, 'application/x-www-form-urlencoded') !== false) {
            $decoded = $User->Crypto->decrypt($_GET['enc_request'], $app->app_code, $encryption_method);
            if ($decoded === false) {
                $Response->throw_exception(503, 'Invalid enc_request');
            }

            $decoded = $decoded[0] == '?' ? substr($decoded, 1) : $decoded;
            parse_str($decoded, $encrypted_params);
            $encrypted_params['app_id'] = $_GET['app_id'];

            $Params->read($encrypted_params);
        }
        // json_encoded
        else {
            $encrypted_params = $User->Crypto->decrypt($_GET['enc_request'], $app->app_code, $encryption_method);
            if ($encrypted_params === false) {
                $Response->throw_exception(503, 'Invalid enc_request');
            }

            $encrypted_params = db_json_decode($encrypted_params, true);
            $encrypted_params['app_id'] = $_GET['app_id'];

            $Params->read($encrypted_params);
        }
    }
    // SSL checks
    elseif ($app->app_security == 'ssl_token' || $app->app_security == 'ssl_code') {
        // verify SSL
        if (! $Tools->isHttps()) {
            $Response->throw_exception(503, _('SSL connection is required for API'));
        }

        // save request parameters
        $Params->read($_GET);
    }
    // no security
    elseif ($app->app_security == 'none') {
        // make sure it is permitted in config.php
        if (Config::ValueOf('api_allow_unsafe') !== true) {
            $Response->throw_exception(503, _('SSL connection is required for API'));
        }

        // save request parameters
        $Params->read($_GET);
    }
    // error, invalid security
    else {
        $Response->throw_exception(503, 'Invalid app security');
    }

    // Append Global API parameters / POST parameters if POST, PATCH or DELETE
    if (in_array($request_method, ['GET', 'HEAD', 'POST', 'PATCH', 'PUT', 'DELETE'])) {
        // if application tupe is JSON (application/json)
        if (strpos((string) $content_type, 'application/json') !== false) {
            $rawPostData = file_get_contents('php://input');
            if (is_string($rawPostData) && ! is_blank($rawPostData)) {
                $json = db_json_decode($rawPostData, true);
                if (! is_array($json)) {
                    $Response->throw_exception(400, 'Invalid JSON: '.json_last_error_msg());
                }

                $Params->read($json);
            }
        }
        // if application tupe is XML (application/json)
        elseif (strpos((string) $content_type, 'application/xml') !== false) {
            $rawPostData = file_get_contents('php://input');
            if (is_string($rawPostData) && ! is_blank($rawPostData)) {
                $xml = $Response->xml_to_array($rawPostData);
                if (! is_array($xml)) {
                    $Response->throw_exception(400, 'Invalid XML');
                }

                $Params->read($xml);
            }
        }
        // if application type is default (application/x-www-form-urlencoded)
        elseif (count(@$_POST) > 0) {
            $Params->read($_POST);
        }
        // url encoded input
        else {
            // input
            $input = file_get_contents('php://input');
            if (! is_blank($input)) {
                parse_str($input, $out);
                if (is_array($out)) {
                    $Params->read($out);
                }
            }
        }
    }

    /* Authentication ---------- */

    // authenticate user if required
    if ($Params->controller != 'user') {
        if ($app->app_security == 'ssl_token' || $app->app_security == 'none') {
            // start auth class and validate connection
            $Authentication = new User_controller($Database, $Tools, $Params, $Response);
            $Authentication->check_auth();
        }

        // validate ssl_code
        if ($app->app_security == 'ssl_code') {
            // start auth class and validate connection
            $Authentication = new User_controller($Database, $Tools, $Params, $Response);
            $Authentication->check_auth_code($app->app_id);
        }
    }
    // throw token not needed
    else {
        // validate ssl_code
        if ($app->app_security == 'ssl_code' && ! in_array($request_method, ['GET', 'HEAD'])) {
            // start auth class and validate connection
            $Authentication = new User_controller($Database, $Tools, $Params, $Response);
            $Authentication->check_auth_code($app->app_id);

            // passwd
            $Response->throw_exception(409, 'Authentication not needed');
        }
    }

    /* verify request ---------- */

    // check if the request is valid by checking if it's an array and looking for the controller and action
    if (empty($Params->controller)) {
        $Response->throw_exception(400, 'Request is not valid');
    }

    // verify permissions for delete/create/edit if controller is not user (needed for auth)
    if ($Params->controller != 'user') {
        if (in_array($request_method, ['POST', 'PATCH', 'PUT', 'DELETE']) && $app->app_permissions < 2) {
            $Response->throw_exception(401, 'invalid permissions');
        }
    }

    // verify content type
    $Response->validate_content_type();

    /* Initialize controller ---------- */

    // get the controller and format it correctly
    $controller_name = ucfirst((string) $Params->controller).'_controller';
    $controller_file = ucfirst((string) $Params->controller);

    $valid_controller = false;
    foreach ([__DIR__.'/../../functions/api/controllers',  __DIR__.'/../../functions/api/controllers/custom'] as $location) {
        $base_path = realpath($location);

        $candidate = $location."/$controller_file.php";
        if (realpath(dirname($candidate)) == $base_path && file_exists($candidate)) {
            $valid_controller = $candidate;
            break;
        }
    }

    if ($valid_controller) {
        require_once $valid_controller;
    } else {
        $Response->throw_exception(400, 'Invalid controller');
    }

    // create a new instance of the controller, and pass
    // it the parameters from the request and Database object
    $controller = new $controller_name($Database, $Tools, $Params, $Response);

    // pass app params for links result
    $controller->app = $app;

    // TODO: Implement user-token permission model (misc/Roadmap)
    $controller->user = (new FakeUser(false))->get_user();

    // Unmarshal the custom_fields JSON object into the main object for
    // POST and PATCH. This only works for controllers that support custom
    // fields and if the app has nested custom fields enabled, otherwise
    // this is skipped.
    if (in_array($request_method, ['POST', 'PATCH', 'PUT'])) {
        $controller->unmarshal_nested_custom_fields();
    }

    // check if the action exists in the controller. if not, throw an exception.
    if (method_exists($controller, strtolower($request_method)) === false) {
        $Response->throw_exception(501, $Response->errors[501]);
    }

    // Transaction locking is only enabled for POST, PUT, PATCH and DELETE requests.
    if (in_array($request_method, ['POST', 'PATCH', 'PUT', 'DELETE'])) {
        $lock_type = $app->app_lock_type;

        if ($lock_type == 'Auto') {
            // Default to MySQL row locking when loadbalanced
            $lock_type = (Config::ValueOf('trust_x_forwarded_headers') === true) ? 'MySQL' : 'File';
        }

        if ($lock_type == 'File') {
            $Lock = new LockForUpdateFile($lock_file);
            $Lock->obtain_lock($app->app_lock_wait);

            // Execute the action with file lock.
            // Safe when load-balanced to singe instance.
            $result = $controller->{$request_method}();
        } elseif ($lock_type == 'MySQL') {
            $Lock = new LockForUpdateMySQL($Database, 'apiLock', 1);
            $Lock->obtain_lock($app->app_lock_wait);

            // execute the action with MySQL row lock.
            // Safe when load-balanced across multiple instances.
            $result = $controller->{$request_method}();
        } else {
            // Disabled - *DANGER* execute write actions without locking.
            // Not guaranteed to be thread safe.
            $result = $controller->{$request_method}();
        }
    } else {
        // Execute the GET read requests without lock.
        $result = $controller->{$request_method}();
    }
} catch (Exception $exception) {
    // catch any exceptions and report the problem
    $result = $exception->getMessage();

    // set flag if it came from Result, just to be sure
    if ($Response->exception !== true) {
        $Response->exception = true;
        $Response->result['success'] = false;
        $Response->result['code'] = 500;
        $Response->result['message'] = $result;
    }
}

// stop measuring
$stop = microtime(true);

// add stop time
$time = $time_response && isset($start) ? $stop - $start : false;
$nest_custom = isset($app) && is_object($app) ? $app->app_nest_custom_fields : false;
$customFields = isset($controller) ? $controller->custom_fields : [];

// output result
print $Response->formulate_result($result, $time, $nest_custom, $customFields);

// update access time
if (isset($app) && is_object($app)) {
    try {
        $Database->updateObject('api', ['app_id' => $app->app_id, 'app_last_access' => date('Y-m-d H:i:s')], 'app_id');
    } catch (Exception $e) {
    }
}

// exit
exit();
