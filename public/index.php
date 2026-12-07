<?php
declare(strict_types=1);

require_once __DIR__ . '\..\src\app.php';

$jsonPath = __DIR__ . '\..\data\domains.json';
refresh($jsonPath);

// Load the home page (keep this at the bottom)
require __DIR__ . '\..\views\home3.php';

?>