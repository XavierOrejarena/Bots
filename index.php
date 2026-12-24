<?php
// Si se solicita ?json=1, devuelve el JSON limpio directamente (útil para auto-refresco)
$jsonPath = __DIR__ . '/sro.json';

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    if (!is_readable($jsonPath)) {
        http_response_code(404);
        echo json_encode(['error' => 'No se pudo leer sro.json']);
        exit;
    }

    $raw = file_get_contents($jsonPath);
    // Limpia posibles .#INF que envían algunos bots
    $clean = preg_replace('/\.#INF\b/', '0', $raw);
    $decoded = json_decode($clean, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(500);
        echo json_encode(['error' => 'JSON inválido: ' . json_last_error_msg()]);
        exit;
    }

    echo json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$initialRows = [];$serverError = '';

if (!is_readable($jsonPath)) {$serverError = 'No se encontró o no se puede leer sro.json en ' . $jsonPath;
} else {
    $raw = file_get_contents($jsonPath);
    $clean = preg_replace('/\.#INF\b/', '0', $raw);
    $decoded = json_decode($clean, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {$serverError = 'Error al parsear sro.json: ' . json_last_error_msg();
    } else {
        $idx = 0;
        foreach ($decoded as $key =>$p) {
            if (!is_array($p)) { continue; }$exp = isset($p['exp']) ? (float)$p['exp'] : 0.0;
            $expLevel = isset($p['exp_level']) ? (float)$p['exp_level'] : 0.0;
            $expPct =$expLevel > 0 ? ($exp / $expLevel) * 100.0 : 0.0;

            $row =$p;
            $row['_key'] = (string)$key;
            $row['_index'] =$idx++;
            $row['_raw'] =$p;
            $row['expPct'] =$expPct;
            $initialRows[] =$row;
        }
    }
}

$initialJson = json_encode($initialRows, JSON_UNESCAPED_SLASHES \vert{} JSON_UNESCAPED_UNICODE \vert{} JSON_HEX_TAG \vert{} JSON_HEX_AMP);$fileMtime = is_file($jsonPath) ? date('H:i:s', filemtime($jsonPath)) : '—';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Silkroad Stats</title>
  <link href="Silkroad.ico" rel="icon" type="image/x-icon" />
  <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">
  <script src="https://unpkg.com/axios/dist/axios.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/vue/dist/vue.js"></script>
  <style>
    body { background: #0f141b; color: #e6edf3; }
    .toolbar { background: #161d27; border: 1px solid #283444; border-radius: 8px; padding: 12px 16px; }
    .table-wrap { max-height: 75vh; overflow: auto; border: 1px solid #283444; border-radius: 8px; background: #161d27; }
    .table { color: #e6edf3; margin-bottom: 0; font-size: 0.85rem; white-space: nowrap; }
    .table thead th { position: sticky; top: 0; z-index: 2; background: #1f2937; color: #f8fafc; border-color: #334155; cursor: pointer; user-select:
