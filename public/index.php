<?php

$host = "ncsu.pdn.ac.lk";
$port = 443; 

$context = stream_context_create([
    "ssl" => [
        "capture_peer_cert" => true,
        "verify_peer" => true,
        "verify_peer_name" => true,
        "peer_name" => $host
    ]
]);

// Establish HTTPS/TLS connection
$socket = stream_socket_client(
    "ssl://$host:$port",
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

date_default_timezone_set("Asia/Colombo");
$currentDateTime = date("Y-m-d H:i:s");
$endDateTime = $certInfo["validTo_time_t"];
$beforeDateTime = $certInfo["validFrom_time_t"];

$currDatetime = new DateTime($currentDateTime);
$endDatetime = (new DateTimeImmutable())->setTimestamp($endDateTime);
$beforeDatetime = (new DateTimeImmutable())->setTimestamp($beforeDateTime);


echo "\nInput Domain : ";
print_r($host);

// Display certificate information
echo "\nSubject      : ";
print_r($certInfo["subject"]["CN"]);

echo "\nNot Before   : ";
echo date("Y-m-d H:i:s", $certInfo["validFrom_time_t"]);

echo "\nNot After    : ";
echo date("Y-m-d H:i:s", $certInfo["validTo_time_t"]);


if ($currDatetime < $beforeDatetime){
    $diff = $currDatetime->diff($beforeDatetime);
    echo "\nValid in    : ";
    echo $diff->format("%a days, %h hours, %i minutes, %s seconds");
}elseif ($currDatetime < $endDatetime) {
    $diff = $currDatetime->diff($endDatetime);
    echo "\nRemaining    : ";
    echo $diff->format("%a days, %h hours, %i minutes, %s seconds");
}elseif ($currDatetime > $endDatetime) {
    $diff = $currDatetime->diff($endDatetime);
    echo "\nOverdue     : ";
    echo $diff->format("%a days, %h hours, %i minutes, %s seconds");
}

echo "\n";

fclose($socket);

?>