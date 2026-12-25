<?php
// Intentar leer desde $_POST['data']; si no viene ahí, extraerlo de php://input
$rawData = $_POST['data'] ?? null;

if ($rawData === null) {
    $input = file_get_contents("php://input");
    parse_str($input, $parsed);
    $rawData = $parsed['data'] ?? $input;
}

// Validar que sea JSON real antes de sobrescribir sro.json
$decoded = json_decode($rawData, true);
if (json_last_error() === JSON_ERROR_NONE) {
    file_put_contents(
        "lenovo.json",
        json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    );
}
?>
