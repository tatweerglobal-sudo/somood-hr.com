(() => {
  'use strict';

  const API_BASE = '../api';
  const LANG_KEY = 'somood-jm-lang';

  const SECTORS = [
    ['الهندسة', 'Engineering'],
    ['المقاولات والتشييد', 'Construction'],
    ['الصناعة والإنتاج', 'Manufacturing'],
    ['البترول والطاقة', 'Oil & energy'],
    ['الصيانة والفنيون', 'Technical trades'],
    ['الفنادق والسياحة', 'Hospitality'],
    ['المطاعم والإعاشة', 'Catering'],
    ['الزراعة', 'Agriculture'],
    ['القطاع الطبي', 'Healthcare'],
    ['الإدارة والمحاسبة', 'Administration & finance'],
    ['تكنولوجيا المعلومات', 'IT'],
    ['النقل واللوجستيات', 'Logistics'],
    ['التعليم والتدريب', 'Education'],
    ['الخدمات العامة', 'Facilities services'],
    ['المبيعات والتجارة', 'Sales & retail'],
  ];

  const MARKETS = [
    ['مصر', 'Egypt'],
    ['السعودية', 'Saudi Arabia'],
    ['ليبيا', 'Libya'],
    ['الإمارات', 'UAE'],
    ['العراق', 'Iraq'],
    ['الجزائر', 'Algeria'],
    ['صربيا', 'Serbia'],
    ['أوروبا', 'Europe'],
  ];

  const CURRENCIES = ['EGP', 'SAR', 'AED', 'LYD', 'IQD', 'DZD', 'KWD', 'QAR', 'OMR', 'BHD', 'USD', 'EUR'];

  const state = {
    lang: localStorage.getItem(LANG_KEY) === 'en' ? 'en' : 'ar',
    csrfToken: '',
    authenticated: false,
    user: null,
    view: 'overview', // overview | jobs | editor | backup | settings
    stats: { total: 0, published: 0, draft: 0, hidden: 0, closed: 0, archived: 0, urgent: 0, featured: 0, expiringSoon: 0 },
    jobs: [],
    auditLogs: [],
    filters: { q: '', status: '', type: '', sector: '', m: '', urgent: '', featured: '' },
    pagination: { page: 1, limit: 15, total: 0, totalPages: 1 },
    editingJob: null,
    uploading: false,
    saving: false,
    loadingJobs: false,
    sidebarOpen: false,
    configError: '',
    loginError: '',
  };

  const en = () => state.lang === 'en';
  const T = (ar, eng) => (en() ? eng : ar);
  const E = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function safeImgSrc(url) {
    if (!url) return '';
    const u = String(url).trim();
    if (/^(javascript|data|vbscript|file):/i.test(u)) return '';
    if (/^(assets|uploads\/jobs|api\/media)\/[A-Za-z0-9._/-]+$/.test(u) && !u.includes('..')) return '../' + u;
    if (/^https?:\/\//i.test(u)) return u;
    return '';
  }

  function toast(msg, type = 'info') {
    const box = document.getElementById('jm-toast-container');
    if (!box) return;
    const el = document.createElement('div');
    el.className = 'jm-toast ' + type;
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transition = 'opacity .25s';
      setTimeout(() => el.remove(), 260);
    }, 3600);
  }

  async function api(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({}, options.headers || {});
    if (state.csrfToken && ['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
      headers['X-CSRF-Token'] = state.csrfToken;
    }
    let body = options.body;
    if (body && !(body instanceof FormData) && typeof body === 'object') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }

    const res = await fetch(API_BASE + path, {
      method,
      headers,
      body,
      credentials: 'same-origin',
    });

    const ct = res.headers.get('content-type') || '';
    const data = ct.includes('application/json') ? await res.json() : { ok: false, error: 'Invalid server response' };

    if (!res.ok) {
      if (res.status === 401 && path !== '/auth/login') {
        state.authenticated = false;
        state.user = null;
        render();
      }
      const err = new Error(data.error || T('حدث خطأ في الاتصال بالخادم.', 'Server request failed.'));
      err.status = res.status;
      err.code = data.code || '';
      err.fields = data.fields || null;
      throw err;
    }
    return data;
  }

  function statusLabel(s) {
    const map = {
      published: T('منشورة', 'Published'),
      draft: T('مسودة', 'Draft'),
      hidden: T('مخفية', 'Hidden'),
      closed: T('مغلقة', 'Closed'),
      archived: T('مؤرشفة', 'Archived'),
    };
    return map[s] || s;
  }

  function typeLabel(t) {
    const map = {
      local: T('داخل مصر', 'Egypt (Local)'),
      international: T('خارج مصر', 'Abroad'),
      both: T('داخلي وخارجي', 'Egypt & Abroad'),
    };
    return map[t] || t;
  }

  function benefitLabel(v) {
    if (v === 'yes') return T('متوفر', 'Provided');
    if (v === 'no') return T('غير متوفر', 'Not provided');
    return '';
  }

  function jobLocationText(j) {
    const parts = [];
    if (j.countryAr || j.countryEn) {
      parts.push(T(j.countryAr || j.countryEn, j.countryEn || j.countryAr));
    } else if (j.marketIndex !== null && j.marketIndex !== undefined && MARKETS[j.marketIndex]) {
      parts.push(T(MARKETS[j.marketIndex][0], MARKETS[j.marketIndex][1]));
    } else {
      parts.push(typeLabel(j.employmentType));
    }
    if (j.cityAr || j.cityEn) {
      parts.push(T(j.cityAr || j.cityEn, j.cityEn || j.cityAr));
    }
    return parts.join(' — ');
  }

  function emptyJobDraft() {
    return {
      id: null,
      slug: '',
      titleAr: '',
      titleEn: '',
      descriptionAr: '',
      descriptionEn: '',
      employmentType: 'both',
      marketIndex: '',
      countryAr: '',
      countryEn: '',
      cityAr: '',
      cityEn: '',
      sectorId: 0,
      specialtyAr: '',
      specialtyEn: '',
      employerName: '',
      hideEmployer: false,
      headcount: '',
      salaryText: '',
      currency: '',
      experienceYears: '',
      qualificationAr: '',
      qualificationEn: '',
      requirementsAr: '',
      requirementsEn: '',
      housingStatus: 'unspecified',
      mealsStatus: 'unspecified',
      transportStatus: 'unspecified',
      extraBenefitsAr: '',
      extraBenefitsEn: '',
      interviewDate: '',
      interviewLocationAr: '',
      interviewLocationEn: '',
      publishedAt: new Date().toISOString().slice(0, 10),
      expiresAt: '',
      imageUrl: '',
      status: 'published',
      isFeatured: false,
      featuredOrder: 0,
      isUrgent: false,
      aliases: [],
    };
  }

  async function refreshData() {
    if (!state.authenticated) return;
    state.loadingJobs = true;
    try {
      const params = new URLSearchParams();
      Object.entries(state.filters).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) params.set(k, v);
      });
      params.set('page', String(state.pagination.page || 1));
      params.set('limit', String(state.pagination.limit || 15));
      const qs = params.toString();
      const [statsRes, jobsRes] = await Promise.all([
        api('/admin/stats'),
        api('/admin/jobs' + (qs ? '?' + qs : '')),
      ]);
      state.stats = statsRes.stats || state.stats;
      state.jobs = jobsRes.jobs || [];
      if (jobsRes.pagination) state.pagination = jobsRes.pagination;
    } catch (err) {
      toast(err.message, 'error');
    } finally {
      state.loadingJobs = false;
      render();
    }
  }

  async function loadAudit() {
    try {
      const res = await api('/admin/audit');
      state.auditLogs = res.logs || [];
      render();
    } catch {
      // non-fatal
    }
  }

  async function init() {
    applyLang();
    try {
      const me = await api('/auth/me');
      state.csrfToken = me.csrfToken || '';
      state.authenticated = Boolean(me.authenticated);
      state.user = me.user || null;
      if (state.authenticated) {
        await refreshData();
        return;
      }
    } catch (err) {
      state.configError = err.message;
    }
    render();
  }

  function applyLang() {
    document.documentElement.lang = state.lang;
    document.documentElement.dir = en() ? 'ltr' : 'rtl';
    document.title = T('SOMOOD Job Manager | إدارة الوظائف', 'SOMOOD Job Manager | Jobs Admin');
  }

  function toggleLang() {
    state.lang = en() ? 'ar' : 'en';
    localStorage.setItem(LANG_KEY, state.lang);
    applyLang();
    render();
  }

  function setView(view, presetFilters = null) {
    state.view = view;
    state.sidebarOpen = false;
    if (presetFilters) {
      state.filters = Object.assign({ q: '', status: '', type: '', sector: '', m: '', urgent: '', featured: '' }, presetFilters);
      state.pagination.page = 1;
    }
    if (view === 'editor' && !state.editingJob) {
      state.editingJob = emptyJobDraft();
    }
    if (view === 'jobs' || view === 'overview') {
      refreshData();
      return;
    }
    if (view === 'settings') {
      loadAudit();
    }
    render();
  }

  function openNewJob() {
    state.editingJob = emptyJobDraft();
    state.view = 'editor';
    state.sidebarOpen = false;
    render();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function openEditJob(id) {
    try {
      const res = await api('/admin/jobs/' + id);
      state.editingJob = Object.assign(emptyJobDraft(), res.job);
      state.editingJob.marketIndex = res.job.marketIndex === null || res.job.marketIndex === undefined ? '' : String(res.job.marketIndex);
      state.editingJob.headcount = res.job.headcount === null || res.job.headcount === undefined ? '' : String(res.job.headcount);
      state.editingJob.interviewDate = res.job.interviewDate ? String(res.job.interviewDate).replace(' ', 'T').slice(0, 16) : '';
      state.view = 'editor';
      state.sidebarOpen = false;
      render();
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  function closeModal() {
    const m = document.getElementById('jm-modal-root');
    if (m) m.innerHTML = '';
  }

  function showConfirm({ title, message, confirmLabel, danger = true, onConfirm }) {
    const root = document.getElementById('jm-modal-root');
    root.innerHTML = `
      <div class="jm-modal-backdrop" role="dialog" aria-modal="true">
        <div class="jm-modal">
          <div class="jm-modal-head">
            <h3>${E(title)}</h3>
            <button type="button" class="jm-btn jm-btn-ghost jm-btn-icon" data-close-modal aria-label="Close">✕</button>
          </div>
          <div class="jm-modal-body"><p style="margin:0;color:var(--jm-ink)">${E(message)}</p></div>
          <div class="jm-modal-foot">
            <button type="button" class="jm-btn jm-btn-outline" data-close-modal>${T('إلغاء', 'Cancel')}</button>
            <button type="button" class="jm-btn ${danger ? 'jm-btn-danger' : 'jm-btn-emerald'}" id="jm-confirm-ok">${E(confirmLabel)}</button>
          </div>
        </div>
      </div>`;
    root.querySelectorAll('[data-close-modal]').forEach((b) => b.addEventListener('click', closeModal));
    root.querySelector('#jm-confirm-ok').addEventListener('click', async () => {
      closeModal();
      await onConfirm();
    });
  }

  function showPreview(job, previewLang = state.lang) {
    const pEn = previewLang === 'en';
    const pT = (a, b) => (pEn ? b : a);
    const title = pT(job.titleAr || job.titleEn, job.titleEn || job.titleAr) || pT('بدون عنوان', 'Untitled');
    const desc = pT(job.descriptionAr, job.descriptionEn);
    const qual = pT(job.qualificationAr, job.qualificationEn);
    const reqs = pT(job.requirementsAr, job.requirementsEn);
    const extra = pT(job.extraBenefitsAr, job.extraBenefitsEn);
    const specialty = pT(job.specialtyAr, job.specialtyEn);
    const interviewLoc = pT(job.interviewLocationAr, job.interviewLocationEn);
    const sec = SECTORS[Number(job.sectorId)] || SECTORS[0];
    const img = safeImgSrc(job.imageUrl);

    const meta = [];
    meta.push([pT('نوع التوظيف', 'Scope'), pEn
      ? ({ local: 'Egypt', international: 'Abroad', both: 'Egypt & Abroad' }[job.employmentType] || '')
      : ({ local: 'داخل مصر', international: 'خارج مصر', both: 'داخل مصر وخارجها' }[job.employmentType] || '')]);
    meta.push([pT('القطاع', 'Sector'), pT(sec[0], sec[1])]);
    if (specialty) meta.push([pT('التخصص', 'Specialty'), specialty]);
    const loc = jobLocationText(job);
    if (loc) meta.push([pT('الموقع', 'Location'), loc]);
    if (!job.hideEmployer && job.employerName) meta.push([pT('جهة العمل', 'Employer'), job.employerName]);
    if (job.headcount) meta.push([pT('العدد المطلوب', 'Headcount'), String(job.headcount)]);
    if (job.salaryText) meta.push([pT('الراتب', 'Salary'), job.salaryText + (job.currency ? ' ' + job.currency : '')]);
    if (job.experienceYears) meta.push([pT('سنوات الخبرة', 'Experience'), job.experienceYears]);
    if (qual) meta.push([pT('المؤهل المطلوب', 'Qualification'), qual]);
    if (job.housingStatus && job.housingStatus !== 'unspecified') meta.push([pT('السكن', 'Housing'), job.housingStatus === 'yes' ? pT('متوفر', 'Provided') : pT('غير متوفر', 'Not provided')]);
    if (job.mealsStatus && job.mealsStatus !== 'unspecified') meta.push([pT('الإعاشة', 'Meals'), job.mealsStatus === 'yes' ? pT('متوفرة', 'Provided') : pT('غير متوفرة', 'Not provided')]);
    if (job.transportStatus && job.transportStatus !== 'unspecified') meta.push([pT('المواصلات', 'Transport'), job.transportStatus === 'yes' ? pT('متوفرة', 'Provided') : pT('غير متوفرة', 'Not provided')]);
    if (job.interviewDate) meta.push([pT('موعد المقابلة', 'Interview'), String(job.interviewDate).replace('T', ' ').slice(0, 16)]);
    if (interviewLoc) meta.push([pT('مكان المقابلة', 'Interview location'), interviewLoc]);
    if (job.publishedAt) meta.push([pT('تاريخ النشر', 'Published'), job.publishedAt]);
    if (job.expiresAt) meta.push([pT('ينتهي الإعلان', 'Expires'), job.expiresAt]);

    const root = document.getElementById('jm-modal-root');
    root.innerHTML = `
      <div class="jm-modal-backdrop" role="dialog" aria-modal="true">
        <div class="jm-modal jm-modal-lg" dir="${pEn ? 'ltr' : 'rtl'}">
          <div class="jm-modal-head">
            <h3>${T('معاينة الإعلان كما يظهر للزائر', 'Visitor preview')}</h3>
            <div style="display:flex;gap:8px;align-items:center">
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" id="jm-prev-lang">${pEn ? 'العربية' : 'English'}</button>
              <button type="button" class="jm-btn jm-btn-ghost jm-btn-icon" data-close-modal aria-label="Close">✕</button>
            </div>
          </div>
          <div class="jm-modal-body">
            <div class="jm-preview-hero">
              ${img ? `<img class="jm-preview-cover" src="${E(img)}" alt="${E(title)}">` : ''}
              <div class="jm-preview-body">
                <div class="jm-preview-tags">
                  <span class="jm-badge jm-badge-${E(job.status || 'draft')}">${statusLabel(job.status || 'draft')}</span>
                  ${job.isUrgent ? `<span class="jm-badge jm-badge-urgent">${pT('مطلوب عاجل', 'Urgent')}</span>` : ''}
                  ${job.isFeatured ? `<span class="jm-badge jm-badge-featured">${pT('وظيفة مميزة', 'Featured')}</span>` : ''}
                  ${job.hideEmployer && job.employerName ? `<span class="jm-badge jm-badge-hidden">${pT('اسم الشركة مخفي عن الزوار', 'Employer hidden from visitors')}</span>` : ''}
                </div>
                <h2 style="margin:0 0 8px;color:var(--jm-emerald);font-size:24px">${E(title)}</h2>
                <div class="jm-preview-grid">
                  ${meta.map(([k, v]) => `<div class="jm-meta-box"><small>${E(k)}</small><strong>${E(v)}</strong></div>`).join('')}
                </div>
                ${desc ? `<div style="margin-top:14px"><h4 style="margin:0 0 6px;color:var(--jm-emerald)">${pT('وصف الوظيفة', 'Job description')}</h4><p style="margin:0;white-space:pre-line;color:var(--jm-ink)">${E(desc)}</p></div>` : ''}
                ${reqs ? `<div style="margin-top:14px"><h4 style="margin:0 0 6px;color:var(--jm-emerald)">${pT('شروط التقديم', 'Requirements')}</h4><p style="margin:0;white-space:pre-line;color:var(--jm-ink)">${E(reqs)}</p></div>` : ''}
                ${extra ? `<div style="margin-top:14px"><h4 style="margin:0 0 6px;color:var(--jm-emerald)">${pT('مميزات إضافية', 'Additional benefits')}</h4><p style="margin:0;white-space:pre-line;color:var(--jm-ink)">${E(extra)}</p></div>` : ''}
              </div>
            </div>
          </div>
          <div class="jm-modal-foot">
            <button type="button" class="jm-btn jm-btn-outline" data-close-modal>${T('إغلاق المعاينة', 'Close preview')}</button>
          </div>
        </div>
      </div>`;
    root.querySelectorAll('[data-close-modal]').forEach((b) => b.addEventListener('click', closeModal));
    root.querySelector('#jm-prev-lang').addEventListener('click', () => showPreview(job, pEn ? 'ar' : 'en'));
  }

  function renderLogin() {
    return `
      <div class="jm-login-page">
        <div class="jm-login-brand">
          <div class="jm-login-logo">
            <img src="../assets/logo.webp" alt="SOMOOD">
            <div>
              <strong>SOMOOD Job Manager</strong>
              <span>${T('لوحة إدارة الوظائف المستقلة', 'Standalone Jobs Management Portal')}</span>
            </div>
          </div>
          <div class="jm-login-hero">
            <h1>${T('تحكّم كامل في إعلانات الوظائف', 'Full control over job listings')}<span>${T('بأمان وسرعة واحترافية', 'Secure, fast & effortless')}</span></h1>
            <p>${T('أضف الوظائف وعدّلها وانشرها وأرشفها مباشرةً على موقع صمود الإلكتروني دون تعديل الكود أو إعادة النشر.', 'Add, edit, publish and archive jobs directly on the SOMOOD website without touching code or redeploying.')}</p>
            <div class="jm-login-features">
              <div><i>✓</i>${T('مرتبط بقاعدة بيانات MariaDB/MySQL مستقلة وآمنة', 'Backed by a standalone MariaDB/MySQL database')}</div>
              <div><i>✓</i>${T('تحديث فوري لجميع صفحات الموقع والفلاتر والبحث', 'Instant sync across all website pages & filters')}</div>
              <div><i>✓</i>${T('حماية متكاملة: CSRF، جلسات مشفرة، وتحديد محاولات الدخول', 'Hardened security: CSRF, encrypted sessions & rate limiting')}</div>
            </div>
          </div>
          <div class="jm-login-footer">
            <span>© 2026 SOMOOD Recruitment</span>
            <a href="../">${T('← العودة إلى الموقع الرئيسي', 'Back to website →')}</a>
          </div>
        </div>
        <div class="jm-login-form-wrap">
          <div class="jm-login-card">
            <div class="jm-login-top">
              <span class="jm-badge jm-badge-featured">${T('للمدير فقط', 'Admin only')}</span>
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" id="jm-lang-btn">${T('English', 'العربية')}</button>
            </div>
            <h2>${T('تسجيل الدخول', 'Sign in')}</h2>
            <p class="jm-sub">${T('أدخل بيانات مدير الموقع للوصول إلى SOMOOD Job Manager', 'Enter administrator credentials to access SOMOOD Job Manager')}</p>
            ${state.configError ? `<div class="jm-alert jm-alert-warn">${E(state.configError)}</div>` : ''}
            ${state.loginError ? `<div class="jm-alert jm-alert-error">${E(state.loginError)}</div>` : ''}
            <form id="jm-login-form" autocomplete="on">
              <div class="jm-field" style="margin-bottom:14px">
                <label for="jm-username">${T('اسم المستخدم', 'Username')}</label>
                <input class="jm-input" id="jm-username" name="username" type="text" required autocomplete="username" placeholder="admin">
              </div>
              <div class="jm-field" style="margin-bottom:20px">
                <label for="jm-password">${T('كلمة المرور', 'Password')}</label>
                <div class="jm-pw-wrap">
                  <input class="jm-input" id="jm-password" name="password" type="password" required autocomplete="current-password" placeholder="••••••••••">
                  <button type="button" class="jm-pw-toggle" id="jm-toggle-pw">${T('عرض', 'Show')}</button>
                </div>
              </div>
              <button type="submit" class="jm-btn jm-btn-emerald" style="width:100%;padding:12px" id="jm-login-submit">
                ${T('دخول إلى لوحة التحكم', 'Sign in to dashboard')}
              </button>
            </form>
            <div style="margin-top:18px;text-align:center">
              <a href="../" style="font-size:13px;color:var(--jm-muted);font-weight:700">${T('العودة لموقع صمود', 'Return to SOMOOD website')}</a>
            </div>
          </div>
        </div>
      </div>`;
  }

  function renderSidebar() {
    const s = state.stats;
    const isFilter = (k, v) => state.view === 'jobs' && String(state.filters[k] || '') === String(v);
    const navBtn = (icon, label, active, badge, attrs) => `
      <button type="button" class="${active ? 'active' : ''}" ${attrs}>
        <span class="jm-nav-icon" aria-hidden="true">${icon}</span>
        <span>${E(label)}</span>
        ${badge !== null && badge !== undefined ? `<span class="jm-nav-badge">${E(badge)}</span>` : ''}
      </button>`;

    return `
      <div class="jm-sidebar-backdrop ${state.sidebarOpen ? 'open' : ''}" id="jm-backdrop"></div>
      <aside class="jm-sidebar ${state.sidebarOpen ? 'open' : ''}" aria-label="${T('القائمة الجانبية', 'Sidebar')}">
        <div class="jm-brand">
          <img src="../assets/logo.webp" alt="SOMOOD">
          <div>
            <strong>SOMOOD</strong>
            <span>${T('إدارة الوظائف', 'Job Manager')}</span>
          </div>
        </div>
        <nav class="jm-nav">
          <div class="jm-nav-group">${T('الإدارة', 'Management')}</div>
          ${navBtn('▦', T('لوحة التحكم', 'Overview'), state.view === 'overview', null, 'data-nav="overview"')}
          ${navBtn('≡', T('جميع الوظائف', 'All jobs'), state.view === 'jobs' && !state.filters.status && !state.filters.urgent && !state.filters.featured, s.total, 'data-nav="jobs"')}
          ${navBtn('＋', T('إضافة وظيفة جديدة', 'Add new job'), state.view === 'editor' && !state.editingJob?.id, null, 'data-nav="new"')}

          <div class="jm-nav-group">${T('عرض سريع', 'Quick views')}</div>
          ${navBtn('●', T('المنشورة', 'Published'), isFilter('status', 'published'), s.published, 'data-filter="status:published"')}
          ${navBtn('★', T('المميزة بالرئيسية', 'Featured'), isFilter('featured', '1'), s.featured, 'data-filter="featured:1"')}
          ${navBtn('!', T('الوظائف العاجلة', 'Urgent'), isFilter('urgent', '1'), s.urgent, 'data-filter="urgent:1"')}
          ${navBtn('✎', T('المسودات', 'Drafts'), isFilter('status', 'draft'), s.draft, 'data-filter="status:draft"')}
          ${navBtn('◌', T('المخفية', 'Hidden'), isFilter('status', 'hidden'), s.hidden, 'data-filter="status:hidden"')}
          ${navBtn('⊘', T('المغلقة', 'Closed'), isFilter('status', 'closed'), s.closed, 'data-filter="status:closed"')}
          ${navBtn('▤', T('الأرشيف', 'Archived'), isFilter('status', 'archived'), s.archived, 'data-filter="status:archived"')}

          <div class="jm-nav-group">${T('النظام', 'System')}</div>
          ${navBtn('⇪', T('النسخ الاحتياطي', 'Backup & restore'), state.view === 'backup', null, 'data-nav="backup"')}
          ${navBtn('⚙', T('إعدادات الحساب', 'Account & security'), state.view === 'settings', null, 'data-nav="settings"')}
        </nav>
        <div class="jm-sidebar-foot">
          <div class="jm-user-chip">
            <div class="jm-avatar">${E((state.user?.displayName || state.user?.username || 'A').charAt(0).toUpperCase())}</div>
            <div style="min-width:0">
              <strong style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${E(state.user?.displayName || 'مدير الموقع')}</strong>
              <small dir="ltr">${E(state.user?.username || '')}</small>
            </div>
          </div>
          <div style="display:flex;gap:8px">
            <a href="../" target="_blank" rel="noopener" class="jm-btn jm-btn-outline jm-btn-sm" style="flex:1;background:transparent;border-color:#ffffff33;color:#e4efe8">${T('عرض الموقع', 'View site')}</a>
            <button type="button" class="jm-btn jm-btn-danger-soft jm-btn-sm" id="jm-logout-btn">${T('خروج', 'Logout')}</button>
          </div>
        </div>
      </aside>`;
  }

  function renderStatsCards() {
    const s = state.stats;
    return `
      <div class="jm-stats-grid">
        <div class="jm-stat" data-filter="status:published"><strong>${s.published}</strong><span>${T('وظائف منشورة', 'Published')}</span></div>
        <div class="jm-stat is-urgent" data-filter="urgent:1"><strong>${s.urgent}</strong><span>${T('وظائف عاجلة', 'Urgent')}</span></div>
        <div class="jm-stat is-gold" data-filter="featured:1"><strong>${s.featured}</strong><span>${T('مميزة بالرئيسية', 'Featured')}</span></div>
        <div class="jm-stat is-muted" data-filter="status:draft"><strong>${s.draft}</strong><span>${T('مسودات', 'Drafts')}</span></div>
        <div class="jm-stat is-info" data-filter="status:closed"><strong>${s.closed}</strong><span>${T('مغلقة / منتهية', 'Closed')}</span></div>
        <div class="jm-stat is-muted" data-filter="status:archived"><strong>${s.archived}</strong><span>${T('مؤرشفة', 'Archived')}</span></div>
      </div>`;
  }

  function renderJobsTableRows(list) {
    if (!list.length) {
      return `<tr><td colspan="7"><div class="jm-empty">
        <h3>${T('لا توجد وظائف مطابقة', 'No matching jobs found')}</h3>
        <p>${T('جرّب تعديل الفلاتر أو أضف وظيفة جديدة الآن.', 'Adjust your filters or add a new job listing.')}</p>
        <button type="button" class="jm-btn jm-btn-emerald" data-nav="new">＋ ${T('إضافة وظيفة جديدة', 'Add new job')}</button>
      </div></td></tr>`;
    }

    return list.map((j) => {
      const img = safeImgSrc(j.imageUrl);
      const sec = SECTORS[Number(j.sectorId)] || SECTORS[0];
      const title = T(j.titleAr, j.titleEn);
      const altTitle = T(j.titleEn, j.titleAr);
      const canPublish = j.status !== 'published';
      const canArchive = j.status !== 'archived';
      return `
        <tr data-job-id="${j.id}">
          <td>
            <div class="jm-job-cell">
              ${img ? `<img class="jm-thumb" src="${E(img)}" alt="${E(title)}">` : `<div class="jm-thumb-empty">SM</div>`}
              <div style="min-width:0">
                <div class="jm-job-title">${E(title)}</div>
                <div class="jm-job-sub">${E(altTitle)}${j.headcount ? ` · ${E(j.headcount)} ${T('مطلوب', 'needed')}` : ''}</div>
              </div>
            </div>
          </td>
          <td>
            <div style="font-weight:700;color:var(--jm-ink)">${E(T(sec[0], sec[1]))}</div>
            <div class="jm-job-sub">${E(jobLocationText(j))}</div>
          </td>
          <td>
            <span class="jm-badge jm-badge-${E(j.status)}">${statusLabel(j.status)}</span>
            ${j.expiresAt ? `<div class="jm-job-sub">${T('ينتهي:', 'Ends:')} ${E(j.expiresAt)}</div>` : ''}
          </td>
          <td>
            ${j.salaryText ? `<strong>${E(j.salaryText)}</strong> ${E(j.currency || '')}` : `<span class="jm-job-sub">—</span>`}
            ${j.employerName ? `<div class="jm-job-sub">${E(j.employerName)}${j.hideEmployer ? ` (${T('مخفي', 'hidden')})` : ''}</div>` : ''}
          </td>
          <td>
            <button type="button" class="jm-toggle-chip ${j.isUrgent ? 'on-urgent' : ''}" data-action="toggle-urgent" data-id="${j.id}" data-val="${j.isUrgent ? 0 : 1}" title="${T('تبديل حالة عاجل', 'Toggle urgent')}">
              ${j.isUrgent ? '● ' + T('عاجل', 'Urgent') : T('عادي', 'Normal')}
            </button>
          </td>
          <td>
            <button type="button" class="jm-toggle-chip ${j.isFeatured ? 'on-featured' : ''}" data-action="toggle-featured" data-id="${j.id}" data-val="${j.isFeatured ? 0 : 1}" title="${T('إظهار/إخفاء في الرئيسية', 'Toggle featured')}">
              ${j.isFeatured ? '★ ' + T('مميزة', 'Featured') : T('غير مميزة', 'Standard')}
            </button>
          </td>
          <td>
            <div class="jm-row-actions">
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-action="preview" data-id="${j.id}" title="${T('معاينة', 'Preview')}">👁</button>
              <button type="button" class="jm-btn jm-btn-emerald jm-btn-sm" data-action="edit" data-id="${j.id}">${T('تعديل', 'Edit')}</button>
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-action="status" data-id="${j.id}" data-status="${canPublish ? 'published' : 'hidden'}">${canPublish ? T('نشر', 'Publish') : T('إخفاء', 'Hide')}</button>
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-action="duplicate" data-id="${j.id}" title="${T('نسخ الوظيفة', 'Duplicate')}">⧉</button>
              ${canArchive ? `<button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-action="status" data-id="${j.id}" data-status="archived" title="${T('أرشفة', 'Archive')}">▤</button>` : ''}
              <button type="button" class="jm-btn jm-btn-danger-soft jm-btn-sm" data-action="delete" data-id="${j.id}" title="${T('حذف', 'Delete')}">🗑</button>
            </div>
          </td>
        </tr>`;
    }).join('');
  }

  function renderOverview() {
    const recent = state.jobs.slice(0, 6);
    return `
      ${renderStatsCards()}
      ${state.stats.expiringSoon > 0 ? `<div class="jm-alert jm-alert-warn">${T(`تنبيه: هناك ${state.stats.expiringSoon} وظيفة ستنتهي صلاحيتها خلال 7 أيام.`, `Notice: ${state.stats.expiringSoon} job(s) will expire within 7 days.`)}</div>` : ''}
      <div class="jm-overview-grid">
        <div class="jm-card">
          <div class="jm-card-head">
            <h3>${T('أحدث الوظائف', 'Recent jobs')}</h3>
            <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-nav="jobs">${T('عرض الكل', 'View all')}</button>
          </div>
          <div class="jm-table-wrap">
            <table class="jm-table" style="min-width:600px">
              <thead><tr>
                <th>${T('الوظيفة', 'Job')}</th>
                <th>${T('الحالة', 'Status')}</th>
                <th>${T('إجراء', 'Action')}</th>
              </tr></thead>
              <tbody>
                ${recent.length ? recent.map((j) => `
                  <tr>
                    <td>
                      <div class="jm-job-title">${E(T(j.titleAr, j.titleEn))}</div>
                      <div class="jm-job-sub">${E(jobLocationText(j))} · ${E(T(SECTORS[j.sectorId]?.[0] || '', SECTORS[j.sectorId]?.[1] || ''))}</div>
                    </td>
                    <td>
                      <span class="jm-badge jm-badge-${E(j.status)}">${statusLabel(j.status)}</span>
                      ${j.isUrgent ? `<span class="jm-badge jm-badge-urgent">${T('عاجل', 'Urgent')}</span>` : ''}
                    </td>
                    <td>
                      <div class="jm-row-actions">
                        <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-action="preview" data-id="${j.id}">${T('معاينة', 'Preview')}</button>
                        <button type="button" class="jm-btn jm-btn-emerald jm-btn-sm" data-action="edit" data-id="${j.id}">${T('تعديل', 'Edit')}</button>
                      </div>
                    </td>
                  </tr>`).join('') : `<tr><td colspan="3"><div class="jm-empty">${T('لا توجد وظائف مسجلة بعد.', 'No jobs yet.')}</div></td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
        <div class="jm-card">
          <div class="jm-card-head"><h3>${T('إجراءات سريعة', 'Quick actions')}</h3></div>
          <div class="jm-card-body">
            <div class="jm-quick-actions">
              <button type="button" class="jm-quick-tile" data-nav="new"><strong>＋ ${T('إضافة وظيفة', 'Add job')}</strong><span>${T('إنشاء إعلان وظيفي جديد', 'Create a new vacancy')}</span></button>
              <button type="button" class="jm-quick-tile" data-filter="featured:1"><strong>★ ${T('الوظائف المميزة', 'Featured jobs')}</strong><span>${T('إدارة بطاقات الصفحة الرئيسية', 'Manage homepage cards')}</span></button>
              <button type="button" class="jm-quick-tile" data-filter="urgent:1"><strong>! ${T('الوظائف العاجلة', 'Urgent jobs')}</strong><span>${T('مراجعة الإعلانات ذات الأولوية', 'Review priority roles')}</span></button>
              <button type="button" class="jm-quick-tile" data-nav="backup"><strong>⇪ ${T('نسخ احتياطي', 'Backup')}</strong><span>${T('تصدير أو استعادة الوظائف', 'Export or restore JSON')}</span></button>
            </div>
            <div style="margin-top:16px;padding:13px 14px;background:var(--jm-ivory);border-radius:10px;border:1px solid var(--jm-line);font-size:13px;color:var(--jm-muted)">
              <strong style="color:var(--jm-emerald);display:block;margin-bottom:4px">${T('التقديم عبر واتساب الشركة', 'WhatsApp Applications')}</strong>
              <span dir="ltr">+201015341539</span> · <span dir="ltr">+201508796034</span>
            </div>
          </div>
        </div>
      </div>`;
  }

  function renderJobsList() {
    const f = state.filters;
    const pg = state.pagination || { page: 1, limit: 15, total: state.jobs.length, totalPages: 1 };
    return `
      ${renderStatsCards()}
      <div class="jm-card">
        <div class="jm-card-head">
          <h2>${T('إدارة الوظائف', 'Manage jobs')} (${pg.total})</h2>
          <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="jm-btn jm-btn-gold jm-btn-sm" data-nav="new">＋ ${T('إضافة وظيفة', 'Add job')}</button>
          </div>
        </div>
        <form class="jm-toolbar" id="jm-filter-form">
          <input class="jm-input" name="q" value="${E(f.q)}" placeholder="${T('بحث بالمسمى، الدولة، التخصص، الشركة...', 'Search title, country, employer...')}">
          <select class="jm-select" name="status">
            <option value="">${T('كل الحالات', 'All statuses')}</option>
            ${['published', 'draft', 'hidden', 'closed', 'archived'].map((s) => `<option value="${s}" ${f.status === s ? 'selected' : ''}>${statusLabel(s)}</option>`).join('')}
          </select>
          <select class="jm-select" name="type">
            <option value="">${T('كل الأنواع', 'All types')}</option>
            <option value="local" ${f.type === 'local' ? 'selected' : ''}>${T('داخل مصر', 'Egypt')}</option>
            <option value="international" ${f.type === 'international' ? 'selected' : ''}>${T('خارج مصر', 'Abroad')}</option>
            <option value="both" ${f.type === 'both' ? 'selected' : ''}>${T('داخلي وخارجي', 'Both')}</option>
          </select>
          <select class="jm-select" name="sector">
            <option value="">${T('كل القطاعات', 'All sectors')}</option>
            ${SECTORS.map((s, i) => `<option value="${i}" ${String(f.sector) === String(i) ? 'selected' : ''}>${E(T(s[0], s[1]))}</option>`).join('')}
          </select>
          <select class="jm-select" name="m">
            <option value="">${T('كل الأسواق', 'All markets')}</option>
            ${MARKETS.map((m, i) => `<option value="${i}" ${String(f.m) === String(i) ? 'selected' : ''}>${E(T(m[0], m[1]))}</option>`).join('')}
          </select>
          <div style="display:flex;gap:6px">
            <button type="submit" class="jm-btn jm-btn-emerald jm-btn-sm">${T('تطبيق', 'Apply')}</button>
            <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" id="jm-reset-filters">${T('مسح', 'Reset')}</button>
          </div>
        </form>
        <div class="jm-table-wrap">
          <table class="jm-table">
            <thead>
              <tr>
                <th>${T('الوظيفة', 'Job')}</th>
                <th>${T('القطاع والموقع', 'Sector & location')}</th>
                <th>${T('الحالة', 'Status')}</th>
                <th>${T('الراتب / الشركة', 'Salary / Employer')}</th>
                <th>${T('عاجل', 'Urgent')}</th>
                <th>${T('مميزة', 'Featured')}</th>
                <th>${T('الإجراءات', 'Actions')}</th>
              </tr>
            </thead>
            <tbody>${renderJobsTableRows(state.jobs)}</tbody>
          </table>
        </div>
        ${pg.totalPages > 1 ? `
        <div class="jm-pagination">
          <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-page="${pg.page - 1}" ${pg.page <= 1 ? 'disabled' : ''}>${T('السابق', 'Previous')}</button>
          <span>${T(`صفحة ${pg.page} من ${pg.totalPages} — الإجمالي ${pg.total} وظيفة`, `Page ${pg.page} of ${pg.totalPages} — ${pg.total} total`)}</span>
          <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" data-page="${pg.page + 1}" ${pg.page >= pg.totalPages ? 'disabled' : ''}>${T('التالي', 'Next')}</button>
        </div>` : ''}
      </div>`;
  }

  function renderEditor() {
    const j = state.editingJob || emptyJobDraft();
    const isEdit = Boolean(j.id);
    const img = safeImgSrc(j.imageUrl);
    const aliasesText = Array.isArray(j.aliases) ? j.aliases.join(', ') : '';

    return `
      <form id="jm-job-form" novalidate>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px;flex-wrap:wrap">
          <div>
            <h2 style="margin:0;color:var(--jm-emerald)">${isEdit ? T('تعديل وظيفة', 'Edit job') : T('إضافة وظيفة جديدة', 'Add new job')}</h2>
            <p style="margin:2px 0 0;color:var(--jm-muted);font-size:13.5px">${T('الحقول المميزة بعلامة * أساسية فقط. الحقول الفارغة لا تظهر للزائر.', 'Only * fields are required. Empty fields are automatically hidden from visitors.')}</p>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="jm-btn jm-btn-outline" id="jm-preview-draft">👁 ${T('معاينة قبل النشر', 'Preview')}</button>
            <button type="button" class="jm-btn jm-btn-outline" data-nav="jobs">${T('رجوع للقائمة', 'Back to list')}</button>
          </div>
        </div>

        <div class="jm-form-section">
          <div class="jm-form-section-head">
            <span class="jm-step-num">1</span>
            <div>
              <h3>${T('البيانات الأساسية والتصنيف', 'Basic information & classification')}</h3>
              <p>${T('المسمى الوظيفي بالعربية والإنجليزية ونطاق التوظيف والموقع', 'Bilingual job title, recruitment scope & location')}</p>
            </div>
          </div>
          <div class="jm-grid-2">
            <div class="jm-field">
              <label for="f-titleAr">${T('المسمى الوظيفي بالعربية', 'Job title (Arabic)')} <span class="req">*</span></label>
              <input class="jm-input" id="f-titleAr" name="titleAr" value="${E(j.titleAr)}" required maxlength="200" placeholder="مثال: مهندس مدني">
            </div>
            <div class="jm-field">
              <label for="f-titleEn">${T('المسمى الوظيفي بالإنجليزية', 'Job title (English)')} <span class="req">*</span></label>
              <input class="jm-input" id="f-titleEn" name="titleEn" dir="ltr" value="${E(j.titleEn)}" required maxlength="200" placeholder="e.g. Civil Engineer">
            </div>
            <div class="jm-field">
              <label for="f-employmentType">${T('نوع التوظيف', 'Employment type')} <span class="req">*</span></label>
              <select class="jm-select" id="f-employmentType" name="employmentType">
                <option value="local" ${j.employmentType === 'local' ? 'selected' : ''}>${T('داخلي (داخل مصر)', 'Local (Egypt)')}</option>
                <option value="international" ${j.employmentType === 'international' ? 'selected' : ''}>${T('خارجي (خارج مصر)', 'International (Abroad)')}</option>
                <option value="both" ${j.employmentType === 'both' ? 'selected' : ''}>${T('داخلي وخارجي', 'Both Egypt & Abroad')}</option>
              </select>
            </div>
            <div class="jm-field">
              <label for="f-sectorId">${T('القطاع', 'Sector')} <span class="req">*</span></label>
              <select class="jm-select" id="f-sectorId" name="sectorId">
                ${SECTORS.map((s, i) => `<option value="${i}" ${Number(j.sectorId) === i ? 'selected' : ''}>${E(T(s[0], s[1]))}</option>`).join('')}
              </select>
            </div>
            <div class="jm-field">
              <label for="f-specialtyAr">${T('التخصص بالعربية (اختياري)', 'Specialty AR (optional)')}</label>
              <input class="jm-input" id="f-specialtyAr" name="specialtyAr" value="${E(j.specialtyAr)}" placeholder="مثال: إنشاءات خرسانية">
            </div>
            <div class="jm-field">
              <label for="f-specialtyEn">${T('التخصص بالإنجليزية (اختياري)', 'Specialty EN (optional)')}</label>
              <input class="jm-input" id="f-specialtyEn" name="specialtyEn" dir="ltr" value="${E(j.specialtyEn)}" placeholder="e.g. Concrete structures">
            </div>
            <div class="jm-field">
              <label for="f-marketIndex">${T('سوق التوظيف / الدولة الرئيسية (اختياري)', 'Market / primary country (optional)')}</label>
              <select class="jm-select" id="f-marketIndex" name="marketIndex">
                <option value="">${T('غير محددة بدولة واحدة', 'Not restricted to one country')}</option>
                ${MARKETS.map((m, i) => `<option value="${i}" ${String(j.marketIndex) === String(i) ? 'selected' : ''}>${E(T(m[0], m[1]))}</option>`).join('')}
              </select>
            </div>
            <div class="jm-field">
              <label for="f-countryAr">${T('اسم الدولة بالعربية (اختياري)', 'Country name AR (optional)')}</label>
              <input class="jm-input" id="f-countryAr" name="countryAr" value="${E(j.countryAr)}" placeholder="يُستخدم إن لم تُختر من القائمة أو للتفصيل">
            </div>
            <div class="jm-field">
              <label for="f-countryEn">${T('اسم الدولة بالإنجليزية (اختياري)', 'Country name EN (optional)')}</label>
              <input class="jm-input" id="f-countryEn" name="countryEn" dir="ltr" value="${E(j.countryEn)}" placeholder="e.g. Saudi Arabia">
            </div>
            <div class="jm-field">
              <label for="f-cityAr">${T('المدينة بالعربية (اختياري)', 'City AR (optional)')}</label>
              <input class="jm-input" id="f-cityAr" name="cityAr" value="${E(j.cityAr)}" placeholder="مثال: الرياض / القاهرة">
            </div>
            <div class="jm-field">
              <label for="f-cityEn">${T('المدينة بالإنجليزية (اختياري)', 'City EN (optional)')}</label>
              <input class="jm-input" id="f-cityEn" name="cityEn" dir="ltr" value="${E(j.cityEn)}" placeholder="e.g. Riyadh / Cairo">
            </div>
            <div class="jm-field">
              <label for="f-headcount">${T('عدد العمالة المطلوبة (اختياري)', 'Headcount (optional)')}</label>
              <input class="jm-input" id="f-headcount" name="headcount" type="number" min="1" max="100000" value="${E(j.headcount)}" placeholder="مثال: 10">
            </div>
          </div>
        </div>

        <div class="jm-form-section">
          <div class="jm-form-section-head">
            <span class="jm-step-num">2</span>
            <div>
              <h3>${T('الوصف وشروط التقديم', 'Description & requirements')}</h3>
              <p>${T('تفاصيل الدور الوظيفي والمؤهلات وسنوات الخبرة', 'Role details, qualifications & experience')}</p>
            </div>
          </div>
          <div class="jm-grid-2">
            <div class="jm-field">
              <label for="f-descriptionAr">${T('وصف الوظيفة بالعربية', 'Description (Arabic)')}</label>
              <textarea class="jm-textarea" id="f-descriptionAr" name="descriptionAr" rows="4">${E(j.descriptionAr)}</textarea>
            </div>
            <div class="jm-field">
              <label for="f-descriptionEn">${T('وصف الوظيفة بالإنجليزية', 'Description (English)')}</label>
              <textarea class="jm-textarea" id="f-descriptionEn" name="descriptionEn" dir="ltr" rows="4">${E(j.descriptionEn)}</textarea>
            </div>
            <div class="jm-field">
              <label for="f-experienceYears">${T('سنوات الخبرة (اختياري)', 'Years of experience (optional)')}</label>
              <input class="jm-input" id="f-experienceYears" name="experienceYears" value="${E(j.experienceYears)}" placeholder="مثال: 3 - 5 سنوات">
            </div>
            <div class="jm-field">
              <label for="f-qualificationAr">${T('المؤهل المطلوب بالعربية (اختياري)', 'Qualification AR (optional)')}</label>
              <input class="jm-input" id="f-qualificationAr" name="qualificationAr" value="${E(j.qualificationAr)}" placeholder="مثال: بكالوريوس هندسة">
            </div>
            <div class="jm-field">
              <label for="f-qualificationEn">${T('المؤهل المطلوب بالإنجليزية (اختياري)', 'Qualification EN (optional)')}</label>
              <input class="jm-input" id="f-qualificationEn" name="qualificationEn" dir="ltr" value="${E(j.qualificationEn)}" placeholder="e.g. Bachelor of Engineering">
            </div>
            <div class="jm-field full"></div>
            <div class="jm-field">
              <label for="f-requirementsAr">${T('شروط التقديم بالعربية (اختياري)', 'Requirements AR (optional)')}</label>
              <textarea class="jm-textarea" id="f-requirementsAr" name="requirementsAr" rows="3">${E(j.requirementsAr)}</textarea>
            </div>
            <div class="jm-field">
              <label for="f-requirementsEn">${T('شروط التقديم بالإنجليزية (اختياري)', 'Requirements EN (optional)')}</label>
              <textarea class="jm-textarea" id="f-requirementsEn" name="requirementsEn" dir="ltr" rows="3">${E(j.requirementsEn)}</textarea>
            </div>
          </div>
        </div>

        <div class="jm-form-section">
          <div class="jm-form-section-head">
            <span class="jm-step-num">3</span>
            <div>
              <h3>${T('جهة العمل والراتب والمزايا والمقابلة', 'Employer, compensation, benefits & interview')}</h3>
              <p>${T('جميع الحقول هنا اختيارية ولا تظهر للزائر إن تُركت فارغة', 'All fields here are optional and hidden if left blank')}</p>
            </div>
          </div>
          <div class="jm-grid-3">
            <div class="jm-field" style="grid-column:span 2">
              <label for="f-employerName">${T('اسم الشركة صاحبة العمل (اختياري)', 'Employer name (optional)')}</label>
              <input class="jm-input" id="f-employerName" name="employerName" value="${E(j.employerName)}" placeholder="اسم الشركة">
            </div>
            <div class="jm-field" style="justify-content:end">
              <label class="jm-check-card">
                <input type="checkbox" name="hideEmployer" ${j.hideEmployer ? 'checked' : ''}>
                <div>
                  <strong>${T('إخفاء اسم الشركة للزوار', 'Hide employer name')}</strong>
                  <span>${T('يظهر لك في اللوحة فقط', 'Admin only')}</span>
                </div>
              </label>
            </div>
            <div class="jm-field" style="grid-column:span 2">
              <label for="f-salaryText">${T('الراتب (اختياري)', 'Salary (optional)')}</label>
              <input class="jm-input" id="f-salaryText" name="salaryText" value="${E(j.salaryText)}" placeholder="مثال: 4000 - 5500 أو يحدد بعد المقابلة">
            </div>
            <div class="jm-field">
              <label for="f-currency">${T('العملة', 'Currency')}</label>
              <select class="jm-select" id="f-currency" name="currency">
                <option value="">${T('—', '—')}</option>
                ${CURRENCIES.map((c) => `<option value="${c}" ${j.currency === c ? 'selected' : ''}>${c}</option>`).join('')}
              </select>
            </div>
            <div class="jm-field">
              <label for="f-housingStatus">${T('السكن', 'Housing')}</label>
              <select class="jm-select" id="f-housingStatus" name="housingStatus">
                <option value="unspecified" ${j.housingStatus === 'unspecified' ? 'selected' : ''}>${T('غير محدد (إخفاء)', 'Unspecified (hide)')}</option>
                <option value="yes" ${j.housingStatus === 'yes' ? 'selected' : ''}>${T('متوفر', 'Provided')}</option>
                <option value="no" ${j.housingStatus === 'no' ? 'selected' : ''}>${T('غير متوفر', 'Not provided')}</option>
              </select>
            </div>
            <div class="jm-field">
              <label for="f-mealsStatus">${T('الإعاشة', 'Meals')}</label>
              <select class="jm-select" id="f-mealsStatus" name="mealsStatus">
                <option value="unspecified" ${j.mealsStatus === 'unspecified' ? 'selected' : ''}>${T('غير محدد (إخفاء)', 'Unspecified (hide)')}</option>
                <option value="yes" ${j.mealsStatus === 'yes' ? 'selected' : ''}>${T('متوفرة', 'Provided')}</option>
                <option value="no" ${j.mealsStatus === 'no' ? 'selected' : ''}>${T('غير متوفرة', 'Not provided')}</option>
              </select>
            </div>
            <div class="jm-field">
              <label for="f-transportStatus">${T('المواصلات', 'Transportation')}</label>
              <select class="jm-select" id="f-transportStatus" name="transportStatus">
                <option value="unspecified" ${j.transportStatus === 'unspecified' ? 'selected' : ''}>${T('غير محدد (إخفاء)', 'Unspecified (hide)')}</option>
                <option value="yes" ${j.transportStatus === 'yes' ? 'selected' : ''}>${T('متوفرة', 'Provided')}</option>
                <option value="no" ${j.transportStatus === 'no' ? 'selected' : ''}>${T('غير متوفرة', 'Not provided')}</option>
              </select>
            </div>
          </div>
          <div class="jm-grid-2" style="margin-top:16px">
            <div class="jm-field">
              <label for="f-extraBenefitsAr">${T('مميزات إضافية بالعربية (اختياري)', 'Additional benefits AR')}</label>
              <textarea class="jm-textarea" id="f-extraBenefitsAr" name="extraBenefitsAr" rows="2">${E(j.extraBenefitsAr)}</textarea>
            </div>
            <div class="jm-field">
              <label for="f-extraBenefitsEn">${T('مميزات إضافية بالإنجليزية (اختياري)', 'Additional benefits EN')}</label>
              <textarea class="jm-textarea" id="f-extraBenefitsEn" name="extraBenefitsEn" dir="ltr" rows="2">${E(j.extraBenefitsEn)}</textarea>
            </div>
            <div class="jm-field">
              <label for="f-interviewDate">${T('موعد المقابلة (اختياري)', 'Interview date & time')}</label>
              <input class="jm-input" id="f-interviewDate" name="interviewDate" type="datetime-local" value="${E(j.interviewDate)}">
            </div>
            <div class="jm-field">
              <label for="f-interviewLocationAr">${T('مكان المقابلة بالعربية (اختياري)', 'Interview location AR')}</label>
              <input class="jm-input" id="f-interviewLocationAr" name="interviewLocationAr" value="${E(j.interviewLocationAr)}" placeholder="مثال: مقر الشركة بالدقي">
            </div>
            <div class="jm-field">
              <label for="f-interviewLocationEn">${T('مكان المقابلة بالإنجليزية (اختياري)', 'Interview location EN')}</label>
              <input class="jm-input" id="f-interviewLocationEn" name="interviewLocationEn" dir="ltr" value="${E(j.interviewLocationEn)}" placeholder="e.g. SOMOOD Dokki office">
            </div>
            <div class="jm-field">
              <label for="f-aliases">${T('كلمات بحث بديلة (اختياري، مفصولة بفاصلة)', 'Search keywords / aliases (comma-separated)')}</label>
              <input class="jm-input" id="f-aliases" name="aliases" value="${E(aliasesText)}" placeholder="مهندس, civil, حداد...">
            </div>
          </div>
        </div>

        <div class="jm-form-section">
          <div class="jm-form-section-head">
            <span class="jm-step-num">4</span>
            <div>
              <h3>${T('الصورة وحالة النشر', 'Image & publishing settings')}</h3>
              <p>${T('ارفع صورة الوظيفة وتحكم في ظهورها بالصفحة الرئيسية وتاريخ الانتهاء التلقائي', 'Upload job image, homepage visibility & auto-expiry date')}</p>
            </div>
          </div>
          <div class="jm-upload-box" style="margin-bottom:20px">
            <div class="jm-upload-preview" id="jm-img-preview">
              ${img ? `<img src="${E(img)}" alt="">` : `<span>${T('لا توجد صورة مرفوعة', 'No image selected')}</span>`}
            </div>
            <div class="jm-upload-actions">
              <input type="hidden" name="imageUrl" id="f-imageUrl" value="${E(j.imageUrl || '')}">
              <div class="jm-upload-btns">
                <label class="jm-btn jm-btn-emerald" style="margin:0">
                  <input type="file" id="jm-image-input" accept="image/jpeg,image/png,image/webp" hidden>
                  ${state.uploading ? T('جاري الرفع...', 'Uploading...') : T('رفع / استبدال صورة', 'Upload / replace image')}
                </label>
                ${j.imageUrl ? `<button type="button" class="jm-btn jm-btn-danger-soft jm-btn-sm" id="jm-remove-img">${T('إزالة الصورة', 'Remove image')}</button>` : ''}
              </div>
              <span class="jm-help">${T('الصيغ المسموحة: JPG, PNG, WEBP — الحد الأقصى 3 ميجابايت. يتم فحص الملف أمنيًا قبل حفظه.', 'Allowed formats: JPG, PNG, WEBP — max 3 MB. Files are validated and sanitized server-side.')}</span>
            </div>
          </div>
          <div class="jm-grid-3">
            <div class="jm-field">
              <label for="f-status">${T('حالة الوظيفة', 'Job status')}</label>
              <select class="jm-select" id="f-status" name="status">
                <option value="published" ${j.status === 'published' ? 'selected' : ''}>${T('منشورة (ظاهرة بالموقع)', 'Published (live)')}</option>
                <option value="draft" ${j.status === 'draft' ? 'selected' : ''}>${T('مسودة', 'Draft')}</option>
                <option value="hidden" ${j.status === 'hidden' ? 'selected' : ''}>${T('مخفية مؤقتًا', 'Hidden')}</option>
                <option value="closed" ${j.status === 'closed' ? 'selected' : ''}>${T('مغلقة', 'Closed')}</option>
                <option value="archived" ${j.status === 'archived' ? 'selected' : ''}>${T('مؤرشفة', 'Archived')}</option>
              </select>
            </div>
            <div class="jm-field">
              <label for="f-publishedAt">${T('تاريخ النشر', 'Publish date')}</label>
              <input class="jm-input" id="f-publishedAt" name="publishedAt" type="date" value="${E(j.publishedAt || '')}">
            </div>
            <div class="jm-field">
              <label for="f-expiresAt">${T('تاريخ انتهاء الإعلان (إغلاق تلقائي)', 'Expiry date (auto-close)')}</label>
              <input class="jm-input" id="f-expiresAt" name="expiresAt" type="date" value="${E(j.expiresAt || '')}">
            </div>
            <label class="jm-check-card">
              <input type="checkbox" name="isFeatured" ${j.isFeatured ? 'checked' : ''}>
              <div>
                <strong>${T('إظهار ضمن الوظائف المميزة', 'Feature on homepage')}</strong>
                <span>${T('تظهر في قسم التخصصات بالصفحة الرئيسية', 'Shown in homepage featured section')}</span>
              </div>
            </label>
            <label class="jm-check-card">
              <input type="checkbox" name="isUrgent" ${j.isUrgent ? 'checked' : ''}>
              <div>
                <strong>${T('تمييز بعلامة مطلوب عاجل', 'Mark as urgent')}</strong>
                <span>${T('شارة بارزة على البطاقة وصفحة التفاصيل', 'Highlighted badge on card & details')}</span>
              </div>
            </label>
            <div class="jm-field">
              <label for="f-featuredOrder">${T('ترتيب الظهور بالرئيسية', 'Homepage display order')}</label>
              <input class="jm-input" id="f-featuredOrder" name="featuredOrder" type="number" min="0" max="9999" value="${E(j.featuredOrder ?? 0)}">
            </div>
          </div>
        </div>

        <div class="jm-form-bar">
          <div style="font-size:13.5px;color:#dbe7e0">${isEdit ? T(`تعديل الإعلان رقم #${j.id}`, `Editing job #${j.id}`) : T('إعلان وظيفي جديد', 'New job listing')}</div>
          <div class="jm-form-bar-actions">
            <button type="button" class="jm-btn jm-btn-outline" id="jm-preview-draft-bottom" style="background:transparent;color:#fff;border-color:#ffffff44">👁 ${T('معاينة', 'Preview')}</button>
            <button type="button" class="jm-btn jm-btn-outline" data-nav="jobs" style="background:transparent;color:#fff;border-color:#ffffff44">${T('إلغاء', 'Cancel')}</button>
            <button type="submit" class="jm-btn jm-btn-gold" id="jm-save-btn" ${state.saving ? 'disabled' : ''}>
              ${state.saving ? T('جاري الحفظ...', 'Saving...') : (isEdit ? T('حفظ التعديلات', 'Save changes') : T('حفظ الوظيفة', 'Create job'))}
            </button>
          </div>
        </div>
      </form>`;
  }

  function renderBackup() {
    return `
      <div class="jm-grid-2">
        <div class="jm-card">
          <div class="jm-card-head"><h3>${T('تصدير نسخة احتياطية شاملة', 'Export full backup')}</h3></div>
          <div class="jm-card-body">
            <p style="margin:0 0 18px;color:var(--jm-muted)">${T('حمّل أرشيف ZIP يحتوي على جميع بيانات الوظائف (jobs.json) وجميع الصور المرفوعة معًا، لضمان استعادة كاملة.', 'Download a ZIP archive containing both all job records (jobs.json) and all uploaded images for a complete restore.')}</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              <button type="button" class="jm-btn jm-btn-emerald" id="jm-export-zip-btn">⬇ ${T('تحميل نسخة كاملة (ZIP + الصور)', 'Download full backup (ZIP + images)')}</button>
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" id="jm-export-json-btn">${T('JSON فقط (بيانات الوظائف)', 'JSON only (records)')}</button>
            </div>
          </div>
        </div>
        <div class="jm-card">
          <div class="jm-card-head"><h3>${T('استعادة من نسخة احتياطية', 'Restore from backup')}</h3></div>
          <div class="jm-card-body">
            <form id="jm-restore-form">
              <div class="jm-field" style="margin-bottom:12px">
                <label for="jm-restore-file">${T('اختر ملف ZIP (كامل مع الصور) أو JSON', 'Select backup ZIP (with images) or JSON file')}</label>
                <input class="jm-input" id="jm-restore-file" type="file" accept=".zip,.json,application/zip,application/json" required>
              </div>
              <div class="jm-field" style="margin-bottom:16px">
                <label for="jm-restore-mode">${T('طريقة الاستعادة', 'Restore mode')}</label>
                <select class="jm-select" id="jm-restore-mode">
                  <option value="merge">${T('دمج وتحديث (يُبقي الوظائف الأخرى)', 'Merge & update (keeps other jobs)')}</option>
                  <option value="replace">${T('استبدال كامل للوظائف الحالية', 'Replace all existing jobs')}</option>
                </select>
              </div>
              <button type="submit" class="jm-btn jm-btn-gold">⇪ ${T('استعادة البيانات والصور', 'Restore jobs & images')}</button>
            </form>
          </div>
        </div>
      </div>`;
  }

  function renderSettings() {
    return `
      <div class="jm-grid-2">
        <div class="jm-card">
          <div class="jm-card-head"><h3>${T('تغيير كلمة المرور', 'Change password')}</h3></div>
          <div class="jm-card-body">
            <form id="jm-pw-form">
              <div class="jm-field" style="margin-bottom:12px">
                <label for="pw-cur">${T('كلمة المرور الحالية', 'Current password')}</label>
                <input class="jm-input" id="pw-cur" name="currentPassword" type="password" required>
              </div>
              <div class="jm-field" style="margin-bottom:12px">
                <label for="pw-new">${T('كلمة المرور الجديدة (10 أحرف على الأقل)', 'New password (min 10 chars)')}</label>
                <input class="jm-input" id="pw-new" name="newPassword" type="password" required minlength="10">
              </div>
              <div class="jm-field" style="margin-bottom:16px">
                <label for="pw-conf">${T('تأكيد كلمة المرور الجديدة', 'Confirm new password')}</label>
                <input class="jm-input" id="pw-conf" name="confirmPassword" type="password" required minlength="10">
              </div>
              <button type="submit" class="jm-btn jm-btn-emerald">${T('تحديث كلمة المرور', 'Update password')}</button>
            </form>
          </div>
        </div>
        <div class="jm-card">
          <div class="jm-card-head"><h3>${T('سجل آخر العمليات', 'Recent admin activity')}</h3></div>
          <div class="jm-table-wrap">
            <table class="jm-table" style="min-width:420px">
              <thead><tr>
                <th>${T('الإجراء', 'Action')}</th>
                <th>${T('التفاصيل', 'Summary')}</th>
                <th>${T('الوقت', 'Time')}</th>
              </tr></thead>
              <tbody>
                ${state.auditLogs.length ? state.auditLogs.slice(0, 12).map((l) => `
                  <tr>
                    <td><span class="jm-badge jm-badge-draft">${E(l.action)}</span></td>
                    <td style="font-size:12.5px">${E(l.summary || '—')}</td>
                    <td style="font-size:12px;white-space:nowrap" dir="ltr">${E(l.created_at || '')}</td>
                  </tr>`).join('') : `<tr><td colspan="3" style="text-align:center;color:var(--jm-muted);padding:20px">${T('لا يوجد سجل بعد', 'No activity yet')}</td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
      </div>`;
  }

  function renderMainView() {
    switch (state.view) {
      case 'overview': return renderOverview();
      case 'jobs': return renderJobsList();
      case 'editor': return renderEditor();
      case 'backup': return renderBackup();
      case 'settings': return renderSettings();
      default: return renderOverview();
    }
  }

  function pageTitle() {
    return {
      overview: T('لوحة التحكم', 'Overview'),
      jobs: T('إدارة الوظائف', 'Jobs'),
      editor: state.editingJob?.id ? T('تعديل وظيفة', 'Edit job') : T('إضافة وظيفة جديدة', 'Add new job'),
      backup: T('النسخ الاحتياطي والاستعادة', 'Backup & restore'),
      settings: T('إعدادات الحساب والأمان', 'Account & security'),
    }[state.view] || 'SOMOOD Job Manager';
  }

  function readJobForm(form) {
    const fd = new FormData(form);
    const aliasesStr = String(fd.get('aliases') || '').trim();
    return {
      id: state.editingJob?.id || null,
      slug: state.editingJob?.slug || '',
      titleAr: String(fd.get('titleAr') || '').trim(),
      titleEn: String(fd.get('titleEn') || '').trim(),
      descriptionAr: String(fd.get('descriptionAr') || '').trim(),
      descriptionEn: String(fd.get('descriptionEn') || '').trim(),
      employmentType: String(fd.get('employmentType') || 'both'),
      sectorId: Number(fd.get('sectorId') || 0),
      specialtyAr: String(fd.get('specialtyAr') || '').trim(),
      specialtyEn: String(fd.get('specialtyEn') || '').trim(),
      marketIndex: fd.get('marketIndex') === '' ? null : Number(fd.get('marketIndex')),
      countryAr: String(fd.get('countryAr') || '').trim(),
      countryEn: String(fd.get('countryEn') || '').trim(),
      cityAr: String(fd.get('cityAr') || '').trim(),
      cityEn: String(fd.get('cityEn') || '').trim(),
      employerName: String(fd.get('employerName') || '').trim(),
      hideEmployer: fd.get('hideEmployer') === 'on',
      headcount: fd.get('headcount') === '' ? null : Number(fd.get('headcount')),
      salaryText: String(fd.get('salaryText') || '').trim(),
      currency: String(fd.get('currency') || '').trim(),
      experienceYears: String(fd.get('experienceYears') || '').trim(),
      qualificationAr: String(fd.get('qualificationAr') || '').trim(),
      qualificationEn: String(fd.get('qualificationEn') || '').trim(),
      requirementsAr: String(fd.get('requirementsAr') || '').trim(),
      requirementsEn: String(fd.get('requirementsEn') || '').trim(),
      housingStatus: String(fd.get('housingStatus') || 'unspecified'),
      mealsStatus: String(fd.get('mealsStatus') || 'unspecified'),
      transportStatus: String(fd.get('transportStatus') || 'unspecified'),
      extraBenefitsAr: String(fd.get('extraBenefitsAr') || '').trim(),
      extraBenefitsEn: String(fd.get('extraBenefitsEn') || '').trim(),
      interviewDate: String(fd.get('interviewDate') || '').trim() || null,
      interviewLocationAr: String(fd.get('interviewLocationAr') || '').trim(),
      interviewLocationEn: String(fd.get('interviewLocationEn') || '').trim(),
      publishedAt: String(fd.get('publishedAt') || '').trim() || null,
      expiresAt: String(fd.get('expiresAt') || '').trim() || null,
      imageUrl: String(fd.get('imageUrl') || '').trim() || null,
      status: String(fd.get('status') || 'draft'),
      isFeatured: fd.get('isFeatured') === 'on',
      featuredOrder: Number(fd.get('featuredOrder') || 0),
      isUrgent: fd.get('isUrgent') === 'on',
      aliases: aliasesStr ? aliasesStr.split(/[,،\n]+/).map((x) => x.trim()).filter(Boolean) : [],
    };
  }

  function bindEvents() {
    const root = document.getElementById('jm-root');
    if (!root) return;

    const langBtn = root.querySelector('#jm-lang-btn');
    if (langBtn) langBtn.addEventListener('click', toggleLang);

    const loginForm = root.querySelector('#jm-login-form');
    if (loginForm) {
      const pwToggle = root.querySelector('#jm-toggle-pw');
      const pwInput = root.querySelector('#jm-password');
      if (pwToggle && pwInput) {
        pwToggle.addEventListener('click', () => {
          const show = pwInput.type === 'password';
          pwInput.type = show ? 'text' : 'password';
          pwToggle.textContent = show ? T('إخفاء', 'Hide') : T('عرض', 'Show');
        });
      }
      loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        state.loginError = '';
        const btn = root.querySelector('#jm-login-submit');
        btn.disabled = true;
        try {
          const fd = new FormData(loginForm);
          const res = await api('/auth/login', {
            method: 'POST',
            body: { username: fd.get('username'), password: fd.get('password') },
          });
          state.csrfToken = res.csrfToken || state.csrfToken;
          state.authenticated = true;
          state.user = res.user;
          state.configError = '';
          toast(T('مرحبًا بك في SOMOOD Job Manager', 'Welcome to SOMOOD Job Manager'), 'success');
          await refreshData();
        } catch (err) {
          state.loginError = err.message;
          render();
        }
      });
      return;
    }

    const menuBtn = root.querySelector('#jm-menu-btn');
    const backdrop = root.querySelector('#jm-backdrop');
    if (menuBtn) menuBtn.addEventListener('click', () => { state.sidebarOpen = !state.sidebarOpen; render(); });
    if (backdrop) backdrop.addEventListener('click', () => { state.sidebarOpen = false; render(); });

    const logoutBtn = root.querySelector('#jm-logout-btn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        try {
          const res = await api('/auth/logout', { method: 'POST' });
          state.csrfToken = res.csrfToken || '';
        } catch {
          // ignore
        }
        state.authenticated = false;
        state.user = null;
        state.jobs = [];
        state.editingJob = null;
        render();
      });
    }

    root.querySelectorAll('[data-nav]').forEach((el) => {
      el.addEventListener('click', () => {
        const target = el.dataset.nav;
        if (target === 'new') return openNewJob();
        if (target === 'jobs') return setView('jobs', {});
        setView(target);
      });
    });

    root.querySelectorAll('[data-filter]').forEach((el) => {
      el.addEventListener('click', () => {
        const [k, v] = el.dataset.filter.split(':');
        setView('jobs', { [k]: v });
      });
    });

    const filterForm = root.querySelector('#jm-filter-form');
    if (filterForm) {
      filterForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const fd = new FormData(filterForm);
        state.filters = Object.assign({}, state.filters, {
          q: String(fd.get('q') || '').trim(),
          status: String(fd.get('status') || ''),
          type: String(fd.get('type') || ''),
          sector: String(fd.get('sector') || ''),
          m: String(fd.get('m') || ''),
        });
        state.pagination.page = 1;
        refreshData();
      });
    }

    const resetBtn = root.querySelector('#jm-reset-filters');
    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        state.filters = { q: '', status: '', type: '', sector: '', m: '', urgent: '', featured: '' };
        state.pagination.page = 1;
        refreshData();
      });
    }

    root.querySelectorAll('[data-page]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const nextPage = Number(btn.dataset.page);
        if (nextPage >= 1 && nextPage <= (state.pagination.totalPages || 1)) {
          state.pagination.page = nextPage;
          refreshData();
          window.scrollTo({ top: 0, behavior: 'smooth' });
        }
      });
    });

    // Row actions
    root.querySelectorAll('[data-action]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const action = btn.dataset.action;
        const id = Number(btn.dataset.id);
        const job = state.jobs.find((x) => x.id === id);

        if (action === 'edit') return openEditJob(id);
        if (action === 'preview' && job) return showPreview(job);

        if (action === 'toggle-urgent') {
          try {
            await api(`/admin/jobs/${id}/flags`, { method: 'PATCH', body: { isUrgent: btn.dataset.val === '1' } });
            toast(T('تم تحديث حالة الاستعجال', 'Urgency updated'), 'success');
            await refreshData();
          } catch (err) { toast(err.message, 'error'); }
        }
        if (action === 'toggle-featured') {
          try {
            await api(`/admin/jobs/${id}/flags`, { method: 'PATCH', body: { isFeatured: btn.dataset.val === '1' } });
            toast(T('تم تحديث الظهور بالرئيسية', 'Featured state updated'), 'success');
            await refreshData();
          } catch (err) { toast(err.message, 'error'); }
        }
        if (action === 'status') {
          try {
            await api(`/admin/jobs/${id}/status`, { method: 'PATCH', body: { status: btn.dataset.status } });
            toast(T('تم تحديث حالة الوظيفة', 'Job status updated'), 'success');
            await refreshData();
          } catch (err) { toast(err.message, 'error'); }
        }
        if (action === 'duplicate') {
          try {
            await api(`/admin/jobs/${id}/duplicate`, { method: 'POST' });
            toast(T('تم نسخ الوظيفة كمسودة جديدة', 'Job duplicated as draft'), 'success');
            await refreshData();
          } catch (err) { toast(err.message, 'error'); }
        }
        if (action === 'delete' && job) {
          showConfirm({
            title: T('تأكيد حذف الوظيفة', 'Confirm job deletion'),
            message: T(`هل أنت متأكد من حذف الوظيفة "${job.titleAr}" نهائيًا؟ لا يمكن التراجع عن هذا الإجراء.`, `Permanently delete "${job.titleEn}"? This action cannot be undone.`),
            confirmLabel: T('نعم، احذف الوظيفة', 'Yes, delete'),
            danger: true,
            onConfirm: async () => {
              try {
                await api(`/admin/jobs/${id}`, { method: 'DELETE' });
                toast(T('تم حذف الوظيفة بنجاح', 'Job deleted'), 'success');
                await refreshData();
              } catch (err) { toast(err.message, 'error'); }
            },
          });
        }
      });
    });

    // Job Editor
    const jobForm = root.querySelector('#jm-job-form');
    if (jobForm) {
      const previewDraft = () => showPreview(readJobForm(jobForm));
      root.querySelector('#jm-preview-draft')?.addEventListener('click', previewDraft);
      root.querySelector('#jm-preview-draft-bottom')?.addEventListener('click', previewDraft);

      const imgInput = root.querySelector('#jm-image-input');
      if (imgInput) {
        imgInput.addEventListener('change', async () => {
          const file = imgInput.files?.[0];
          if (!file) return;
          if (file.size > 3 * 1024 * 1024) {
            toast(T('حجم الصورة يتجاوز 3 ميجابايت.', 'Image exceeds 3 MB limit.'), 'error');
            imgInput.value = '';
            return;
          }
          // Preserve current form values across upload re-render
          state.editingJob = readJobForm(jobForm);
          state.uploading = true;
          render();
          try {
            const fd = new FormData();
            fd.append('image', file);
            const res = await api('/admin/upload', { method: 'POST', body: fd });
            state.editingJob.imageUrl = res.url;
            toast(T('تم رفع الصورة بنجاح', 'Image uploaded'), 'success');
          } catch (err) {
            toast(err.message, 'error');
          } finally {
            state.uploading = false;
            render();
          }
        });
      }

      const removeImgBtn = root.querySelector('#jm-remove-img');
      if (removeImgBtn) {
        removeImgBtn.addEventListener('click', () => {
          state.editingJob = readJobForm(jobForm);
          state.editingJob.imageUrl = '';
          render();
        });
      }

      jobForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = readJobForm(jobForm);
        if (!payload.titleAr || !payload.titleEn) {
          toast(T('يرجى إدخال المسمى الوظيفي بالعربية والإنجليزية.', 'Please enter both Arabic and English titles.'), 'error');
          return;
        }
        state.saving = true;
        render();
        try {
          if (payload.id) {
            await api('/admin/jobs/' + payload.id, { method: 'PUT', body: payload });
            toast(T('تم تحديث الوظيفة بنجاح وظهر التغيير بالموقع.', 'Job updated and live on website.'), 'success');
          } else {
            await api('/admin/jobs', { method: 'POST', body: payload });
            toast(T('تم إضافة الوظيفة بنجاح.', 'Job created successfully.'), 'success');
          }
          state.editingJob = null;
          state.saving = false;
          setView('jobs', {});
        } catch (err) {
          state.editingJob = payload;
          state.saving = false;
          toast(err.message, 'error');
          render();
        }
      });
    }

    // Backup & Restore (Full ZIP with images or JSON)
    async function downloadBackup(format) {
      try {
        const res = await fetch(API_BASE + '/admin/backup?format=' + format, { credentials: 'same-origin' });
        if (!res.ok) throw new Error(T('تعذر تحميل النسخة الاحتياطية.', 'Failed to export backup.'));
        const ct = res.headers.get('content-type') || '';
        const ext = ct.includes('zip') ? 'zip' : 'json';
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `somood-jobs-backup-${new Date().toISOString().slice(0, 10)}.${ext}`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        toast(ext === 'zip'
          ? T('تم تحميل النسخة الكاملة (ZIP + الصور).', 'Full backup (ZIP + images) downloaded.')
          : T('تم تحميل النسخة الاحتياطية (JSON).', 'JSON backup downloaded.'), 'success');
      } catch (err) {
        toast(err.message, 'error');
      }
    }
    root.querySelector('#jm-export-zip-btn')?.addEventListener('click', () => downloadBackup('zip'));
    root.querySelector('#jm-export-json-btn')?.addEventListener('click', () => downloadBackup('json'));

    const restoreForm = root.querySelector('#jm-restore-form');
    if (restoreForm) {
      restoreForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const file = root.querySelector('#jm-restore-file')?.files?.[0];
        const mode = root.querySelector('#jm-restore-mode')?.value || 'merge';
        if (!file) return;
        const isZip = file.name.toLowerCase().endsWith('.zip');
        showConfirm({
          title: T('تأكيد استعادة النسخة الاحتياطية', 'Confirm restore'),
          message: mode === 'replace'
            ? T(`سيتم حذف جميع الوظائف الحالية واستبدالها ببيانات الملف (${file.name}). هل تريد المتابعة؟`, `This will replace ALL current jobs with data from ${file.name}. Continue?`)
            : T(`سيتم دمج وتحديث الوظائف${isZip ? ' والصور' : ''} من الملف (${file.name}). هل تريد المتابعة؟`, `Merge and update jobs${isZip ? ' and images' : ''} from ${file.name}?`),
          confirmLabel: T('تأكيد الاستعادة', 'Restore now'),
          danger: mode === 'replace',
          onConfirm: async () => {
            try {
              const fd = new FormData();
              fd.append('backup', file);
              fd.append('mode', mode);
              const res = await api('/admin/restore', { method: 'POST', body: fd });
              toast(res.message || T('تمت الاستعادة بنجاح', 'Restored successfully'), 'success');
              await refreshData();
            } catch (err) { toast(err.message, 'error'); }
          },
        });
      });
    }

    // Change password
    const pwForm = root.querySelector('#jm-pw-form');
    if (pwForm) {
      pwForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(pwForm);
        const cur = String(fd.get('currentPassword') || '');
        const nw = String(fd.get('newPassword') || '');
        const conf = String(fd.get('confirmPassword') || '');
        if (nw !== conf) {
          toast(T('كلمتا المرور غير متطابقتين.', 'Passwords do not match.'), 'error');
          return;
        }
        try {
          const res = await api('/auth/change-password', {
            method: 'POST',
            body: { currentPassword: cur, newPassword: nw },
          });
          if (res.csrfToken) state.csrfToken = res.csrfToken;
          toast(res.message || T('تم تحديث كلمة المرور.', 'Password updated.'), 'success');
          pwForm.reset();
          loadAudit();
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }
  }

  function render() {
    const root = document.getElementById('jm-root');
    if (!root) return;
    if (!state.authenticated) {
      root.className = '';
      root.innerHTML = renderLogin();
      bindEvents();
      return;
    }

    root.className = '';
    root.innerHTML = `
      <div class="jm-shell">
        ${renderSidebar()}
        <div class="jm-main">
          <header class="jm-topbar">
            <div class="jm-topbar-left">
              <button type="button" class="jm-menu-btn" id="jm-menu-btn" aria-label="Menu">☰</button>
              <h1 class="jm-topbar-title">${E(pageTitle())}</h1>
            </div>
            <div class="jm-topbar-actions">
              ${state.view !== 'editor' ? `<button type="button" class="jm-btn jm-btn-gold jm-btn-sm" data-nav="new">＋ ${T('إضافة وظيفة', 'Add job')}</button>` : ''}
              <button type="button" class="jm-btn jm-btn-outline jm-btn-sm" id="jm-lang-btn">${T('English', 'العربية')}</button>
            </div>
          </header>
          <main class="jm-content">
            ${renderMainView()}
          </main>
        </div>
      </div>`;
    bindEvents();
  }

  init();
})();
