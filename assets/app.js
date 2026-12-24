/* Green Harvest - طبقة الواجهة. كل حاجة بتيجي من الـAPI، ومفيش بيانات مزيفة. */
(function () {
  'use strict';

  var API = 'api/index.php';
  var state = {
    lang: localStorage.getItem('gh_lang') || 'ar',
    user: null,
    meta: null,
    listings: [],
    orders: { incoming: [], outgoing: [] },
    charity: null,
    chatSession: localStorage.getItem('gh_chat') || '',
    followed: [],
    onlyFollowed: false
  };

  /* هل السيرفر بيطلب تأكيد الرقم قبل النشر/الطلب؟ (مفتاح أمان قابل للإرجاع) */
  function requireVerify() {
    return !state.meta || state.meta.require_phone_verified !== false;
  }

  var T = {
    ar: {
      login: 'دخول / حساب جديد', logout: 'خروج', myAccount: 'حسابي',
      loading: 'جاري التحميل…', empty: 'مفيش نتائج هنا لسه.',
      needLogin: 'لازم تسجّل دخولك الأول.',
      needVerify: 'لازم تأكد رقم موبايلك الأول. اضغط "تأكيد الرقم".',
      verifyNow: 'تأكيد الرقم', sendCode: 'ابعت كود التحقق',
      codeSent: 'بعتنالك كود تحقق. اكتبه هنا.',
      notConfigured: 'الخدمة دي مش متفعّلة على السيرفر لسه.',
      marketEmpty: 'مفيش محاصيل معروضة دلوقتي. أول واحد يعرض محصوله!',
      perKg: 'ج.م / كيلو', available: 'المتاح', kg: 'كيلو',
      order: 'اطلب', close: 'إغلاق', cancel: 'إلغاء', send: 'إرسال',
      save: 'حفظ', accept: 'اقبل', reject: 'ارفض', complete: 'تم الاستلام',
      cancelOrder: 'إلغاء الطلب', addListing: 'أضف محصولك', orders: 'طلباتي',
      nearest: 'أقرب الجمعيات', locate: 'حدد موقعي',
      demoRow: 'بيانات تجريبية للاختبار', verified: 'متحققة',
      weatherOk: 'الطقس ملائم', noAlerts: 'مفيش تنبيهات زراعية خلال 48 ساعة.',
      speak: 'اسمع', stopSpeak: 'إيقاف الصوت', listening: 'بسمعك… اتكلم',
      voiceUnsupported: 'الإدخال الصوتي مش مدعوم في المتصفح ده. جرّب Chrome.',
      micDenied: 'محتاجين إذن الميكروفون. اسمح به من إعدادات المتصفح.',
      offlineReady: 'الموقع محفوظ و بيشتغل من غير نت.',
      confirm: 'متأكد؟'
    },
    en: {
      login: 'Login / Sign up', logout: 'Log out', myAccount: 'My account',
      loading: 'Loading…', empty: 'Nothing here yet.',
      needLogin: 'Please sign in first.',
      needVerify: 'Verify your phone number first.',
      verifyNow: 'Verify number', sendCode: 'Send verification code',
      codeSent: 'We sent a code. Enter it here.',
      notConfigured: 'This service is not configured on the server yet.',
      marketEmpty: 'No produce listed yet. Be the first!',
      perKg: 'EGP / kg', available: 'Available', kg: 'kg',
      order: 'Order', close: 'Close', cancel: 'Cancel', send: 'Send',
      save: 'Save', accept: 'Accept', reject: 'Reject', complete: 'Received',
      cancelOrder: 'Cancel order', addListing: 'List your harvest', orders: 'My orders',
      nearest: 'Nearest charities', locate: 'Find my location',
      demoRow: 'Demo data for testing', verified: 'Verified',
      weatherOk: 'Weather looks fine', noAlerts: 'No farm alerts in the next 48 hours.',
      speak: 'Listen', stopSpeak: 'Stop audio', listening: 'Listening… speak now',
      voiceUnsupported: 'Voice input is not supported in this browser. Try Chrome.',
      micDenied: 'Microphone permission is needed.',
      offlineReady: 'Saved and works offline.',
      confirm: 'Are you sure?'
    }
  };
  function t(k) { return (T[state.lang] && T[state.lang][k]) || k; }

  var $ = function (id) { return document.getElementById(id); };
  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined && text !== null) n.textContent = text;
    return n;
  }
  function toast(msg, kind) {
    var box = $('toast');
    if (!box) return;
    box.textContent = msg;
    box.className = 'toast show' + (kind ? ' ' + kind : '');
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { box.className = 'toast'; }, 4200);
  }

  /* ---------- API ---------- */
  function api(action, opts) {
    opts = opts || {};
    var init = { method: opts.method || 'GET', credentials: 'same-origin', headers: {} };
    if (opts.form) {
      init.method = 'POST';
      init.body = opts.form;
      init.headers['X-Requested-With'] = 'XMLHttpRequest';
    } else if (init.method !== 'GET' && opts.body) {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opts.body);
    }
    var url = API + '?action=' + encodeURIComponent(action) + (opts.query || '');
    return fetch(url, init).then(function (r) {
      return r.json().catch(function () {
        return { ok: false, code: 'bad_response', message: 'رد غير مفهوم من السيرفر' };
      }).then(function (data) {
        data._status = r.status;
        return data;
      });
    }).catch(function () {
      return { ok: false, code: 'network', message: 'مفيش اتصال بالسيرفر. اتأكد من النت.', message_en: 'Network error' };
    });
  }
  function failMessage(res) {
    if (!res) return 'حصل خطأ';
    if (res.code === 'not_configured') {
      return (state.lang === 'en' ? (res.message_en || res.message) : res.message) + ' — ' + t('notConfigured');
    }
    if (res.code === 'network') return state.lang === 'en' ? 'No connection to the server.' : res.message;
    return (state.lang === 'en' ? (res.message_en || res.message) : res.message) || 'حصل خطأ';
  }
  function guard(res, okFn) {
    if (res && res.ok) { okFn(res); return true; }
    if (res && res.code === 'unauthorized') { openAuth('login'); toast(failMessage(res), 'err'); return false; }
    if (res && res.code === 'phone_unverified') { openAuth('otp'); toast(t('needVerify'), 'err'); return false; }
    toast(failMessage(res), 'err');
    return false;
  }

  /* ---------- اللغة و المظهر ---------- */
  function applyLang() {
    document.documentElement.lang = state.lang;
    document.documentElement.dir = state.lang === 'ar' ? 'rtl' : 'ltr';
    document.querySelectorAll('[data-ar]').forEach(function (n) {
      var v = n.getAttribute('data-' + state.lang);
      if (v !== null) {
        if (n.hasAttribute('data-attr')) n.setAttribute(n.getAttribute('data-attr'), v);
        else n.textContent = v;
      }
    });
    var b = $('langBtn'); if (b) b.textContent = state.lang === 'ar' ? 'EN' : 'ع';
    renderMarket(); renderOrders(); renderCharities(); renderAuthButton();
  }
  function applyTheme(dark) {
    document.body.classList.toggle('dark', !!dark);
    localStorage.setItem('gh_theme', dark ? 'dark' : 'light');
    var b = $('themeBtn');
    if (b) {
      b.innerHTML = dark
        ? '<span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19"/></svg></span>'
        : '<span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14A8 8 0 0 1 10 4a8 8 0 1 0 10 10z"/></svg></span>';
    }
  }

  /* ---------- حساب المستخدم ---------- */
  function renderAuthButton() {
    var b = $('authBtn');
    if (!b) return;
    if (state.user) {
      b.textContent = (state.user.name || '').split(' ')[0] + (state.user.phone_verified ? ' ✓' : '');
      b.onclick = function () { openAccount(); };
      b.classList.add('signed');
    } else {
      b.textContent = t('login');
      b.onclick = function () { openAuth('login'); };
      b.classList.remove('signed');
    }
    var v = $('verifyChip');
    if (v) {
      v.style.display = state.user && !state.user.phone_verified && requireVerify() ? 'inline-flex' : 'none';
      v.onclick = function () { openAuth('otp'); };
    }
  }

  function loadMe() {
    return api('auth/me').then(function (res) {
      if (res.ok && res.user) state.user = res.user;
      else state.user = null;
      renderAuthButton();
      return state.user;
    });
  }

  /* ---------- المودالات ---------- */
  function showModal(id) {
    var m = $(id); if (!m) return;
    m.classList.add('show');
    document.body.classList.add('modal-open');
    var f = m.querySelector('input,select,textarea');
    if (f) setTimeout(function () { f.focus(); }, 80);
  }
  function hideModal(id) {
    var m = $(id); if (!m) return;
    m.classList.remove('show');
    if (!document.querySelector('.modal.show')) document.body.classList.remove('modal-open');
  }
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-close]');
    if (c) { hideModal(c.getAttribute('data-close')); }
    if (e.target.classList && e.target.classList.contains('modal')) { hideModal(e.target.id); }
  });

  function openAuth(step) {
    $('authErr').textContent = '';
    ['login', 'register', 'otp'].forEach(function (s) {
      var n = $('auth-' + s);
      if (n) n.style.display = s === step ? 'block' : 'none';
    });
    $('authTitle').textContent = step === 'register' ? (state.lang === 'en' ? 'Create an account' : 'حساب جديد')
      : step === 'otp' ? (state.lang === 'en' ? 'Verify your phone' : 'تأكيد رقم الموبايل')
      : (state.lang === 'en' ? 'Sign in' : 'تسجيل الدخول');
    if (step === 'otp') {
      $('otpPhone').textContent = state.user ? state.user.phone : '';
      var info = $('otpInfo');
      if (state.meta && !state.meta.features.otp.configured) {
        info.textContent = state.lang === 'en'
          ? 'No verification channel is enabled on the server yet.'
          : 'مفيش قناة تحقق متفعّلة على السيرفر لسه.';
      } else {
        info.textContent = '';
      }
    }
    showModal('authModal');
  }

  function doLogin() {
    var phone = $('loginPhone').value.trim();
    var pass = $('loginPass').value;
    if (!phone || !pass) { $('authErr').textContent = state.lang === 'en' ? 'Enter phone and password' : 'اكتب الرقم و كلمة السر'; return; }
    $('loginBtn').disabled = true;
    api('auth/login', { method: 'POST', body: { phone: phone, password: pass } }).then(function (res) {
      $('loginBtn').disabled = false;
      if (!res.ok) { $('authErr').textContent = failMessage(res); return; }
      state.user = res.user;
      hideModal('authModal');
      renderAuthButton();
      applyRoleSurface();
      loadFollowing();
      toast(state.lang === 'en' ? 'Signed in' : 'أهلاً بيك');
      refreshAll();
      if (!res.user.phone_verified && requireVerify()) openAuth('otp');
    });
  }

  function doRegister() {
    var problem = emailProblem($('regEmail').value);
    if (problem) {
      showEmailHint(problem);
      $('authErr').textContent = problem;
      $('regEmail').focus();
      return;
    }
    showEmailHint('');
    if (!$('regRole').value) {
      $('authErr').textContent = state.lang === 'en'
        ? 'Choose the account type first: farmer, buyer, or charity.'
        : 'اختار نوع الحساب الأول: فلاح، مشتري، ولا جمعية.';
      $('regRole').focus();
      return;
    }
    var body = {
      name: $('regName').value.trim(),
      phone: $('regPhone').value.trim(),
      email: $('regEmail').value.trim(),
      password: $('regPass').value,
      role: $('regRole').value
    };
    $('regBtn').disabled = true;
    api('auth/register', { method: 'POST', body: body }).then(function (res) {
      $('regBtn').disabled = false;
      if (!res.ok) {
        var msg = failMessage(res);
        if (res.fields) msg += ' — ' + Object.values(res.fields).join('، ');
        $('authErr').textContent = msg;
        return;
      }
      state.user = res.user;
      renderAuthButton();
      applyRoleSurface();
      toast(state.lang === 'en' ? 'Account created' : 'تم إنشاء الحساب');
      if (document.body.dataset.page === 'login.php') { setTimeout(function () { location.href = 'account.php'; }, 700); return; }
      var otp = res.otp || {};
      if (otp.sent) {
        openAuth('otp');
        toast(t('codeSent'));
      } else if (otp.reason === 'not_configured' || otp.reason === 'no_email' || otp.reason === 'send_failed') {
        hideModal('authModal');
        var needVerify = !state.meta || state.meta.require_phone_verified !== false;
        var extra = needVerify
          ? (state.lang === 'en' ? 'You can browse now; verification is needed before selling or ordering.' : 'تقدر تتصفح دلوقتي، والتحقق مطلوب قبل البيع أو الطلب.')
          : (state.lang === 'en' ? 'You can list and order right away.' : 'تقدر تعرض و تطلب على طول.');
        toast((otp.message || '') + ' ' + extra, 'warn');
      } else {
        hideModal('authModal');
      }
      refreshAll();
    });
  }

  function doRequestOtp() {
    $('otpSendBtn').disabled = true;
    api('auth/otp/request', { method: 'POST', body: {} }).then(function (res) {
      $('otpSendBtn').disabled = false;
      if (!guard(res, function (r) {
        if (r.otp && r.otp.sent) { toast(t('codeSent')); $('otpStep2').style.display = 'block'; }
        else { $('authErr').textContent = (r.otp && r.otp.message) || failMessage({ code: 'not_configured' }); }
      })) return;
    });
  }

  function doVerifyOtp() {
    var code = ($('otpCode').value || '').replace(/\D/g, '');
    if (code.length !== 6) { $('authErr').textContent = state.lang === 'en' ? 'The code is 6 digits' : 'الكود 6 أرقام'; return; }
    api('auth/otp/verify', { method: 'POST', body: { code: code } }).then(function (res) {
      if (!res.ok) { $('authErr').textContent = failMessage(res); return; }
      state.user = res.user;
      renderAuthButton();
      hideModal('authModal');
      toast(state.lang === 'en' ? 'Phone verified' : 'تم تأكيد الرقم ✓');
      refreshAll();
    });
  }

  function doLogout() {
    api('auth/logout', { method: 'POST', body: {} }).then(function () {
      state.user = null;
      hideModal('accountModal');
      renderAuthButton();
      toast(state.lang === 'en' ? 'Signed out' : 'خرجت من الحساب');
      refreshAll();
    });
  }

  function openAccount() {
    var u = state.user;
    if (!u) return;
    var adminBox = $('adminStatus');
    if (adminBox) adminBox.style.display = (u.role === 'admin') ? '' : 'none';
    if (u.role === 'admin' && state.meta) fillFeatures();
    $('accName').textContent = u.name;
    $('accPhone').textContent = u.phone;
    $('accRole').textContent = u.role;
    $('accVerified').textContent = u.phone_verified ? '✓' : '—';
    $('accVerifyBtn').style.display = (u.phone_verified || !requireVerify()) ? 'none' : 'inline-flex';
    renderWaConfirm(u);
    showModal('accountModal');
  }

  /* لينك واتساب اختياري: مجرد فتح محادثة مع الفريق، مش تحقق من الرقم ولا بيمنع أي إجراء. */
  function renderWaConfirm(u) {
    var box = $('waBox'), a = $('waConfirm');
    if (!box || !a) return;
    var num = (state.meta && state.meta.whatsapp_contact) ? String(state.meta.whatsapp_contact).replace(/\D/g, '') : '';
    if (!num || !u) { box.style.display = 'none'; return; }
    var msg = state.lang === 'en'
      ? 'Hello Green Harvest, I just signed up. My name is ' + (u.name || '') + ' and my phone is ' + (u.phone || '') + '.'
      : 'أهلاً حصاد أخضر، أنا سجلت في المنصة. اسمي ' + (u.name || '') + ' و رقمي ' + (u.phone || '') + '.';
    a.href = 'https://wa.me/' + num + '?text=' + encodeURIComponent(msg);
    box.style.display = 'block';
  }

  /* ---------- طبيب النبات ---------- */
  function pickImage() {
    var f = $('plantImage').files[0];
    var p = $('preview');
    p.innerHTML = '';
    if (!f) return;
    var img = new Image();
    img.src = URL.createObjectURL(f);
    img.alt = '';
    img.style.maxWidth = '100%';
    img.style.borderRadius = '14px';
    p.appendChild(img);
  }

  function doDiagnose() {
    var f = $('plantImage').files[0];
    if (!f) {
      var noPhoto = state.lang === 'en' ? 'Choose a plant photo first.' : 'اختار صورة النبات الأول، و بعدها اضغط تحليل.';
      toast(noPhoto, 'warn');
      $('diagnosis').className = 'result show';
      $('diagnosis').textContent = noPhoto;
      return;
    }
    if (!state.user) { openAuth('login'); toast(t('needLogin'), 'warn'); return; }
    var fd = new FormData();
    fd.append('image', f);
    fd.append('crop', $('plantCrop').value.trim());
    fd.append('lang', state.lang);
    var btn = $('diagnoseBtn');
    btn.disabled = true;
    $('diagnosis').className = 'result show';
    $('diagnosis').textContent = t('loading');
    api('ai/diagnose', { form: fd }).then(function (res) {
      btn.disabled = false;
      if (!res.ok) { $('diagnosis').textContent = failMessage(res); return; }
      renderDiagnosis(res);
    });
  }

  function renderDiagnosis(res) {
    var box = $('diagnosis');
    box.innerHTML = '';
    var r = res.result;
    if (!r) {
      box.textContent = res.text || '';
      return;
    }
    var head = el('div', 'diag-head');
    head.appendChild(el('b', '', r.crop || ''));
    if (typeof r.confidence === 'number') head.appendChild(el('span', 'badge', r.confidence + '%'));
    box.appendChild(head);
    box.appendChild(el('p', 'diag-issue', r.issue || ''));
    if (r.symptoms && r.symptoms.length) {
      box.appendChild(el('b', 'diag-label', state.lang === 'en' ? 'What I see' : 'اللي باين'));
      var ul = el('ul');
      r.symptoms.forEach(function (s) { ul.appendChild(el('li', '', s)); });
      box.appendChild(ul);
    }
    if (r.causes && r.causes.length) {
      box.appendChild(el('b', 'diag-label', state.lang === 'en' ? 'Possible causes' : 'أسباب محتملة'));
      var ul2 = el('ul');
      r.causes.forEach(function (s) { ul2.appendChild(el('li', '', s)); });
      box.appendChild(ul2);
    }
    if (r.actions && r.actions.length) {
      box.appendChild(el('b', 'diag-label', state.lang === 'en' ? 'Safe next steps' : 'خطوات آمنة'));
      var ul3 = el('ul');
      r.actions.forEach(function (s) { ul3.appendChild(el('li', '', s)); });
      box.appendChild(ul3);
    }
    box.appendChild(el('p', 'disclaimer', res.disclaimer || ''));
    var btn = el('button', 'smallbtn', t('speak'));
    btn.onclick = function () { speak(box.innerText); };
    box.appendChild(btn);
  }

  /* ---------- المساعد ---------- */
  function addBubble(text, who) {
    var log = $('chatlog');
    var b = el('div', 'bubble ' + who, text);
    if (who === 'bot') {
      var s = el('button', 'iconbtn speakbtn', '🔊');
      s.title = t('speak');
      s.onclick = function () { speak(text); };
      b.appendChild(s);
    }
    log.appendChild(b);
    log.scrollTop = log.scrollHeight;
  }

  function sendChat() {
    var input = $('chatInput');
    var v = input.value.trim();
    if (!v) return;
    if (!state.user) { openAuth('login'); toast(t('needLogin'), 'warn'); return; }
    addBubble(v, 'user');
    input.value = '';
    var typing = el('div', 'bubble bot typing', '…');
    $('chatlog').appendChild(typing);
    $('chatlog').scrollTop = $('chatlog').scrollHeight;
    api('ai/chat', { method: 'POST', body: { message: v, session_id: state.chatSession } }).then(function (res) {
      typing.remove();
      if (!res.ok) { addBubble(failMessage(res), 'bot'); return; }
      if (res.session_id) { state.chatSession = res.session_id; localStorage.setItem('gh_chat', res.session_id); }
      addBubble(res.reply, 'bot');
      speak(res.reply);
    });
  }

  /* ---------- الصوت ---------- */
  var speaking = null;
  function speak(text) {
    if (!('speechSynthesis' in window)) { toast(t('voiceUnsupported'), 'warn'); return; }
    window.speechSynthesis.cancel();
    var u = new SpeechSynthesisUtterance(String(text || '').slice(0, 600));
    u.lang = state.lang === 'ar' ? 'ar-EG' : 'en-US';
    u.rate = 0.98;
    var voices = window.speechSynthesis.getVoices();
    for (var i = 0; i < voices.length; i++) {
      if (voices[i].lang && voices[i].lang.toLowerCase().indexOf(state.lang === 'ar' ? 'ar' : 'en') === 0) { u.voice = voices[i]; break; }
    }
    speaking = u;
    window.speechSynthesis.speak(u);
  }
  function stopSpeak() {
    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
  }

  var recog = null;
  function startVoice(targetId) {
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) { toast(t('voiceUnsupported'), 'warn'); return; }
    if (recog) { try { recog.abort(); } catch (e) {} recog = null; }
    var r = new SR();
    r.lang = state.lang === 'ar' ? 'ar-EG' : 'en-US';
    r.interimResults = true;
    r.continuous = false;
    r.maxAlternatives = 1;
    var target = targetId ? $(targetId) : $('chatInput');
    var base = target.value || '';
    var micBtn = $('micBtn');
    if (micBtn) micBtn.classList.add('listening');
    toast(t('listening'));
    r.onresult = function (e) {
      var txt = '';
      for (var i = e.resultIndex; i < e.results.length; i++) txt += e.results[i][0].transcript;
      target.value = (base ? base + ' ' : '') + txt;
      if (e.results[e.results.length - 1].isFinal && !targetId) {
        // في الشات نبعت تلقائي لما الكلام يخلص
        setTimeout(function () { if (target.value.trim()) sendChat(); }, 400);
      }
    };
    r.onerror = function (ev) {
      if (micBtn) micBtn.classList.remove('listening');
      if (ev.error === 'not-allowed' || ev.error === 'service-not-allowed') toast(t('micDenied'), 'err');
      else if (ev.error === 'no-speech') toast(state.lang === 'en' ? 'I did not hear anything.' : 'مسِمتش حاجة. جرّب تاني.', 'warn');
      else if (ev.error !== 'aborted') toast(state.lang === 'en' ? 'Voice error: ' + ev.error : 'مشكلة في الصوت: ' + ev.error, 'err');
    };
    r.onend = function () { if (micBtn) micBtn.classList.remove('listening'); };
    recog = r;
    try { r.start(); } catch (e) { toast(t('voiceUnsupported'), 'warn'); }
  }

  /* ---------- التحكم الصوتي على مستوى الموقع ----------
     الكلام الحر بيتبعت للسيرفر (ai/intent) اللي بيحوّله لأمر منظم
     بـGemini، و هنا بننفّذ الأمر و بنأكد بصوت. */

  var cmdRecog = null;

  function hud(show, main, sub) {
    var h = $('voiceHud');
    if (!h) return;
    if (!show) { h.classList.remove('show'); return; }
    var m = $('voiceHudMain'), s = $('voiceHudSub');
    if (m) m.textContent = main || '';
    if (s) s.textContent = sub || '';
    h.classList.add('show');
  }

  function currentSection() {
    var ids = ['doctor', 'market', 'charity', 'features'];
    var best = 'home', bestD = 1e9;
    ids.forEach(function (id) {
      var n = $(id);
      if (!n) return;
      var d = Math.abs(n.getBoundingClientRect().top);
      if (d < bestD) { bestD = d; best = id; }
    });
    return best;
  }

  function screenSummary() {
    var parts = [];
    parts.push('محاصيل معروضة: ' + state.listings.length);
    if (state.user) parts.push('مستخدم داخل: ' + state.user.name + (state.user.phone_verified ? ' (الرقم متحقق)' : ''));
    var cl = $('charityList');
    if (cl) parts.push('جمعيات ظاهرة: ' + cl.children.length);
    var mk = $('marketCount');
    if (mk) parts.push('العداد المكتوب: ' + mk.textContent);
    return parts.join(' | ');
  }

  function startCommand() {
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) { toast(t('voiceUnsupported'), 'warn'); return; }
    if (!state.meta) { toast(state.lang === 'en' ? 'Still loading. Try again in a second.' : 'لسه بحمّل. جرّب بعد ثانية.', 'warn'); return; }
    if (!state.meta.features || !state.meta.features.ai.configured) {
      var msg = state.lang === 'en'
        ? 'Voice control needs the AI assistant, and no Gemini key is set on the server yet. The mic inside the chat box still writes what you say.'
        : 'التحكم بالصوت محتاج المساعد الذكي، و مفتاح Gemini مش متضاف على السيرفر لسه. المايك اللي جوه الشات لسه بيكتب اللي بتقوله.';
      toast(msg, 'warn');
      speak(msg);
      return;
    }
    if (cmdRecog) { try { cmdRecog.abort(); } catch (e) {} cmdRecog = null; }
    var r = new SR();
    r.lang = state.lang === 'ar' ? 'ar-EG' : 'en-US';
    r.interimResults = false;
    r.continuous = false;
    r.maxAlternatives = 1;
    var btn = $('voiceCmdBtn');
    if (btn) btn.classList.add('listening');
    hud(true, state.lang === 'en' ? 'Listening…' : 'بسمعك…', state.lang === 'en' ? 'Say what you want to do' : 'قول عايز تعمل إيه');
    r.onresult = function (e) {
      var said = e.results[0][0].transcript;
      hud(true, said, state.lang === 'en' ? 'Working on it…' : 'بفهم الأمر…');
      sendIntent(said);
    };
    r.onerror = function (ev) {
      hud(false);
      if (btn) btn.classList.remove('listening');
      if (ev.error === 'not-allowed' || ev.error === 'service-not-allowed') toast(t('micDenied'), 'err');
      else if (ev.error === 'no-speech') toast(state.lang === 'en' ? 'I did not hear anything.' : 'مسِمتش حاجة. جرّب تاني.', 'warn');
      else if (ev.error !== 'aborted') toast(state.lang === 'en' ? 'Voice error: ' + ev.error : 'مشكلة في الصوت: ' + ev.error, 'err');
    };
    r.onend = function () { if (btn) btn.classList.remove('listening'); };
    cmdRecog = r;
    try { r.start(); } catch (e) { hud(false); toast(t('voiceUnsupported'), 'warn'); }
  }

  function sendIntent(said) {
    api('ai/intent', {
      method: 'POST',
      body: { transcript: said, lang: state.lang, page: currentSection(), screen: screenSummary() }
    }).then(function (res) {
      if (!res.ok) {
        hud(false);
        var msg = failMessage(res);
        toast(msg, 'err');
        speak(msg);
        return;
      }
      hud(true, said, res.say);
      runVoiceIntent(res);
      speak(res.say);
      setTimeout(function () { hud(false); }, 2800);
    });
  }

  function scrollToId(id) {
    if (id === 'home') { window.scrollTo({ top: 0, behavior: 'smooth' }); return; }
    var n = $(id);
    if (n) n.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function pickGov(selectId, gov) {
    var s = $(selectId);
    if (!s || !gov) return false;
    var want = String(gov).trim();
    for (var i = 0; i < s.options.length; i++) {
      var o = s.options[i];
      var txt = (o.textContent || '').trim();
      if (txt === want || txt.indexOf(want) >= 0 || want.indexOf(txt) >= 0) {
        s.value = o.value;
        return true;
      }
    }
    return false;
  }

  function findListing(p) {
    var id = p.listing_id ? parseInt(p.listing_id, 10) : 0;
    if (id) {
      for (var i = 0; i < state.listings.length; i++) if (state.listings[i].id === id) return state.listings[i];
    }
    var crop = (p.crop || '').trim().toLowerCase();
    if (!crop) return state.listings[0] || null;
    for (var j = 0; j < state.listings.length; j++) {
      if ((state.listings[j].crop || '').toLowerCase().indexOf(crop) >= 0) return state.listings[j];
    }
    return null;
  }

  function runVoiceIntent(res) {
    var p = res.params || {};
    switch (res.action) {
      case 'navigate':
        scrollToId(p.target || 'home');
        break;

      case 'filter_market':
        if ($('fCrop')) $('fCrop').value = p.crop || '';
        pickGov('fGov', p.governorate);
        scrollToId('market');
        loadListings();
        break;

      case 'open_listing': {
        var l = findListing(p);
        scrollToId('market');
        if (l) openOrder(l);
        else toast(state.lang === 'en' ? 'No matching crop on the market right now.' : 'مفيش محصول مطابق معروض دلوقتي.', 'warn');
        break;
      }

      case 'publish_crop':
        scrollToId('market');
        openListingForm();
        if ($('listingModal') && $('listingModal').classList.contains('show')) {
          if (p.crop) $('lCrop').value = p.crop;
          if (p.quantity_kg) $('lQty').value = p.quantity_kg;
          if (p.price_per_kg) $('lPrice').value = p.price_per_kg;
          pickGov('lGov', p.governorate);
          if (p.area) $('lArea').value = p.area;
          if (p.note) $('lDesc').value = p.note;
        }
        break;

      case 'order_crop': {
        var lo = findListing(p);
        scrollToId('market');
        if (lo) {
          openOrder(lo);
          if (p.quantity_kg && $('orderQty')) $('orderQty').value = p.quantity_kg;
          if (p.note && $('orderNote')) $('orderNote').value = p.note;
        } else {
          toast(state.lang === 'en' ? 'No matching crop on the market right now.' : 'مفيش محصول مطابق معروض دلوقتي.', 'warn');
        }
        break;
      }

      case 'find_charity': {
        scrollToId('charity');
        if (p.area && $('donArea')) $('donArea').value = p.area;
        var list = $('charityList');
        var first = list && list.querySelector('.charity-card h3, .charity-card b');
        if (first) speak(first.textContent);
        break;
      }

      case 'start_diagnose':
        scrollToId('doctor');
        if ($('plantCrop')) $('plantCrop').focus();
        break;

      case 'ask_assistant':
        scrollToId('doctor');
        if ($('chatInput') && p.question) {
          $('chatInput').value = p.question;
          sendChat();
        }
        break;

      case 'set_language':
        state.lang = p.lang === 'en' ? 'en' : 'ar';
        localStorage.setItem('gh_lang', state.lang);
        applyLang();
        break;

      case 'set_theme':
        applyTheme(p.theme === 'dark');
        break;

      case 'read_screen': {
        var text = state.lang === 'en'
          ? 'You are on the ' + currentSection() + ' section. ' + state.listings.length + ' crops are listed.'
          : 'إنت في قسم ' + currentSection() + '. فيه ' + state.listings.length + ' محصول معروض.';
        if (state.user) text += state.lang === 'en' ? ' Signed in as ' + state.user.name + '.' : ' داخل باسم ' + state.user.name + '.';
        speak(text);
        break;
      }

      case 'help': {
        var help = state.lang === 'en'
          ? 'You can say: show me the market, filter tomatoes, list my crop with quantity and price, order tomatoes, open the nearest charity, or ask the assistant a question.'
          : 'تقدر تقول: وريني السوق، فلتر الطماطم، اعرض محصولي بكام كيلو و بسعر كام، اطلب طماطم، افتح أقرب جمعية، أو اسأل المساعد سؤال.';
        speak(help);
        break;
      }

      default:
        break;
    }
  }

  /* ---------- أيقونات خطية معنى كل واحدة زي محتوى الكارت ---------- */
  var ICONS = {
    tomato: '<path d="M12 7c3.5 0 6 2.5 6 6s-2.5 6-6 6-6-2.5-6-6 2.5-6 6-6z"/><path d="M12 7c0-2 1-3 3-3M12 7c0-2-1-3-3-3M9 7c1.5 1 4.5 1 6 0"/>',
    pepper: '<path d="M9 8c-3 1-4 4-4 7 0 3 2 5 5 5 4 0 7-4 7-9 0-2-1-3-3-3"/><path d="M13 8c0-2 1-3 3-3"/>',
    onion: '<path d="M12 6c3 2 5 5 5 8s-2 6-5 6-5-3-5-6 2-6 5-8z"/><path d="M12 6V3M9.5 5 8 3.5M14.5 5 16 3.5"/>',
    leaf: '<path d="M12 21C7 21 3 17 3 12 3 7 8 3 21 3c0 13-4 18-9 18z"/><path d="M12 21c0-6 3-10 7-13"/>',
    basket: '<path d="M3 9h18l-2 11H5z"/><path d="M8 9c0-4 8-4 8 0"/>',
    heart: '<path d="M12 20C4 14 3 9 6.5 6.5 9 4.5 12 6 12 8c0-2 3-3.5 5.5-1.5C21 9 20 14 12 20z"/>',
    shield: '<path d="M12 3l7 3v6c0 4-3 7-7 9-4-2-7-5-7-9V6z"/><path d="M9 12l2 2 4-4"/>',
    flask: '<path d="M9 3h6M10 3v6l-4 8a2 2 0 0 0 2 3h8a2 2 0 0 0 2-3l-4-8V3"/>',
    mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/>',
    sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19"/>',
    speaker: '<path d="M4 9h3l5-4v14l-5-4H4z"/><path d="M16 8.5a5 5 0 0 1 0 7"/><path d="M18.5 6a8.5 8.5 0 0 1 0 12"/>',
    stop: '<path d="M6 6h12v12H6z"/>',
    bookmark: '<path d="M7 4h10v16l-5-4-5 4z"/>',
    cucumber: '<path d="M5 15c-1-4 4-9 8-9s6 3 6 6-5 8-9 8c-2 0-4-2-5-5z"/><path d="M9 13h.01M12 10h.01M13 15h.01"/>',
    potato: '<ellipse cx="12" cy="12" rx="8" ry="6.5"/><circle cx="9.5" cy="10.5" r=".8"/><circle cx="13.5" cy="14" r=".8"/><circle cx="15" cy="10" r=".7"/>',
    greens: '<path d="M12 21V9"/><path d="M12 12c-4 0-6-2-6-6 4 0 6 2 6 6z"/><path d="M12 12c4 0 6-2 6-6-4 0-6 2-6 6z"/>'
  };
  function icon(name, cls) {
    var wrap = document.createElement('span');
    wrap.className = 'licon ' + (cls || '');
    wrap.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || ICONS.leaf) + '</svg>';
    return wrap;
  }

  /* ---------- قراءة الكارت بصوت عالي ---------- */
  var cardUtter = null;
  var cardBtn = null;

  function arabicVoice() {
    if (!('speechSynthesis' in window)) return null;
    var vs = window.speechSynthesis.getVoices() || [];
    var eg = null, sa = null, anyAr = null;
    for (var i = 0; i < vs.length; i++) {
      var lg = (vs[i].lang || '').toLowerCase();
      if (lg === 'ar-eg' || lg.indexOf('ar-eg') === 0) { eg = eg || vs[i]; }
      else if (lg === 'ar-sa' || lg.indexOf('ar-sa') === 0) { sa = sa || vs[i]; }
      else if (lg.indexOf('ar') === 0) { anyAr = anyAr || vs[i]; }
    }
    return eg || sa || anyAr;
  }

  function stopCardSpeech() {
    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
    cardUtter = null;
    if (cardBtn) { cardBtn.classList.remove('speaking'); cardBtn.innerHTML = speakerSvg(); cardBtn = null; }
  }

  function speakerSvg() {
    // نفس أيقونة المايك بتاعة الهيدر بالظبط
    return '<span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true">' + ICONS.mic + '</svg></span>';
  }
  function stopSvg() {
    return '<span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true">'
      + '<rect class="stopsq" x="5" y="5" width="14" height="14" rx="2"/></svg></span>';
  }

  function speakCard(btn, text) {
    if (!('speechSynthesis' in window)) {
      toast(state.lang === 'en' ? 'This browser cannot read text aloud.' : 'المتصفح ده مش بيدعم القراءة بصوت.', 'warn');
      return;
    }
    if (cardBtn === btn) { stopCardSpeech(); return; }
    stopCardSpeech();
    var v = arabicVoice();
    if (!v) {
      toast(state.lang === 'en'
        ? 'No Arabic voice is installed on this device, so reading aloud is off.'
        : 'مفيش صوت عربي متاح على الجهاز ده، فالقراءة بصوت متوقفة.', 'warn');
      return;
    }
    var u = new SpeechSynthesisUtterance(text);
    try { u.voice = v; } catch (e) { /* بعض المتصفحات بترفض الكائن؛ اللغة لوحدها كفاية */ }
    u.lang = (v && v.lang) ? v.lang : 'ar-EG';
    u.rate = 0.98;
    u.onend = function () { if (cardBtn === btn) stopCardSpeech(); };
    u.onerror = function () { if (cardBtn === btn) stopCardSpeech(); };
    cardUtter = u;
    cardBtn = btn;
    btn.classList.add('speaking');
    btn.innerHTML = stopSvg();
    window.speechSynthesis.speak(u);
  }

  function speakButton(text) {
    if (!CARD_SPEAK) return null;
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'speakbtn';
    b.setAttribute('aria-label', state.lang === 'en' ? 'Read this card aloud' : 'اقرأ الكارت بصوت');
    b.innerHTML = speakerSvg();
    b.onclick = function (e) { e.stopPropagation(); speakCard(b, text); };
    return b;
  }

  function marketSpeech(l) {
    var parts = [];
    if (state.lang === 'en') {
      parts.push(String(l.crop));
      if (l.area) parts.push('in ' + l.area);
      if (l.governorate) parts.push(l.governorate);
      parts.push(Number(l.price_per_kg) + ' pounds per kilo');
      parts.push('available ' + Number(l.remaining_kg) + ' kilos');
      return parts.join(', ');
    }
    parts.push('محصول ' + String(l.crop));
    if (l.area) parts.push('منطقة ' + l.area);
    if (l.governorate) parts.push('محافظة ' + l.governorate);
    parts.push('السعر ' + Number(l.price_per_kg) + ' جنيه للكيلو');
    parts.push('المتاح ' + Number(l.remaining_kg) + ' كيلو');
    return parts.join('، ') + '.';
  }

  function charitySpeech(c) {
    var parts = [];
    if (state.lang === 'en') {
      parts.push(String(c.name));
      if (c.area) parts.push(c.area);
      if (c.governorate) parts.push(c.governorate);
      parts.push(c.verified ? 'verified organisation' : (c.is_demo ? 'demo row, not a real organisation' : 'not verified yet'));
      return parts.join(', ');
    }
    parts.push(String(c.name));
    if (c.area) parts.push('منطقة ' + c.area);
    if (c.governorate) parts.push('محافظة ' + c.governorate);
    parts.push(c.verified ? 'جهة موثقة' : (c.is_demo ? 'صف تجريبي، مش جهة حقيقية' : 'لسه مش موثقة'));
    return parts.join('، ') + '.';
  }

  /* ---------- متابعة المحصول (الواجهة مقفولة مؤقتاً) ---------- */
  var FOLLOW_UI_ENABLED = false;
  function loadFollowing() {
    if (!state.user) { state.followed = []; return; }
    api('market/following').then(function (res) {
      if (res.ok && res.ids) { state.followed = res.ids; renderMarket(); }
    });
  }

  function isFollowed(id) { return state.followed.indexOf(Number(id)) !== -1; }

  function toggleFollow(listing, btn) {
    if (!state.user) { openAuth('login'); toast(t('needLogin'), 'warn'); return; }
    var on = isFollowed(listing.id);
    var action = on ? 'market/unfollow' : 'market/follow';
    btn.disabled = true;
    api(action, { method: 'POST', body: { listing_id: listing.id } }).then(function (res) {
      btn.disabled = false;
      if (!guard(res, function () {
        if (on) {
          state.followed = state.followed.filter(function (x) { return Number(x) !== Number(listing.id); });
          toast(state.lang === 'en' ? 'Removed from following' : 'شيلناه من المتابعات');
        } else {
          state.followed.push(Number(listing.id));
          toast(state.lang === 'en' ? 'Following this listing' : 'بقيت بتتابع المحصول ده');
        }
        renderMarket();
      })) return;
    });
  }

  function followButton(l) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'followbtn' + (isFollowed(l.id) ? ' on' : '');
    b.setAttribute('aria-label', state.lang === 'en' ? 'Follow this listing' : 'متابعة المحصول');
    b.innerHTML = '<span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true">' + ICONS.bookmark + '</svg></span>';
    b.onclick = function (e) { e.stopPropagation(); toggleFollow(l, b); };
    return b;
  }

  /* ---------- لوحة أسعار الهيرو: أرقام حقيقية من السوق ---------- */
  function renderHeroBoard() {
    var box = $('heroBoardRows');
    if (!box) return;
    box.innerHTML = '';
    // صف واحد لكل محصول: نجمع الأسماء المتكررة و نعرض أرخص سعر و منطقة البائع
    var byCrop = {};
    var shown = state.onlyFollowed ? state.listings.filter(function (x) { return isFollowed(x.id); }) : state.listings;
    if (state.onlyFollowed && !shown.length) {
      grid.appendChild(el('p', 'empty', state.lang === 'en' ? 'You are not following anything yet.' : 'مش بتتابع أي محصول لسه.'));
      return;
    }
    shown.forEach(function (l) {
      var key = String(l.crop || '').trim().toLowerCase();
      if (!key) return;
      var cur = byCrop[key];
      if (!cur || Number(l.price_per_kg) < Number(cur.price_per_kg)) byCrop[key] = l;
    });
    var items = Object.keys(byCrop).map(function (k) { return byCrop[k]; }).slice(0, 4);
    var cnt = $('heroBoardCount');
    if (cnt) cnt.textContent = items.length ? (items.length + ' محصول') : '';
    if (!items.length) {
      var empty = el('div', 'pbrow');
      empty.appendChild(el('span', 'name', state.lang === 'en' ? 'No prices yet' : 'مفيش أسعار لسه'));
      box.appendChild(empty);
      return;
    }
    items.forEach(function (l) {
      var row = el('div', 'pbrow');
      var label = l.crop + (l.area ? ' · ' + l.area : '');
      row.appendChild(el('span', 'name', label));
      row.appendChild(el('span', 'leader'));
      row.appendChild(el('span', 'amt', Number(l.price_per_kg).toFixed(2)));
      box.appendChild(row);
    });
  }

  /* ---------- ظهور تدريجي مع السكرول (دفتر السوق) ---------- */
  var revealObserver = null;
  function initReveal() {
    if (!('IntersectionObserver' in window)) return;
    if (!revealObserver) {
      revealObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) return;
          en.target.classList.add('in');
          revealObserver.unobserve(en.target);
        });
      }, { threshold: 0.15, rootMargin: '0px 0px -10% 0px' });
    }
    var nodes = document.querySelectorAll('.section > .wrap > *, .market-grid > *, .charity-list > *, .stats > *, .grid > *');
    for (var i = 0; i < nodes.length; i++) {
      var n = nodes[i];
      if (n.classList.contains('reveal') || n.classList.contains('in')) continue;
      n.classList.add('reveal');
      var idx = n.parentNode ? Array.prototype.indexOf.call(n.parentNode.children, n) : 0;
      n.style.transitionDelay = (Math.min(idx, 4) * 60) + 'ms';
      revealObserver.observe(n);
    }
  }

  /* ---------- فصل الأدوار: كل دور يشوف أدواته بس ---------- */
  var CARD_SPEAK = false; /* النسخة الكلاسيكية: مفيش زرار قراءة على الكروت */

  function isFarmerRole(u) { return !!u && (u.role === 'farmer' || u.role === 'admin'); }

  function applyRoleSurface() {
    var u = state.user;
    var farmer = isFarmerRole(u);
    var buyer = !!u && u.role === 'buyer';
    var pub = $('newListingBtn');
    if (pub) pub.style.display = farmer ? '' : 'none';
    var don = $('donationPanel');
    if (don) don.style.display = farmer ? '' : 'none';
    var hint = $('farmerHint');
    if (hint) hint.style.display = farmer ? 'none' : '';
    var up = $('roleUpgradeBtn');
    if (up) up.style.display = buyer ? '' : 'none';
    var ord = $('ordersBtn');
    if (ord) ord.style.display = u ? '' : 'none';

    // كلام قسم الجمعيات: نسخة للمزارع و نسخة لغيره
    [['charityHeadFarmer', farmer], ['charitySubFarmer', farmer], ['charityHeadPublic', !farmer], ['charitySubPublic', !farmer]].forEach(function (pair) {
      var n = $(pair[0]);
      if (n) n.style.display = pair[1] ? '' : 'none';
    });

    // تاب "طلبات جاية" للفلاح بس، و المشتري يفتح على "طلباتي أنا"
    var tIn = $('tabIncoming'), tOut = $('tabOutgoing');
    if (tIn && tOut) {
      tIn.style.display = farmer ? '' : 'none';
      ghOrdersTab(farmer ? 'in' : 'out');
    }

    // اسم الرابط في القايمة: الفلاح "التبرع"، غيره "الجمعيات"
    [['navDonateTop', 'Donation', 'Charities'], ['navDonateBottom', 'Donate', 'Charities']].forEach(function (row) {
      var n = $(row[0]);
      if (!n) return;
      var ar = farmer ? 'التبرع' : 'الجمعيات';
      var en = farmer ? row[1] : row[2];
      n.setAttribute('data-ar', ar);
      n.setAttribute('data-en', en);
      n.textContent = state.lang === 'en' ? en : ar;
    });
  }

  /* تبديل تابات الطلبات - بيتنادى من زرار التاب و من فصل الأدوار */
  window.ghOrdersTab = function (which) {
    var tIn = $('tabIncoming'), tOut = $('tabOutgoing');
    var inc = $('ordersIn'), out = $('ordersOut');
    if (!inc || !out) return;
    var showIn = which === 'in';
    if (showIn && tIn && getComputedStyle(tIn).display === 'none') showIn = false;
    inc.style.display = showIn ? 'block' : 'none';
    out.style.display = showIn ? 'none' : 'block';
    if (tIn) tIn.classList.toggle('on', showIn);
    if (tOut) tOut.classList.toggle('on', !showIn);
  };

  function becomeFarmer() {
    if (!confirm(state.lang === 'en'
      ? 'Switch this account to a farmer account? You will be able to list crops and donate surplus.'
      : 'تحوّل حسابك لمزارع؟ هتقدر تعرض محصولك و تتبرع بالفائض.')) return;
    api('auth/become-farmer', { method: 'POST', body: { confirm: true } }).then(function (res) {
      if (!guard(res, function (r) {
        state.user = r.user;
        hideModal('accountModal');
        applyRoleSurface();
        renderAuthButton();
        toast(state.lang === 'en' ? 'Your account is now a farmer account.' : 'حسابك بقى حساب مزارع ✓');
      })) {
        toast(failMessage(res), 'err');
      }
    });
  }

  /* ---------- الإيميل: فحص واضح قبل الإرسال ---------- */
  function emailProblem(v) {
    var e = String(v || '').trim();
    var en = state.lang === 'en';
    if (!e) return en ? 'Enter your email address.' : 'اكتب الإيميل.';
    if (/\s/.test(e)) return en ? 'Remove the spaces from the email.' : 'في مسافة جوه الإيميل، شيلها.';
    var at = e.indexOf('@');
    if (at === -1) {
      if (e.indexOf('&') !== -1) return en ? 'Use @ instead of & in the email.' : 'في علامة & مكان @ — اكتب @ بدالها.';
      return en ? 'The email needs an @ — like you@example.com' : 'الإيميل ناقص @ — اكتبه بالشكل you@example.com';
    }
    if (at === 0) return en ? 'The email needs a name before the @.' : 'الإيميل ناقص الاسم قبل @.';
    if (e.indexOf('@', at + 1) !== -1) return en ? 'There is more than one @ in the email.' : 'في أكتر من @ في الإيميل.';
    var domain = e.slice(at + 1);
    if (!domain) return en ? 'The email needs something after the @.' : 'الإيميل ناقص الجزء اللي بعد @.';
    if (domain.indexOf('&') !== -1) return en ? 'Use a dot in the domain, not &.' : 'الجزء اللي بعد @ فيه & — المفروض نقطة زي .com';
    if (domain.indexOf('.') === -1) return en ? 'The domain needs an ending, like .com' : 'الإيميل ناقص امتداد بعد @ زي .com';
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/.test(e)) return en ? 'That email does not look right. Check it.' : 'الإيميل شكله مش مظبوط، راجعه.';
    return '';
  }

  function showEmailHint(msg) {
    var h = $('emailHint');
    if (h) h.textContent = msg || '';
  }

  /* ---------- شريط التنقل السفلي: القسم الحالي ---------- */
  function markActiveNav() {
    // التنقل بقى بين صفحات حقيقية: الحالة النشطة بتيجي من السيرفر، و بنأكدها هنا بالرابط
    var path = (location.pathname.split('/').pop() || 'index.php');
    document.querySelectorAll('.navlinks a, .bottomnav a').forEach(function (a) {
      var href = (a.getAttribute('href') || '').split('/').pop();
      var on = href === path;
      a.classList.toggle('active', on && a.closest('.navlinks') !== null);
      a.classList.toggle('on', on && a.closest('.bottomnav') !== null);
    });
  }


  /* ---------- السوق ---------- */
  function loadListings() {
    var q = [];
    var crop = $('fCrop') ? $('fCrop').value.trim() : '';
    var gov = $('fGov') ? $('fGov').value : '';
    var search = $('fSearch') ? $('fSearch').value.trim() : '';
    if (crop) q.push('crop=' + encodeURIComponent(crop));
    if (gov) q.push('governorate=' + encodeURIComponent(gov));
    if (search) q.push('q=' + encodeURIComponent(search));
    var grid = $('marketGrid');
    if (grid) grid.innerHTML = '<div class="skeleton">' + t('loading') + '</div>';
    api('market/listings', { query: q.length ? '&' + q.join('&') : '' }).then(function (res) {
      if (!res.ok) { if (grid) grid.textContent = failMessage(res); return; }
      state.listings = res.items;
      renderMarket(res.total);
      renderHeroBoard();
      initReveal();
    });
  }

  function renderMarket(total) {
    var grid = $('marketGrid');
    if (!grid) return;
    grid.innerHTML = '';
    var count = $('marketCount');
    if (count) count.textContent = total === undefined ? state.listings.length : total;
    if (!state.listings.length) {
      grid.appendChild(el('p', 'empty', t('marketEmpty')));
      return;
    }
    state.listings.forEach(function (l) {
      var card = el('article', 'market-card');
      var img = el('div', 'market-img');
      var photo = cropPhoto(l.crop);
      if (photo) {
        var ph = document.createElement('img');
        ph.src = photo.src;
        ph.alt = l.crop;
        ph.loading = 'lazy';
        img.appendChild(ph);
      } else {
        img.classList.add('no-photo');
        img.appendChild(el('span', 'photo-todo', 'PHOTO · ' + (state.lang === 'en' ? 'COMING SOON' : 'قريباً')));
      }
      card.appendChild(img);
      if (photo && photo.credit) card.appendChild(el('div', 'credit', photo.credit));
      var body = el('div', 'market-body');
      var titleRow = el('div', 'card-title');
      titleRow.appendChild(icon(cropIconName(l.crop)));
      titleRow.appendChild(el('h3', '', l.crop));
      // زر المتابعة مخفي لحد ما يشتغل تماماً على الموقع الحقيقي (المسار و الجدول موجودين).
      if (FOLLOW_UI_ENABLED && state.user && !l.is_mine) titleRow.appendChild(followButton(l));
      var sbM = speakButton(marketSpeech(l)); if (sbM) titleRow.appendChild(sbM);
      body.appendChild(titleRow);
      var meta = el('p', 'muted');
      meta.textContent = l.area + ' · ' + l.governorate + (l.seller && l.seller.verified ? ' · ✓' : '');
      body.appendChild(meta);
      var price = el('div', 'price');
      price.textContent = l.price_per_kg + ' ' + t('perKg');
      body.appendChild(price);
      var avail = el('div', 'avail');
      avail.textContent = t('available') + ': ' + l.remaining_kg + ' ' + t('kg');
      body.appendChild(avail);
      if (l.description) body.appendChild(el('p', 'muted small', l.description));
      var actions = el('div', 'card-actions');
      if (l.is_mine) {
        var closeBtn = el('button', 'outline', t('close'));
        closeBtn.onclick = function () { closeListing(l.id); };
        actions.appendChild(closeBtn);
      } else if (l.status === 'active' && l.remaining_kg > 0) {
        var btn = el('button', 'primary', t('order'));
        btn.onclick = function () { openOrder(l); };
        actions.appendChild(btn);
      } else {
        actions.appendChild(el('span', 'badge', l.status));
      }
      body.appendChild(actions);
      card.appendChild(body);
      card.style.setProperty('--d', (Math.min(grid.children.length, 5) * 60) + 'ms');
      grid.appendChild(card);
    });
  }

  /* صور المحاصيل: صور حقيقية بدل الإيموجي، مع حقوق كل صورة */
  function cropIconName(crop) {
    var c = (crop || '').toLowerCase();
    if (/طماطم|tomato/.test(c)) return 'tomato';
    if (/فلفل|pepper|شطة|chilli/.test(c)) return 'pepper';
    if (/بصل|onion/.test(c)) return 'onion';
    if (/خيار|cucumber/.test(c)) return 'cucumber';
    if (/بطاط|potato/.test(c)) return 'potato';
    if (/سبانخ|ورقيات|خضرة|جرجير|greens|spinach|lettuce|ملوخية/.test(c)) return 'greens';
    return 'leaf';
  }

  function cropPhoto(crop) {
    var c = (crop || '').toLowerCase();
    if (/طماطم|tomato/.test(c)) return { src: 'assets/img/tomatoes.jpg', credit: 'PHOTO · SERJAN MIDILI / UNSPLASH' };
    if (/فلفل|pepper|شطة|chilli/.test(c)) return { src: 'assets/img/peppers.jpg', credit: 'PHOTO · WILFREDO RODRÍGUEZ · CC0' };
    if (/خيار|cucumber/.test(c)) return { src: 'assets/img/cucumber.jpg', credit: 'PHOTO · UNSPLASH' };
    if (/بصل|onion/.test(c)) return { src: 'assets/img/onion.jpg', credit: 'PHOTO · UNSPLASH' };
    if (/سبانخ|ورقيات|خضرة|جرجير|greens|spinach|lettuce|ملوخية/.test(c)) return { src: 'assets/img/greens.jpg', credit: 'PHOTO · UNSPLASH' };
    if (/بطاط|potato/.test(c)) return { src: 'assets/img/hero-potatoes.jpg', credit: 'PHOTO · JESHOOTS / UNSPLASH' };
    return null;
  }

  function cropEmoji(crop) {
    var c = (crop || '').toLowerCase();
    if (/طماطم|tomato/.test(c)) return '🍅';
    if (/بطاط|potato/.test(c)) return '🥔';
    if (/موالح|برتق|ليمون|citrus|orange/.test(c)) return '🍊';
    if (/قمح|wheat/.test(c)) return '🌾';
    if (/خيار|cucumber/.test(c)) return '🥒';
    if (/بصل|onion/.test(c)) return '🧅';
    if (/فراول|strawberr/.test(c)) return '🍓';
    return '🌱';
  }

  function openOrder(listing) {
    if (!state.user) { openAuth('login'); toast(t('needLogin'), 'warn'); return; }
    $('orderListingId').value = listing.id;
    $('orderTitle').textContent = listing.crop + ' — ' + listing.price_per_kg + ' ' + t('perKg');
    $('orderMax').textContent = t('available') + ': ' + listing.remaining_kg + ' ' + t('kg');
    var q = $('orderQty');
    q.value = '';
    q.max = listing.remaining_kg;
    $('orderNote').value = '';
    $('orderErr').textContent = '';
    showModal('orderModal');
  }

  function submitOrder() {
    var id = parseInt($('orderListingId').value, 10);
    var qty = parseFloat($('orderQty').value);
    if (!qty || qty <= 0) { $('orderErr').textContent = state.lang === 'en' ? 'Enter a quantity' : 'اكتب الكمية'; return; }
    api('market/order/create', { method: 'POST', body: { listing_id: id, quantity_kg: qty, note: $('orderNote').value.trim() } }).then(function (res) {
      if (!guard(res, function (r) {
        hideModal('orderModal');
        toast(state.lang === 'en' ? 'Order sent to the seller' : 'الطلب اتبعت للبائع ✓');
        loadListings(); loadOrders();
      })) {
        $('orderErr').textContent = failMessage(res);
      }
    });
  }

  function closeListing(id) {
    if (!confirm(t('confirm'))) return;
    api('market/listing/close', { method: 'POST', body: { id: id } }).then(function (res) {
      guard(res, function () { toast(state.lang === 'en' ? 'Listing closed' : 'المحصول اتقفل'); loadListings(); });
    });
  }

  function openListingForm() {
    if (!state.user) { openAuth('login'); toast(t('needLogin'), 'warn'); return; }
    if (state.user.role !== 'farmer' && state.user.role !== 'admin') {
      toast(state.lang === 'en' ? 'Only farmer accounts can list produce.' : 'النشر متاح لحسابات المزارعين بس.', 'warn');
      return;
    }
    $('listingErr').textContent = '';
    showModal('listingModal');
  }

  function submitListing() {
    var body = {
      crop: $('lCrop').value.trim(),
      quantity_kg: parseFloat($('lQty').value),
      price_per_kg: parseFloat($('lPrice').value),
      governorate: $('lGov').value,
      area: $('lArea').value.trim(),
      description: $('lDesc').value.trim()
    };
    api('market/listing/create', { method: 'POST', body: body }).then(function (res) {
      if (!guard(res, function () {
        hideModal('listingModal');
        toast(state.lang === 'en' ? 'Listed' : 'محصولك اتنشر ✓');
        ['lCrop', 'lQty', 'lPrice', 'lArea', 'lDesc'].forEach(function (k) { $(k).value = ''; });
        loadListings();
      })) {
        var msg = failMessage(res);
        if (res.fields) msg += ' — ' + Object.values(res.fields).join('، ');
        $('listingErr').textContent = msg;
      }
    });
  }

  function loadOrders() {
    if (!state.user) { state.orders = { incoming: [], outgoing: [] }; return Promise.resolve(); }
    return Promise.all([
      api('market/orders', { query: '&box=incoming' }),
      api('market/orders', { query: '&box=outgoing' })
    ]).then(function (r) {
      state.orders.incoming = r[0].ok ? r[0].items : [];
      state.orders.outgoing = r[1].ok ? r[1].items : [];
      renderOrders();
    });
  }

  function orderRow(o, box) {
    var row = el('div', 'order-row');
    var head = el('div', 'order-head');
    head.appendChild(el('b', '', o.crop));
    head.appendChild(el('span', 'badge st-' + o.status, statusLabel(o.status)));
    row.appendChild(head);
    var meta = el('div', 'muted small');
    meta.textContent = o.quantity_kg + ' ' + t('kg') + ' × ' + o.unit_price + ' = ' + o.total_price + ' ج.م · ' + o.counterpart.name;
    row.appendChild(meta);
    if (o.counterpart.phone) {
      var ph = el('div', 'small');
      ph.textContent = '📞 ' + o.counterpart.phone;
      row.appendChild(ph);
    }
    var acts = el('div', 'card-actions');
    if (box === 'incoming' && o.status === 'pending') {
      acts.appendChild(btnAct(o.id, 'accept', t('accept'), 'primary'));
      acts.appendChild(btnAct(o.id, 'reject', t('reject'), 'outline'));
    }
    if (box === 'outgoing' && o.status === 'pending') {
      acts.appendChild(btnAct(o.id, 'cancel', t('cancelOrder'), 'outline'));
    }
    if (box === 'outgoing' && o.status === 'accepted') {
      acts.appendChild(btnAct(o.id, 'complete', t('complete'), 'primary'));
      acts.appendChild(btnAct(o.id, 'cancel', t('cancelOrder'), 'outline'));
    }
    if (box === 'incoming' && o.status === 'accepted') {
      acts.appendChild(btnAct(o.id, 'cancel', t('cancelOrder'), 'outline'));
    }
    if (acts.children.length) row.appendChild(acts);
    return row;
  }

  function btnAct(id, action, label, cls) {
    var b = el('button', cls, label);
    b.onclick = function () {
      if (action === 'cancel' && !confirm(t('confirm'))) return;
      b.disabled = true;
      api('market/order/action', { method: 'POST', body: { id: id, action: action } }).then(function (res) {
        b.disabled = false;
        guard(res, function () { loadOrders(); loadListings(); });
      });
    };
    return b;
  }

  function statusLabel(s) {
    var map = {
      ar: { pending: 'منتظر', accepted: 'مقبول', rejected: 'مرفوض', completed: 'مكتمل', cancelled: 'ملغي', active: 'متاح', sold: 'اتباع', closed: 'مقفول' },
      en: { pending: 'Pending', accepted: 'Accepted', rejected: 'Rejected', completed: 'Completed', cancelled: 'Cancelled', active: 'Active', sold: 'Sold', closed: 'Closed' }
    };
    return (map[state.lang] || map.ar)[s] || s;
  }

  function renderOrders() {
    var inc = $('ordersIn'), out = $('ordersOut');
    if (!inc || !out) return;
    inc.innerHTML = ''; out.innerHTML = '';
    if (!state.orders.incoming.length) inc.appendChild(el('p', 'empty', t('empty')));
    else state.orders.incoming.forEach(function (o) { inc.appendChild(orderRow(o, 'incoming')); });
    if (!state.orders.outgoing.length) out.appendChild(el('p', 'empty', t('empty')));
    else state.orders.outgoing.forEach(function (o) { out.appendChild(orderRow(o, 'outgoing')); });
  }

  /* ---------- الجمعيات ---------- */
  var map = null, markers = [];
  function loadCharities() {
    api('charities/list').then(function (res) {
      if (!res.ok) return;
      state.charity = res.items;
      var cc = $('charityCount');
      if (cc) {
        var allDemo = res.items.length > 0 && res.items.every(function (c) { return !!c.is_demo; });
        cc.textContent = res.items.length + (allDemo
          ? (state.lang === 'en' ? ' DEMO' : ' تجريبية')
          : (state.lang === 'en' ? ' ORGS' : ' جهة'));
      }
      renderCharities();
      initMap(res.items);
    });
  }

  function renderCharities() {
    var list = $('charityList');
    if (!list || !state.charity) return;
    list.innerHTML = '';
    state.charity.slice(0, 8).forEach(function (c) {
      var card = el('div', 'charity-card');
      var ic = el('div', 'charity-icon');
      ic.appendChild(icon(c.verified ? 'shield' : (c.is_demo ? 'flask' : 'heart')));
      card.appendChild(ic);
      var cbody = el('div');
      cbody.className = 'charity-body';
      var body = cbody;
      var nameRow = el('div', 'card-title');
      nameRow.appendChild(el('b', '', c.name));
      var sbC = speakButton(charitySpeech(c)); if (sbC) nameRow.appendChild(sbC);
      body.appendChild(nameRow);
      var line = el('p', 'small muted', [c.area, c.governorate].filter(Boolean).join(' · '));
      body.appendChild(line);
      if (c.is_demo) body.appendChild(el('span', 'badge demo', t('demoRow')));
      if (c.verified) body.appendChild(el('span', 'badge ok', t('verified')));
      card.appendChild(body);
      list.appendChild(card);
    });
  }

  function initMap(items) {
    var box = $('charityMap');
    if (!box || typeof L === 'undefined') {
      if (box) box.innerHTML = '<div class="map-fallback">' + (state.lang === 'en' ? 'Map could not load.' : 'الخريطة مش محملة.') + '</div>';
      return;
    }
    if (!map) {
      map = L.map('charityMap', { scrollWheelZoom: false }).setView([30.79, 31.0], 7);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '© OpenStreetMap'
      }).addTo(map);
    }
    markers.forEach(function (m) { map.removeLayer(m); });
    markers = [];
    items.forEach(function (c) {
      if (c.lat === null || c.lng === null) return;
      var m = L.marker([c.lat, c.lng]).addTo(map);
      m.bindPopup('<b>' + escapeHtml(c.name) + '</b><br>' + escapeHtml([c.area, c.governorate].filter(Boolean).join(' · ')));
      markers.push(m);
    });
    if (markers.length) {
      var g = L.featureGroup(markers);
      map.fitBounds(g.getBounds().pad(0.25));
    }
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function locateMe() {
    if (!navigator.geolocation) { toast(state.lang === 'en' ? 'Location not supported' : 'المتصفح مش بيدعم تحديد الموقع', 'warn'); return; }
    toast(state.lang === 'en' ? 'Getting your location…' : 'بحدد موقعك…');
    navigator.geolocation.getCurrentPosition(function (pos) {
      var lat = pos.coords.latitude, lng = pos.coords.longitude;
      if (map) map.setView([lat, lng], 11);
      L.circle([lat, lng], { radius: 300, color: '#246b45' }).addTo(map);
      api('charities/nearest', { query: '&lat=' + lat + '&lng=' + lng + '&limit=5' }).then(function (res) {
        if (!res.ok) { toast(failMessage(res), 'err'); return; }
        var list = $('charityList');
        list.innerHTML = '';
        res.items.forEach(function (c) {
          var card = el('div', 'charity-card');
          card.appendChild(el('div', 'charity-icon', '📍'));
          var body = el('div');
          body.appendChild(el('b', '', c.name));
          body.appendChild(el('p', 'small muted', c.distance_km + ' ' + (state.lang === 'en' ? 'km away' : 'كم') + ' · ' + (c.area || '')));
          if (c.is_demo) body.appendChild(el('span', 'badge demo', t('demoRow')));
          card.appendChild(body);
          list.appendChild(card);
        });
        if (!res.items.length) list.appendChild(el('p', 'empty', t('empty')));
      });
      loadWeather(lat, lng);
    }, function () {
      toast(state.lang === 'en' ? 'Could not get your location.' : 'مقدرناش نحدد موقعك. اسمح بالموقع أو اكتب منطقتك.', 'warn');
    }, { timeout: 12000, maximumAge: 60000 });
  }

  function loadWeather(lat, lng) {
    var strip = $('weatherStrip');
    if (!strip) return;
    api('weather/alerts', { query: '&lat=' + lat + '&lng=' + lng }).then(function (res) {
      strip.style.display = 'block';
      strip.innerHTML = '';
      if (!res.ok) {
        strip.appendChild(el('span', 'muted', failMessage(res)));
        return;
      }
      var head = el('b', '', state.lang === 'en' ? 'Farm alerts (48h)' : 'تنبيهات الطقس · 48 ساعة');
      strip.appendChild(head);
      if (!res.alerts.length) {
        strip.appendChild(el('span', 'ok', t('noAlerts')));
      } else {
        res.alerts.forEach(function (a) {
          var chip = el('span', 'alert-chip ' + a.level);
          chip.textContent = a.title + ' — ' + a.detail;
          strip.appendChild(chip);
        });
      }
    });
  }

  function submitDonation() {
    var body = {
      crop: $('donCrop').value.trim(),
      quantity: $('donQty').value.trim(),
      area: $('donArea').value.trim(),
      note: $('donNote').value.trim(),
      charity_id: $('donCharity').value ? parseInt($('donCharity').value, 10) : 0
    };
    api('donations/create', { method: 'POST', body: body }).then(function (res) {
      if (!guard(res, function () {
        $('donResult').className = 'result show';
        $('donResult').textContent = state.lang === 'en' ? 'Donation offer saved.' : 'طلب التبرع اتسجل ✓';
        ['donCrop', 'donQty', 'donArea', 'donNote'].forEach(function (k) { $(k).value = ''; });
      })) {
        $('donResult').className = 'result show err';
        $('donResult').textContent = failMessage(res);
      }
    });
  }

  /* ---------- تحميل أولي ---------- */
  function refreshAll() {
    loadListings();
    loadOrders();
  }

  function boot() {
    applyTheme(localStorage.getItem('gh_theme') === 'dark');
    var lb = $('langBtn');
    window.addEventListener('beforeunload', stopCardSpeech);
    if (lb) lb.onclick = function () { state.lang = state.lang === 'ar' ? 'en' : 'ar'; localStorage.setItem('gh_lang', state.lang); applyLang(); };
    var tb = $('themeBtn');
    if (tb) tb.onclick = function () { applyTheme(!document.body.classList.contains('dark')); };

    var bind = function (id, fn) { var n = $(id); if (n) n.onclick = fn; };
    bind('loginBtn', doLogin);
    bind('regBtn', doRegister);
    bind('otpSendBtn', doRequestOtp);
    bind('otpVerifyBtn', doVerifyOtp);
    bind('otpShowBtn', function () { $('otpStep2').style.display = 'block'; });
    bind('logoutBtn', doLogout);
    bind('accVerifyBtn', function () { hideModal('accountModal'); openAuth('otp'); });
    bind('roleUpgradeBtn', becomeFarmer);
    bind('toRegister', function () { openAuth('register'); });
    bind('toLogin', function () { openAuth('login'); });
    bind('diagnoseBtn', doDiagnose);
    var pi = $('plantImage');
    if (pi) pi.addEventListener('change', pickImage);
    bind('sendChat', sendChat);
    bind('micBtn', function () { startVoice(null); });
    bind('voiceCmdBtn', startCommand);
    bind('stopSpeakBtn', stopSpeak);
    bind('newListingBtn', openListingForm);
    bind('saveListingBtn', submitListing);
    bind('submitOrderBtn', submitOrder);
    bind('ordersBtn', function () { loadOrders(); showModal('ordersModal'); });
    bind('followFilterBtn', function () {
      state.onlyFollowed = !state.onlyFollowed;
      var fb = $('followFilterBtn');
      if (fb) fb.classList.toggle('on', state.onlyFollowed);
      renderMarket();
    });
    bind('locateBtn', locateMe);
    bind('donBtn', submitDonation);
    bind('marketSearchBtn', loadListings);
    ['fCrop', 'fSearch'].forEach(function (id) {
      var n = $(id);
      if (n) n.addEventListener('keydown', function (e) { if (e.key === 'Enter') loadListings(); });
    });
    var fg = $('fGov'); if (fg) fg.addEventListener('change', loadListings);
    var re = $('regEmail');
    if (re) re.addEventListener('input', function () { showEmailHint(emailProblem(re.value)); });
    window.addEventListener('scroll', markActiveNav, { passive: true });
    markActiveNav();
    var ci = $('chatInput');
    if (ci) ci.addEventListener('keydown', function (e) { if (e.key === 'Enter') sendChat(); });

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('sw.js').catch(function () {});
    }

    api('meta').then(function (res) {
      if (res.ok) { state.meta = res; fillFeatures(); }
      return loadMe();
    }).then(function () {
      applyRoleSurface();
      refreshAll();
      loadFollowing();
      initReveal();
      loadCharities();
      loadWeather(30.9706, 31.1667);
      applyLang();
    });
  }

  function fillFeatures() {
    if (!state.meta || !state.meta.features) return;
    var f = state.meta.features;
    var mark = function (id, ok) {
      var n = $(id);
      if (!n) return;
      n.textContent = ok ? (state.lang === 'en' ? 'Connected' : 'متصل') : (state.lang === 'en' ? 'Not configured' : 'غير مفعّل');
      n.className = 'badge ' + (ok ? 'ok' : 'off');
    };
    mark('stAi', f.ai.configured);
    mark('stWeather', f.weather.configured);
    mark('stDb', f.database.connected);
    mark('stOtp', f.otp.configured);
  }

  document.addEventListener('DOMContentLoaded', boot);
})();
