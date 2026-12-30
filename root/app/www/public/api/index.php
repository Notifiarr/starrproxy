<?php

/*
----------------------------------
 ------  Created: 101124   ------
 ------  Austin Best	   ------
----------------------------------
*/

if (!defined('ABSOLUTE_PATH')) {
    if (file_exists('loader.php')) {
        define('ABSOLUTE_PATH', './');
    }
    if (file_exists('../loader.php')) {
        define('ABSOLUTE_PATH', '../');
    }
    if (file_exists('../../loader.php')) {
        define('ABSOLUTE_PATH', '../../');
    }
}

require ABSOLUTE_PATH . 'loader.php';

$requestCounter = $cache->get(REQUEST_COUNTER_KEY) + 1;
$cache->set(REQUEST_COUNTER_KEY, $requestCounter, REQUEST_COUNTER_TIME);

$logfile = LOGS_PATH . 'access.log';
$accessContext = [];

$internalEndpoint = false;
$_GET['endpoint'] = strtolower($_GET['endpoint']);

list($endpoint, $parameters) = explode('?', $_GET['endpoint']);
$originalEndpoint   = $endpoint;
$method             = strtolower($_SERVER['REQUEST_METHOD']);
$json               = file_get_contents('php://input');
$internalEndpoint   = str_equals_any($endpoint, ['/api/addstarr', '/api/proxystats']) ? true : false;
$apikey             = $_GET['apikey'] ?: $_SERVER['HTTP_X_API_KEY'];
$endpoint           = rtrim($endpoint, '/');

if (!$apikey) {
    logger($logfile, $accessContext + ['req' => $requestCounter, 'proxyCode' => 401]);
    apiResponse(401, ['error' => sprintf(APP_API_ERROR, 'no apikey provided')]);
}

if ($internalEndpoint) {
    if (APP_APIKEY != $apikey) {
        apiResponse(401, ['error' => sprintf(APP_API_ERROR, 'provided apikey is not valid for internal api access')]);
    }

    switch ($endpoint) {
        case '/api/proxystats':
            $stats = [
                        'instances' => getTotalAppStats($starrsTable),
                        'endpoints' => getTotalEndpointStats($starrsTable, $appsTable),
                        'usage'     => getTotalUsageStats($starrsTable, $appsTable, $usageTable)
                    ];

            $code       = 200;
            $response   = $stats;
            break;
        case '/api/addstarr':
            if (!$json) {
                $code       = 400;
                $response   = ['error' => sprintf(APP_API_ERROR, 'missing required fields for addstarr endpoint. Optional: template | Required: name, starr, url, apikey')];
            } else {
                $request        = json_decode($json, true);
                $requestError   = '';

                if (!$request['name']) {
                    $requestError = 'name field is required, should be the name of the 3rd party app/script';
                } elseif (!$request['starr']) {
                    $requestError = 'starr field is required, should be one of: ' . implode(', ', StarrApps::LIST);
                } elseif (!in_array($request['starr'], StarrApps::LIST)) {
                    $requestError = 'starr field is not valid, should be one of: ' . implode(', ', StarrApps::LIST);
                } elseif (!$request['url']) {
                    $requestError = 'url field is required, should be the local url to the starr app';
                } elseif (!$request['apikey']) {
                    $requestError = 'apikey field is required, should be the apikey to the starr app';
                } elseif ($request['template']) {
                    if (!file_exists('../templates/' . $request['starr'] . '/' . $request['template'] . '.json')) {
                        $requestError = 'requested template (' . $request['template'] . ') does not exist for ' . $request['starr'] . ', provide a valid template or leave it blank';
                    }
                }

                if ($requestError) {
                    $code       = 400;
                    $response   = ['error' => sprintf(APP_API_ERROR, $requestError)];
                } else {
                    //-- SOME BASIC SANITY CHECKING
                    if (!str_contains($request['url'], 'http')) {
                        $request['url'] = 'http://' . $request['url'];
                    }

                    $request['url'] = rtrim($request['url'], '/');

                    $test = $starr->testConnection($request['starr'], $request['url'], $request['apikey']);

                    $error = $result = '';
                    if ($test['code'] != 200) {
                        $code       = $test['code'];
                        $response   = ['error' => sprintf(APP_API_ERROR, 'could not connect to the starr app (' . $request['starr'] . ')')];
                    } else {
                        //-- ADD THE STARR APP
                        $fields = [
                                    'name'      => $test['response']['instanceName'],
                                    'url'       => $request['url'],
                                    'apikey'    => $request['apikey'],
                                    'username'  => rawurldecode($request['username']),
                                    'password'  => rawurldecode($request['password'])
                                ];

                        $error = $proxyDb->addStarrApp($request['starr'], $fields);

                        //-- RELOAD, THE TABLE LOADED BY loader.php IS STALE AFTER THE INSERT
                        $starrsTable = $proxyDb->getStarrsTable();

                        //-- ADD THE APP ACCESS
                        $starrApp = $starr->getAppFromStarrKey($request['apikey'], $starrsTable);

                        if (!$error) {
                            $scopeKey       = generateApikey();
                            $scopeAccess    = $request['template'] ? json_decode(file_get_contents('../templates/' . $request['starr'] . '/' . $request['template'] . '.json'), true) : [];

                            $fields = [
                                        'name'      => $request['name'],
                                        'apikey'    => $scopeKey,
                                        'starr_id'  => intval($starrApp['id']),
                                        'endpoints' => json_encode($scopeAccess, JSON_UNESCAPED_SLASHES)
                                    ];
                            $error = $proxyDb->addApp($fields);

                            if (!$error) {
                                $code                       = 200;
                                $response['proxied-scope']  = $request['template'] ? $request['template'] . '\'s template access (' . count($scopeAccess) . ' endpoint' . (count($scopeAccess) != 1 ? 's' : '') . ')' : 'no access';
                                $response['proxied-url']    = APP_URL;
                                $response['proxied-key']    = $scopeKey;
                            } else {
                                $code       = 400;
                                $response   = ['error' => sprintf(APP_API_ERROR, 'failed to add proxied app')];
                            }
                        } else {
                            $code       = 400;
                            $response   = ['error' => sprintf(APP_API_ERROR, 'failed to add starr app')];
                        }
                    }
                }
            }
            break;
        default:
            $code       = 404;
            $response   = ['error' => sprintf(APP_API_ERROR, 'invalid internal api route')];
            break;
    }

    apiResponse($code, $response);
} else {
    $proxiedApp = $starr->getAppFromProxiedKey($apikey);
    $app        = $starr->getStarrInterfaceNameFromId($proxiedApp['starrAppDetails']['starr']);

    if (!$proxiedApp || !$proxiedApp['starrApp']) {
        logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $endpoint, 'proxyCode' => 401]);
        apiResponse(401, ['error' => sprintf(APP_API_ERROR, 'provided apikey is not valid or has no access')]);
    }

    $proxiedAppLogfile = str_replace('access.log', 'access_' . $proxiedApp['proxiedAppDetails']['name'] . '.log', $logfile);

    $accessContext = [
        'consumerId' => $proxiedApp['proxiedAppDetails']['id'],
        'backendId'  => $proxiedApp['starrAppDetails']['id']
    ];
    logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'event' => 'verification']);

    if (!$endpoint && $_GET['backup']) { //--- Notifiarr corruption checking
        $proxyBackup = $starr->downloadBackup($_GET['backup'], $proxiedApp['starrAppDetails']);

        if ($proxyBackup) {
            header('Content-Type: application/octet-stream');
            header('Content-Transfer-Encoding: Binary');
            header('Content-disposition: attachment; filename="' . $proxyBackup . '"');
            readfile($proxyBackup);
        }
    } elseif (!$endpoint && $_GET['feed']) { //-- iCal links, let them through
        $forwardedQuery = forwardedQueryString($_SERVER['QUERY_STRING'] ?? '', ['endpoint', 'apikey', 'feed']);
        $feedRequest    = $_GET['feed'] . ($forwardedQuery !== '' ? '?' . $forwardedQuery : '');
        $starrUrl       = $proxiedApp['starrAppDetails']['url'] . $feedRequest;
        $request        = curl($starrUrl, ['X-Api-Key:' . $proxiedApp['starrAppDetails']['apikey']], $method, $json);

        logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $feedRequest, 'proxyCode' => 200, 'starrCode' => $request['code']]);
        logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $feedRequest, 'proxyCode' => 200, 'starrCode' => $request['code']]);

        $usageDb->adjustAppUsage($proxiedApp['proxiedAppDetails']['id'], $request['code']);

        echo $request['response'];
        exit();
    } else {
        $isAllowedEndpoint  = $starr->isAllowedEndpoint($app, $proxiedApp['access'], $endpoint);
        $starrEndpoint      = $isAllowedEndpoint['starrEndpoint'];
        $isAllowed          = $isAllowedEndpoint['allowed'];

        if ($isAllowed) {
            $endpoint = $starrEndpoint;
        } else {
            logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $endpoint, 'proxyCode' => 401]);
            logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $endpoint, 'proxyCode' => 401]);
            $usageDb->adjustAppUsage($proxiedApp['proxiedAppDetails']['id'], 401);

            if ($proxyDb->isNotificationTriggerEnabled('blocked')) {
                $payload    = [
                                'event'     => 'blocked',
                                'proxyApp'  => $proxiedApp['proxiedAppDetails']['name'],
                                'starrApp'  => $proxiedApp['starrAppDetails']['name'],
                                'endpoint'  => $endpoint
                            ];
                $notifications->notify(0, 'blocked', $payload);
            }

            apiResponse(401, ['error' => sprintf(APP_API_ERROR, 'provided apikey is missing access to ' . $endpoint)]);
        }

        if (!$accessMethod = $starr->isAllowedEndpointMethod($proxiedApp['access'], $endpoint, $method)) {
            logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $endpoint, 'proxyCode' => 405]);
            logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $endpoint, 'proxyCode' => 405]);
            $usageDb->adjustAppUsage($proxiedApp['proxiedAppDetails']['id'], 405);

            if ($proxyDb->isNotificationTriggerEnabled('blocked')) {
                $payload    = [
                                'event'     => 'blocked',
                                'proxyApp'  => $proxiedApp['proxiedAppDetails']['name'],
                                'starrApp'  => $proxiedApp['starrAppDetails']['name'],
                                'endpoint'  => $endpoint,
                                'method'    => $method
                            ];
                $notifications->notify(0, 'blocked', $payload);
            }

            apiResponse(405, ['error' => sprintf(APP_API_ERROR, 'provided apikey is missing access to ' . $endpoint . ' using the ' . $method . ' method')]);
        }

        if ($endpointMaps = $starr->getEndpointMaps($app)) {
            foreach ($endpointMaps as $endpointMap) {
                if (!$endpointMap) {
                    continue;
                }

                if ($endpointMap[$method] && $endpointMap[$method][$endpoint]) {
                    logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'event' => 'endpoint_map', 'endpoint' => $endpointMap[$method][$endpoint]]);
                    $originalEndpoint = $endpointMap[$method][$endpoint];
                    break;
                }
            }
        }

        $forwardedQuery = forwardedQueryString($_SERVER['QUERY_STRING'] ?? '');
        $starrUrl       = $proxiedApp['starrAppDetails']['url'] . $originalEndpoint . ($forwardedQuery !== '' ? '?' . $forwardedQuery : '');
        $request        = curl($starrUrl, ['X-Api-Key:' . $proxiedApp['starrAppDetails']['apikey']], $method, $json);

        logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $originalEndpoint, 'proxyCode' => 200, 'starrCode' => $request['code']]);
        logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $originalEndpoint, 'proxyCode' => 200, 'starrCode' => $request['code']]);

        $usageDb->adjustAppUsage($proxiedApp['proxiedAppDetails']['id'], $request['code']);

        $isIndexerFeed    = is_string($request['response']) && preg_match('#^(/\d+/api|/api/v1/indexer/\d+/newznab)/*$#', $originalEndpoint);
        $isProwlarrSearch = $app == 'prowlarr' && $request['response'] && preg_match('#^/api/v1/search(/|$)#', $originalEndpoint);

        if ($isIndexerFeed || $isProwlarrSearch) { //-- NEWZNAB/TORZNAB FEED OR SEARCH RESULTS, KEEP DOWNLOADS ON THE PROXY
            $request['response']        = rewriteIndexerLinks($request['response'], $proxiedApp['starrAppDetails']['url'], $proxiedApp['starrAppDetails']['apikey'], $apikey);
            $request['responseHeaders'] = array_filter($request['responseHeaders'], fn($rhKey) => strtolower($rhKey) != 'content-length', ARRAY_FILTER_USE_KEY);
        }

        if ($request['code'] && is_string($request['response']) && preg_match('#/\d+/download$#', $originalEndpoint)) { //-- INDEXER GRAB, PASS THE FILE OR REDIRECT THROUGH AS IS, apiResponse() WOULD EMPTY BINARY TORRENTS AND DROP Location
            http_response_code($request['code']);
            foreach ($request['responseHeaders'] as $rhKey => $rhVal) {
                if (!in_array(strtolower($rhKey), ['transfer-encoding', 'connection'])) {
                    header($rhKey . ': ' . $rhVal[0]);
                }
            }

            echo $request['response'];
            exit();
        }

        if ($request['code'] <= 299 && str_contains($endpoint, 'mediacover')) { //-- OUTPUT THE REQUESTED IMAGE
            foreach ($request['responseHeaders'] as $rhKey => $rhVal) {
                header($rhKey . ': ' . $rhVal[0]);
            }

            echo $request['response'];
            exit();
        } else { //-- RETURN THE JSON API RESPONSE
            if (!$request['code']) {
                apiResponse(502, ['error' => sprintf(APP_API_ERROR, 'could not access the requested starr app, it appears to be down and returning an HTTP 0 code')]);
            }

            //-- CHECK FOR FIELD REDACTIONS
            if (is_array($request['response']) && $redactions = $proxiedApp['proxiedAppDetails']['redactions']) { //-- XML (newznab/torznab) responses have no fields to redact
                logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $originalEndpoint, 'redactions' => $redactions]);
                logger($proxiedAppLogfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $originalEndpoint, 'redactions' => $redactions]);

                $redactionList = explode(',', $redactions);
                foreach ($request['response'] as $responseKey => $responseVal) {
                    if (in_array($responseKey, $redactionList)) {
                        logger($logfile, $accessContext + ['req' => $requestCounter, 'endpoint' => $originalEndpoint, 'redaction-match' => $responseKey]);
                        $request['response'][$responseKey] = REDACTION_VALUE;
                    }
                }
            }

            apiResponse($request['code'], $request['response'], $request['responseHeaders']);
        }
    }
}
