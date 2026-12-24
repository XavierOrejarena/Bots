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
        <button class="btn btn-sm btn-primary" @click="fetchStats" :disabled="loading">
          {{ loading ? 'Cargando...' : 'Actualizar ahora' }}
        </button>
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
            <th @click="sortBy('_index')">#</th>
            <th @click="sortBy('name')">Name</th>
            <th @click="sortBy('server')">Server</th>
            <th @click="sortBy('level')">Lvl</th>
            <th @click="sortBy('guild')">Guild</th>
            <th @click="sortBy('job_name')">Job</th>
            <th @click="sortBy('job_level')">Job Lvl</th>
            <th @click="sortBy('connected')">Conn</th>
            <th @click="sortBy('botting')">Bot</th>
            <th @click="sortBy('dead')">Dead</th>
            <th @click="sortBy('death_count')">Deaths</th>
            <th @click="sortBy('hp')">HP</th>
            <th @click="sortBy('mp')">MP</th>
            <th @click="sortBy('gold')">Gold</th>
            <th @click="sortBy('gold_per_loop')">Gold/Loop</th>
            <th @click="sortBy('expPct')">EXP %</th>
            <th @click="sortBy('exp')">EXP</th>
            <th @click="sortBy('exp_level')">EXP Lvl</th>
            <th @click="sortBy('exp_gained')">EXP Gain</th>
            <th @click="sortBy('exp_hour')">EXP/h</th>
            <th @click="sortBy('exp_minute')">EXP/m</th>
            <th @click="sortBy('time_to_level')">TTL (h)</th>
            <th @click="sortBy('sp')">SP</th>
            <th @click="sortBy('sp_gained')">SP Gain</th>
            <th @click="sortBy('sp_hour')">SP/h</th>
            <th @click="sortBy('sp_minute')">SP/m</th>
            <th @click="sortBy('kill_count')">Kills</th>
            <th @click="sortBy('drops')">Drops</th>
            <th @click="sortBy('rare_drops')">Rare</th>
            <th @click="sortBy('zone_name')">Zone</th>
            <th @click="sortBy('x')">X</th>
            <th @click="sortBy('y')">Y</th>
            <th @click="sortBy('tracing')">Trace</th>
            <th @click="sortBy('traffic_counter')">Traffic</th>
            <th @click="sortBy('premium')">Premium</th>
            <th @click="sortBy('model')">Model</th>
            <th @click="sortBy('version')">Ver</th>
            <th>Raw</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in filteredRows" :key="p._key" :class="rowClass(p)">
            <td>{{ p._index + 1 }}</td>
            <td><strong>{{ p.name }}</strong><br><small class="text-muted">{{ p._key }}</small></td>
            <td>{{ p.server }}</td>
            <td>{{ p.level }}</td>
            <td>{{ p.guild || '—' }}</td>
            <td>{{ p.job_name || '—' }}</td>
            <td>{{ p.job_level }}</td>
            <td><span class="badge" :class="p.connected ? 'badge-success' : 'badge-warning'">{{ p.connected ? 'ON' : 'OFF' }}</span></td>
            <td><span class="badge" :class="p.botting ? 'badge-info' : 'badge-secondary'">{{ p.botting ? 'YES' : 'NO' }}</span></td>
            <td><span class="badge" :class="p.dead ? 'badge-danger' : 'badge-dark'">{{ p.dead ? 'DEAD' : 'OK' }}</span></td>
            <td>{{ p.death_count }}</td>
            <td>
              <div class="bar-bg"><div class="bar-fill" :style="{ width: pct(p.hp, p.hp_max) + '%' }"></div></div>
              {{ fmtInt(p.hp) }}/{{ fmtInt(p.hp_max) }}
            </td>
            <td>
              <div class="bar-bg"><div class="bar-fill bar-mp" :style="{ width: pct(p.mp, p.mp_max) + '%' }"></div></div>
              {{ fmtInt(p.mp) }}/{{ fmtInt(p.mp_max) }}
            </td>
            <td>{{ fmtInt(p.gold) }}</td>
            <td :class="p.gold_per_loop < 0 ? 'text-danger' : 'text-success'">{{ fmtInt(p.gold_per_loop) }}</td>
            <td>{{ Number(p.expPct || 0).toFixed(2) }}%</td>
            <td>{{ fmtInt(p.exp) }}</td>
            <td>{{ fmtInt(p.exp_level) }}</td>
            <td>{{ fmtNum(p.exp_gained, 4) }}</td>
            <td>{{ fmtNum(p.exp_hour, 4) }}</td>
            <td>{{ fmtNum(p.exp_minute, 4) }}</td>
            <td>{{ fmtNum(p.time_to_level, 2) }}</td>
            <td>{{ fmtInt(p.sp) }}</td>
            <td>{{ fmtInt(p.sp_gained) }}</td>
            <td :class="p.sp_hour < 0 ? 'text-danger' : 'text-success'">{{ fmtNum(p.sp_hour, 2) }}</td>
            <td>{{ fmtNum(p.sp_minute, 2) }}</td>
            <td>{{ fmtInt(p.kill_count) }}</td>
            <td>{{ fmtInt(p.drops) }}</td>
            <td>{{ fmtInt(p.rare_drops) }}</td>
            <td>{{ (p.zone_name || '').trim() }}</td>
            <td>{{ fmtNum(p.x, 1) }}</td>
            <td>{{ fmtNum(p.y, 1) }}</td>
            <td>{{ p.tracing ? 'SI' : 'NO' }}</td>
            <td>{{ p.traffic_counter }}</td>
            <td>{{ p.premium || '—' }}</td>
            <td>{{ p.model }}</td>
            <td>{{ p.version }}</td>
            <td><button class="btn btn-xs btn-outline-info py-0 px-2" @click="selectedPlayer = p">JSON</button></td>
          </tr>
          <tr v-if="!filteredRows.length">
            <td colspan="38" class="text-center text-muted py-4">Sin registros que coincidan con el filtro.</td>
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
    new Vue({
      el: '#app',
      data: {
        rows: <?php echo $initialJson ?: '[]'; ?>,
        search: '',
        serverFilter: '',
        stateFilter: 'all',
        sortKey: '_index',
        sortAsc: true,
        autoRefresh: true,
        timerId: null,
        loading: false,
        errorMsg: <?php echo json_encode($serverError, JSON_UNESCAPED_UNICODE); ?>,
        lastUpdated: <?php echo json_encode($fileMtime, JSON_UNESCAPED_UNICODE); ?>,
        selectedPlayer: null
      },
      computed: {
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
        fetchStats() {
          this.loading = true;
          this.errorMsg = '';
          axios.get('./Silkroad.php', { params: { json: 1, t: Date.now() } })
            .then(res => {
              const rawObj = res.data || {};
              this.rows = Object.entries(rawObj).map(([key, p], idx) => {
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
              this.errorMsg = 'No se pudo actualizar desde Silkroad.php: ' + err.message;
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
