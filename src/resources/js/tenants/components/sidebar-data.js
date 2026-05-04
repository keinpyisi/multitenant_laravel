/**
 * Sidebar store (Alpine).
 * Uses globals: sidebars, now_path, tenant.tenant_name, window.UserPermissions
 */
export default () => ({
  // ...
  menuLoading: true, // sidebar menu skeleton
  menuSlow: false, // show “通信が遅い…” after delay
  menuError: '', // optional
  collapsed: (() => {
    // const v = localStorage.getItem('sidebar:collapsed');
    // if (v !== null) return JSON.parse(v); // Respect manual user choice

    const w = window.innerWidth;
    const dpr = window.devicePixelRatio || 1;
    const logicalWidth = w / dpr;

    return logicalWidth < 1024 || (dpr >= 1.25 && logicalWidth < 1280);
  })(),

  openSubmenu: localStorage.getItem('sidebar:openSubmenu') || null,
  flyout: { open: false, top: 0, title: '', items: [] },
  _flyoutTimer: null,

  // always a string, no trailing slash
  currentPath: (window.location?.pathname || '/').replace(/\/+$/, ''),

  // reference to the scrollable container
  _scroller: null,

  menuItems: [],
  mainCategoryCache: null, // 商品メインカテゴリ用 (type=product)
  formMainCategoryCache: null, // フォームメインカテゴリ用 (type=dynamic_form)
  _localCacheInterval: null,
  _resizeHandler: null,

  // NEW: in-flight promise so the API is called only once per “version”
  _allMainCategoriesPromise: null,
  isMobileView: window.innerWidth < 1024,

  go(href) {
    if (typeof href !== 'string' || !href) return;
    if (/^(javascript|data):/i.test(href)) return;
    window.dispatchEvent(new CustomEvent('back:close-mobile-sidebar'));
    window.location.assign(href);
  },

  // ---------- helpers ----------
  _safePath(href) {
    return typeof href === 'string' ? href.replace(/\/+$/, '') : '';
  },

  makeHref(segment) {
    const base = `/${window.now_path || ''}/${window.tenant?.tenant_name || ''}${segment || ''}`;
    return base.replace(/\/{2,}/g, '/');
  },

  sortSubmenu(submenu = []) {
    return [...submenu].sort(
      (a, b) =>
        (a?.order ?? 999) - (b?.order ?? 999) ||
        String(a?.title || '').localeCompare(String(b?.title || ''), undefined, { numeric: true }),
    );
  },

  isActiveExact(href) {
    return this.currentPath === this._safePath(href);
  },

  isActiveDescendant(parentHref) {
    const p = this._safePath(parentHref);
    return !!p && (this.currentPath === p || this.currentPath.startsWith(p + '/'));
  },

  isItemActive(item) {
    const href = item?.href;

    // 1) Exact match always (for leaf menu)
    if (this.isActiveExact(href)) return true;

    const sm = Array.isArray(item?.submenu) ? item.submenu : [];

    // 2) If item has submenu:
    //    - Parent should be active if ANY submenu item is active (exact OR descendant)
    //    - If you want only exact, keep only isActiveExact
    if (sm.length) {
      return sm.some((s) => {
        const sh = s?.href;
        return this.isActiveExact(sh) || this.isActiveDescendant(sh);
      });
    }

    // 3) If no submenu, allow descendant only when allowed
    const allowDesc = item?.allowDescendantActive !== false;
    if (allowDesc && this.isActiveDescendant(href)) return true;

    return false;
  },

  _ensureScroller() {
    if (this._scroller && document.body.contains(this._scroller)) return this._scroller;
    this._scroller = this.$refs?.scroller || this.$root?.querySelector('[data-sidebar-scroller]') || this.$root;
    return this._scroller;
  },

  _normalizePath(p) {
    return (p || '').replace(/\/+$/, '');
  },

  _findActiveElement() {
    const root = this.$root;
    if (!root) return null;

    // Fast path: explicit markers
    let el = root.querySelector('[data-active="true"], .is-active, [aria-current="page"]');
    if (el) return el;

    // Fallback: compute best anchor by normalized pathname
    const current = this._normalizePath(new URL(window.location.href).pathname);
    let best = null,
      bestLen = -1;

    root.querySelectorAll('a[href]').forEach((a) => {
      const aPath = this._normalizePath(new URL(a.getAttribute('href'), window.location.origin).pathname);
      if (aPath === current && aPath.length > bestLen) {
        best = a;
        bestLen = aPath.length;
      }
      // allow descendant match if exact not found
      if (!best && current.startsWith(aPath + '/') && aPath.length > bestLen) {
        best = a;
        bestLen = aPath.length;
      }
    });

    return best;
  },
  shouldAutoCollapseSidebar() {
    const w = window.innerWidth;
    const dpr = window.devicePixelRatio || 1;

    // Effective width after OS scaling
    const logicalWidth = w / dpr;

    // Collapse when:
    // - logical width behaves like < 1024, OR
    // - high DPI screen (125–150%) and effective width < 1280
    return logicalWidth < 1024 || (dpr >= 1.25 && logicalWidth < 1280);
  },

  _getOffsetWithin(el, ancestor) {
    let top = 0,
      node = el;
    while (node && node !== ancestor) {
      top += node.offsetTop;
      node = node.offsetParent;
    }
    return top;
  },

  scrollActiveIntoView(padding = 8) {
    const scroller = this._ensureScroller();
    const activeEl = this._findActiveElement();
    if (!scroller || !activeEl) return;

    const top = this._getOffsetWithin(activeEl, scroller);
    const bottom = top + activeEl.offsetHeight;

    const viewTop = scroller.scrollTop;
    const viewBottom = viewTop + scroller.clientHeight;

    if (top - padding < viewTop) {
      scroller.scrollTo({ top: Math.max(0, top - padding), behavior: 'smooth' });
    } else if (bottom + padding > viewBottom) {
      scroller.scrollTo({ top: bottom - scroller.clientHeight + padding, behavior: 'smooth' });
    }
  },

  _scrollNextTick() {
    // Wait for DOM updates (submenu open/close, render) then scroll
    this.$nextTick(() => {
      requestAnimationFrame(() => this.scrollActiveIntoView());
    });
  },

  syncViewportState() {
    this.isMobileView = window.innerWidth < 1024;
    if (this.isMobileView && this.collapsed) {
      // In mobile drawer mode, collapsed sidebar becomes unusable (icon-only),
      // so force expanded navigation.
      this.collapsed = false;
      this.closeFlyout();
    }
  },

  // ----- collapse helpers -----
  setCollapsed(val) {
    if (this.isMobileView) {
      this.collapsed = false;
      this.closeFlyout();
      return;
    }
    this.collapsed = !!val;
    // localStorage.setItem('sidebar:collapsed', JSON.stringify(this.collapsed));
    if (this.collapsed) {
      this.openSubmenu = null;
      // localStorage.removeItem('sidebar:openSubmenu');
      this.closeFlyout();
    }
    this._scrollNextTick();
  },

  toggleSubmenu(title) {
    if (this.collapsed) return;

    const willOpen = this.openSubmenu !== title;
    this.openSubmenu = willOpen ? title : null;
    localStorage.setItem('sidebar:openSubmenu', this.openSubmenu || '');

    this.$nextTick(() => {
      if (!willOpen) {
        this._scrollNextTick();
        return;
      }

      const id = `submenu-${title}`;
      let panel = null;
      try {
        panel = this.$root.querySelector(`#${CSS?.escape ? CSS.escape(id) : id}`);
      } catch {
        panel = this.$root.querySelector(`[id="${String(id).replace(/"/g, '\\"')}"]`);
      }
      if (!panel) {
        this._scrollNextTick();
        return;
      }

      const done = () => {
        panel.removeEventListener('transitionend', done);
        this.scrollActiveIntoView();
      };
      panel.addEventListener('transitionend', done, { once: true });
      setTimeout(done, 400); // fallback if transitionend doesn't fire
    });
  },

  autoOpenForActive() {
    for (const item of this.menuItems) {
      const sm = Array.isArray(item?.submenu) ? item.submenu : [];
      if (sm.some((s) => this.isActiveExact(s?.href)) || this.isActiveDescendant(item?.href)) {
        this.openSubmenu = item?.title || null;
        if (this.openSubmenu) localStorage.setItem('sidebar:openSubmenu', this.openSubmenu);
        break;
      }
    }
    this.$nextTick(() => this.scrollActiveIntoView());
  },

  onResize() {
    this.syncViewportState();
    if (this.isMobileView) {
      this._scrollNextTick();
      return;
    }

    // Auto-collapse only (never auto-expand if user opened it manually)
    // if (this.shouldAutoCollapseSidebar() && !this.collapsed) {
    //   this.setCollapsed(true);
    // }
    if (this.shouldAutoCollapseSidebar()) {
      this.setCollapsed(true);
    } else {
      this.setCollapsed(false);
    }

    this._scrollNextTick();
  },

  // ----- flyout for collapsed mode -----
  openFlyout(evt, item) {
    if (!this.collapsed || !item?.submenu) return;
    this.cancelCloseFlyout();
    const rect = evt.currentTarget.getBoundingClientRect();
    this.flyout.top = Math.round(rect.top);
    this.flyout.title = item.title || '';
    this.flyout.items =
      Array.isArray(item.submenuGroups) && item.submenuGroups.length
        ? item.submenuGroups.flatMap((g) => g.items || [])
        : item.submenu || [];
    this.flyout.open = true;
  },

  scheduleCloseFlyout() {
    this._flyoutTimer = setTimeout(() => this.closeFlyout(), 120);
  },

  cancelCloseFlyout() {
    if (this._flyoutTimer) {
      clearTimeout(this._flyoutTimer);
      this._flyoutTimer = null;
    }
  },

  closeFlyout() {
    this.flyout.open = false;
    this.flyout.title = '';
    this.flyout.items = [];
  },

  // ---------- builders ----------
  async buildMenu() {
    this.menuLoading = true;
    this.menuError = '';
    this.menuSlow = false;
    const slowTimer = setTimeout(() => {
      if (this.menuLoading) this.menuSlow = true;
    }, 1200);
    try {
      const P = window.UserPermissions || {};
      const t = this;

      const item = (title, hrefSeg, icon, submenu = null, extra = {}) => ({
        title,
        href: t.makeHref(hrefSeg),
        icon,
        submenu,
        ...extra,
      });
      const sub = (title, hrefSeg, icon = null, order = 999) => ({
        title,
        href: t.makeHref(hrefSeg),
        icon,
        order,
      });

      const m = [];

      // Home
      m.push(item(sidebars.top_page, '/home', 'fa-house'));

      // Standard Order
      if (P.VIEW_STANDARD_ORDER || P.VIEW_ORDER_HISTORY || P.ADMIN) {
        let submenu = [];
        const cats = await this.loadMainCategoriesOnce();
        // --- 動的: メインカテゴリごとの「新規注文」リンク ---
        if (P.VIEW_STANDARD_ORDER || P.ADMIN) {
          const catItems = cats.map((c) =>
            sub(
              c.name || sidebars.new_order,
              `/order/standard/${encodeURIComponent(c.code ?? c.id)}`,
              'fa-file-circle-plus',
              c.sort_order ?? 999,
            ),
          );

          submenu = submenu.concat(catItems);
        }

        // --- 静的: 注文履歴 ---
        if ((P.VIEW_ORDER_HISTORY || P.ADMIN) && cats.length > 0) {
          submenu.push(sub(sidebars.order_list, '/order/list', 'fa-list-ul', 9999));
        }

        if (submenu.length) {
          m.push(item(sidebars.standard_order, '/order', 'fa-cart-shopping', this.sortSubmenu(submenu)));
        }
      }

      // Promotion Request
      if (P.VIEW_PROMO_HISTORY || P.ADMIN) {
        let submenu = [];
        const forms = await this.loadFormMainCategoriesOnce();
        // 動的: メインフォームカテゴリごとの「新規依頼」
        if (P.CREATE_PROMO_REQUEST || P.ADMIN) {
          const formItems = forms.map((f) =>
            sub(
              f.name || sidebars.new_request,
              `/order_request/create/${encodeURIComponent(f.code ?? f.id)}`,
              'fa-file-circle-plus',
              f.sort_order ?? 999,
            ),
          );

          submenu = submenu.concat(formItems);
        }

        // 静的: 依頼一覧
        if ((P.VIEW_PROMO_HISTORY || P.ADMIN) && forms.length > 0) {
          submenu.push(sub(sidebars.request_list, '/order_request', 'fa-list-check', 9999));
        }

        if (submenu.length) {
          m.push(item(sidebars.promotion_request, '/order_request', 'fa-bullhorn', this.sortSubmenu(submenu)));
        }
      }

      // Expense summary
      if (P.VIEW_EXPENSE_SUMMARY || P.ADMIN) {
        m.push(
          item(sidebars.expense_summary, '/expenses', 'fa-chart-column', null, {
            allowDescendantActive: false, // ✅ only active on exact /expenses
          }),
        );
      }
      // Product Master (submenu version)
      if (P.VIEW_PRODUCT_MASTER || P.EDIT_PRODUCT_MASTER || P.SUPPLIER || P.ADMIN) {
        let submenu = [];

        // 商品一覧
        if (P.VIEW_PRODUCT_MASTER || P.SUPPLIER || P.ADMIN) {
          submenu.push(
            sub(
              sidebars.product_master_list, // e.g. window.langs('lang.product_list')
              '/master/product',
              'fa-barcode',
              10,
            ),
          );
        }
        if (P.VIEW_PRODUCT_DELIVERED_EXPENSE || P.SUPPLIER || P.ADMIN) {
          submenu.push(
            sub(
              sidebars.product_delivered_expense, // e.g. window.langs('lang.product_list')
              '/expenses/product',
              'fa-chart-column',
              20,
            ),
          );
        }

        if (submenu.length) {
          m.push(
            item(
              sidebars.product_master, // 親メニュー名
              '/master/product', // 親リンク（開閉用）
              'fa-boxes-stacked',
              this.sortSubmenu(submenu),
              {
                allowDescendantActive: false, // ✅ IMPORTANT: parent active only if submenu matches
              },
            ),
          );
        }
      }

      // Announcement (standalone parent, below 商品情報)
      if (P.VIEW_ANNOUNCEMENT_MASTER || P.EDIT_ANNOUNCEMENT_MASTER || P.ADMIN) {
        m.push(item(sidebars.announcement_master, '/master/announcement', 'fa-bullhorn'));
      }

      // Master data (grouped)
      if (
        P.VIEW_STORE_MASTER ||
        P.EDIT_STORE_MASTER ||
        P.VIEW_USER_MASTER ||
        P.EDIT_USER_MASTER ||
        P.VIEW_SUPPLIER_MASTER ||
        P.EDIT_SUPPLIER_MASTER ||
        P.VIEW_PROMO_REQUEST_SETTINGS ||
        P.VIEW_OTHER_MASTER ||
        P.EDIT_OTHER_MASTER ||
        P.VIEW_PERMISSION_MASTER ||
        P.EDIT_PERMISSION_MASTER ||
        P.SUPPLIER ||
        P.ADMIN
      ) {
        const basics = [
          (P.VIEW_STORE_MASTER || P.EDIT_STORE_MASTER || P.ADMIN) &&
            sub(sidebars.store_master, '/master/store', 'fa-store', 10),
          (P.VIEW_USER_MASTER || P.EDIT_USER_MASTER || P.ADMIN) &&
            sub(sidebars.user_master, '/master/users', 'fa-user-gear', 20),
          (P.VIEW_SUPPLIER_MASTER || P.EDIT_SUPPLIER_MASTER || P.SUPPLIER || P.ADMIN) &&
            sub(sidebars.supplier_master, '/master/supplier', 'fa-truck-field', 30),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.SUPPLIER || P.ADMIN) &&
            sub('納品先店舗グループ', '/master/supplier-store-group', 'fa-layer-group', 35),
        ].filter(Boolean);

        const taxonomies = [
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.category_master, '/master/category', 'fa-tags', 70),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.dept_master, '/master/depts', 'fa-sitemap', 80),
        ].filter(Boolean);

        const logistics = [
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.delivery_master, '/master/delivery', 'fa-truck', 90),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.delivery_time_master, '/master/delivery_time', 'fa-clock', 100),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.paper_master, '/master/paper', 'fa-file-lines', 110),
        ].filter(Boolean);

        const visibility = [
          (P.VIEW_STORE_MASTER || P.EDIT_STORE_MASTER || P.ADMIN) &&
            sub(sidebars.store_group_master, '/master/store_groups', 'fa-layer-group', 120),
          (P.VIEW_STORE_MASTER || P.EDIT_STORE_MASTER || P.ADMIN) &&
            sub(sidebars.store_area_master, '/master/store_areas', 'fa-map-location-dot', 130),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.posting_area_master, '/master/posting_area', 'fa-location-dot', 140),
        ].filter(Boolean);

        const governance = [
          (P.VIEW_PERMISSION_MASTER || P.EDIT_PERMISSION_MASTER || P.ADMIN) &&
            sub(sidebars.auth_master, '/master/auth', 'fa-user-shield', 150),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.status_master, '/master/status', 'fa-toggle-on', 160),
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.product_status_master, '/master/product_status', 'fa-clipboard-check', 170),
        ].filter(Boolean);

        const order_request = [
          (P.VIEW_PROMO_REQUEST_SETTINGS || P.CREATE_PROMO_REQUEST_FORM || P.ADMIN) &&
            sub(sidebars.dynamic_form_master, '/master/dynamic_form', 'fa-list-alt', 180),
        ].filter(Boolean);

        const expenses = [
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.expense_category_master, '/master/expense_category', 'fa-wallet', 190),
        ].filter(Boolean);

        const assets = [
          (P.VIEW_OTHER_MASTER || P.EDIT_OTHER_MASTER || P.ADMIN) &&
            sub(sidebars.image_master ?? 'Image Master', '/master/images', 'fa-images', 200),
        ].filter(Boolean);

        const groups = [
          order_request.length && {
            key: 'order_request',
            label: sidebars.order_request ?? window.langs('lang.promotional_materials'),
            items: this.sortSubmenu(order_request),
          },
          expenses.length && {
            key: 'expenses',
            label: sidebars.expenses ?? window.langs('lang.accounting'),
            items: this.sortSubmenu(expenses),
          },
          basics.length && {
            key: 'basics',
            label: sidebars.group_basics ?? window.langs('lang.basic'),
            items: this.sortSubmenu(basics),
          },
          taxonomies.length && {
            key: 'taxonomy',
            label: sidebars.group_taxonomy ?? window.langs('lang.label_4e381ffa'),
            items: this.sortSubmenu(taxonomies),
          },
          logistics.length && {
            key: 'logistics',
            label: sidebars.group_logistics ?? window.langs('lang.logistics'),
            items: this.sortSubmenu(logistics),
          },
          visibility.length && {
            key: 'visibility',
            label: sidebars.group_visibility ?? window.langs('lang.label_514eaefa'),
            items: this.sortSubmenu(visibility),
          },
          governance.length && {
            key: 'gov',
            label: sidebars.group_governance ?? window.langs('lang.management'),
            items: this.sortSubmenu(governance),
          },
          assets.length && {
            key: 'assets',
            label: sidebars.group_assets ?? 'Assets',
            items: this.sortSubmenu(assets),
          },
        ].filter(Boolean);

        m.push({
          title: sidebars.master_data,
          href: this.makeHref('/master'),
          icon: 'fa-database',
          submenu: groups.flatMap((g) => g.items), // keep for active detection
          submenuGroups: groups,
          allowDescendantActive: false, // ✅ important
        });
      }

      // Tenant (admin)
      if (P.ADMIN) m.push(item(sidebars.tenant, '/tenant', 'fa-gear'));

      this.menuItems = m;
    } catch (e) {
      console.error('Sidebar buildMenu failed:', e);
      this.menuError = window.langs('lang.label_a5d08a2e');
      this.menuItems = [];
    } finally {
      clearTimeout(slowTimer);
      this.menuLoading = false;
      this.menuSlow = false;
    }
  },

  // ========== cache watcher ==========
  startLocalCacheWatcher() {
    const tenantName = window.tenant?.tenant_name || '';
    const cacheKey = `sidebar:all_main_categories:${tenantName}`;
    const versionKey = `sidebar:main_categories_version:${tenantName}`;

    this._localCacheInterval = setInterval(() => {
      const cacheExist = !!localStorage.getItem(cacheKey);
      const versionExist = !!localStorage.getItem(versionKey);

      // If either is missing but we had memory cache, just drop memory.
      // Next call to loadAllMainCategoriesOnce() will refetch.
      if ((!cacheExist || !versionExist) && (this.mainCategoryCache || this.formMainCategoryCache)) {
        this.mainCategoryCache = null;
        this.formMainCategoryCache = null;
      }
    }, 1000);
  },

  // ---------- init ----------
  async init() {
    this.syncViewportState();
    this.menuLoading = true;
    await this.buildMenu();
    this.autoOpenForActive();
    this._ensureScroller();
    this.startLocalCacheWatcher();

    // one more tick for good measure if transitions/layout still settling
    this.$nextTick(() => requestAnimationFrame(() => this.scrollActiveIntoView()));

    this._resizeHandler = this.onResize.bind(this);
    window.addEventListener('resize', this._resizeHandler);

    window.addEventListener('storage', (ev) => {
      const tenantName = window.tenant?.tenant_name || '';
      const cacheKey = `sidebar:all_main_categories:${tenantName}`;
      const versionKey = `sidebar:main_categories_version:${tenantName}`;

      if (ev.key === cacheKey || ev.key === versionKey) {
        this.mainCategoryCache = null;
        this.formMainCategoryCache = null;
      }
    });
  },

  destroy() {
    if (this._resizeHandler) {
      window.removeEventListener('resize', this._resizeHandler);
      this._resizeHandler = null;
    }
    if (this._localCacheInterval) {
      clearInterval(this._localCacheInterval);
      this._localCacheInterval = null;
    }
    this.closeFlyout();
  },

  strikeTargets: [
    '/master/paper',
    // '/master/expense_category',
    '/master/posting_area',
    '/master/delivery_time',
    // '/master/delivery',
  ], // add more segments if needed

  shouldStrike(href) {
    const p = this._safePath(href);
    const toAbs = (seg) => this._safePath(this.makeHref(seg));
    return this.strikeTargets.some((seg) => {
      const base = toAbs(seg);
      return p === base || p.startsWith(base + '/');
    });
  },

  // ---------- category caching / versioning (MERGED ENDPOINT) ----------

  async _fetchAndCacheAllMainCategories(tenantName, cacheKey, versionKey, forcedVersion = null) {
    const res = await window.axios.get(`/api/backend/${tenantName}/product-main-categories`, {
      params: { per_page: 'all', search: '', page: 1 },
    });

    const root = res?.data;
    const raw = root?.data; // this is what you logged: {0: {...}, 1: {...}, ..., version: 1}

    let items = [];
    let apiVersion = forcedVersion ?? null;

    if (raw && Array.isArray(raw.data)) {
      // Pattern: { data: [...], version?: x }
      items = raw.data;
      if (!apiVersion) apiVersion = raw.version ?? root.version ?? null;
    } else if (Array.isArray(raw)) {
      // Pattern: raw is already an array
      items = raw;
      if (!apiVersion) apiVersion = root.version ?? null;
    } else if (raw && typeof raw === 'object') {
      // Pattern: { 0: {...}, 1: {...}, ..., version: 1 }
      const { version, ...rest } = raw;
      items = Object.values(rest).filter((v) => v && typeof v === 'object');
      if (!apiVersion) apiVersion = version ?? root.version ?? null;
    } else {
      console.warn('Sidebar categories API returned unexpected data:', raw);
    }

    // Fallback version if still null/undefined
    apiVersion = apiVersion ?? '';

    // console.log('Sidebar categories raw items:', items);
    // console.log('Sidebar categories version:', apiVersion);

    const normalized = items
      .filter((c) => !!c) // just drop null/undefined
      .map((c) => ({
        id: c.id,
        name: c.name,
        code: c.code ?? null,
        sort_order: c.sort_order ?? 999,
        // If API doesn't send these, assume active + product
        type: c.type ?? 'product',
        is_active: c.is_active ?? true,
      }))
      .filter((c) => c.is_active); // now safe

    const product = normalized.filter((c) => c.type === 'product').sort((a, b) => a.sort_order - b.sort_order);

    const form = normalized.filter((c) => c.type === 'dynamic_form').sort((a, b) => a.sort_order - b.sort_order);

    this.mainCategoryCache = product;
    this.formMainCategoryCache = form;

    // Store cache
    localStorage.setItem(versionKey, String(apiVersion || ''));
    localStorage.setItem(cacheKey, JSON.stringify({ product, form, version: apiVersion }));

    return { product, form };
  },
  async loadAllMainCategoriesOnce() {
    const tenantName = window.tenant?.tenant_name || '';
    const cacheKey = `sidebar:all_main_categories:${tenantName}`;
    const versionKey = `sidebar:main_categories_version:${tenantName}`;

    // 1. In-memory cache already set
    if (this.mainCategoryCache && this.formMainCategoryCache) {
      return { product: this.mainCategoryCache, form: this.formMainCategoryCache };
    }

    // 2. If a fetch is in progress, reuse it
    if (this._allMainCategoriesPromise) {
      return this._allMainCategoriesPromise;
    }

    this._allMainCategoriesPromise = (async () => {
      let parsedCache = null;
      const cachedVersion = localStorage.getItem(versionKey) || '';
      const cachedData = localStorage.getItem(cacheKey);

      if (cachedData) {
        try {
          parsedCache = JSON.parse(cachedData);
        } catch {
          parsedCache = null;
        }
      }

      // (A) no cache or no version: fetch once
      if (!parsedCache || !cachedVersion) {
        try {
          return await this._fetchAndCacheAllMainCategories(tenantName, cacheKey, versionKey);
        } catch (e) {
          console.error('Sidebar main categories full fetch failed:', e);
          return { product: [], form: [] };
        }
      }

      // (B) we have cache + version → check version api
      try {
        const verRes = await window.axios.get(`/api/backend/${tenantName}/product-main-category/version`, {
          params: { t: Date.now() }, // avoid proxy cache if needed
        });

        const apiVersion = String(verRes?.data?.version ?? '');

        // unchanged → use cache only
        if (apiVersion && apiVersion === cachedVersion) {
          this.mainCategoryCache = parsedCache.product || [];
          this.formMainCategoryCache = parsedCache.form || [];
          return parsedCache;
        }

        // changed → fetch all + overwrite cache
        return await this._fetchAndCacheAllMainCategories(tenantName, cacheKey, versionKey, apiVersion);
      } catch (e) {
        console.warn('Sidebar main categories version check failed, falling back to cache:', e);

        if (parsedCache) {
          this.mainCategoryCache = parsedCache.product || [];
          this.formMainCategoryCache = parsedCache.form || [];
          return parsedCache;
        }

        // no cache and version check failed → final fallback
        try {
          return await this._fetchAndCacheAllMainCategories(tenantName, cacheKey, versionKey);
        } catch (err) {
          console.error('Sidebar main categories full fetch failed (fallback):', err);
          return { product: [], form: [] };
        }
      }
    })();

    try {
      return await this._allMainCategoriesPromise;
    } finally {
      // allow future refetch after invalidation
      this._allMainCategoriesPromise = null;
    }
  },

  async loadMainCategoriesOnce() {
    const { product } = await this.loadAllMainCategoriesOnce();
    return product;
  },

  async loadFormMainCategoriesOnce() {
    const { form } = await this.loadAllMainCategoriesOnce();
    return form;
  },
});
