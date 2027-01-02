<?php
function getGristRecords($docId, $tableId)
{
    $apiKey = getenv('GRIST_API_KEY');
    $configPath = __DIR__ . '/config.local.php';

    if (is_file($configPath)) {
        $localConfig = require $configPath;
        if (is_array($localConfig) && !empty($localConfig['grist_api_key'])) {
            $apiKey = $localConfig['grist_api_key'];
        }
    }

    if (!$apiKey) {
        throw new RuntimeException('Clé Grist absente de config.local.php');
    }

    $url = 'https://grist.numerique.gouv.fr/api/docs/'
        . rawurlencode($docId)
        . '/tables/' . rawurlencode($tableId)
        . '/records';

    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json'
        ),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));

    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $status !== 200) {
        throw new RuntimeException('Grist indisponible' . ($curlError ? ' : ' . $curlError : ''));
    }

    $payload = json_decode($response, true);
    if (!is_array($payload) || !isset($payload['records']) || !is_array($payload['records'])) {
        throw new RuntimeException('Réponse Grist invalide');
    }

    return $payload['records'];
}

function getHeuristValue($record, $fieldId)
{
    return isset($record['details'][$fieldId]) && is_array($record['details'][$fieldId])
        ? current($record['details'][$fieldId])
        : null;
}

function isValidImageSearch($value)
{
    return is_string($value) && strlen($value) <= 100 && preg_match('//u', $value);
}

// Le texte recherché est toujours pris littéralement (certains ID contiennent [2], + ou ?)
// et ne sert jamais à construire un chemin.
function findImages($folder, $pattern)
{
    $path = 'IMAGES/' . $folder;
    $files = is_dir($path) ? scandir($path) : array();
    $images = array();
    foreach ($files as $file) {
        if ($file[0] !== '.' && preg_match($pattern, $file)) {
            $images[] = 'https://thacer.archaiodata.com/API/' . $path . '/' . $file;
        }
    }
    return $images;
}

