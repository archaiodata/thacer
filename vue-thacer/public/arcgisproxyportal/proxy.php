<?php
// Simple ArcGIS proxy for production environments.
// Failures are written to the PHP error log of the server.
// Place this file under /arcgisproxyportal/proxy.php on your webroot.
// Usage (client): /arcgisproxyportal/proxy.php?u=<URL-encoded https://.../MapServer/0/query?f=geojson&...>
//
// The ArcGIS service refuses direct requests without a token. Set it on the server
// only: ARCGIS_TOKEN environment variable, or 'arcgis_token' in API/config.local.php.

// Allowed remote hosts - restrict to your ArcGIS hosts for security.
$allowedHosts = [
    'ops.arxaiologikoktimatologio.gov.gr'
];

// Only this service is relayed, so that the token can't be used for anything else.
$allowedPath = '/arcgis/rest/services/Portal/SimpleGeometriesPortal/MapServer';

function getArcgisToken() {
    $configPath = __DIR__ . '/../API/config.local.php';
    if (is_file($configPath)) {
        $config = require $configPath;
        if (is_array($config) && !empty($config['arcgis_token'])) {
            return $config['arcgis_token'];
        }
    }
    return getenv('ARCGIS_TOKEN') ?: null;
}

function logmsg($msg) {
    error_log('[arcgis-proxy] ' . $msg);
}

function bad($code = 400, $msg = '') {
    http_response_code($code);
    // Plain text, because the message may contain a part of the request
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if ($msg) echo $msg;
    logmsg("Response $code: $msg");
    exit;
}

try {
    // Get 'u' parameter and decode it safely
    $target = null;
    if (isset($_GET['u']) && $_GET['u'] !== '') {
        $target = $_GET['u'];
    } else {
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        if (preg_match('#^https?://#i', $qs)) {
            $target = $qs;
        }
    }

    if (!$target) {
        bad(400, 'Missing target (use ?u=https://...)');
    }

    // No urldecode() here: $_GET is already decoded, and the target's own
    // parameters must stay encoded.

    $parsed = parse_url($target);
    if (!$parsed || empty($parsed['host']) || !in_array($parsed['host'], $allowedHosts, true)) {
        bad(403, 'Target host not allowed: ' . ($parsed['host'] ?? ''));
    }

    $path = rawurldecode($parsed['path'] ?? '');
    if (($parsed['scheme'] ?? '') !== 'https'
        || strpos($path, '..') !== false
        || ($path !== $allowedPath && strpos($path, $allowedPath . '/') !== 0)) {
        bad(403, 'Target not allowed');
    }

    // Never log $target from here, because it contains the token
    $token = getArcgisToken();
    if ($token) {
        $target .= (isset($parsed['query']) ? '&' : '?') . 'token=' . rawurlencode($token);
    }

    // Prepare curl
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $target);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_USERAGENT, 'thacer-proxy/1.0');

    $response = curl_exec($ch);
    if ($response === false) {
        $err = curl_error($ch);
        $errno = curl_errno($ch);
        logmsg("cURL error ($errno): $err");
        bad(502, 'Upstream request failed');
    }

    $info = curl_getinfo($ch);
    $status = $info['http_code'] ?? 502;
    $headerSize = $info['header_size'] ?? 0;
    $respHeadersRaw = substr($response, 0, $headerSize);
    $respBody = substr($response, $headerSize);

    if ($status >= 400) {
        logmsg("Upstream returned status $status");
    }

    // Relay status code and a minimal set of headers
    http_response_code($status);
    foreach (explode("\r\n", $respHeadersRaw) as $hdr) {
        if (stripos($hdr, 'Content-Type:') === 0 || stripos($hdr, 'Cache-Control:') === 0 || stripos($hdr, 'Expires:') === 0) {
            header($hdr);
        }
    }

    echo $respBody;

    curl_close($ch);
} catch (Exception $e) {
    logmsg('Exception: ' . $e->getMessage());
    bad(500, 'Internal proxy error');
}

?>
