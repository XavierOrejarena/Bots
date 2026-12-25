<?php
// Si se solicita ?json=1, devuelve el JSON limpio directamente (útil para auto-refresco)
$jsonPath = __DIR__ . '/lenovo.json';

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

$initialRows = [];
$serverError = '';

if (!is_readable($jsonPath)) {
    $serverError = 'No se encontró o no se puede leer sro.json en ' . $jsonPath;
} else {
    $raw = file_get_contents($jsonPath);
    $clean = preg_replace('/\.#INF\b/', '0', $raw);
    $decoded = json_decode($clean, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        $serverError = 'Error al parsear sro.json: ' . json_last_error_msg();
    } else {
        $idx = 0;
        foreach ($decoded as $key => $p) {
            if (!is_array($p)) {
                continue;
            }
            $exp = isset($p['exp']) ? (float)$p['exp'] : 0.0;
            $expLevel = isset($p['exp_level']) ? (float)$p['exp_level'] : 0.0;
            $expPct = $expLevel > 0 ? ($exp / $expLevel) * 100.0 : 0.0;

            $row = $p;
            $row['_key'] = (string)$key;
            $row['_index'] = $idx++;
            $row['_raw'] = $p;
            $row['expPct'] = $expPct;
            $initialRows[] = $row;
        }
    }
}

