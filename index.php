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
        return; // NO borra this.rows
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
}
