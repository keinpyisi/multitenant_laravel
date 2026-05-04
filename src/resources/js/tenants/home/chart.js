import '../bootstrap';

export function init() {
  // Optional future use
}

// ---- Color palette (20 colors) ----
const colorPalette = [
  'rgb(31,119,180)', // 1: 青
  'rgb(255,127,14)', // 2: オレンジ
  'rgb(44,160,44)', // 3: 緑
  'rgb(214,39,40)', // 4: 赤
  'rgb(148,103,189)', // 5: 紫
  'rgb(140,86,75)', // 6: 茶
  'rgb(227,119,194)', // 7: ピンク
  'rgb(127,127,127)', // 8: グレー
  'rgb(188,189,34)', // 9: 黄緑
  'rgb(23,190,207)', // 10: シアン
  'rgb(174,199,232)', // 11: ライトブルー
  'rgb(255,187,120)', // 12: ライトオレンジ
  'rgb(152,223,138)', // 13: ライトグリーン
  'rgb(255,152,150)', // 14: ライトレッド
  'rgb(197,176,213)', // 15: ラベンダー
  'rgb(196,156,148)', // 16: ベージュ
  'rgb(247,182,210)', // 17: ライトピンク
  'rgb(199,199,199)', // 18: ライトグレー
  'rgb(219,219,141)', // 19: ライトイエロー
  'rgb(158,218,229)', // 20: ライトシアン
];

/**
 * Assign colors based on data size ranking.
 * Biggest value gets color 1, smallest gets highest rank.
 * If more than 20 items, cycles back to color 1.
 * @param {number[]} values - Array of numeric values to rank
 * @returns {string[]} Array of rgb colors
 */
function getColorsByRank(values) {
  if (!Array.isArray(values) || values.length === 0) {
    return [];
  }

  // Create array of [index, value] and sort by value descending
  const indexed = values.map((v, i) => [i, Number(v) || 0]);
  const sorted = [...indexed].sort((a, b) => b[1] - a[1]);

  // Map original index to rank (biggest=1, smallest=highest)
  const rankMap = {};
  sorted.forEach((pair, rank) => {
    rankMap[pair[0]] = (rank % 20) + 1; // 1-20, cycle back to 1 after 20
  });

  // Assign colors based on rank
  return values.map((v, i) => {
    const rank = rankMap[i];
    return colorPalette[rank - 1]; // rank 1 -> index 0
  });
}

/**
 * Alpine component for ApexChart chart
 * @param {string} key - Metric key (e.g., 'order_volume')
 * @param {string} defaultInterval - Default interval ('daily', 'weekly', 'monthly')
 * @param {string} chartType - ApexChart type ('line', 'bar', 'pie', 'donut')
 */