if (isset($_GET['GTh'])) {
    // Get the contents of the JSON file 
    $strJsonFileContents = file_get_contents("./geojson/secteurs.geojson");

    // Convert to array 
    $array = json_decode($strJsonFileContents, true);

    // Build GeoJSON feature collection array for response
    $geojson = array(
        'type' => 'FeatureCollection',
        'features' => array()
    );

    if (isset($_GET['RecNum'])) {
        $search = $_GET['RecNum'];
        $Param = 'RecNum';
        $error = '';
    } else {
        $error = "400   Bad Request - wrong or missing parameter";
    }
    ;
    if (isset($_GET['GTh'])) {
        $search = $_GET['GTh'];
        $Param = 'GTh';
        $error = '';
    } else {
        $error = "400   Bad Request - wrong or missing parameter";
    }
    ;

    //  Loop through rows to build feature arrays
    foreach ($array as $userdbchild) {
        $i = -1;
        foreach ($userdbchild as $userdbchildchild) {
            $i++;
            // foreach ($userdbchildchild as $props ) {

            // foreach ($props as $prop) {

            if ($array['features'][$i]['properties'][$Param] == $search) {
                // echo $array['features'][$i]['properties']['Titre'] . $i .'. ';
                // echo $Param;

                $marker = array(
                    'type' => 'Feature',
                    'properties' => array(
                        'RecNum' => $array['features'][$i]['properties']['RecNum'],
                        'GTh' => $array['features'][$i]['properties']['GTh'],
                        'Titre' => $array['features'][$i]['properties']['Titre'],
                        'Référenc' => $array['features'][$i]['properties']['Référenc'],
                        'Description' => $array['features'][$i]['properties']['Description'],
                    ),
                    'geometry' => $array['features'][$i]['geometry']
                );

                array_push($geojson['features'], $marker);

                // }
                // }   
            }
        }
    }

} elseif (isset($_GET['CERAM'])) {
    # Build GeoJSON feature collection array
    $geojson = array(
        'type' => 'FeatureCollection',
        'features' => array()
    );

    $files = glob("./CSV/*");
    foreach ($files as $filepath) {
        // GROS2014 vient désormais de Grist : ignorer ses anciens exports locaux.
        if (strcasecmp(pathinfo($filepath, PATHINFO_FILENAME), 'GROS2014') === 0) {
            continue;
        }

        if ($handle = fopen($filepath, "r")) {
            // Les corpus sont séparés par ',' ou ';' : choisir selon la ligne d'en-tête
            $firstLine = (string) fgets($handle);
            rewind($handle);
            $separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

            # Loop through rows to build feature arrays
            $header = NULL;
            while (($row = fgetcsv($handle, 0, $separator)) !== FALSE) {
                if (!$header) {
                    $header = $row;
                } elseif (count($row) !== count($header)) {
                    // Une ligne mal formée ne doit pas bloquer tous les corpus
                    error_log('Ligne ignorée dans ' . basename($filepath) . ' : ' . $row[0]);
                } else {
                    $data = array_combine($header, $row);
                    $properties = $data;
                    # Remove x and y fields from properties (optional)
                    unset($properties['x']);
                    unset($properties['y']);
                    $properties['Corpus'] = basename($filepath, ".txt");
                    $feature = array(
                        'type' => 'Feature',
                        'geometry' => array(
                            'type' => 'Point',
                            'coordinates' => array(
                                !empty($data['x']) ? (float) $data['x'] : 0,
                                !empty($data['y']) ? (float) $data['y'] : 0
                            )
                        ),
                        'properties' => $properties
                    );
                    # Add feature arrays to feature collection array
                    array_push($geojson['features'], $feature);
                }
            }
            fclose($handle);
        }
    }
    // Requête vers l'API Heurist pour obtenir les données de céramiques
    // Ajouter tous les enregistrements de la table Grist GROS2014.
    try {
        $gristRecords = getGristRecords('2ge9MWayDaHK', 'GROS2014');
        foreach ($gristRecords as $record) {
            $fields = isset($record['fields']) && is_array($record['fields'])
                ? $record['fields']
                : array();

            if (array_key_exists('ID2', $fields)) {
                if (!array_key_exists('ID', $fields)) {
                    $fields['ID'] = $fields['ID2'];
                }
                unset($fields['ID2']);
            }

            $lng = isset($fields['x']) && is_numeric($fields['x']) ? (float) $fields['x'] : 0;
            $lat = isset($fields['y']) && is_numeric($fields['y']) ? (float) $fields['y'] : 0;
            unset($fields['x'], $fields['y']);

            if (!isset($fields['Corpus']) || $fields['Corpus'] === '') {
                $fields['Corpus'] = 'GROS2014';
            }
            $fields['gristRecordId'] = isset($record['id']) ? $record['id'] : null;

            $geojson['features'][] = array(
                'type' => 'Feature',
                'geometry' => array(
                    'type' => 'Point',
                    'coordinates' => array($lng, $lat)
                ),
                'properties' => $fields
            );
        }
    } catch (RuntimeException $exception) {
        http_response_code(502);
        header('Content-type: application/json; charset=utf-8');
        print json_encode(array('error' => $exception->getMessage()), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $url = "https://heurist.huma-num.fr/h7-alpha/api/records?db=THASOS_CERAMIQUE&w=a&q=[{\"t\":\"118\"}]";

    $heuristData = file_get_contents($url);
    $dataArray = json_decode($heuristData, true);

    $periodeMapping = array(
        9639 => "Archaïque",
        9640 => "Classique",
        9641 => "Hellénistique",
        9638 => "Précoloniale",
        9642 => "Romaine"
    );
    $familleMapping = array(
        9659 => "amphore",
        9658 => "céramique de cuisson",
        9652 => "commune",
        9653 => "fine",
        9651 => "stockage",
        9650 => "tablette",
        9657 => "trépied"
    );
    $categorieMapping = array(
        9662 => "Bol à reliefs",
        9663 => "Campanienne",
        9669 => "Céramique à fond blanc",
        9664 => "Chypriote",
        9665 => "Cnidienne",
        9649 => "Corinthienne",
        9655 => "Cycladique",
        9648 => "Sigillée orientale C",
        9660 => "Figures Noires",
        9646 => "Figures Rouges",
        9654 => "Orientalisante",
        9670 => "Paroi fine",
        9668 => "Pergaménienne",
        9666 => "Sigillée orientale A",
        9667 => "Sigillée orientale B",
        9647 => "Vernis noir",
        9645 => "Vernis rouge",
        9671 => "West Slope"
    );

    if ($dataArray && isset($dataArray['records'])) {
        // Boucler sur chaque enregistrement de l'API Heurist
        $skippedCount = 0;
        foreach ($dataArray['records'] as $record) {
            // Heurist peut renvoyer des fiches sans contenu : sans collection ou sans numéro, pas d'ID
            if (!getHeuristValue($record, '1128') || !getHeuristValue($record, '1123')) {
                $skippedCount++;
                continue;
            }

            // Vérifier la présence des informations nécessaires et construire les propriétés
            $properties = array(
                'Corpus' => getHeuristValue($record, '1128'), // source, collection
                'ID' => getHeuristValue($record, '1128') . getHeuristValue($record, '1123'),
                'Description' => getHeuristValue($record, '1118'),
                'Références' => getHeuristValue($record, '1119'),
                'Attribution' => getHeuristValue($record, '1124'),
                'Forme' => getHeuristValue($record, '1117'),
            );

            if (isset($record['details']['1107'])) {
                $properties['Pi'] = current($record['details']['1107']);
            }
            if (isset($record['details']['1108'])) {
                $properties['Inventaire'] = current($record['details']['1108']);
            }
            if (isset($record['details']['1109'])) {
                $properties['Archimage'] = current($record['details']['1109']);
            }
            if (isset($record['details']['1111'])) {
                $properties['Provenance'] = current($record['details']['1111']);
            }
            if (isset($record['details']['1112'])) {
                $properties['secteur_ID'] = current($record['details']['1112']);
            }
            if (isset($record['details']['1114'])) {
                $properties['Catégorie'] = isset($familleMapping[current($record['details']['1114'])])
                    ? $familleMapping[current($record['details']['1114'])]
                    : "Inconnue";
            }
            if (isset($record['details']['1115'])) {
                $properties['Catégorie'] = isset($categorieMapping[current($record['details']['1115'])])
                    ? $categorieMapping[current($record['details']['1115'])]
                    : "Inconnue";
            }
            if (isset($record['details']['1120'])) {
                $properties['Période'] = isset($periodeMapping[current($record['details']['1120'])])
                    ? $periodeMapping[current($record['details']['1120'])]
                    : "Inconnue";
            }
            // Coordonnées stockées en WKT dans le champ géographique '28'
            $lng = 0;
            $lat = 0;
            if (isset($record['details']['28'])) {
                $geoDetail = current($record['details']['28']);
                if (isset($geoDetail['geo']['wkt'])) {
                    if (preg_match('/POINT\s*\(\s*([\-\d.]+)\s+([\-\d.]+)\s*\)/i', $geoDetail['geo']['wkt'], $wktMatch)) {
                        $lng = (float) $wktMatch[1];
                        $lat = (float) $wktMatch[2];
                    }
                }
            }
            $geometry = array(
                'type' => 'Point',
                'coordinates' => array($lng, $lat)
            );

            // Créer l'entrée Feature pour ce record
            $feature = array(
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => $properties
            );

            // Ajouter la fonctionnalité au tableau GeoJSON
            array_push($geojson['features'], $feature);
        }
        if ($skippedCount > 0) {
            error_log($skippedCount . ' fiches Heurist ignorées : sans collection ou sans numéro');
        }
    }


} elseif (isset($_GET['INV'])) {
    // Return a json object with 3 lists of image urls. Example :
// {
//    "PHOTO":[
//        "https:\/\/thacer.archaiodata.com\/API/IMAGES\/PHOTO\/758Π.JPG",
//        "https:\/\/thacer.archaiodata.com\/API/IMAGES\/PHOTO\/758Π_2.JPG",
//        "https:\/\/thacer.archaiodata.com\/API/IMAGES\/PHOTO\/758Π_3.JPG"
//    ],
//    "THA_MACRO_PHOTO":[
//        "https:\/\/thacer.archaiodata.com\/API/IMAGES\/THA_MACRO_PHOTO\/THA23.JPG"
//    ],
//    "Profils":[
//    ]
//}

    $INV = $_GET['INV'];
    $ANA = isset($_GET['ANA']) ? $_GET['ANA'] : '';
    if (!isValidImageSearch($INV) || $INV === '' || !isValidImageSearch($ANA)) {
        http_response_code(400);
        header('Content-type: application/json; charset=utf-8');
        print json_encode(array('error' => 'Paramètre INV ou ANA invalide'), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $extensions = '(jpg|jpeg|JPG|gif|png)$/';
    // Le nom du fichier commence par l'ID, éventuellement précédé de lettres seulement :
    // Pi758_2.JPG pour 758, mais ni AOA73_541.jpg pour 1, ni OHM-1.jpg pour 1.
    // Π est souvent écrit Pi dans les noms de fichiers.
    $invRegex = str_replace('Π', '(Π|Pi)', preg_quote($INV, '/'));
    $invPattern = '/^(\\p{L})*' . $invRegex . '[Π_ -.].*' . $extensions . 'u';
    $anaPattern = '/' . preg_quote($ANA, '/') . '.*\\.' . $extensions;
    $result = array(
        'PHOTO' => findImages('PHOTO', $invPattern),
        'THA_MACRO_PHOTO' => $ANA === '' ? array() : findImages('THA_MACRO_PHOTO', $anaPattern),
        'Profils' => findImages('Profils', $invPattern)
    );
    $geojson = $result;
} else {
    $error = '';
    $geojson = "400   Bad Request -  w or missing parameter";
}


header('Content-type: application/json');
if (empty($error)) {
    print json_encode($geojson, JSON_NUMERIC_CHECK);
} else {
    print $error;
}
;

?>
