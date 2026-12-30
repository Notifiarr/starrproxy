<?php

/*
----------------------------------
 ------  Created: 101124   ------
 ------  Austin Best	   ------
----------------------------------
*/

function generateApikey($length = 32)
{
    return substr(bin2hex(random_bytes($length)), 0, $length);
}

function forwardedQueryString($queryString, $strip = ['endpoint', 'apikey'])
{
    if (!$queryString) {
        return '';
    }

    $kept = [];

    foreach (explode('&', $queryString) as $part) {
        if ($part === '') {
            continue;
        }

        $name = urldecode(explode('=', $part, 2)[0]);

        if (in_array($name, $strip, true)) {
            continue;
        }

        $kept[] = $part;
    }

    return implode('&', $kept);
}

function rewriteIndexerLinks($response, $starrUrl, $starrApikey, $proxyApikey)
{
    //-- PROWLARR WRITES ITS OWN URL AND APIKEY INTO FEED AND SEARCH RESULT DOWNLOAD LINKS, POINT THEM AT THE PROXY AND THE CALLERS APIKEY
    $requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $proxyUrl    = APP_URL . preg_replace('#(/\d+/api|/api/v1/indexer/\d+/newznab|/api/v1/search(/.*)?)/*$#i', '', $requestPath);
    $search      = [rtrim($starrUrl, '/'), $starrApikey];
    $replace     = [rtrim($proxyUrl, '/'), $proxyApikey];

    if (!is_array($response)) {
        return str_replace($search, $replace, $response);
    }

    array_walk_recursive($response, function (&$value) use ($search, $replace) {
        if (is_string($value)) {
            $value = str_replace($search, $replace, $value);
        }
    });

    return $response;
}

function apiResponse($code, $response, $responseHeaders = [])
{
    session_unset();
    session_destroy();

    http_response_code($code);

    $response = is_array($response) ? json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : json_decode(json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), true);

    if ($responseHeaders) {
        foreach ($responseHeaders as $rhKey => $rhVal) {
            if ($code[0] != '3' && $rhKey == 'Location') {
                continue;
            }

            header($rhKey . ': ' . $rhVal[0]);
        }
    } else {
        header('Content-Length: ' . strlen($response));
        header('Access-Control-Allow-Origin: *');

        if ($response) {
            header('Content-Type: application/json');
        }
    }

    if ($response) {
        echo $response;
    }

    die();
}
