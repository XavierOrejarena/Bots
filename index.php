<?php
// Si se solicita ?json=1, devuelve el JSON limpio directamente (útil para auto-refresco)
$jsonPath = __DIR__ . '/sro.json';

if (isset($_GET['json'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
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
    .table thead th { position: sticky; top: 0; z-index: 2; background: #1f2937; color: #f8fafc; border-color: #334155; cursor: pointer; user-select: none; }
    .table td, .table th { border-color: #283444; vertical-align: middle; }
    .row-connected { background: rgba(25, 135, 84, 0.14); }
    .row-disconnected { background: rgba(255, 193, 7, 0.14); }
    .row-dead { background: rgba(220, 53, 69, 0.22); }
    .bar-bg { width: 90px; height: 8px; background: #283444; border-radius: 4px; overflow: hidden; display: inline-block; margin-right: 6px; vertical-align: middle; }
    .bar-fill { height: 100%; background: #22c55e; }
    .bar-mp { background: #38bdf8; }
    .modal-backdrop-custom { position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1050; display: flex; align-items: center; justify-content: center; padding: 16px; }
    .modal-card { background: #161d27; border: 1px solid #334155; border-radius: 8px; width: 100%; max-width: 720px; max-height: 85vh; display: flex; flex-direction: column; }
    .modal-body-scroll { overflow: auto; padding: 16px; }
    .col-panel { background: #161d27; border: 1px solid #283444; border-radius: 8px; padding: 12px 16px; }
    .col-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(135px, 1fr)); gap: 6px 12px; }
    .col-item { display: flex; align-items: center; font-size: 0.82rem; margin: 0; cursor: pointer; }
    .col-item input { margin-right: 6px; }
    pre { color: #93c5fd; margin: 0; font-size: 0.82rem; }
  </style>
</head>
<body>
  <div class="container-fluid py-3" id="app">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
      <div>
        <h4 class="mb-0">Silkroad Bot Dashboard</h4>
        <small class="text-muted">
          Total: {{ rows.length }} | Conectados: {{ connectedCount }} | Botting: {{ bottingCount }} | Última carga: {{ lastUpdated || '—' }}
        </small>
      </div>
      <div class="d-flex align-items-center mt-2 mt-md-0">
        <div class="custom-control custom-switch mr-3">
          <input type="checkbox" class="custom-control-input" id="autoRefresh" v-model="autoRefresh">
          <label class="custom-control-label" for="autoRefresh">Auto-refresco (10s)</label>
        </div>
        <button class="btn btn-sm btn-outline-light mr-2" @click="showColumnPicker = !showColumnPicker">
          Columnas ({{ visibleColumnsCount }}/{{ columns.length }})
        </button>
        <button class="btn btn-sm btn-primary" @click="fetchStats" :disabled="loading">
          {{ loading ? 'Cargando...' : 'Actualizar ahora' }}
        </button>
      </div>
    </div>

    <div v-if="showColumnPicker" class="col-panel mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
        <strong class="small">Mostrar u ocultar columnas (se guarda automáticamente)</strong>
        <div>
          <button class="btn btn-xs btn-outline-success py-0 px-2 mr-1" @click="setAllColumns(true)">Todas</button>
          <button class="btn btn-xs btn-outline-info py-0 px-2 mr-1" @click="setBasicColumns">Básicas</button>
          <button class="btn btn-xs btn-outline-secondary py-0 px-2" @click="setAllColumns(false)">Ninguna</button>
        </div>
      </div>
      <div class="col-grid">
        <label class="col-item" v-for="col in columns" :key="col.key">
          <input type="checkbox" v-model="visibleCols[col.key]">
          {{ col.label }}
        </label>
      </div>
    </div>

    <div class="toolbar mb-3 row no-gutters">
      <div class="col-md-4 pr-md-2 mb-2 mb-md-0">
        <input type="text" class="form-control form-control-sm bg-dark text-light border-secondary" v-model="search" placeholder="Buscar por nombre, guild, zona o key...">
      </div>
      <div class="col-md-3 px-md-2 mb-2 mb-md-0">
        <select class="form-control form-control-sm bg-dark text-light border-secondary" v-model="serverFilter">
          <option value="">Todos los servidores</option>
          <option v-for="srv in servers" :key="srv" :value="srv">{{ srv }}</option>
        </select>
      </div>
      <div class="col-md-3 px-md-2 mb-2 mb-md-0">
        <select class="form-control form-control-sm bg-dark text-light border-secondary" v-model="stateFilter">
          <option value="all">Todos los estados</option>
          <option value="connected">Conectados</option>
          <option value="botting">Botting activo</option>
          <option value="dead">Muertos</option>
        </select>
      </div>
      <div class="col-md-2 pl-md-2">
        <button class="btn btn-sm btn-outline-light btn-block" @click="resetFilters">Limpiar</button>
      </div>
    </div>

    <div v-if="errorMsg" class="alert alert-danger">{{ errorMsg }}</div>

    <div class="table-wrap">
      <table class="table table-bordered table-hover">
        <thead>
          <tr>
            <th v-if="visibleCols._index" @click="sortBy('_index')">#</th>
            <th v-if="visibleCols.name" @click="sortBy('name')">Name</th>
            <th v-if="visibleCols.server" @click="sortBy('server')">Server</th>
            <th v-if="visibleCols.level" @click="sortBy('level')">Lvl</th>
            <th v-if="visibleCols.guild" @click="sortBy('guild')">Guild</th>
            <th v-if="visibleCols.job_name" @click="sortBy('job_name')">Job</th>
            <th v-if="visibleCols.job_level" @click="sortBy('job_level')">Job Lvl</th>
            <th v-if="visibleCols.connected" @click="sortBy('connected')">Conn</th>
