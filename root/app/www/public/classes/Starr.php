<?php

/*
----------------------------------
 ------  Created: 110424   ------
 ------  Austin Best	   ------
----------------------------------
*/

//-- BRING IN THE EXTRAS
loadClassExtras('Starr');

class Starr
{
    use EndpointMaps;
    use EndpointOverrides;

    public $cache;
    public $customApps;

    public function __construct()
    {
        global $cache;

        $this->cache      = $cache ?: new Cache();
        $this->customApps = null;
    }

    public function __tostring()
    {
        return 'Class loaded: Starr';
    }

    public function loadCustomApps()
    {
        global $proxyDb;

        if ($this->customApps === null && $proxyDb) {
            $this->customApps = $proxyDb->getCustomApps();
        }

        return $this->customApps ?: [];
    }

    public function isHttpUrl($url)
    {
        return in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?: ''), ['http', 'https']) && parse_url($url, PHP_URL_HOST);
    }

    public function getAllAppsList()
    {
        $list       = StarrApps::LIST;
        $customApps = $this->loadCustomApps();

        foreach ($customApps as $customApp) {
            $list[] = strtolower($customApp['name']);
        }

        return $list;
    }

    public function isCustomApp($name)
    {
        $customApps = $this->loadCustomApps();

        foreach ($customApps as $customApp) {
            if (strtolower($customApp['name']) == strtolower($name)) {
                return $customApp;
            }
        }

        return false;
    }

    public function getCustomAppFromId($id)
    {
        $customApps = $this->loadCustomApps();

        foreach ($customApps as $customApp) {
            if ($customApp['id'] + StarrApps::CUSTOM_ID_OFFSET == $id) {
                return $customApp;
            }
        }

        return false;
    }

    public function getStarrInterfaceIdFromName($name)
    {
        switch ($name) {
            case 'lidarr':
                return StarrApps::LIDARR_ID;
            case 'prowlarr':
                return StarrApps::PROWLARR_ID;
            case 'radarr':
                return StarrApps::RADARR_ID;
            case 'readarr':
                return StarrApps::READARR_ID;
            case 'sonarr':
                return StarrApps::SONARR_ID;
            case 'whisparr':
                return StarrApps::WHISPARR_ID;
        }

        $customApp = $this->isCustomApp($name);
        if ($customApp) {
            return $customApp['id'] + StarrApps::CUSTOM_ID_OFFSET;
        }

        return null;
    }

    public function getStarrInterfaceNameFromId($id)
    {
        switch ($id) {
            case StarrApps::LIDARR_ID:
                return strtolower(StarrApps::LIDARR_LABEL);
            case StarrApps::PROWLARR_ID:
                return strtolower(StarrApps::PROWLARR_LABEL);
            case StarrApps::RADARR_ID:
                return strtolower(StarrApps::RADARR_LABEL);
            case StarrApps::READARR_ID:
                return strtolower(StarrApps::READARR_LABEL);
            case StarrApps::SONARR_ID:
                return strtolower(StarrApps::SONARR_LABEL);
            case StarrApps::WHISPARR_ID:
                return strtolower(StarrApps::WHISPARR_LABEL);
        }

        $customApp = $this->getCustomAppFromId($id);
        if ($customApp) {
            return strtolower($customApp['name']);
        }

        return null;
    }

    public function getAppIcon($name)
    {
        $customApp = $this->isCustomApp($name);
        if ($customApp && $customApp['icon']) {
            return $customApp['icon'];
        }

        if (in_array($name, StarrApps::LIST)) {
            return 'images/logos/' . $name . '.png';
        }

        return '';
    }

    public function apiVersion($app)
    {
        switch ($app) {
            case 'lidarr':
            case 'prowlarr':
            case 'readarr':
                return 'v1';
            case 'radarr':
            case 'sonarr':
            case 'whisparr':
                return 'v3';
        }

        $customApp = $this->isCustomApp($app);
        if ($customApp) {
            return $customApp['api_version'];
        }

        return 'v1';
    }

    public function testConnection($app, $url, $apikey)
    {
        //-- CUSTOM APPS ARE NOT GUARANTEED TO HAVE config/host, system/status IS COMMON TO EVERY *ARR API
        $url     = $url . '/api/' . $this->apiVersion($app) . ($this->isCustomApp($app) ? '/system/status' : '/config/host');
        $headers = ['x-api-key:' . $apikey];
        $curl    = curl($url, $headers);

        return $curl;
    }

    public function getEndpoints($app)
    {
        global $appsTable, $starrsTable;

        //-- CUSTOM APPS HAVE ONE SPEC FOR ALL 3RD PARTY APPS, SO ONE KEY TO BUST WHEN THE URL CHANGES
        $appId     = $this->isCustomApp($app) ? '' : ($_POST['clone'] ?: $_POST['id']);
        $cacheKey  = sprintf(STARR_ENDPOINT_LIST_KEY, $app, $appId);
        $cache     = $this->cache->get($cacheKey);
        $endpoints = [];

        if ($cache) {
            $cached = json_decode($cache, true);

            return $this->addSignalrEndpoints(is_array($cached) ? $cached : $endpoints);
        }

        switch ($app) {
            case 'lidarr':
                $openapis = ['https://raw.githubusercontent.com/lidarr/Lidarr/develop/src/Lidarr.Api.V1/openapi.json'];
                break;
            case 'prowlarr':
                $openapis = ['https://raw.githubusercontent.com/Prowlarr/Prowlarr/develop/src/Prowlarr.Api.V1/openapi.json'];
                break;
            case 'radarr':
                $openapis = ['https://raw.githubusercontent.com/Radarr/Radarr/develop/src/Radarr.Api.V3/openapi.json'];
                break;
            case 'readarr':
                $openapis = ['https://raw.githubusercontent.com/Readarr/Readarr/develop/src/Readarr.Api.V1/openapi.json'];
                break;
            case 'sonarr':
                $openapis      = ['https://raw.githubusercontent.com/Sonarr/Sonarr/develop/src/Sonarr.Api.V3/openapi.json'];
                $sonarrVersion = '';

                if ($appId && $appsTable && $starrsTable) {
                    foreach ($appsTable as $proxiedApp) {
                        if ($proxiedApp['id'] != $appId) {
                            continue;
                        }

                        foreach ($starrsTable as $starrInstance) {
                            if ($starrInstance['id'] != $proxiedApp['starr_id']) {
                                continue;
                            }

                            $test          = $this->testConnection($app, $starrInstance['url'], $starrInstance['apikey']);
                            $sonarrVersion = $test['responseHeaders']['X-Application-Version'][0];
                            break 2;
                        }
                    }
                }

                if (intval($sonarrVersion) >= 5) {
                    $openapis[] = 'https://raw.githubusercontent.com/Sonarr/Sonarr/develop/src/Sonarr.Api.V5/openapi.json';
                }
                break;
            case 'whisparr':
                // develop branch no longer hosts openapi.json; eros is the current docs source
                $openapis = ['https://raw.githubusercontent.com/Whisparr/Whisparr/eros/src/Whisparr.Api.V3/openapi.json'];
                break;
            default:
                $customApp = $this->isCustomApp($app);
                if (!$customApp || !$this->isHttpUrl($customApp['openapi_url'])) {
                    return $endpoints;
                }

                $openapis = [$customApp['openapi_url']];
                break;
        }

        $overrides   = $this->getEndpointOverrides($app);
        $paths       = [];
        $parsedSpecs = 0;

        foreach ($openapis as $openapiUrl) {
            $openapi = curl($openapiUrl);

            if (!is_array($openapi['response']) || !isset($openapi['response']['paths']) || !is_array($openapi['response']['paths'])) {
                continue;
            }

            $specPaths = $openapi['response']['paths'];
            $parsedSpecs++;

            foreach ($specPaths as $endpoint => $endpointData) {
                if (!is_array($endpointData)) {
                    continue;
                }

                if (!isset($paths[$endpoint])) {
                    $paths[$endpoint] = $endpointData;
                    continue;
                }

                // unversioned routes such as /login are in every document; keep one row and union methods
                foreach ($endpointData as $method => $methodParams) {
                    if (!isset($paths[$endpoint][$method])) {
                        $paths[$endpoint][$method] = $methodParams;
                    }
                }
            }
        }

        if (!$paths) {
            return $endpoints;
        }

        foreach ($paths as $endpoint => $endpointData) {
            if (!is_array($endpointData) || str_equals_any($endpoint, ['/', '/{path}'])) {
                continue;
            }

            $endpointInfo = ['label' => '', 'methods' => []];
            foreach ($endpointData as $method => $methodParams) {
                if (!is_array($methodParams) || str_equals_any($methodParams['tags'][0] ?? '', ['StaticResource'])) {
                    continue;
                }

                $endpointInfo['label']     = $methodParams['tags'][0];
                $endpointInfo['methods'][] = $method;

                if ($overrides) {
                    $endpointOverrides = $overrides[$endpoint];

                    if ($endpointOverrides) {
                        foreach ($endpointOverrides as $endpointMethod) {
                            if (!in_array($endpointMethod, $endpointInfo['methods'])) {
                                $endpointInfo['methods'][] = $endpointMethod;
                            }
                        }
                    }
                }
            }

            if ($endpointInfo['methods']) {
                $endpoints[$endpoint] = $endpointInfo;
                sort($endpoints[$endpoint]['methods']);
            }
        }

        if ($endpoints && $parsedSpecs == count($openapis)) {
            $this->cache->set($cacheKey, json_encode($endpoints), STARR_ENDPOINT_LIST_TIME);
        }

        return $this->addSignalrEndpoints($endpoints);
    }

    //-- SIGNALR IS NOT IN THE OPENAPI SPEC, LIST IT SO IT IS GRANTED LIKE ANY OTHER ENDPOINT
    private function addSignalrEndpoints($endpoints)
    {
        $endpoints                                = $endpoints ?: [];
        $endpoints['/signalr/messages']           = ['label' => 'SignalR (all broadcast events, unredacted)', 'methods' => ['get']];
        $endpoints['/signalr/messages/negotiate'] = ['label' => 'SignalR (negotiate)', 'methods' => ['post']];

        return $endpoints;
    }

    public function downloadBackup($starrBackup, $starrApp)
    {
        global $shell;

        $cookie = '';
        if ($starrApp['username'] && $starrApp['password']) {
            $shell->exec('curl -c ' . APP_DATA_PATH . 'cookie.txt -X POST -d "username=' . $starrApp['username'] . '" -d "password=' . $starrApp['password'] . '" "' . $starrApp['url'] . '/login"');
            $cookies = extractCookies(file_get_contents(APP_DATA_PATH . 'cookie.txt'));

            if ($cookies[0]['name']) {
                $cookie = $cookies[0]['name'] . '=' . $cookies[0]['value'];
            }
        }

        $starrBackup = $starrApp['url'] . $starrBackup;
        $proxyBackup = basename($starrBackup);

        $localbackup = fopen(BACKUP_PATH . $proxyBackup, 'wb');
        $ch          = curl_init();
        curl_setopt($ch, CURLOPT_URL, $starrBackup);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Cookie: ' . $cookie]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_FILE, $localbackup);
        curl_exec($ch);
        fclose($localbackup);

        if (file_exists(APP_DATA_PATH . 'cookie.txt')) {
            unlink(APP_DATA_PATH . 'cookie.txt');
        }

        return file_exists(BACKUP_PATH . $proxyBackup) ? BACKUP_PATH . $proxyBackup : '';
    }

    public function getAppFromProxiedKey($apikey, $truncated = false)
    {
        global $proxyDb, $appsTable, $starrsTable;

        $proxyDb     = $proxyDb ?: new Database(PROXY_DATABASE_NAME);
        $starrsTable = $starrsTable ?: $proxyDb->getStarrsTable();
        $appsTable   = $appsTable ?: $proxyDb->getAppsTable();

        $access = $starrAppDetails = $proxiedAppDetails = [];

        foreach ($appsTable as $proxiedApp) {
            if ((!$truncated && $apikey == $proxiedApp['apikey']) || ($truncated && $apikey == truncateMiddle($proxiedApp['apikey'], 20))) {
                $proxiedAppDetails = $proxiedApp;
                $access            = json_decode($proxiedApp['endpoints'], true);

                foreach ($starrsTable as $starrApp) {
                    if ($proxiedApp['starr_id'] == $starrApp['id']) {
                        $starrAppDetails = $starrApp;
                        break;
                    }
                }
                break;
            }
        }

        return [
            'starrApp'          => $this->getStarrInterfaceNameFromId($starrApp['starr']),
            'starrAppDetails'   => $starrAppDetails,
            'access'            => $access,
            'proxiedAppDetails' => $proxiedAppDetails,
        ];
    }

    public function getAppFromStarrKey($apikey, $starrsTable)
    {
        global $proxyDb;

        $proxyDb     = $proxyDb ?: new Database(PROXY_DATABASE_NAME);
        $starrsTable = $starrsTable ?: $proxyDb->getStarrsTable();

        foreach ($starrsTable as $starrApp) {
            if ($starrApp['apikey'] == $apikey) {
                return $starrApp;
            }
        }

        return [];
    }

    public function requestMatchesEndpointTemplate($requestEndpoint, $templateEndpoint)
    {
        if (!$requestEndpoint || !$templateEndpoint || !str_contains($templateEndpoint, '{')) {
            return false;
        }

        $requestParts  = explode('/', $requestEndpoint);
        $templateParts = explode('/', $templateEndpoint);

        if (count($requestParts) != count($templateParts)) {
            return false;
        }

        foreach ($templateParts as $index => $templatePart) {
            $requestPart = $requestParts[$index];

            if (preg_match('/^\{.*\}$/', $templatePart)) {
                if (str_equals_any($templatePart, ['{id}', '{seriesId}', '{movieId}']) && !is_numeric($requestPart)) {
                    return false;
                }

                continue;
            }

            if ($templatePart != $requestPart) {
                return false;
            }
        }

        return true;
    }

    public function findWildcardEndpoint($starrApp, $endpoint)
    {
        foreach ($this->getAllAppsList() as $listStarr) {
            if (strtolower($listStarr) != strtolower($starrApp)) {
                continue;
            }

            $endpoints = $this->getEndpoints(strtolower($starrApp));

            foreach ($endpoints as $accessEndpoint => $accessMethods) {
                if ($this->requestMatchesEndpointTemplate($endpoint, $accessEndpoint)) {
                    return $accessEndpoint;
                }
            }
        }

        return;
    }

    public function isAllowedEndpoint($starrApp, $endpoints, $endpoint)
    {
        if (!$starrApp || !$endpoint) {
            return ['allowed' => false];
        }

        $endpoints = $endpoints ?: [];

        if ($endpoints[$endpoint]) {
            return ['allowed' => true, 'starrEndpoint' => $endpoint];
        }

        // CHECK IF THE ENDPOINT HAS WILDCARDS: /{...}/{...} OR /{...} OR /path/{...}/path
        foreach ($endpoints as $allowedEndpoint => $methods) {
            if ($this->requestMatchesEndpointTemplate($endpoint, $allowedEndpoint)) {
                return ['allowed' => $methods, 'starrEndpoint' => $allowedEndpoint];
            }
        }

        // FALL BACK TO OPENAPI TEMPLATE
        $wildcard = $this->findWildcardEndpoint($starrApp, $endpoint);

        if ($wildcard) {
            return ['allowed' => $endpoints[$wildcard], 'starrEndpoint' => $wildcard];
        }

        return ['allowed' => false];
    }

    public function isAllowedEndpointMethod($endpoints, $endpoint, $method)
    {
        if (!$endpoints || !$endpoint || !$method) {
            return false;
        }

        if (in_array($method, $endpoints[$endpoint]) || in_array(strtolower($method), $endpoints[$endpoint])) {
            return true;
        }

        return false;
    }
}
