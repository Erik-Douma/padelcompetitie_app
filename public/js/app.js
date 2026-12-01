/*
 * Padelteam De Vliegende Bal – kleine, losse verbeteringen bovenop gewone formulieren.
 * Alles werkt ook zonder JavaScript, behalve pushmeldingen.
 */
(function () {
  'use strict';

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
  var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

  // ---------- Service worker ----------
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () { /* geen SW: app werkt gewoon online */ });
  }

  document.addEventListener('DOMContentLoaded', function () {
    setupOffline();
    setupConfirm();
    setupSelectionLimit();
    setupInstallHint();
    setupPush();
  });

  // ---------- Offline ----------
  function setupOffline() {
    var banner = document.querySelector('[data-offline-banner]');
    function update() { if (banner) banner.hidden = navigator.onLine; }
    window.addEventListener('online', update);
    window.addEventListener('offline', update);
    update();

    document.addEventListener('submit', function (e) {
      if (!navigator.onLine) {
        e.preventDefault();
        alert('Je bent offline. Deze wijziging kan pas worden opgeslagen als je weer verbinding hebt.');
      }
    }, true);
  }

  // ---------- Bevestigen bij ingrijpende acties ----------
  function setupConfirm() {
    document.addEventListener('submit', function (e) {
      var btn = e.submitter || e.target.querySelector('[data-confirm]');
      var msg = btn && btn.getAttribute('data-confirm');
      if (msg && !window.confirm(msg)) e.preventDefault();
    });
  }

  // ---------- Maximaal vier spelers aanvinken ----------
  function setupSelectionLimit() {
    document.querySelectorAll('form[data-max-select]').forEach(function (form) {
      var max = parseInt(form.getAttribute('data-max-select'), 10);
      var boxes = form.querySelectorAll('input[type=checkbox][name="players[]"]');
      var counter = form.querySelector('[data-select-count]');
      function update() {
        var n = Array.prototype.filter.call(boxes, function (b) { return b.checked; }).length;
        boxes.forEach(function (b) { b.disabled = !b.checked && n >= max; });
        if (counter) {
          counter.textContent = n + ' van ' + max + ' gekozen' + (n === max ? ' – compleet.' : ' – nog niet compleet.');
        }
      }
      boxes.forEach(function (b) { b.addEventListener('change', update); });
      update();
    });
  }

  // ---------- Installatiehulp ----------
  var deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredPrompt = e;
    var btn = document.querySelector('[data-install-button]');
    if (btn) btn.hidden = false;
  });

  function setupInstallHint() {
    var hint = document.querySelector('[data-install-hint]');
    if (hint && !isStandalone && localStorage.getItem('installHintDismissed') !== '1') {
      hint.hidden = false;
      var dismiss = hint.querySelector('[data-install-dismiss]');
      if (dismiss) dismiss.addEventListener('click', function () {
        localStorage.setItem('installHintDismissed', '1');
        hint.hidden = true;
      });
    }
    var btn = document.querySelector('[data-install-button]');
    if (btn) btn.addEventListener('click', function () {
      if (!deferredPrompt) return;
      deferredPrompt.prompt();
      deferredPrompt.userChoice.finally(function () { deferredPrompt = null; btn.hidden = true; });
    });
  }

  // ---------- Pushmeldingen ----------
  function pushSupported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  }

  function urlBase64ToUint8Array(base64) {
    var padding = '='.repeat((4 - (base64.length % 4)) % 4);
    var raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }

  function send(method, url, body) {
    return fetch(url, {
      method: method,
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (data) {
        if (!r.ok) throw new Error(data.message || 'Opslaan mislukt (' + r.status + ').');
        return data;
      });
    });
  }

  function subscriptionPayload(sub) {
    var json = sub.toJSON();
    var enc = (PushManager.supportedContentEncodings || ['aes128gcm']).indexOf('aes128gcm') >= 0 ? 'aes128gcm' : 'aesgcm';
    return { endpoint: json.endpoint, keys: json.keys, contentEncoding: enc };
  }

  // Houd de server op de hoogte van het abonnement van dit apparaat (max. 1x per dag).
  function syncSubscription() {
    if (!pushSupported() || !document.body.dataset.pushKey || Notification.permission !== 'granted') return;
    var last = parseInt(localStorage.getItem('pushSyncedAt') || '0', 10);
    if (Date.now() - last < 86400000) return;
    navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); })
      .then(function (sub) {
        if (sub) return send('POST', '/push/abonnement', subscriptionPayload(sub)).then(function () {
          localStorage.setItem('pushSyncedAt', String(Date.now()));
        });
      }).catch(function () {});
  }

  function setupPush() {
    syncSubscription();

    var panel = document.querySelector('[data-push-panel]');
    if (!panel) return;
    var status = panel.querySelector('[data-push-status]');
    var enableBtn = panel.querySelector('[data-push-enable]');
    var disableBtn = panel.querySelector('[data-push-disable]');
    var testBtn = panel.querySelector('[data-push-test]');
    var key = document.body.dataset.pushKey;

    function show(text, state) {
      status.textContent = text;
      enableBtn.hidden = state !== 'off';
      disableBtn.hidden = state !== 'on';
      testBtn.hidden = state !== 'on';
    }

    if (panel.dataset.pushConfigured !== '1' || !key) {
      return show('Pushmeldingen zijn op de server nog niet ingesteld. Je ontvangt berichten per e-mail.', 'none');
    }
    if (!window.isSecureContext) {
      return show('Pushmeldingen werken alleen via een beveiligde (https) verbinding.', 'none');
    }
    if (!pushSupported()) {
      if (isIos && !isStandalone) {
        return show('Op de iPhone werken pushmeldingen alleen in de app op je beginscherm (iOS 16.4 of nieuwer). Zet de app eerst op je beginscherm en open hem vanaf daar. Tot die tijd kun je e-mail kiezen.', 'none');
      }
      return show('Deze browser of dit apparaat ondersteunt geen pushmeldingen. Kies hierboven voor e-mail.', 'none');
    }
    if (Notification.permission === 'denied') {
      return show('Je hebt meldingen voor deze app geblokkeerd. Sta ze toe via de instellingen van je telefoon of browser (bij de app of website), of kies hierboven voor e-mail.', 'none');
    }

    navigator.serviceWorker.ready.then(function (reg) {
      return reg.pushManager.getSubscription().then(function (sub) {
        if (sub && Notification.permission === 'granted') show('Pushmeldingen staan aan op dit apparaat.', 'on');
        else show('Pushmeldingen staan uit op dit apparaat.', 'off');

        enableBtn.onclick = function () {
          enableBtn.disabled = true;
          // Toestemming pas vragen na een tik van de gebruiker zelf.
          Notification.requestPermission().then(function (perm) {
            if (perm !== 'granted') {
              throw new Error(perm === 'denied'
                ? 'Je hebt geen toestemming gegeven. Je kunt dit later wijzigen in de instellingen, of e-mail kiezen.'
                : 'Geen toestemming gegeven.');
            }
            return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(key) });
          }).then(function (newSub) {
            return send('POST', '/push/abonnement', subscriptionPayload(newSub));
          }).then(function () {
            localStorage.setItem('pushSyncedAt', String(Date.now()));
            show('Pushmeldingen staan aan op dit apparaat. Kies hierboven “Alleen pushmeldingen” of “E-mail én pushmeldingen” als je dat nog niet deed.', 'on');
          }).catch(function (err) {
            // Browserfouten (bijv. geen pushdienst) zijn Engels; eigen fouten zijn al Nederlands.
            var msg = err && err.name && err.name !== 'Error'
              ? 'Inschakelen is niet gelukt: deze browser kan op dit moment geen pushmeldingen ontvangen. Probeer het later opnieuw of kies e-mail.'
              : (err.message || 'Inschakelen is niet gelukt.');
            show(msg, Notification.permission === 'denied' ? 'none' : 'off');
          }).finally(function () { enableBtn.disabled = false; });
        };

        disableBtn.onclick = function () {
          reg.pushManager.getSubscription().then(function (s) {
            if (!s) return;
            var endpoint = s.endpoint;
            return s.unsubscribe().then(function () { return send('DELETE', '/push/abonnement', { endpoint: endpoint }); });
          }).then(function () {
            localStorage.removeItem('pushSyncedAt');
            show('Pushmeldingen staan uit op dit apparaat.', 'off');
          }).catch(function (err) { show(err.message, 'on'); });
        };

        testBtn.onclick = function () {
          testBtn.disabled = true;
          send('POST', '/push/test').then(function (d) { status.textContent = d.message; })
            .catch(function (err) { status.textContent = err.message; })
            .finally(function () { testBtn.disabled = false; });
        };
      });
    });
  }
})();
