/* Green Harvest — واجهة بتصميم صاحب المشروع، متوصلة بالـAPI الحقيقي. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var state = { user: null, lang: localStorage.getItem('gh_lang') || 'ar', meta: null, listings: [], following: [], onlyFollowed: false, page: document.body.dataset.page || '' };
  var GOVS = ['القاهرة','الجيزة','الدقهلية','الغربية','الشرقية','البحيرة','المنوفية','أسيوط','سوهاج','الفيوم','بني سويف','الإسكندرية','كفر الشيخ','دمياط','بورسعيد','الإسماعيلية','السويس','شمال سيناء','جنوب سيناء','مطروح','البحر الأحمر','الوادي الجديد','قنا','الأقصر','أسوان','المنيا'];

  function toast(msg, kind) {
    var t = $('toast'); if (!t) { return; }
    t.textContent = msg;
    t.style.background = kind === 'err' ? '#9b2c2c' : (kind === 'warn' ? '#8a6a12' : '#173e2c');
    t.classList.add('show');
    clearTimeout(t._h); t._h = setTimeout(function () { t.classList.remove('show'); }, 4200);
  }

  function api(action, opts) {
    opts = opts || {};
    var url = 'api/index.php?action=' + action + (opts.query || '');
    var init = { method: opts.method || 'GET', credentials: 'same-origin', headers: {} };
    if (opts.form) { init.method = 'POST'; init.body = opts.form; init.headers['X-Requested-With'] = 'XMLHttpRequest'; }
    else if (opts.body) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
    return fetch(url, init).then(function (r) {
      return r.json().catch(function () { return { ok: false, code: 'bad_response', message: 'رد غير مفهوم من السيرفر' }; })
        .then(function (j) { j._status = r.status; return j; });
    }).catch(function () { return { ok: false, code: 'network', message: 'مش قادر أوصل للسيرفر. جرّب تاني.' }; });
  }

  function failMsg(res) {
    if (!res) { return 'حصل خطأ'; }
    var m = state.lang === 'en' ? (res.message_en || res.message) : (res.message || res.message_en);
    if (res.fields) {
      var f = [];
      Object.keys(res.fields).forEach(function (k) { f.push(res.fields[k]); });
      if (f.length) { m += ' — ' + f.join('، '); }
    }
    return m || 'حصل خطأ';
  }

  /* ---------- الوضع الليلي و اللغة ---------- */
  function applyTheme(dark) {
    document.body.classList.toggle('dark', !!dark);
    var b = $('themeBtn'); if (b) { b.textContent = dark ? '☀' : '☾'; }
    localStorage.setItem('gh_theme', dark ? 'dark' : 'light');
  }
  function applyLang() {
    var ar = state.lang !== 'en';
    document.documentElement.lang = ar ? 'ar' : 'en';
    document.documentElement.dir = ar ? 'rtl' : 'ltr';
    document.querySelectorAll('[data-ar]').forEach(function (el) {
      var v = el.dataset[state.lang];
      if (v !== undefined) { el.innerHTML = v; }
    });
    var lb = $('langBtn'); if (lb) { lb.textContent = ar ? 'EN' : 'عربي'; }
    localStorage.setItem('gh_lang', state.lang);
    renderAll();
  }

  function speak(text) {
    if (!('speechSynthesis' in window)) { toast('القراءة الصوتية مش مدعومة في المتصفح ده'); return; }
    speechSynthesis.cancel();
    var u = new SpeechSynthesisUtterance(text);
    u.lang = state.lang === 'en' ? 'en-US' : 'ar-EG';
    var arVoice = (speechSynthesis.getVoices() || []).filter(function (v) { return /ar/i.test(v.lang); })[0];
    if (u.lang === 'ar-EG' && arVoice) { u.voice = arVoice; }
    speechSynthesis.speak(u);
  }

  function startVoice(targetId) {
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) { toast('الإملاء الصوتي مش مدعوم هنا. جرّب Chrome.'); return; }
    var r = new SR();
    r.lang = state.lang === 'en' ? 'en-US' : 'ar-EG';
    r.interimResults = false;
    r.onresult = function (e) {
      var said = e.results[0][0].transcript;
      var el = targetId ? $(targetId) : null;
      if (el) { el.value = said; } else { var ci = $('chatInput'); if (ci) { ci.value = said; sendChat(); } }
    };
    r.onerror = function () { toast('مقدرناش نسمع الصوت. جرّب تاني.', 'warn'); };
    r.start();
  }

  /* ---------- حركة دخول العناصر ---------- */
  var observer = null;
  function revealNow() {
    if (!('IntersectionObserver' in window)) {
      document.querySelectorAll('.reveal').forEach(function (n) { n.classList.add('in'); });
      return;
    }
    if (!observer) {
      observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
          if (e.isIntersecting) { e.target.classList.add('in'); observer.unobserve(e.target); }
        });
      }, { threshold: 0.12 });
    }
    document.querySelectorAll('.reveal:not(.in)').forEach(function (n, i) {
      n.style.transitionDelay = Math.min(i, 5) * 55 + 'ms';
      observer.observe(n);
    });
  }

  /* ---------- الحساب ---------- */
  function loadMe() {
    return api('auth/me').then(function (res) {
      state.user = res && res.user ? res.user : null;
      var btn = $('authBtn');
      if (btn) {
        if (state.user) {
          var first = String(state.user.name || '').trim().split(/\s+/)[0] || 'حسابي';
          btn.textContent = first;
          btn.setAttribute('href', 'account.php');
          btn.title = state.user.name;
        }
        else {
          var narrow = window.innerWidth < 560;
          btn.textContent = state.lang === 'en' ? (narrow ? 'Login' : 'Login / Sign up') : (narrow ? 'دخول' : 'دخول / حساب جديد');
          btn.setAttribute('href', 'login.php');
        }
      }
      renderAccount();
      return state.user;
    });
  }

  function authErr(msg) {
    var e = $('authErr'); if (!e) { toast(msg, 'err'); return; }
    if (!msg) { e.style.display = 'none'; return; }
    e.style.display = 'block'; e.textContent = msg;
  }

  function doLogin() {
    var phone = ($('loginPhone') || {}).value || '';
    var pass = ($('loginPass') || {}).value || '';
    if (!phone || !pass) { authErr('اكتب رقم الموبايل و كلمة السر'); return; }
    authErr('');
    var b = $('loginBtn'); if (b) { b.disabled = true; }
    api('auth/login', { body: { phone: phone.trim(), password: pass } }).then(function (res) {
      if (b) { b.disabled = false; }
      if (!res.ok) { authErr(failMsg(res)); return; }
      state.user = res.user;
      toast('أهلاً ' + res.user.name);
      setTimeout(function () { location.href = 'account.php'; }, 600);
    });
  }

  function doRegister() {
    var role = ($('regRole') || {}).value || '';
    if (!role) { authErr('اختار نوع الحساب الأول: فلاح، مشتري، ولا جمعية.'); return; }
    var body = {
      name: (($('regName') || {}).value || '').trim(),
      phone: (($('regPhone') || {}).value || '').trim(),
      email: (($('regEmail') || {}).value || '').trim(),
      password: ($('regPass') || {}).value || '',
      role: role
    };
    authErr('');
    var b = $('regBtn'); if (b) { b.disabled = true; }
    api('auth/register', { body: body }).then(function (res) {
      if (b) { b.disabled = false; }
      if (!res.ok) { authErr(failMsg(res)); return; }
      state.user = res.user;
      toast('تم إنشاء الحساب');
      var otp = res.otp || {};
      if (otp.sent && $('otpForm')) {
        $('loginForm').style.display = 'none'; $('registerForm').style.display = 'none';
        $('otpForm').style.display = 'block';
        if ($('otpInfo')) { $('otpInfo').textContent = 'بعتنا كود تحقق على ' + res.user.phone; }
      } else {
        setTimeout(function () { location.href = 'account.php'; }, 700);
      }
    });
  }

  function sendOtp(btnId) {
    // من غير تحديد قناة: السيرفر بيختار أول قناة قادرة على الإرسال فعلاً
    api('auth/otp/request', { body: {} }).then(function (res) {
      if (!res.ok) { toast(failMsg(res), 'err'); return; }
      var otp = res.otp || {};
      if (!otp.sent) {
        // السيرفر مردش إنه بعت الكود: مينفعش نقول للمستخدم إنه اتبعت
        toast(otp.message || 'مقدرناش نبعت الكود دلوقتي.', 'err');
        if ($('otpBox')) { $('otpBox').style.display = 'none'; }
        return;
      }
      toast('تم إرسال الكود');
      if (otp.dev_code) { toast('كود التجربة: ' + otp.dev_code); }
    });
  }

  function verifyOtp(code, onOk) {
    if (!code) { toast('اكتب الكود', 'warn'); return; }
    api('auth/otp/verify', { body: { code: code } }).then(function (res) {
      if (!res.ok) { toast(failMsg(res), 'err'); return; }
      state.user = res.user;
      toast('تم تأكيد الرقم');
      renderAccount();
      if (onOk) { onOk(); }
    });
  }

  function doLogout() {
    api('auth/logout', { method: 'POST' }).then(function () {
      state.user = null; toast('تم الخروج'); setTimeout(function () { location.href = 'index.php'; }, 500);
    });
  }

  function becomeFarmer() {
    if (!confirm('تحوّل حسابك لمزارع؟ هتقدر تعرض محصولك و تتبرع بالفائض.')) { return; }
    api('auth/become-farmer', { body: { confirm: true } }).then(function (res) {
      if (!res.ok) { toast(failMsg(res), 'err'); return; }
      state.user = res.user; toast('حسابك بقى حساب مزارع'); setTimeout(function () { location.reload(); }, 700);
    });
  }

  function renderAccount() {
    var u = state.user;
    if ($('accName')) { $('accName').textContent = u ? u.name : '—'; }
    if ($('accPhone')) { $('accPhone').textContent = u ? u.phone : '—'; }
    if ($('accRole')) {
      var labels = { farmer: 'مزارع', buyer: 'مشتري', charity: 'جمعية', admin: 'إدارة' };
      $('accRole').textContent = u ? (labels[u.role] || u.role) : '—';
    }
    if ($('accVerified')) { $('accVerified').textContent = u ? (u.phone_verified ? 'الرقم متأكد ✓' : 'الرقم مش متأكد') : '—'; }
  }

  window.ghState = state;
  window.ghApi = api;
  window.ghToast = toast;
  window.ghFail = failMsg;
  window.ghSpeak = speak;
  window.ghApplyLang = applyLang;
  window.ghRenderAll = function () { renderAll(); };
  window.ghLoadMe = loadMe;
  window.ghStartVoice = startVoice;
  window.ghReveal = revealNow;
  window.ghAfterAuth = function () { renderAll(); };

  function renderAll() {
    if (state.page === 'market.php') { renderMarket(); }
    if (state.page === 'orders.php') { loadOrders(); }
    if (state.page === 'charities.php') { renderCharities(); }
    if (state.page === 'account.php') { renderAccount(); }
  }

  /* ---------- السوق ---------- */
  var CROP_SVG = {
    tomato: '<circle cx="12" cy="13" r="7"/><path d="M12 6c0-2 1-3 3-3M12 6c0-2-1-3-3-3M9 6c1.5 1 4.5 1 6 0"/>',
    potato: '<ellipse cx="12" cy="12" rx="8" ry="6.5"/><circle cx="9.5" cy="10.5" r=".9"/><circle cx="13.5" cy="14" r=".9"/><circle cx="15" cy="10" r=".8"/>',
    cucumber: '<path d="M5 15c-1-4 4-9 8-9s6 3 6 6-5 8-9 8c-2 0-4-2-5-5z"/><path d="M9 13h.01M12 10h.01M13 15h.01"/>',
    onion: '<path d="M12 6c3 2 5 5 5 8s-2 6-5 6-5-3-5-6 2-6 5-8z"/><path d="M12 6V3M9.5 5 8 3.5M14.5 5 16 3.5"/>',
    pepper: '<path d="M9 8c-3 1-4 4-4 7 0 3 2 5 5 5 4 0 7-4 7-9 0-2-1-3-3-3"/><path d="M13 8c0-2 1-3 3-3"/>',
    greens: '<path d="M12 21V9"/><path d="M12 12c-4 0-6-2-6-6 4 0 6 2 6 6z"/><path d="M12 12c4 0 6-2 6-6-4 0-6 2-6 6z"/>',
    citrus: '<circle cx="12" cy="12" r="8"/><path d="M12 4v16M4 12h16"/>',
    wheat: '<path d="M12 21V7"/><path d="M12 11c-3 0-5-2-5-5 3 0 5 2 5 5z"/><path d="M12 11c3 0 5-2 5-5-3 0-5 2-5 5z"/>',
    berry: '<path d="M12 21c-4 0-7-3-7-7 0-3 3-6 7-6s7 3 7 6c0 4-3 7-7 7z"/><path d="M12 8V4M10 5l2 2 2-2"/>',
    leaf: '<path d="M12 21C7 21 3 17 3 12 3 7 8 3 21 3c0 13-4 18-9 18z"/><path d="M12 21c0-6 3-10 7-13"/>'
  };
  function cropKind(c) {
    c = (c || '').toLowerCase();
    if (/طماطم|tomato/.test(c)) { return 'tomato'; }
    if (/بطاط|potato/.test(c)) { return 'potato'; }
    if (/خيار|cucumber/.test(c)) { return 'cucumber'; }
    if (/بصل|onion/.test(c)) { return 'onion'; }
    if (/فلفل|pepper|شطة/.test(c)) { return 'pepper'; }
    if (/ورق|سبانخ|جرجير|greens|spinach|ملوخية/.test(c)) { return 'greens'; }
    if (/موالح|برتق|ليمون|citrus|orange/.test(c)) { return 'citrus'; }
    if (/قمح|wheat/.test(c)) { return 'wheat'; }
    if (/فراول|straw/.test(c)) { return 'berry'; }
    return 'leaf';
  }
  var CROP_PHOTO = {
    tomato: { src: 'assets/img/tomatoes.jpg', credit: 'PHOTO · SERJAN MIDILI / UNSPLASH' },
    potato: { src: 'assets/img/hero-potatoes.jpg', credit: 'PHOTO · JESHOOTS / UNSPLASH' },
    cucumber: { src: 'assets/img/cucumber.jpg', credit: 'PHOTO · UNSPLASH' },
    onion: { src: 'assets/img/onion.jpg', credit: 'PHOTO · UNSPLASH' },
    pepper: { src: 'assets/img/peppers.jpg', credit: 'PHOTO · WILFREDO RODRÍGUEZ · CC0' },
    greens: { src: 'assets/img/greens.jpg', credit: 'PHOTO · UNSPLASH' },
    citrus: null,
    wheat: { src: 'assets/img/field.jpg', credit: 'PUBLIC DOMAIN / UNSPLASH' },
    berry: null,
    leaf: { src: 'assets/img/greens.jpg', credit: 'PHOTO · UNSPLASH' }
  };
  function cropPhoto(crop) { return CROP_PHOTO[cropKind(crop)] || null; }

  function cropIconSvg(crop, size) {
    var d = CROP_SVG[cropKind(crop)] || CROP_SVG.leaf;
    return '<svg viewBox="0 0 24 24" width="' + (size || 44) + '" height="' + (size || 44) + '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  }
  function money(n) { return Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }); }

  function fillGovernorates() {
    [['fGov', 'كل المحافظات'], ['lGov', 'اختار المحافظة']].forEach(function (pair) {
      var sel = $(pair[0]); if (!sel) { return; }
      var first = sel.options[0] ? sel.options[0].outerHTML : '<option value="">' + pair[1] + '</option>';
      sel.innerHTML = first;
      GOVS.forEach(function (g) { var o = document.createElement('option'); o.value = g; o.textContent = g; sel.appendChild(o); });
    });
  }

  function loadMarket(reset) {
    var q = '&per_page=12';
    var crop = ($('fCrop') || {}).value || '';
    var gov = ($('fGov') || {}).value || '';
    var area = ($('fArea') || {}).value || '';
    if (crop) { q += '&crop=' + encodeURIComponent(crop.trim()); }
    if (gov) { q += '&governorate=' + encodeURIComponent(gov); }
    if (area) { q += '&area=' + encodeURIComponent(area.trim()); }
    if (!reset && state.marketPage) { q += '&page=' + state.marketPage; }
    return api('market/listings', { query: q }).then(function (res) {
      if (!res.ok) { toast(failMsg(res), 'err'); return; }
      state.listings = reset ? res.items : (state.listings || []).concat(res.items);
      state.hasMore = !!res.has_more;
      state.marketPage = (res.page || 1);
      renderMarket();
    });
  }

  /* ---------- متابعة المحصول ---------- */
  function canFollow() {
    return state.user && state.user.role === 'buyer';
  }
  function loadFollowing() {
    if (!canFollow()) { state.following = []; return Promise.resolve(); }
    return api('market/following').then(function (res) {
      state.following = res && res.ok && res.ids ? res.ids.map(Number) : [];
      renderMarket();
    });
  }
  function isFollowed(id) { return state.following.indexOf(Number(id)) !== -1; }
  function toggleFollow(id, btn) {
    var on = isFollowed(id);
    var action = on ? 'market/unfollow' : 'market/follow';
    if (btn) { btn.disabled = true; }
    api(action, { body: { listing_id: Number(id) } }).then(function (res) {
      if (btn) { btn.disabled = false; }
      if (!res || !res.ok) { toast(failMsg(res), 'err'); return; }
      state.following = on
        ? state.following.filter(function (x) { return Number(x) !== Number(id); })
        : state.following.concat([Number(id)]);
      toast(on ? 'شيلنا المحصول من متابعاتك' : 'المحصول بقى في متابعاتك ✓');
      renderMarket();
    });
  }
  function followButton(l) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'followbtn' + (isFollowed(l.id) ? ' on' : '');
    b.setAttribute('aria-pressed', isFollowed(l.id) ? 'true' : 'false');
    b.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4h10v16l-5-4-5 4z"/></svg>' + (isFollowed(l.id) ? 'متابَع' : 'متابعة');
    b.onclick = function (e) { e.stopPropagation(); toggleFollow(l.id, b); };
    return b;
  }

  function renderMarket() {
    var grid = $('marketGrid'); if (!grid) { return; }
    grid.innerHTML = '';
    var items = state.listings || [];
    if (state.onlyFollowed) { items = items.filter(function (l) { return isFollowed(l.id); }); }
    var empty = $('marketEmpty'); if (empty) { empty.style.display = items.length ? 'none' : 'block'; }
    var more = $('marketMore'); if (more) { more.style.display = state.hasMore ? 'block' : 'none'; }
    items.forEach(function (l) {
      var card = document.createElement('article');
      card.className = 'market-card reveal';
      var img = document.createElement('div');
      var photo = cropPhoto(l.crop);
      if (photo) {
        img.className = 'market-img photo';
        var fig = document.createElement('figure');
        fig.className = 'card-photo';
        fig.style.margin = '0';
        var im = document.createElement('img');
        im.src = photo.src; im.alt = l.crop; im.loading = 'lazy'; im.width = 1200; im.height = 800;
        var cap = document.createElement('figcaption');
        cap.textContent = photo.credit;
        fig.appendChild(im); fig.appendChild(cap);
        img.appendChild(fig);
      } else {
        img.className = 'market-img';
        img.innerHTML = cropIconSvg(l.crop, 52);
        img.style.color = 'var(--green)';
      }
      var body = document.createElement('div');
      body.className = 'market-body';
      var h = document.createElement('h3'); h.textContent = l.crop;
      var meta = document.createElement('p');
      meta.textContent = (l.area || '') + ' · ' + (l.governorate || '') + ' · المتاح ' + money(l.remaining_kg) + ' كيلو';
      var price = document.createElement('div'); price.className = 'price';
      price.textContent = money(l.price_per_kg) + ' ج.م';
      var small = document.createElement('small'); small.textContent = ' / كيلو'; price.appendChild(small);
      var btn = document.createElement('button');
      btn.className = 'outline';
      if (l.is_mine) { btn.textContent = 'محصولك انت'; btn.disabled = true; btn.style.opacity = '.6'; }
      else if (!state.user) { btn.textContent = 'سجّل دخولك عشان تطلب'; btn.onclick = function () { location.href = 'login.php'; }; }
      else if (state.user.role === 'farmer' || state.user.role === 'admin') { btn.textContent = 'حساب مزارع — الشراء للمشترين'; btn.disabled = true; btn.style.opacity = '.6'; }
      else { btn.textContent = 'اطلب'; btn.onclick = function () { openOrder(l); }; }
      body.appendChild(h); body.appendChild(meta); body.appendChild(price);
      var acts = document.createElement('div');
      acts.className = 'card-actions';
      acts.appendChild(btn);
      if (canFollow() && !l.is_mine) { acts.appendChild(followButton(l)); }
      body.appendChild(acts);
      card.appendChild(img); card.appendChild(body);
      grid.appendChild(card);
    });
    revealNow();
  }

  function openOrder(l) {
    state.orderListing = l;
    if ($('orderTitle')) { $('orderTitle').textContent = 'اطلب ' + l.crop; }
    if ($('orderMeta')) { $('orderMeta').textContent = (l.area || '') + ' · ' + money(l.price_per_kg) + ' ج.م/كيلو · المتاح ' + money(l.remaining_kg) + ' كيلو'; }
    if ($('orderQty')) { $('orderQty').value = ''; }
    if ($('orderNote')) { $('orderNote').value = ''; }
    var e = $('orderErr'); if (e) { e.style.display = 'none'; }
    var m = $('orderModal'); if (m) { m.classList.add('show'); }
  }

  function submitOrder() {
    var l = state.orderListing; if (!l) { return; }
    var qty = parseFloat(($('orderQty') || {}).value || '0');
    var note = ($('orderNote') || {}).value || '';
    var err = $('orderErr');
    if (!qty || qty <= 0) { if (err) { err.style.display = 'block'; err.textContent = 'اكتب كمية صحيحة'; } return; }
    var btn = $('orderSubmit'); if (btn) { btn.disabled = true; }
    api('market/order/create', { body: { listing_id: l.id, quantity_kg: qty, note: note.trim() } }).then(function (res) {
      if (btn) { btn.disabled = false; }
      if (!res.ok) { if (err) { err.style.display = 'block'; err.textContent = failMsg(res); } return; }
      var m = $('orderModal'); if (m) { m.classList.remove('show'); }
      toast('تم إرسال الطلب للمزارع ✓');
      loadMarket(true);
    });
  }

  /* ---------- نشر محصول ---------- */
  function submitListing() {
    var body = {
      crop: (($('lCrop') || {}).value || '').trim(),
      quantity_kg: parseFloat((($('lQty') || {}).value || '').replace(',', '.')),
      price_per_kg: parseFloat((($('lPrice') || {}).value || '').replace(',', '.')),
      governorate: ($('lGov') || {}).value || '',
      area: (($('lArea') || {}).value || '').trim(),
      description: (($('lDesc') || {}).value || '').trim()
    };
    var err = $('lErr');
    if (err) { err.style.display = 'none'; }
    var btn = $('saveListing'); if (btn) { btn.disabled = true; }
    api('market/listing/create', { body: body }).then(function (res) {
      if (btn) { btn.disabled = false; }
      if (!res.ok) { if (err) { err.style.display = 'block'; err.textContent = failMsg(res); } else { toast(failMsg(res), 'err'); } return; }
      var r = $('lResult'); if (r) { r.style.display = 'block'; r.textContent = 'تم نشر ' + res.listing.crop + ' ✓ — هيظهر في السوق على طول.'; }
      toast('تم النشر ✓');
      ['lCrop', 'lQty', 'lPrice', 'lArea', 'lDesc'].forEach(function (k) { if ($(k)) { $(k).value = ''; } });
    });
  }

  /* ---------- الطلبات ---------- */
  var STATUS = { pending: 'منتظر', accepted: 'مقبول', rejected: 'مرفوض', completed: 'مكتمل', cancelled: 'ملغي' };
  function orderRow(o, box) {
    var row = document.createElement('div'); row.className = 'list-row reveal';
    var left = document.createElement('div');
    var b = document.createElement('b'); b.textContent = o.crop + ' · ' + money(o.quantity_kg) + ' كيلو';
    var m = document.createElement('div'); m.className = 'muted';
    m.textContent = 'الإجمالي ' + money(o.total_price) + ' ج.م · ' + (o.counterpart && o.counterpart.name ? o.counterpart.name : '') + (o.area ? ' · ' + o.area : '');
    left.appendChild(b); left.appendChild(m);
    var right = document.createElement('div');
    right.style.textAlign = 'left';
    var pill = document.createElement('span');
    pill.className = 'pill' + (o.status === 'pending' ? ' warn' : (o.status === 'rejected' || o.status === 'cancelled' ? ' bad' : ''));
    pill.textContent = STATUS[o.status] || o.status;
    right.appendChild(pill);
    var acts = document.createElement('div'); acts.className = 'actions'; acts.style.marginTop = '6px';
    function act(label, action, cls) {
      var x = document.createElement('button');
      x.className = 'btn-sm' + (cls ? ' ' + cls : '');
      x.textContent = label;
      x.onclick = function () { doOrderAction(o.id, action); };
      acts.appendChild(x);
    }
    if (box === 'incoming' && o.status === 'pending') { act('اقبل', 'accept'); act('ارفض', 'reject', 'ghost'); }
    if (box === 'outgoing' && o.status === 'pending') { act('إلغاء', 'cancel', 'ghost'); }
    if (box === 'outgoing' && o.status === 'accepted') { act('تم التسليم', 'complete'); act('إلغاء', 'cancel', 'ghost'); }
    if (acts.children.length) { right.appendChild(acts); }
    if (o.counterpart && o.counterpart.phone) {
      var ph = document.createElement('div'); ph.className = 'muted'; ph.textContent = '📞 ' + o.counterpart.phone;
      left.appendChild(ph);
    }
    row.appendChild(left); row.appendChild(right);
    return row;
  }

  function doOrderAction(id, action) {
    api('market/order/action', { body: { id: id, action: action } }).then(function (res) {
      if (!res.ok) { toast(failMsg(res), 'err'); return; }
      toast('تم تحديث الطلب');
      loadOrders();
    });
  }

  function loadOrders() {
    var inc = $('ordersIn'), out = $('ordersOut');
    if (!inc && !out) { return; }
    if (inc) {
      api('market/orders', { query: '&box=incoming' }).then(function (res) {
        inc.innerHTML = '';
        if (!res.ok) { inc.innerHTML = '<div class="empty">' + failMsg(res) + '</div>'; return; }
        if (!res.items.length) { inc.innerHTML = '<div class="empty">مفيش طلبات جاية لسه.</div>'; return; }
        res.items.forEach(function (o) { inc.appendChild(orderRow(o, 'incoming')); });
      });
    }
    if (out) {
      api('market/orders', { query: '&box=outgoing' }).then(function (res) {
        out.innerHTML = '';
        if (!res.ok) { out.innerHTML = '<div class="empty">' + failMsg(res) + '</div>'; return; }
        if (!res.items.length) { out.innerHTML = '<div class="empty">مفيش طلبات لسه. اطلب من السوق.</div>'; return; }
        res.items.forEach(function (o) { out.appendChild(orderRow(o, 'outgoing')); });
      });
    }
  }

  /* ---------- الجمعيات ---------- */
  var map = null, markers = [];
  function loadCharities() {
    return api('charities/list').then(function (res) {
      if (!res.ok) { toast(failMsg(res), 'err'); return; }
      state.charities = res.items || [];
      renderCharities();
      initMap(state.charities);
      var sel = $('donCharity');
      if (sel) {
        sel.innerHTML = '<option value="">بدون تحديد</option>';
        state.charities.forEach(function (c) {
          var o = document.createElement('option'); o.value = c.id; o.textContent = c.name; sel.appendChild(o);
        });
      }
    });
  }

  function renderCharities() {
    var list = $('charityList'); if (!list) { return; }
    list.innerHTML = '';
    (state.charities || []).forEach(function (c) {
      var card = document.createElement('div'); card.className = 'charity-card reveal';
      var ic = document.createElement('div'); ic.className = 'charity-icon'; ic.textContent = '🤲';
      var body = document.createElement('div');
      var b = document.createElement('b'); b.textContent = c.name;
      var p = document.createElement('p');
      p.textContent = (c.area || '') + (c.governorate ? ' · ' + c.governorate : '') + (c.is_demo ? ' · بيانات تجريبية' : '');
      body.appendChild(b); body.appendChild(p);
      if (c.phone) { var ph = document.createElement('p'); ph.textContent = '📞 ' + c.phone; body.appendChild(ph); }
      card.appendChild(ic); card.appendChild(body);
      list.appendChild(card);
    });
    if (!(state.charities || []).length) { list.innerHTML = '<div class="empty">مفيش جمعيات منشورة لسه.</div>'; }
    revealNow();
  }

  function initMap(items) {
    var box = $('charityMap');
    if (!box || !window.L) { return; }
    var pts = (items || []).filter(function (c) { return c.lat && c.lng; });
    if (!pts.length) { box.innerHTML = '<div class="empty" style="padding:40px 12px">مفيش إحداثيات للجمعيات المنشورة.</div>'; return; }
    if (!map) {
      map = L.map(box, { scrollWheelZoom: false }).setView([pts[0].lat, pts[0].lng], 9);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '© OpenStreetMap' }).addTo(map);
    }
    markers.forEach(function (m) { map.removeLayer(m); });
    markers = pts.map(function (c) { return L.marker([c.lat, c.lng]).addTo(map).bindPopup(c.name); });
    if (pts.length > 1) { map.fitBounds(pts.map(function (c) { return [c.lat, c.lng]; }), { padding: [24, 24] }); }
  }

  function locate() {
    if (!navigator.geolocation) { toast('المتصفح مش بيدعم تحديد الموقع'); return; }
    toast('بحدد موقعك…');
    navigator.geolocation.getCurrentPosition(function (pos) {
      var lat = pos.coords.latitude, lng = pos.coords.longitude;
      if (map) { map.setView([lat, lng], 11); L.circle([lat, lng], { radius: 300, color: '#246b45' }).addTo(map); }
      api('charities/nearest', { query: '&lat=' + lat + '&lng=' + lng + '&limit=5' }).then(function (res) {
        if (!res.ok) { toast(failMsg(res), 'err'); return; }
        state.charities = res.items; renderCharities();
        toast('أقرب ' + res.items.length + ' جمعية ظاهرة تحت الخريطة');
      });
      loadWeather(lat, lng);
    }, function () { toast('مقدرناش نحدد موقعك. اسمح بالموقع أو اكتب منطقتك.', 'warn'); }, { timeout: 12000 });
  }

  function loadWeather(lat, lng) {
    var box = $('weatherBox'); if (!box) { return; }
    api('weather/alerts', { query: '&lat=' + (lat || 30.9706) + '&lng=' + (lng || 31.1667) }).then(function (res) {
      box.style.display = 'block';
      if (!res.ok) { box.textContent = failMsg(res); return; }
      var txt = '🌦️ تنبيهات الطقس (48 ساعة): ';
      if (!res.alerts || !res.alerts.length) { txt += 'مفيش تنبيهات. الحرارة من ' + Math.round(res.min_temp_c) + '° لـ ' + Math.round(res.max_temp_c) + '°.'; }
      else { txt += res.alerts.map(function (a) { return a.title + ' — ' + a.detail; }).join(' | '); }
      box.textContent = txt;
    });
  }

  function submitDonation() {
    var body = {
      crop: (($('donCrop') || {}).value || '').trim(),
      quantity: (($('donQty') || {}).value || '').trim(),
      area: (($('donArea') || {}).value || '').trim(),
      note: (($('donNote') || {}).value || '').trim(),
      charity_id: ($('donCharity') || {}).value ? parseInt($('donCharity').value, 10) : 0
    };
    var out = $('donResult');
    api('donations/create', { body: body }).then(function (res) {
      if (!out) { toast(res.ok ? 'تم تسجيل طلب التبرع' : failMsg(res), res.ok ? undefined : 'err'); return; }
      out.style.display = 'block';
      out.textContent = res.ok ? 'تم تسجيل طلب التبرع ✓' : failMsg(res);
    });
  }

  /* ---------- المساعد ---------- */
  function addBubble(text, type) {
    var log = $('chatlog'); if (!log) { return; }
    var d = document.createElement('div');
    d.className = 'bubble ' + type;
    d.textContent = text;
    if (type === 'bot') {
      var b = document.createElement('button');
      b.textContent = ' 🔊'; b.className = 'iconbtn'; b.style.marginTop = '5px';
      b.onclick = function () { speak(text); };
      d.appendChild(document.createElement('br')); d.appendChild(b);
    }
    log.appendChild(d);
    log.scrollTop = log.scrollHeight;
  }

  function sendChat() {
    var input = $('chatInput'); if (!input) { return; }
    var v = input.value.trim(); if (!v) { return; }
    if (!state.user) { toast('سجّل دخولك عشان تستخدم المساعد', 'warn'); location.href = 'login.php'; return; }
    addBubble(v, 'user'); input.value = '';
    api('ai/chat', { body: { message: v } }).then(function (res) {
      if (!res.ok) { addBubble(failMsg(res), 'bot'); return; }
      addBubble(res.reply, 'bot');
    });
  }

  function doDiagnose() {
    var fileInput = $('plantImage');
    var out = $('diagnosis');
    if (!fileInput || !fileInput.files.length) { toast('اختار صورة النبات الأول', 'warn'); return; }
    if (!state.user) { toast('سجّل دخولك عشان تحلل صورة', 'warn'); location.href = 'login.php'; return; }
    var fd = new FormData();
    fd.append('image', fileInput.files[0]);
    fd.append('lang', state.lang === 'en' ? 'en' : 'ar');
    if ($('plantCrop') && $('plantCrop').value) { fd.append('crop', $('plantCrop').value.trim()); }
    if (out) { out.style.display = 'block'; out.textContent = 'بحلل الصورة…'; }
    api('ai/diagnose', { form: fd }).then(function (res) {
      if (!out) { return; }
      if (!res.ok) { out.textContent = failMsg(res); return; }
      var r = res.result || {};
      var lines = [];
      if (r.issue) { lines.push('المشكلة المحتملة: ' + r.issue); }
      if (r.confidence !== undefined) { lines.push('درجة الثقة: ' + r.confidence + '%'); }
      if (r.steps && r.steps.length) { lines.push('الخطوات: ' + r.steps.join(' · ')); }
      if (!lines.length) { lines.push(res.text || 'تم تحليل الصورة.'); }
      if (res.disclaimer) { lines.push('⚠️ ' + res.disclaimer); }
      out.textContent = lines.join('\n');
      speak(lines.join('. '));
    });
  }

  /* ---------- التحكم الصوتي ---------- */
  function commandVoice() {
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) { toast('التحكم الصوتي مش مدعوم هنا. جرّب Chrome.', 'warn'); return; }
    var hud = $('voiceHud');
    var r = new SR();
    r.lang = state.lang === 'en' ? 'en-US' : 'ar-EG';
    r.interimResults = false;
    if (hud) { hud.classList.add('show'); $('voiceHudMain').textContent = 'بسمعك…'; $('voiceHudSub').textContent = 'قول مثلاً: افتح السوق، أو عايز أبيع بطاطس'; }
    r.onresult = function (e) {
      var said = e.results[0][0].transcript;
      if (hud) { $('voiceHudMain').textContent = said; $('voiceHudSub').textContent = 'بجهز الطلب…'; }
      api('ai/intent', { body: { transcript: said, lang: state.lang === 'en' ? 'en' : 'ar', page: state.page } }).then(function (res) {
        if (hud) { hud.classList.remove('show'); }
        if (!res.ok) { toast(failMsg(res), 'err'); return; }
        handleIntent(res);
      });
    };
    r.onerror = function () { if (hud) { hud.classList.remove('show'); } toast('مقدرناش نسمع الصوت', 'warn'); };
    r.start();
  }

  function handleIntent(res) {
    var intent = res.intent || {};
    var name = intent.name || intent.intent || '';
    var slots = intent.slots || {};
    var say = intent.confirmation || res.confirmation || '';
    if (say) { toast(say); speak(say); }
    var go = { open_market: 'market.php', open_charity: 'charities.php', open_orders: 'orders.php', open_account: 'account.php', open_assistant: 'assistant.php' };
    if (go[name]) { setTimeout(function () { location.href = go[name]; }, 900); return; }
    if (name === 'publish_crop' && his_farmer()) {
      location.href = 'publish.php?crop=' + encodeURIComponent(slots.crop || '') + '&qty=' + encodeURIComponent(slots.quantity_kg || '') + '&price=' + encodeURIComponent(slots.price_per_kg || '');
    }
  }
  function his_farmer() { return state.user && (state.user.role === 'farmer' || state.user.role === 'admin'); }

  /* ---------- تشغيل ---------- */
  function boot() {
    applyTheme(localStorage.getItem('gh_theme') === 'dark');
    applyLang();
    fillGovernorates();
    var lb = $('langBtn'); if (lb) { lb.onclick = function () { state.lang = state.lang === 'en' ? 'ar' : 'en'; applyLang(); }; }
    var tb = $('themeBtn'); if (tb) { tb.onclick = function () { applyTheme(!document.body.classList.contains('dark')); }; }
    var tb2 = $('themeBtn2'); if (tb2) { tb2.onclick = function () { applyTheme(!document.body.classList.contains('dark')); }; }
    var vc = $('voiceCmdBtn'); if (vc) { vc.onclick = commandVoice; }

    if ($('loginBtn')) { $('loginBtn').onclick = doLogin; }
    if ($('regBtn')) { $('regBtn').onclick = doRegister; }
    if ($('toRegister')) { $('toRegister').onclick = function (e) { e.preventDefault(); $('loginForm').style.display = 'none'; $('registerForm').style.display = 'block'; $('authTitle').textContent = 'حساب جديد'; }; }
    if ($('toLogin')) { $('toLogin').onclick = function (e) { e.preventDefault(); $('registerForm').style.display = 'none'; $('loginForm').style.display = 'block'; $('authTitle').textContent = 'تسجيل الدخول'; }; }
    if ($('otpSendBtn2')) { $('otpSendBtn2').onclick = function () { sendOtp(); }; }
    if ($('otpVerifyBtn2')) { $('otpVerifyBtn2').onclick = function () { verifyOtp(($('otpCode2') || {}).value, function () { location.href = 'account.php'; }); }; }
    if ($('otpSendBtn')) { $('otpSendBtn').onclick = function () { sendOtp(); }; }
    if ($('otpVerifyBtn')) { $('otpVerifyBtn').onclick = function () { verifyOtp(($('otpCode') || {}).value); }; }
    if ($('accVerifyBtn')) { $('accVerifyBtn').onclick = function () { var b = $('otpBox'); if (b) { b.style.display = 'block'; } sendOtp(); }; }
    if ($('logoutBtn')) { $('logoutBtn').onclick = doLogout; }
    if ($('roleUpgradeBtn')) { $('roleUpgradeBtn').onclick = becomeFarmer; }

    if ($('searchBtn')) { $('searchBtn').onclick = function () { state.marketPage = 1; loadMarket(true); }; }
    if ($('resetBtn')) { $('resetBtn').onclick = function () { ['fCrop', 'fArea'].forEach(function (k) { if ($(k)) { $(k).value = ''; } }); if ($('fGov')) { $('fGov').value = ''; } state.marketPage = 1; loadMarket(true); }; }
    ['fCrop', 'fArea'].forEach(function (k) { var n = $(k); if (n) { n.addEventListener('keydown', function (e) { if (e.key === 'Enter') { state.marketPage = 1; loadMarket(true); } }); } });
    if ($('fGov')) { $('fGov').onchange = function () { state.marketPage = 1; loadMarket(true); }; }
    if ($('moreBtn')) { $('moreBtn').onclick = function () { state.marketPage = (state.marketPage || 1) + 1; loadMarket(false); }; }
    if ($('chipAll')) { $('chipAll').onclick = function () { state.onlyFollowed = false; $('chipAll').classList.add('on'); $('chipFollowing').classList.remove('on'); renderMarket(); }; }
    if ($('chipFollowing')) { $('chipFollowing').onclick = function () { state.onlyFollowed = true; $('chipFollowing').classList.add('on'); $('chipAll').classList.remove('on'); renderMarket(); }; }
    if ($('orderClose')) { $('orderClose').onclick = function () { $('orderModal').classList.remove('show'); }; }
    if ($('orderCancel')) { $('orderCancel').onclick = function () { $('orderModal').classList.remove('show'); }; }
    if ($('orderSubmit')) { $('orderSubmit').onclick = submitOrder; }
    if ($('saveListing')) { $('saveListing').onclick = submitListing; }
    if ($('donBtn')) { $('donBtn').onclick = submitDonation; }
    if ($('locateBtn')) { $('locateBtn').onclick = locate; }
    if ($('sendChat')) { $('sendChat').onclick = sendChat; }
    if ($('micBtn')) { $('micBtn').onclick = function () { startVoice(null); }; }
    if ($('chatInput')) { $('chatInput').addEventListener('keydown', function (e) { if (e.key === 'Enter') { sendChat(); } }); }
    if ($('plantImage')) {
      $('plantImage').onchange = function (e) {
        var f = e.target.files[0]; if (!f) { return; }
        var u = URL.createObjectURL(f);
        if ($('preview')) { $('preview').innerHTML = '<img src="' + u + '" alt="preview" style="max-width:100%;max-height:180px;border-radius:14px;object-fit:contain">'; }
        if ($('diagnosis')) { $('diagnosis').style.display = 'none'; }
      };
    }
    if ($('diagnoseBtn')) { $('diagnoseBtn').onclick = doDiagnose; }
    document.querySelectorAll('[data-soon]').forEach(function (b) { b.onclick = function () { toast('دي حاجة ضمن المرحلة الجاية، و هنضيف محتوى زراعي موثق.'); }; });

    // تعبئة النموذج من الرابط (النشر بالأمر الصوتي)
    var params = new URLSearchParams(location.search);
    if ($('lCrop') && params.get('crop')) { $('lCrop').value = params.get('crop'); }
    if ($('lQty') && params.get('qty')) { $('lQty').value = params.get('qty'); }
    if ($('lPrice') && params.get('price')) { $('lPrice').value = params.get('price'); }

    revealNow();
    loadMe().then(function () {
      if (state.page === 'market.php') { state.marketPage = 1; loadFollowing(); loadMarket(true); }
      if (state.page === 'orders.php') { loadOrders(); }
      if (state.page === 'charities.php') { loadCharities(); loadWeather(); }
      if (state.page === 'index.php') {
        api('market/listings', { query: '&per_page=1' }).then(function (r) { if (r.ok && $('statListings')) { $('statListings').textContent = r.total + ' محصول'; } });
        api('charities/list').then(function (r) { if (r.ok && $('statCharities')) { $('statCharities').textContent = r.items.length + ' جهة'; } });
      }
      if (state.page === 'account.php') { renderAccount(); }
      revealNow();
    });
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
