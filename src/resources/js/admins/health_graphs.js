// resources/js/admin/health_graphs.js
// Usage in Blade:
// <div x-data="HealthGraphs({ seriesUrl: '{{ route('admin.health.graphs.series') }}', initialChecks: @js($checks), defaultRange: @js($defaultRange) })" x-init="init()"></div>

import '../tenants/app'; // your global boot (Axios, Swal, Alpine, Apex on window)
// resources/js/admin/health_graphs.js
// Usage:
// <div x-data="HealthGraphs({ seriesUrl: '...', initialChecks: ..., defaultRange: ... })" x-init="init()"></div>

// IMPORTANT: do NOT import tenants/app on admin if you want no axios
// import '../tenants/app';  // <-- remove or replace with admin bootstrap

export default function HealthGraphs({ seriesUrl, initialChecks = [], defaultRange = '24h' } = {}) {
  const Apex = window.ApexCharts || window.Apex || null;

  // Small helper to call API using authFetch (Bearer cookie)
  async function getJson(url) {
    const fetcher = window.authFetch || window.fetch.bind(window);
    const res = await fetcher(url, {
      method: 'GET',
      headers: {
        Accept: 'application/json',
      },
    });

    if (!res.ok) {
      const text = await res.text().catch(() => '');
      throw new Error(`HTTP ${res.status}: ${text || res.statusText}`);
    }
    return res.json();
  }

  return {
    loading: false,
    range: defaultRange,
    checks: Array.isArray(initialChecks) ? initialChecks : [],
    selected: new Set(Array.isArray(initialChecks) ? initialChecks : []),

    datasets: [],
    since: null,
    now: null,
    sinceHuman: null,
    nowHuman: null,
    totalPoints: 0,
    recentLimit: 8,

    statusChart: null,
    latencyChart: null,

    _tick: null,
    _onResize: null,

    init() {
      if (!Apex) console.warn('[HealthGraphs] ApexCharts not found on window.');
      if (!this.selected.size && this.checks.length) {
        this.checks.forEach((c) => this.selected.add(c));
      }

      // refresh every 30s
      this._tick = setInterval(() => this.refresh(), 30000);
      this.refresh();

      this._onResize = () => {
        try {
          this.statusChart?.resize();
        } catch (_) {}
        try {
          this.latencyChart?.resize();
        } catch (_) {}
      };
      window.addEventListener('resize', this._onResize, { passive: true });
    },

    destroy() {
      if (this._tick) clearInterval(this._tick);
      if (this._onResize) window.removeEventListener('resize', this._onResize);

      try {
        this.statusChart?.destroy();
      } catch (_) {}
      try {
        this.latencyChart?.destroy();
      } catch (_) {}
      this.statusChart = null;
      this.latencyChart = null;
    },

    async refresh() {
      if (!seriesUrl) return;
      this.loading = true;
      try {
        const params = new URLSearchParams();
        params.set('range', this.range);
        if (this.selected.size) [...this.selected].forEach((c) => params.append('checks[]', c));

        const url = `${seriesUrl}?${params.toString()}`;
        const json = await getJson(url);

        this.datasets = json?.datasets || [];
        this.since = json?.since || null;
        this.now = json?.now || null;
        this.sinceHuman = this.since ? new Date(this.since).toLocaleString() : null;
        this.nowHuman = this.now ? new Date(this.now).toLocaleString() : null;

        this.totalPoints = this.datasets.reduce((sum, ds) => sum + (ds.points?.length || 0), 0);
        this.renderCharts();
      } catch (e) {
        console.error('[HealthGraphs] refresh failed', e);
      } finally {
        this.loading = false;
      }
    },

    toggleCheck(name, ev) {
      if (ev?.target?.checked) this.selected.add(name);
      else this.selected.delete(name);
      this.refresh();
    },
    selectAll() {
      this.selected = new Set(this.checks);
      this.refresh();
    },
    clearAll() {
      this.selected = new Set();
      this.refresh();
    },

    get recentRows() {
      const rows = [];
      for (const ds of this.datasets) {
        const pts = (ds.points || []).slice(-this.recentLimit);
        for (const p of pts) {
          rows.push({
            key: `${ds.name}-${p.t}`,
            name: ds.name,
            t: p.t,
            t_human: p.t ? new Date(p.t).toLocaleString() : '-',
            label: (p.label || '').toUpperCase(),
            summary: p.summary || '',
            elapsed_ms: Number.isFinite(p.elapsed_ms) ? Math.round(p.elapsed_ms) : null,
          });
        }
      }
      rows.sort((a, b) => new Date(b.t) - new Date(a.t));
      return rows.slice(0, this.recentLimit * (this.datasets.length || 1));
    },

    overallLabel() {
      let failed = false,
        warn = false,
        ok = false;
      for (const ds of this.datasets) {
        const last = (ds.points || []).slice(-1)[0];
        const lbl = (last?.label || '').toLowerCase();
        if (lbl === 'failed' || lbl === 'crashed') failed = true;
        else if (lbl === 'warning') warn = true;
        else if (lbl === 'ok') ok = true;
      }
      if (failed) return 'FAILED';
      if (warn) return 'WARNING';
      if (ok) return 'OK';
      return 'UNKNOWN';
    },

    overallColorClass() {
      return {
        'bg-red-500': this.overallLabel() === 'FAILED',
        'bg-yellow-500': this.overallLabel() === 'WARNING',
        'bg-green-500': this.overallLabel() === 'OK',
        'bg-gray-300': this.overallLabel() === 'UNKNOWN',
      };
    },

    statusPill(label) {
      const l = (label || '').toLowerCase();
      return {
        'border-green-200 bg-green-50 text-green-700': l === 'ok',
        'border-yellow-200 bg-yellow-50 text-yellow-700': l === 'warning',
        'border-red-200 bg-red-50 text-red-700': l === 'failed' || l === 'crashed',
        'border-gray-200 bg-gray-50 text-gray-600': !['ok', 'warning', 'failed', 'crashed'].includes(l),
      };
    },

    statusDot(label) {
      const l = (label || '').toLowerCase();
      return {
        'bg-green-500': l === 'ok',
        'bg-yellow-500': l === 'warning',
        'bg-red-500': l === 'failed' || l === 'crashed',
        'bg-gray-300': !['ok', 'warning', 'failed', 'crashed'].includes(l),
      };
    },

    renderCharts() {
      const allPoints = this.datasets.flatMap((ds) => ds.points || []);
      const x = [...new Set(allPoints.map((p) => p.t))].sort((a, b) => new Date(a) - new Date(b));

      const statusSeries = this.datasets.map((ds) => {
        const map = new Map((ds.points || []).map((p) => [p.t, p.status ?? null]));
        return { name: ds.name, data: x.map((t) => (map.has(t) ? map.get(t) : null)) };
      });

      const latencySeries = this.datasets
        .map((ds) => {
          const map = new Map(
            (ds.points || []).map((p) => [p.t, Number.isFinite(p.elapsed_ms) ? Math.round(p.elapsed_ms) : null]),
          );
          const vals = x.map((t) => (map.has(t) ? map.get(t) : null));
          if (vals.every((v) => v === null)) return null;
          return { name: ds.name, data: vals };
        })
        .filter(Boolean);

      this.mountStatusChart(x, statusSeries);
      this.mountLatencyChart(x, latencySeries);
    },

    mountStatusChart(x, series) {
      if (!this.$refs?.statusChart || !Apex) return;
      const opts = {
        chart: { type: 'line', height: '100%', animations: { enabled: true } },
        stroke: { curve: 'straight', width: 2 },
        markers: { size: 2 },
        dataLabels: { enabled: false },
        xaxis: { categories: x, type: 'datetime', labels: { rotate: -15 } },
        yaxis: {
          min: -1.2,
          max: 1.2,
          tickAmount: 4,
          labels: { formatter: (v) => (v >= 0.5 ? 'OK' : v <= -0.5 ? 'FAILED' : 'WARN') },
        },
        tooltip: { shared: true, x: { formatter: (val) => new Date(val).toLocaleString() } },
        series,
        noData: { text: 'No data' },
        legend: { show: true },
      };

      if (this.statusChart) this.statusChart.updateOptions(opts, true, true);
      else {
        this.statusChart = new Apex(this.$refs.statusChart, opts);
        this.statusChart.render();
      }
    },

    mountLatencyChart(x, series) {
      if (!this.$refs?.latencyChart || !Apex) return;
      const opts = {
        chart: { type: 'line', height: '100%', animations: { enabled: true } },
        stroke: { curve: 'smooth', width: 2 },
        markers: { size: 2 },
        dataLabels: { enabled: false },
        xaxis: { categories: x, type: 'datetime', labels: { rotate: -15 } },
        yaxis: { labels: { formatter: (v) => `${Math.round(v)}` } },
        tooltip: {
          shared: true,
          x: { formatter: (val) => new Date(val).toLocaleString() },
          y: { formatter: (v) => `${Math.round(v)} ms` },
        },
        series,
        noData: { text: 'No latency data for selected checks' },
        legend: { show: true },
      };

      if (this.latencyChart) this.latencyChart.updateOptions(opts, true, true);
      else {
        this.latencyChart = new Apex(this.$refs.latencyChart, opts);
        this.latencyChart.render();
      }
    },
  };
}

window.HealthGraphs = HealthGraphs;