export default function chartComponent(key, defaultInterval = 'monthly', chartType = 'line') {
  return {
    key,
    interval: defaultInterval,
    chart: null,
    type: chartType,
    data: [],
    series: null,
    heatmapY: [],
    _pieAllZero: false,
    labels: [],
    loading: false,
    colors: [],
    lastUpdatedAt: null,
    error: '', // empty string is fine; use !!error in conditions

    /** Until first fetch, hide “empty data” and show deferred placeholder in the view */
    deferred: true,
    _lazyBooted: false,
    _io: null,
    _refreshTimer: null,

    init() {
      if (typeof IntersectionObserver === 'undefined') {
        this.fetchData();
        return;
      }

      this.$nextTick(() => {
        const el = this.$el;
        if (!el) {
          this.fetchData();
          return;
        }

        this._io = new IntersectionObserver(
          (entries) => {
            if (!entries.some((e) => e.isIntersecting)) {
              return;
            }
            try {
              this._io?.disconnect();
            } catch (_) { }
            this._io = null;
            this.fetchData();
          },
          {
            root: null,
            rootMargin: '160px 0px 320px 0px',
            threshold: 0.01,
          },
        );
        this._io.observe(el);
      });
    },

    _startRefreshInterval() {
      if (this._refreshTimer != null) {
        return;
      }
      this._refreshTimer = setInterval(
        () => {
          this.fetchData();
        },
        10 * 60 * 1000,
      );
    },

    destroy() {
      try {
        this._io?.disconnect();
      } catch (_) { }
      this._io = null;
      if (this._refreshTimer != null) {
        clearInterval(this._refreshTimer);
        this._refreshTimer = null;
      }
      if (this.chart) {
        try {
          if (typeof this.chart.destroy === 'function') {
            this.chart.destroy();
          }
        } catch (e) {
          console.warn(`Chart destruction failed for ${this.key}:`, e);
        }
        this.chart = null;
        const container = document.getElementById('chart_' + this.key);
        if (container) {
          container.innerHTML = '';
        }
      }
    },

    async changeInterval(newInterval) {
      this.interval = newInterval;
      await this.fetchData();
    },

    optionLabel(value) {
      return (
        {
          daily: window.langs('lang.label_29589a15'),
          weekly: window.langs('lang.label_5458aafb'),
          monthly: window.langs('lang.label_7a8c60a8'),
        }[value] || value
      );
    },

    async fetchData() {
      if (!this._lazyBooted) {
        this._lazyBooted = true;
        this.deferred = false;
        try {
          this._io?.disconnect();
        } catch (_) { }
        this._io = null;
        this._startRefreshInterval();
      }

      this.loading = true;
      this.series = null;
      this.data = [];
      this.heatmapY = [];
      this._pieAllZero = false;

      try {
        const response = await axios.post(`/api/backend/${tenant.tenant_name}/widget/metrics`, {
          metrics: [this.key],
          duration: `${this.interval}`, // e.g., '10monthly'
          range: 10,
        });
        const result = response.data.data[this.key];
        // console.log( this.key);

        // ---- Force chart type by key (prevents stale metrics.json/cache issues) ----
        // These API payloads are not compatible with pie/donut and should always render as axis charts.
        const forcedTypeByKey = {
          order_workflow_transition_sankey: 'sankey',
          order_approval_outcomes_vs_budget_bubble: 'bubble',
        };
        if (forcedTypeByKey[this.key]) {
          this.type = forcedTypeByKey[this.key];
        }

        // ---- hard guards for known payload shapes (prevents "wrong type" cache issues) ----
        // If API returns link array, it must NOT go through pie parsing.
        if (this.key === 'order_workflow_transition_sankey' && Array.isArray(result)) {
          // Force a safe axis chart type. (User can still choose bar in metrics.json)
          if (this.type === 'pie' || this.type === 'donut') this.type = 'bar';
        }
        if (this.key === 'order_approval_outcomes_vs_budget_bubble' && result?.series && Array.isArray(result.series)) {
          // If type is accidentally pie/donut, force bar (or bubble) so Apex doesn't parse as non-axis chart.
          if (this.type === 'pie' || this.type === 'donut') this.type = 'bubble';
        }

        // Apex-special chart types: convert backend metric result to Apex `series`
        if (this.type === 'heatmap') {
          // API shape:
          // {
          //   "stepLabel": { "metricLabel": 0, ... },
          //   ...
          // }
          const stepLabels = result && typeof result === 'object' ? Object.keys(result) : [];
          const metricSet = new Set();

          stepLabels.forEach((step) => {
            const row = result?.[step] ?? {};
            if (row && typeof row === 'object') {
              Object.keys(row).forEach((metric) => metricSet.add(metric));
            }
          });

          const metricLabels = [...metricSet];
          const parseNum = (v) => {
            if (typeof v === 'number') return v;
            const n = parseFloat(v);
            return isNaN(n) ? 0 : n;
          };

          // For Apex heatmap:
          // series = [{ name: <rowCategory>, data: [{ x:<colCategory>, y:<value> }, ...] }, ...]
          // We use:
          // - rowCategory (series.name) = stepLabel
          // - colCategory (xaxis categories) = metricLabel
          this.labels = metricLabels; // x-axis categories
          this.heatmapY = stepLabels; // y-axis categories

          // Sort hour labels (00, 01, ..., 23).
          // ApexCharts Heatmap renders series[0] at the TOP, series[last] at the BOTTOM.
          // So ascending sort results in 00 at the top and 23 at the bottom.
          stepLabels.sort((a, b) => a.localeCompare(b));

          this.series = stepLabels.map((step) => ({
            name: step,
            data: metricLabels.map((metric) => ({
              x: metric,
              y: parseNum(result?.[step]?.[metric] ?? 0),
            })),
          }));

          // Use a single base color. Intensity is handled by colorScale below.
          this.colors = ['#6366f1'];
        } else if (this.type === 'sankey') {
          // API shape: [{ from, to, weight }]
          const edgesRaw = Array.isArray(result) ? result : (result?.links ?? result?.data ?? []);
          const toWeight = (l) => Number((l?.weight ?? l?.value ?? l?.count ?? 0) || 1);

          const nodesSet = new Set();
          const edges = edgesRaw.map((e) => {
            const from = String(e?.from ?? e?.source ?? 'Unknown');
            const to = String(e?.to ?? e?.target ?? 'Unknown');
            nodesSet.add(from);
            nodesSet.add(to);
            return {
              source: from,
              target: to,
              value: Math.max(1, toWeight(e)),
            };
          });

          // Prepare data for ApexSankey
          this.data = {
            nodes: [...nodesSet].map((id) => ({ id, title: id })),
            edges: edges,
          };
          this.series = null; // ApexSankey doesn't use standard series array
          this.labels = [];
          this.colors = ['#10B981'];
        } else if (this.type === 'treemap') {
          // expected result shape: array of {x, y, children?}
          const treemapData = Array.isArray(result) ? result : (result?.data ?? result?.series?.[0]?.data ?? []);
          this.series = [{ data: treemapData }];
          this.labels = [];
          this.colors = this.colors && this.colors.length ? this.colors : ['#10B981'];
        } else if (this.type === 'scatter' || this.type === 'bubble') {
          // expected result shape:
          // - { series: [{name, data:[{x,y,r?},...]}, ...] }
          // - or array of points: [{x,y,r?}, ...]
          if (result?.series && Array.isArray(result.series)) {
            console.log('Processing bubble chart data:', result.series);

            // Process each series and ensure data integrity
            const processedSeries = [];

            for (const s of result.series) {
              if (!s || !s.name) continue;

              // Process data points
              const validPoints = [];
              if (Array.isArray(s.data)) {
                for (const p of s.data) {
                  if (p && (p.x != null || p.y != null)) {
                    const x = typeof p?.x === 'number' ? p.x : parseFloat(p?.x ?? 0);
                    const y = typeof p?.y === 'number' ? p.y : parseFloat(p?.y ?? 0);
                    const zRaw = p?.z ?? p?.r ?? p?.value ?? 0;
                    const z = typeof zRaw === 'number' ? zRaw : parseFloat(zRaw || 0);

                    validPoints.push({
                      x: isNaN(x) ? 0 : x,
                      y: isNaN(y) ? 0 : y,
                      z: isNaN(z) ? 1 : Math.max(z, 1), // バブルサイズは最低1
                    });
                  }
                }
              }

              // シリーズにデータがある場合のみ追加
              if (validPoints.length > 0) {
                processedSeries.push({
                  name: String(s.name),
                  data: validPoints,
                });
              }
            }

            console.log('Processed series:', processedSeries);

            // 有効なシリーズがない場合のフォールバック
            if (processedSeries.length === 0) {
              this.series = [
                {
                  name: 'No Data',
                  data: [{ x: 0, y: 0, z: 1 }], // 最低限のデータポイント
                },
              ];
            } else {
              this.series = processedSeries;
            }

            this.data = this.series.flatMap((s) => s.data || []);
          } else {
            const points = Array.isArray(result) ? result : (result?.data ?? []);
            const validPoints = [];

            for (const p of points) {
              if (p && (p.x != null || p.y != null)) {
                const x = typeof p?.x === 'number' ? p.x : parseFloat(p?.x ?? 0);
                const y = typeof p?.y === 'number' ? p.y : parseFloat(p?.y ?? 0);
                const zRaw = p?.z ?? p?.r ?? p?.value ?? 0;
                const z = typeof zRaw === 'number' ? zRaw : parseFloat(zRaw || 0);

                validPoints.push({
                  x: isNaN(x) ? 0 : x,
                  y: isNaN(y) ? 0 : y,
                  z: isNaN(z) ? 1 : Math.max(z, 1),
                });
              }
            }

            if (validPoints.length > 0) {
              this.series = [
                {
                  name: this.getTooltipTitle(),
                  data: validPoints,
                },
              ];
            } else {
              this.series = [
                {
                  name: this.getTooltipTitle(),
                  data: [{ x: 0, y: 0, z: 1 }],
                },
              ];
            }

            this.data = this.series[0].data || [];
          }

          this.labels = [];
          // Ensure colors array matches series length - rank by total z values
          const seriesValues = this.series.map((s) => s.data?.reduce((sum, p) => sum + (p.z || p.value || 0), 0) || 0);
          this.colors = getColorsByRank(seriesValues);
        }

        const isApexSpecialType =
          this.type === 'heatmap' ||
          this.type === 'sankey' ||
          this.type === 'treemap' ||
          this.type === 'scatter' ||
          this.type === 'bubble';

        // Standard chart types: bar/line/area/pie
        if (!isApexSpecialType) {
          const parseNum = (v) => {
            if (typeof v === 'number') return v;
            const n = parseFloat(v);
            return isNaN(n) ? 0 : n;
          };

          // Normalize API payloads that are NOT object maps (bar-friendly)
          // - order_workflow_transition_sankey returns array [{from,to,weight}]
          // - order_approval_outcomes_vs_budget_bubble returns { series: [{name,data:[{x,y,r}]}] }
          let r = result && typeof result === 'object' ? result : {};

          if (Array.isArray(result) && this.type === 'bar') {
            // Treat as "links" list -> { "from -> to": weight }
            const obj = {};
            result.forEach((e) => {
              const from = String(e?.from ?? e?.source ?? '');
              const to = String(e?.to ?? e?.target ?? '');
              const w = parseNum(e?.weight ?? e?.value ?? e?.count ?? 0);
              const k = `${from} -> ${to}`;
              obj[k] = (obj[k] ?? 0) + w;
            });
            r = obj;
          } else if (r?.series && Array.isArray(r.series) && this.type === 'bar') {
            // Bubble-like payload -> multi-series bar grouped by x
            const xs = new Set();
            r.series.forEach((s) => {
              (s?.data ?? []).forEach((p) => xs.add(String(p?.x ?? 0)));
            });
            const xCats = [...xs].sort();

            const series = r.series.map((s) => {
              const map = {};
              (s?.data ?? []).forEach((p) => {
                const x = String(p?.x ?? 0);
                const val = parseNum(p?.r ?? p?.z ?? p?.value ?? 0);
                map[x] = (map[x] ?? 0) + val;
              });
              return {
                name: String(s?.name ?? ''),
                data: xCats.map((x) => map[x] ?? 0),
              };
            });

            this.labels = xCats;
            this.series = series;
            // Rank by total value across all categories
            const seriesValues = series.map((s) => s.data.reduce((sum, v) => sum + (v || 0), 0));
            this.colors = getColorsByRank(seriesValues);

            // Render early and skip the rest of the standard branch
            this.renderChart();
            this.lastUpdatedAt = new Date().toLocaleString('ja-JP', {
              year: 'numeric',
              month: '2-digit',
              day: '2-digit',
              hour: '2-digit',
              minute: '2-digit',
            });
            this.loading = false;
            return;
          }

          // If someone configured transition_sankey as pie/donut, reshape to pie-friendly values.
          if (Array.isArray(result) && (this.type === 'pie' || this.type === 'donut')) {
            const obj = {};
            result.forEach((e) => {
              const from = String(e?.from ?? e?.source ?? '');
              const to = String(e?.to ?? e?.target ?? '');
              const w = parseNum(e?.weight ?? e?.value ?? e?.count ?? 0);
              const k = `${from} -> ${to}`;
              obj[k] = (obj[k] ?? 0) + w;
            });
            r = obj;
          }

          // KPI-specific formatting
          if (this.key === 'estimate_vs_actual') {
            this.labels = Object.keys(r);
            const estimate = [];
            const actual = [];
            this.labels.forEach((label) => {
              const value = r[label] || {};
              estimate.push(value[window.langs('lang.label_177d4368')] || 0);
              actual.push(value[window.langs('lang.label_24b2b5c9')] || 0);
            });
            this.data = [
              { name: window.langs('lang.label_177d4368'), data: estimate },
              { name: window.langs('lang.label_24b2b5c9'), data: actual },
            ];
          } else if (this.key === 'orders_by_status') {
            this.labels = Object.keys(r);
            this.data = Object.values(r);
            this.colors =
              this.type === 'pie' || this.type === 'donut' ? getColorsByRank(this.data) : [this.randomColor()];
          } else if (this.key === 'active_vs_idle' && (this.type === 'donut' || this.type === 'pie')) {
            let active = 0;
            let idle = 0;
            Object.values(r).forEach((row) => {
              const a = parseInt(row[window.langs('lang.label_34efe023')] ?? 0);
              const i = parseInt(row[window.langs('lang.label_de1c1880')] ?? 0);
              active += isNaN(a) || a < 0 ? 0 : a;
              idle += isNaN(i) || i < 0 ? 0 : i;
            });
            if (active + idle <= 0) {
              this.labels = [window.langs('lang.label_34efe023'), window.langs('lang.label_de1c1880')];
              this.data = [0, 0];
              this.colors = ['#34D399', '#F87171'];
            } else {
              this.labels = [window.langs('lang.label_34efe023'), window.langs('lang.label_de1c1880')];
              this.data = [active, idle];
              this.colors = ['#34D399', '#F87171'];
            }
          } else if (this.key === 'order_lifecycle' && this.type === 'area') {
            const allTransitions = new Set();
            const allPeriods = Object.keys(r).map(String);
            this.labels = allPeriods;
            allPeriods.forEach((period) => {
              const transitions = r[period] || {};
              Object.keys(transitions).forEach((transition) => allTransitions.add(transition));
            });
            const seriesMap = {};
            [...allTransitions].forEach((transition) => {
              seriesMap[transition] = this.labels.map((label) => {
                const periodData = r[label] || {};
                const raw = periodData[transition];
                return typeof raw === 'number' ? raw : parseInt(raw) || 0;
              });
            });
            this.data = Object.entries(seriesMap).map(([name, data]) => ({ name, data }));
            // Rank by total sum across all periods
            const transitionValues = Object.values(seriesMap).map((data) => data.reduce((sum, v) => sum + (v || 0), 0));
            this.colors = getColorsByRank(transitionValues);
          } else if (this.key === 'cost_efficiency') {
            this.labels = Object.keys(response.data.data[this.key] || {});
            const resObj = response.data.data[this.key] || {};
            const avgCostPerDate = this.labels.map((date) => {
              const stores = resObj[date];
              if (!stores) return 0;
              const values = Object.values(stores)
                .map((s) => parseFloat(s[window.langs('lang.label_9826265d')]) || 0)
                .filter((val) => val > 0);
              const sum = values.reduce((a, b) => a + b, 0);
              return values.length ? Math.round(sum / values.length) : 0;
            });
            this.data = [{ name: window.langs('lang.label_9826265d'), data: avgCostPerDate }];
            this.colors = ['#10B981'];
          } else if (this.key === 'approval_delay') {
            this.labels = Object.keys(response.data.data[this.key] || {});
            const resObj = response.data.data[this.key] || {};
            const avg = [];
            const min = [];
            const max = [];
            const twenty_four = [];
            this.labels.forEach((date) => {
              const row = resObj[date];
              avg.push(parseFloat(row[window.langs('lang.label_aafe5abd')] ?? 0));
              min.push(parseFloat(row[window.langs('lang.label_04c07958')] ?? 0));
              max.push(parseFloat(row[window.langs('lang.label_df71767f')] ?? 0));
              twenty_four.push(parseFloat(row[window.langs('lang.label_f688ca1b')] ?? 0));
            });
            this.data = [
              { name: window.langs('lang.label_aafe5abd'), data: avg },
              { name: window.langs('lang.label_04c07958'), data: min },
              { name: window.langs('lang.label_df71767f'), data: max },
              { name: window.langs('lang.label_f688ca1b'), data: twenty_four },
            ];
            this.colors = ['#3B82F6', '#10B981', '#EF4444', '#F59E0B'];
          } else if (this.key === 'cost_breakdown') {
            const resObj = r; // already { period => {cat => value} }
            const allCategories = new Set();
            this.labels = Object.keys(resObj).map(String);
            this.labels.forEach((period) => {
              const categories = resObj[period] || {};
              Object.keys(categories).forEach((cat) => {
                if (cat !== '期間') allCategories.add(cat);
              });
            });
            const seriesMap = {};
            [...allCategories].forEach((cat) => {
              seriesMap[cat] = this.labels.map((label) => {
                const periodData = resObj[label] || {};
                const raw = periodData[cat];
                return typeof raw === 'number' ? raw : parseFloat(raw) || 0;
              });
            });
            this.data = Object.entries(seriesMap).map(([name, data]) => ({ name, data }));
            // Rank categories by total cost across all periods
            const categoryValues = Object.values(seriesMap).map((data) => data.reduce((sum, v) => sum + (v || 0), 0));
            this.colors = getColorsByRank(categoryValues);
          } else if (this.type === 'pie' || this.type === 'donut') {
            this.labels = Object.keys(r);
            const rawVals = Object.values(r).map((v) => parseNum(v));
            const sum = rawVals.reduce((a, b) => a + (isNaN(b) ? 0 : b), 0);
            if (sum <= 0) {
              this._pieAllZero = true;
              this.data = rawVals.map(() => 1);
            } else {
              this._pieAllZero = false;
              this.data = rawVals;
            }
            this.colors = getColorsByRank(this.data);
          } else {
            // Generic bar/line: result = { label: number } OR { label: { seriesName: number } }
            this.labels = Object.keys(r);
            const firstLabel = this.labels[0];
            const firstValue = firstLabel !== undefined ? r[firstLabel] : null;

            if (firstValue && typeof firstValue === 'object' && !Array.isArray(firstValue)) {
              const seriesNames = Object.keys(firstValue);
              this.series = seriesNames.map((name) => ({
                name,
                data: this.labels.map((label) => parseNum(r[label]?.[name] ?? 0)),
              }));
              // Rank series by total value
              const seriesValues = this.series.map((s) => s.data.reduce((sum, v) => sum + (v || 0), 0));
              this.colors = getColorsByRank(seriesValues);
            } else {
              this.series = [
                {
                  name: this.getTooltipTitle(),
                  data: this.labels.map((label) => parseNum(r[label] ?? 0)),
                },
              ];
              this.colors = [this.randomColor()];
            }
          }
        }

        // Always render once after data/series are prepared
        await this.renderChart();

        this.lastUpdatedAt = new Date().toLocaleString('ja-JP', {
          year: 'numeric',
          month: '2-digit',
          day: '2-digit',
          hour: '2-digit',
          minute: '2-digit',
        });
      } catch (error) {
        console.error(`Failed to load ${this.key}`, error);
        this.error = `Failed to load ${this.key}: ${error.message}`;
      } finally {
        this.loading = false;
      }
    },

    async renderChart() {
      try {
        if (this.chart) {
          try {
            if (typeof this.chart.destroy === 'function') {
              this.chart.destroy();
            }
          } catch (e) {
            console.warn(`Chart destruction failed for ${this.key}:`, e);
          }
          this.chart = null;
          // Fallback: Clear DOM in case destroy() partially failed or was non-Apex
          const container = document.getElementById('chart_' + this.key);
          if (container) container.innerHTML = '';
        }

        const isMultiSeriesFromData =
          Array.isArray(this.data) &&
          this.data.length > 0 &&
          typeof this.data[0] === 'object' &&
          this.data[0] &&
          Array.isArray(this.data[0].data);
        const isMultiSeriesFromSeries = Array.isArray(this.series) && this.series.length > 1;

        const options = {
          chart: {
            // Hard override chart type by key to prevent Apex parsing crashes.
            type:
              (this.key === 'order_workflow_transition_sankey' && 'sankey') ||
              (this.key === 'order_approval_outcomes_vs_budget_bubble' && this.type) ||
              this.type,
            height: this.type === 'heatmap' ? 650 : 250, // More height for 24 rows
            stacked:
              (this.type === 'bar' || this.type === 'area') &&
              (isMultiSeriesFromData ||
                isMultiSeriesFromSeries ||
                this.key === 'cost_breakdown' ||
                this.type === 'area'),
            toolbar: {
              show: true,
              tools: {
                download: false,
                selection: true,
                zoom: true,
                zoomin: true,
                zoomout: true,
                pan: true,
                reset: true,
              },
              export: {
                csv: {
                  filename: window.langs('lang.label_cbabe832'),
                  columnDelimiter: ',',
                  headerCategory: window.langs('lang.label_853ac718'),
                  headerValue: window.langs('lang.label_90013fa3'),
                },
                svg: {
                  filename: window.langs('lang.label_76a0ab53'),
                },
                png: {
                  filename: window.langs('lang.label_76a0ab53'),
                },
              },
            },
          },
          dataLabels: {
            enabled: false,
          },
          markers: {
            size: this.type === 'bubble' ? 0 : this.type === 'scatter' ? 4 : 0,
          },
          labels:
            (this.type === 'pie' || this.type === 'donut') && Array.isArray(this.labels)
              ? JSON.parse(JSON.stringify([...this.labels]))
              : [],
          series: this.formatSeries(),

          xaxis:
            this.type === 'sankey' || this.type === 'treemap'
              ? {}
              : {
                type: this.type === 'scatter' || this.type === 'bubble' ? 'numeric' : 'category',
                categories:
                  this.type === 'scatter' || this.type === 'bubble' || this.type === 'heatmap'
                    ? [] // Numeric or Heatmap uses series[].data[].x directly
                    : JSON.parse(JSON.stringify([...(this.labels || [])])),
                labels: {
                  rotate: -45,
                  rotateAlways: this.type === 'heatmap',
                  hideOverlappingLabels: true,
                  style: {
                    fontSize: '10px',
                  },
                },
                title: {
                  text: this.getXAxisTitle(),
                  style: {
                    fontSize: '12px',
                    color: this.getTextColor(),
                  },
                },
                labels: {
                  style: {
                    colors: this.getTextColor(),
                  },
                },
              },
          yaxis:
            this.type === 'sankey' || this.type === 'treemap' || this.type === 'heatmap'
              ? {}
              : {
                title: {
                  text: this.getYAxisTitle(),
                  style: {
                    fontSize: '12px',
                    color: this.getTextColor(),
                  },
                },
                labels: {
                  style: {
                    colors: this.getTextColor(),
                  },
                  formatter:
                    this.type === 'bubble' ||
                      this.type === 'scatter' ||
                      this.type === 'heatmap' ||
                      this.type === 'treemap'
                      ? undefined
                      : (val) => {
                        const num = isNaN(val) ? 0 : parseFloat(val);
                        return `${num.toLocaleString()} ${this.getTooltipUnit()}`;
                      },
                },
                ...(this.key === 'approval_delay' && {
                  min: 0,
                  max: Math.max(30, ...this.data.flatMap((s) => (Array.isArray(s.data) ? s.data : []))),
                }),
              },

          annotations:
            this.key === 'approval_delay'
              ? {
                yaxis: [
                  {
                    y: 24,
                    borderColor: '#F59E0B',
                    label: {
                      borderColor: '#F59E0B',
                      style: {
                        color: '#000',
                        background: '#FDE68A',
                        fontSize: '12px',
                      },
                      text: window.langs('lang.label_ce738527'),
                    },
                  },
                  {
                    y: 48,
                    borderColor: '#EF4444',
                    label: {
                      borderColor: '#EF4444',
                      style: {
                        color: '#fff',
                        background: '#EF4444',
                        fontSize: '12px',
                      },
                      text: window.langs('lang.label_bdc40ac2'),
                    },
                  },
                  {
                    y: 24,
                    y2: 48,
                    fillColor: '#FEF3C7',
                    opacity: 0.3,
                    label: {
                      text: window.langs('lang.label_2d21def7'),
                      position: 'left',
                      offsetX: 0,
                      style: {
                        color: '#92400E',
                        background: '#FDE68A',
                      },
                    },
                  },
                ],
              }
              : {},

          stroke: {
            curve: 'smooth',
            width: this.type === 'area' ? 2 : 3,
          },
          fill: {
            type: this.type === 'area' ? 'gradient' : 'solid',
            opacity: this.type === 'bubble' || this.type === 'scatter' ? 0.8 : 1,
            gradient:
              this.type === 'area'
                ? {
                  shadeIntensity: 1,
                  opacityFrom: 0.5,
                  opacityTo: 0,
                  stops: [0, 90, 100],
                }
                : undefined,
          },
          colors: this.colors && this.colors.length > 0 ? [...this.colors] : this.getChartColors(),
          tooltip: {
            y: {
              formatter: (val) => {
                if (this._pieAllZero) {
                  return `0 ${this.getTooltipUnit()}`;
                }

                const num = isNaN(val) ? 0 : parseFloat(val);
                return `${num.toLocaleString()} ${this.getTooltipUnit()}`;
              },
              ...(this.key !== 'order_lifecycle' && {
                title: {
                  formatter: () => this.getTooltipTitle(),
                },
              }),
            },
          },

          noData: {
            text: window.langs('lang.label_fb650381'),
            align: 'center',
            verticalAlign: 'middle',
            offsetY: 0,
            style: {
              color: '#9CA3AF',
              fontSize: '16px',
              fontWeight: 'bold',
            },
          },

          legend: {
            labels: {
              colors: this.getTextColor(),
              useSeriesColors: false,
            },
          },
          dataLabels: {
            enabled: this.type === 'heatmap', // Show values in heatmap cells
            style: {
              colors: [this.getTextColor()],
              fontSize: '10px',
            },
            formatter: (val) => (val > 0 ? val : ''), // Hide zeros in heatmap
          },
          legend: {
            show: this.type !== 'heatmap', // Hide jumbled heatmap legend
          },
          plotOptions: {
            heatmap: {
              shadeIntensity: 0.5,
              radius: 0,
              useFillColorAsStroke: true,
              colorScale: {
                ranges: [
                  { from: 0, to: 0, color: '#f3f4f6', name: '0' },
                  { from: 1, to: 5, color: '#e0e7ff', name: 'low' },
                  { from: 6, to: 15, color: '#818cf8', name: 'mid' },
                  { from: 16, to: 1000, color: '#4f46e5', name: 'high' },
                ],
              },
            },
          },
        };

        const container = document.getElementById('chart_' + this.key);
        if (!container) {
          console.warn(`Chart container for ${this.key} not found.`);
          return;
        }

        if (this.type === 'sankey' || this.key.includes('sankey')) {
          // Use ApexSankey library instead of standard ApexCharts
          // Use dynamic import to avoid SVG version conflicts during main bundle execution
          try {
            const { default: ApexSankey } = await import('apexsankey');
            container.innerHTML = ''; // Clear container
            const config = {
              width: container.offsetWidth || 800,
              height: 250,
              color: '#10B981',
              label: {
                show: true,
              },
            };

            this.chart = new ApexSankey(container, config);
            this.chart.render(this.data);
          } catch (e) {
            console.error(`ApexSankey render failed: ${this.key}`, e);
          }
        } else {
          // Strip Alpine Proxy from series/labels/colors before passing to ApexCharts.
          // For pie/donut: series is [number, number, ...] — just spread it.
          // For axis charts: series is [{name, data:[...]}, ...] — map each element.
          const isPieOrDonut = this.type === 'pie' || this.type === 'donut';
          const safeSeries = isPieOrDonut
            ? [...options.series] // plain numbers, just deproxy via spread
            : options.series.map((s) => ({
              name: s.name,
              data: Array.isArray(s.data)
                ? s.data.map((p) => {
                  if (typeof p === 'object' && p !== null) {
                    return Object.assign({}, p);
                  }
                  return p;
                })
                : [],
            }));
          const safeLabels = Array.isArray(options.labels) ? [...options.labels] : [];
          const safeColors = Array.isArray(options.colors) ? [...options.colors] : options.colors;

          this.chart = new ApexCharts(container, {
            ...options,
            series: safeSeries,
            labels: safeLabels,
            colors: safeColors,
            ...(options.xaxis && options.xaxis.categories
              ? { xaxis: { ...options.xaxis, categories: [...options.xaxis.categories] } }
              : {}),
          });

          // Render chart with error handling
          const renderPromise = this.chart.render();
          if (renderPromise && typeof renderPromise.then === 'function') {
            await renderPromise;
          }
        }
      } catch (e) {
        console.error(`Apex render failed: ${this.key}`, e);
        throw e; // Re-throw to be caught by fetchData
      }
    },

    getYAxisTitle() {
      const yAxisTitles = {
        order_volume: window.langs('lang.label_450234c8'),
        cost_breakdown: window.langs('lang.label_8217dd92'),
        estimate_vs_actual: window.langs('lang.label_02d6ffc5'),
        log_timeline: window.langs('lang.label_1e94c72a'),
        cost_efficiency: window.langs('lang.label_7bca559d'),
        approval_delay: window.langs('lang.label_e64214c6'),
      };
      return yAxisTitles[this.key] || window.langs('lang.label_90013fa3');
    },
    getXAxisTitle() {
      const xAxisTitles = {
        daily: window.langs('lang.label_14806513'),
        weekly: window.langs('lang.label_f5ccf886'),
        monthly: window.langs('lang.label_e42b99d5'),
      };
      return xAxisTitles[this.interval] || window.langs('lang.label_853ac718');
    },
    getTooltipUnit() {
      const units = {
        order_volume: window.langs('lang.label_f7edf5ac'),
        cost_breakdown: window.langs('lang.label_a6de4cbf'),
        estimate_vs_actual: window.langs('lang.label_a6de4cbf'),
        log_timeline: window.langs('lang.label_f7edf5ac'),
        cost_efficiency: window.langs('lang.label_a6de4cbf'),
        approval_delay: window.langs('lang.col_delivery_time'),
      };
      return units[this.key] || window.langs('lang.label_f7edf5ac');
    },

    getTooltipTitle() {
      const titles = {
        order_volume: window.langs('lang.label_450234c8'),
        cost_breakdown: window.langs('lang.label_148fbe6c'),
        estimate_vs_actual: window.langs('lang.label_8fc25517'),
        log_timeline: window.langs('lang.label_1e94c72a'),
        active_vs_idle: window.langs('lang.label_cec41fbf'),
        cost_efficiency: window.langs('lang.label_5aa3b883'),
        approval_delay: window.langs('lang.label_429caaf9'),
      };
      return titles[this.key] || window.langs('lang.label_90013fa3');
    },
    getChartColors() {
      // Define custom colors per metric
      if (this.key === 'estimate_vs_actual') {
        // Estimated = blue, Actual = green
        return ['#3B82F6', '#10B981'];
      }

      if (this.key === 'cost_breakdown') {
        // Optional: customize stacked cost bar colors
        return ['#F59E0B'];
      }
      if (this.key === 'active_vs_idle') {
        return ['#34D399', '#F87171']; // green for active, red for idle
      }

      return ['#10B981']; // default green
    },
    getTextColor() {
      // Detect dark mode by checking if body or html has dark background
      const isDark = document.documentElement.classList.contains('dark');

      return isDark ? '#E5E7EB' : '#333'; // light gray for dark mode, dark gray for light mode
    },
    randomColor() {
      // Generate a random hex color
      return (
        '#' +
        Math.floor(Math.random() * 16777215)
          .toString(16)
          .padStart(6, '0')
      );
    },
    formatSeries() {
      // IMPORTANT: Alpine.js wraps all reactive data in Proxy objects.
      // ApexCharts' internal parseDataAxisCharts crashes on Proxy-wrapped arrays
      // when it tries to call .slice() on nested structures.
      // We deep-clone via JSON to strip all Proxy wrappers before returning.
      const deproxy = (val) => {
        try {
          return JSON.parse(JSON.stringify(val));
        } catch {
          return val;
        }
      };

      // Ensure series is always valid for ApexCharts
      if (Array.isArray(this.series) && this.series.length > 0) {
        // Validate each series has required structure, then deproxy
        const mapped = this.series.map((s) => ({
          name: s.name || 'Series',
          data: Array.isArray(s.data) ? s.data : [],
        }));
        return deproxy(mapped);
      }

      if (
        this.key === 'estimate_vs_actual' ||
        this.key === 'order_lifecycle' ||
        this.key === 'cost_efficiency' ||
        this.key === 'approval_delay' ||
        this.key === 'cost_breakdown'
      ) {
        return deproxy(Array.isArray(this.data) ? this.data : []);
      }

      if (this.type === 'pie' || this.type === 'donut') {
        return deproxy(Array.isArray(this.data) ? this.data : []);
      }

      return deproxy([
        {
          name: this.getTooltipTitle(),
          data: Array.isArray(this.data) ? this.data : [],
        },
      ]);
    },
  };
}
