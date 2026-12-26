
<?php
header('Content-Type: application/json; charset=utf-8');

$docId = '2ge9MWayDaHK';
$tableId = 'GROS2014'; // À remplacer
$apiKey = getenv('GRIST_API_KEY');

if (!$apiKey) {
    http_response_code(500);
    echo json_encode(['error' => 'Configuration manquante']);
    exit;
}

$url = 'https://grist.numerique.gouv.fr/api/docs/'
     . rawurlencode($docId)
     . '/tables/' . rawurlencode($tableId)
     . '/records';

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $apiKey,
        'Accept: application/json'
    ],
    CURLOPT_TIMEOUT => 30
]);

$result = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($result === false || $status !== 200) {
    http_response_code(502);
    echo json_encode(['error' => 'Grist indisponible']);
    exit;
}

echo $result;
