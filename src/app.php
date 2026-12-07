<?php 

function myFunction() {
    echo "Hello";
}

function readData(): array {

    $path = __DIR__ . '/../data/domains.json';

    if (!is_file($path)) {
        throw new RuntimeException("Missing file: $path");
    }
    $json = file_get_contents($path);
    $data = json_decode($json, true);           // true => associative array
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Invalid JSON: ' . json_last_error_msg());
    }
    return $data;
}


function getCertificate(string $domain): array {
    $port = 443; 

    $context = stream_context_create([
        "ssl" => [
            "capture_peer_cert" => true,
            "verify_peer" => true,
            "verify_peer_name" => true,
            "peer_name" => $domain
        ]
    ]);

    // Establish HTTPS/TLS connection
    $socket = stream_socket_client(
        "ssl://$domain:$port",
        $errno,
        $errstr,
        10,
        STREAM_CLIENT_CONNECT,
        $context
    );

    if (!$socket) {
        die("Connection failed: $errstr ($errno)");
    }

    // Get the certificate sent by the server
    $params = stream_context_get_params($socket);

    $certificate = $params["options"]["ssl"]["peer_certificate"];

    // Parse the X.509 certificate
    $certInfo = openssl_x509_parse($certificate);
    return $certInfo;
}


function checkValidity(array $certInfo): array {

    date_default_timezone_set("Asia/Colombo");
    $currentDateTime = date("Y-m-d H:i:s");
    $endDateTime = $certInfo["validTo_time_t"];
    $beforeDateTime = $certInfo["validFrom_time_t"];

    $currDatetime = new DateTime($currentDateTime);
    $endDatetime = (new DateTimeImmutable())->setTimestamp($endDateTime);
    $beforeDatetime = (new DateTimeImmutable())->setTimestamp($beforeDateTime);

    $result = [
        'subject'    => $certInfo["subject"]["CN"] ?? null,
        'not_before' => date("Y-m-d H:i:s", $certInfo["validFrom_time_t"]),
        'not_after'  => date("Y-m-d H:i:s", $certInfo["validTo_time_t"]),
        'validity'   => '',
        'Duration'   => '',
    ];


    if ($currDatetime < $beforeDatetime){
        $diff = $currDatetime->diff($beforeDatetime);
        $result['validity'] = 'Valid in';
        $result['Duration'] = $diff->format("%a days, %h hours, %i minutes, %s seconds");
    }elseif ($currDatetime < $endDatetime) {
        $diff = $currDatetime->diff($endDatetime);
        $result['validity'] = 'Remaining';
        $result['Duration'] = $diff->format("%a days, %h hours, %i minutes, %s seconds");
    }elseif ($currDatetime > $endDatetime) {
        $diff = $currDatetime->diff($endDatetime);
        $result['validity'] = 'Overdue';
        $result['Duration'] = $diff->format("%a days, %h hours, %i minutes, %s seconds");
    }

    return $result;
}


function writeData(array $data, string $path): bool {

    // Ensure the directory exists
    $dir = dirname($path);
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create directory: {$dir}");
        }
    }

    // Encode the array to pretty-printed JSON
    $json = json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    if ($json === false) {
        throw new RuntimeException('JSON encoding failed: ' . json_last_error_msg());
    }

    // Convert PHP array into JSON
    $jsonData = json_encode($data, JSON_PRETTY_PRINT);

    // Write JSON into a file
    file_put_contents($path, $jsonData);

    return true;
}


function refresh(){

    $data = readData();

    foreach ($data['domains'] as &$domain) {
        try {
            $certInfo = getCertificate($domain['name']);
            $validity = checkValidity($certInfo);
            
            $domain['subject']    = $validity['subject'];
            $domain['not_before'] = $validity['not_before'];
            $domain['not_after']  = $validity['not_after'];
            $domain['validity']   = $validity['validity'];
            $domain['Duration']   = $validity['Duration'];

        } catch (Exception $e) {
            $domain['subject']    = null;
            $domain['not_before'] = null;
            $domain['not_after']  = null;
            $domain['validity']   = 'Error';
            $domain['Duration']   = $e->getMessage();     
        }

    }
    unset($domain);

    //
    date_default_timezone_set("Asia/Colombo");
    $currentDateTime = date("Y-m-d H:i:s");
    $data['updated_at'] = $currentDateTime;

    writeData($data, __DIR__ . '\..\data\domains.json');
}

function addNewDomain(string $domain){

    $data = readData();
    $nextID = count($data['domains']) + 1;
    $data['domains'][] = [
        'id' => $nextID,
        'name' => $domain,
        'subject' => null,
        'not_before' => null,
        'not_after' => null,
        'validity' => null,
        'Duration' => null
    ];

    writeData($data, __DIR__ . '\..\data\domains.json');
    
}

function deleteDomain(){

    $data = readData();

    writeData($data, __DIR__ . '\..\data\domains.json');
}

?>