$initialJson = json_encode($initialRows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$fileMtime = is_file($jsonPath) ? date('H:i:s', filemtime($jsonPath)) : '—';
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
            <th v-if="visibleCols.botting" @click="sortBy('botting')">Bot</th>
            <th v-if="visibleCols.dead" @click="sortBy('dead')">Dead</th>
            <th v-if="visibleCols.death_count" @click="sortBy('death_count')">Deaths</th>
            <th v-if="visibleCols.hp" @click="sortBy('hp')">HP</th>
            <th v-if="visibleCols.mp" @click="sortBy('mp')">MP</th>
            <th v-if="visibleCols.gold" @click="sortBy('gold')">Gold</th>
            <th v-if="visibleCols.gold_per_loop" @click="sortBy('gold_per_loop')">Gold/Loop</th>
            <th v-if="visibleCols.expPct" @click="sortBy('expPct')">EXP %</th>
            <th v-if="visibleCols.exp" @click="sortBy('exp')">EXP</th>
            <th v-if="visibleCols.exp_level" @click="sortBy('exp_level')">EXP Lvl</th>
            <th v-if="visibleCols.exp_gained" @click="sortBy('exp_gained')">EXP Gain</th>
            <th v-if="visibleCols.exp_hour" @click="sortBy('exp_hour')">EXP/h</th>
            <th v-if="visibleCols.exp_minute" @click="sortBy('exp_minute')">EXP/m</th>
            <th v-if="visibleCols.time_to_level" @click="sortBy('time_to_level')">TTL (h)</th>
            <th v-if="visibleCols.sp" @click="sortBy('sp')">SP</th>
            <th v-if="visibleCols.sp_gained" @click="sortBy('sp_gained')">SP Gain</th>
            <th v-if="visibleCols.sp_hour" @click="sortBy('sp_hour')">SP/h</th>
            <th v-if="visibleCols.sp_minute" @click="sortBy('sp_minute')">SP/m</th>
            <th v-if="visibleCols.kill_count" @click="sortBy('kill_count')">Kills</th>
            <th v-if="visibleCols.drops" @click="sortBy('drops')">Drops</th>
            <th v-if="visibleCols.rare_drops" @click="sortBy('rare_drops')">Rare</th>
            <th v-if="visibleCols.zone_name" @click="sortBy('zone_name')">Zone</th>
            <th v-if="visibleCols.x" @click="sortBy('x')">X</th>
            <th v-if="visibleCols.y" @click="sortBy('y')">Y</th>
            <th v-if="visibleCols.tracing" @click="sortBy('tracing')">Trace</th>
            <th v-if="visibleCols.traffic_counter" @click="sortBy('traffic_counter')">Traffic</th>
            <th v-if="visibleCols.premium" @click="sortBy('premium')">Premium</th>
            <th v-if="visibleCols.model" @click="sortBy('model')">Model</th>
            <th v-if="visibleCols.version" @click="sortBy('version')">Ver</th>
            <th v-if="visibleCols._raw">Raw</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in filteredRows" :key="p._key" :class="rowClass(p)">
            <td v-if="visibleCols._index">{{ p._index + 1 }}</td>
            <td v-if="visibleCols.name"><strong>{{ p.name }}</strong><br><small class="text-muted">{{ p._key }}</small></td>
            <td v-if="visibleCols.server">{{ p.server }}</td>
            <td v-if="visibleCols.level">{{ p.level }}</td>
            <td v-if="visibleCols.guild">{{ p.guild || '—' }}</td>
            <td v-if="visibleCols.job_name">{{ p.job_name || '—' }}</td>
            <td v-if="visibleCols.job_level">{{ p.job_level }}</td>
            <td v-if="visibleCols.connected"><span class="badge" :class="p.connected ? 'badge-success' : 'badge-warning'">{{ p.connected ? 'ON' : 'OFF' }}</span></td>
            <td v-if="visibleCols.botting"><span class="badge" :class="p.botting ? 'badge-info' : 'badge-secondary'">{{ p.botting ? 'YES' : 'NO' }}</span></td>
            <td v-if="visibleCols.dead"><span class="badge" :class="p.dead ? 'badge-danger' : 'badge-dark'">{{ p.dead ? 'DEAD' : 'OK' }}</span></td>
            <td v-if="visibleCols.death_count">{{ p.death_count }}</td>
            <td v-if="visibleCols.hp">
              <div class="bar-bg"><div class="bar-fill" :style="{ width: pct(p.hp, p.hp_max) + '%' }"></div></div>
              {{ fmtInt(p.hp) }}/{{ fmtInt(p.hp_max) }}
            </td>
            <td v-if="visibleCols.mp">
              <div class="bar-bg"><div class="bar-fill bar-mp" :style="{ width: pct(p.mp, p.mp_max) + '%' }"></div></div>
              {{ fmtInt(p.mp) }}/{{ fmtInt(p.mp_max) }}
            </td>
            <td v-if="visibleCols.gold">{{ fmtInt(p.gold) }}</td>
            <td v-if="visibleCols.gold_per_loop" :class="p.gold_per_loop < 0 ? 'text-danger' : 'text-success'">{{ fmtInt(p.gold_per_loop) }}</td>
            <td v-if="visibleCols.expPct">{{ Number(p.expPct || 0).toFixed(2) }}%</td>
            <td v-if="visibleCols.exp">{{ fmtInt(p.exp) }}</td>
            <td v-if="visibleCols.exp_level">{{ fmtInt(p.exp_level) }}</td>
            <td v-if="visibleCols.exp_gained">{{ fmtNum(p.exp_gained, 4) }}</td>
            <td v-if="visibleCols.exp_hour">{{ fmtNum(p.exp_hour, 4) }}</td>
            <td v-if="visibleCols.exp_minute">{{ fmtNum(p.exp_minute, 4) }}</td>
            <td v-if="visibleCols.time_to_level">{{ fmtNum(p.time_to_level, 2) }}</td>
            <td v-if="visibleCols.sp">{{ fmtInt(p.sp) }}</td>
            <td v-if="visibleCols.sp_gained">{{ fmtInt(p.sp_gained) }}</td>
            <td v-if="visibleCols.sp_hour" :class="p.sp_hour < 0 ? 'text-danger' : 'text-success'">{{ fmtNum(p.sp_hour, 2) }}</td>
            <td v-if="visibleCols.sp_minute">{{ fmtNum(p.sp_minute, 2) }}</td>
            <td v-if="visibleCols.kill_count">{{ fmtInt(p.kill_count) }}</td>
            <td v-if="visibleCols.drops">{{ fmtInt(p.drops) }}</td>
            <td v-if="visibleCols.rare_drops">{{ fmtInt(p.rare_drops) }}</td>
            <td v-if="visibleCols.zone_name">{{ (p.zone_name || '').trim() }}</td>
            <td v-if="visibleCols.x">{{ fmtNum(p.x, 1) }}</td>
            <td v-if="visibleCols.y">{{ fmtNum(p.y, 1) }}</td>
            <td v-if="visibleCols.tracing">{{ p.tracing ? 'SI' : 'NO' }}</td>
            <td v-if="visibleCols.traffic_counter">{{ p.traffic_counter }}</td>
            <td v-if="visibleCols.premium">{{ p.premium || '—' }}</td>
            <td v-if="visibleCols.model">{{ p.model }}</td>
            <td v-if="visibleCols.version">{{ p.version }}</td>
            <td v-if="visibleCols._raw"><button class="btn btn-xs btn-outline-info py-0 px-2" @click="selectedPlayer = p">JSON</button></td>
          </tr>
          <tr v-if="!filteredRows.length">
            <td :colspan="Math.max(visibleColumnsCount, 1)" class="text-center text-muted py-4">Sin registros que coincidan con el filtro.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="selectedPlayer" class="modal-backdrop-custom" @click.self="selectedPlayer = null">
      <div class="modal-card">
        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom border-secondary">
          <strong>{{ selectedPlayer.name }} ({{ selectedPlayer._key }})</strong>
          <button class="btn btn-sm btn-outline-light" @click="selectedPlayer = null">Cerrar</button>
        </div>
        <div class="modal-body-scroll">
          <pre>{{ JSON.stringify(selectedPlayer._raw, null, 2) }}</pre>
        </div>
      </div>
    </div>
  </div>

  <script>
    const STORAGE_KEYS = {
      columns: 'sro_visible_cols_v1',
      autoRefresh: 'sro_auto_refresh_v1'
    };

    const COLUMNS_DEF = [
      { key: '_index', label: '#' },
      { key: 'name', label: 'Name' },
      { key: 'server', label: 'Server' },
      { key: 'level', label: 'Lvl' },
      { key: 'guild', label: 'Guild' },
      { key: 'job_name', label: 'Job' },
      { key: 'job_level', label: 'Job Lvl' },
      { key: 'connected', label: 'Conn' },
      { key: 'botting', label: 'Bot' },
      { key: 'dead', label: 'Dead' },
      { key: 'death_count', label: 'Deaths' },
      { key: 'hp', label: 'HP' },
      { key: 'mp', label: 'MP' },
      { key: 'gold', label: 'Gold' },
      { key: 'gold_per_loop', label: 'Gold/Loop' },
      { key: 'expPct', label: 'EXP %' },
      { key: 'exp', label: 'EXP' },
      { key: 'exp_level', label: 'EXP Lvl' },
      { key: 'exp_gained', label: 'EXP Gain' },
      { key: 'exp_hour', label: 'EXP/h' },
      { key: 'exp_minute', label: 'EXP/m' },
      { key: 'time_to_level', label: 'TTL (h)' },
      { key: 'sp', label: 'SP' },
      { key: 'sp_gained', label: 'SP Gain' },
      { key: 'sp_hour', label: 'SP/h' },
      { key: 'sp_minute', label: 'SP/m' },
      { key: 'kill_count', label: 'Kills' },
      { key: 'drops', label: 'Drops' },
      { key: 'rare_drops', label: 'Rare' },
      { key: 'zone_name', label: 'Zone' },
      { key: 'x', label: 'X' },
      { key: 'y', label: 'Y' },
      { key: 'tracing', label: 'Trace' },
      { key: 'traffic_counter', label: 'Traffic' },
      { key: 'premium', label: 'Premium' },
      { key: 'model', label: 'Model' },
      { key: 'version', label: 'Ver' },
      { key: '_raw', label: 'Raw' }
    ];

    function buildDefaultCols(state = true) {
      const obj = {};
      COLUMNS_DEF.forEach(c => { obj[c.key] = state; });
      return obj;
    }

    function loadSavedCols() {
      const defaults = buildDefaultCols(true);
      try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEYS.columns) || 'null');
        if (saved && typeof saved === 'object') {
          Object.keys(defaults).forEach(k => {
            if (typeof saved[k] === 'boolean') defaults[k] = saved[k];
          });
        }
      } catch (e) {}
      return defaults;
    }

    function loadSavedAutoRefresh() {
      try {
        const saved = localStorage.getItem(STORAGE_KEYS.autoRefresh);
        if (saved === 'true') return true;
        if (saved === 'false') return false;
      } catch (e) {}
      return true;
    }

    new Vue({
      el: '#app',
      data: {
        rows: <?php echo $initialJson ?: '[]'; ?>,
        columns: COLUMNS_DEF,
        visibleCols: loadSavedCols(),
        showColumnPicker: false,
        search: '',
        serverFilter: '',
        stateFilter: 'all',
        sortKey: '_index',
        sortAsc: true,
        autoRefresh: loadSavedAutoRefresh(),
        timerId: null,
        loading: false,
        errorMsg: <?php echo json_encode($serverError, JSON_UNESCAPED_UNICODE); ?>,
        lastUpdated: <?php echo json_encode($fileMtime, JSON_UNESCAPED_UNICODE); ?>,
        selectedPlayer: null
      },
      watch: {
        visibleCols: {
          deep: true,
          handler(val) {
            try {
              localStorage.setItem(STORAGE_KEYS.columns, JSON.stringify(val));
            } catch (e) {}
          }
        },
        autoRefresh(val) {
          try {
            localStorage.setItem(STORAGE_KEYS.autoRefresh, String(Boolean(val)));
          } catch (e) {}
        }
      },
      computed: {
        visibleColumnsCount() {
          return this.columns.filter(c => this.visibleCols[c.key]).length;
        },
        servers() {
          return [...new Set(this.rows.map(r => r.server).filter(Boolean))].sort();
        },
        connectedCount() {
          return this.rows.filter(r => r.connected).length;
        },
        bottingCount() {
          return this.rows.filter(r => r.botting).length;
        },
        filteredRows() {
          const q = this.search.trim().toLowerCase();
          let list = this.rows.filter(r => {
            if (this.serverFilter && r.server !== this.serverFilter) return false;
            if (this.stateFilter === 'connected' && !r.connected) return false;
            if (this.stateFilter === 'botting' && !r.botting) return false;
            if (this.stateFilter === 'dead' && !r.dead) return false;
            if (!q) return true;
            return [r.name, r.guild, r.zone_name, r._key, r.server, r.job_name]
              .some(v => String(v || '').toLowerCase().includes(q));
          });

          const key = this.sortKey;
          const dir = this.sortAsc ? 1 : -1;
          return list.sort((a, b) => {
            const va = a[key], vb = b[key];
            if (typeof va === 'number' && typeof vb === 'number') return (va - vb) * dir;
            return String(va || '').localeCompare(String(vb || '')) * dir;
          });
        }
      },
      mounted() {
        this.timerId = setInterval(() => {
          if (this.autoRefresh) this.fetchStats();
        }, 10000);
      },
      beforeDestroy() {
        if (this.timerId) clearInterval(this.timerId);
      },
      methods: {
        setAllColumns(state) {
          this.columns.forEach(c => {
            this.$set(this.visibleCols, c.key, state);
          });
        },
        setBasicColumns() {
          const basic = new Set(['_index', 'name', 'server', 'level', 'connected', 'botting', 'dead', 'death_count', 'hp', 'mp', 'gold', 'expPct', 'exp_hour', 'sp', 'zone_name', '_raw']);
          this.columns.forEach(c => {
            this.$set(this.visibleCols, c.key, basic.has(c.key));
          });
        },
        fetchStats() {
          this.loading = true;
          this.errorMsg = '';
          axios.get('./Silkroad.php', {
            params: { json: 1, _: Date.now() },
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
          })
            .then(res => {
              const rawObj = typeof res.data === 'string'
                ? JSON.parse(res.data.replace(/\.#INF/g, '0'))
                : res.data;

              if (!rawObj || typeof rawObj !== 'object' || rawObj.error) {
                this.errorMsg = (rawObj && rawObj.error) || 'Respuesta vacía o inválida al actualizar.';
                return;
              }

              const entries = Object.entries(rawObj);
              if (!entries.length) {
                this.errorMsg = 'El JSON llegó vacío (0 personajes); se conservó la tabla anterior.';
                return;
              }

              this.rows = entries.map(([key, p], idx) => {
                const exp = Number(p.exp) || 0;
                const expLevel = Number(p.exp_level) || 0;
                const expPct = expLevel > 0 ? (exp / expLevel) * 100 : 0;
                return {
                  ...p,
                  _key: key,
                  _index: idx,
                  _raw: p,
                  expPct
                };
              });
              this.lastUpdated = new Date().toLocaleTimeString();
            })
            .catch(err => {
              const status = err.response ? ` (HTTP ${err.response.status})` : '';
              this.errorMsg = `No se pudo actualizar${status}: ${err.message}`;
            })
            .finally(() => {
              this.loading = false;
            });
        },
        sortBy(key) {
          if (this.sortKey === key) {
            this.sortAsc = !this.sortAsc;
          } else {
            this.sortKey = key;
            this.sortAsc = key === '_index' || key === 'name';
          }
        },
        resetFilters() {
          this.search = '';
          this.serverFilter = '';
          this.stateFilter = 'all';
        },
        rowClass(p) {
          if (p.dead) return 'row-dead';
          return p.connected ? 'row-connected' : 'row-disconnected';
        },
        pct(val, max) {
          if (!max || max <= 0) return 0;
          return Math.max(0, Math.min(100, (Number(val) / Number(max)) * 100));
        },
        fmtInt(v) {
          const n = Number(v);
          return Number.isFinite(n) ? n.toLocaleString('en-US', { maximumFractionDigits: 0 }) : '—';
        },
        fmtNum(v, decimals = 2) {
          const n = Number(v);
          if (!Number.isFinite(n)) return '—';
          if (n !== 0 && Math.abs(n) < 1e-4) return n.toExponential(2);
          return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: decimals });
        }
      }
    });
  </script>
</body>
</html>
