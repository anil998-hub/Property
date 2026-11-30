/**
 * @file
 * Google Consent Mode v2 banner.
 *
 * google_tag (consent mode on) sets every storage type to "denied" by default.
 * This banner asks once; "Accept" grants analytics and ads measurement,
 * "Decline" keeps them denied (GA4 then only receives cookieless pings).
 * The choice is remembered for 180 days. Any link to "#cookie-settings"
 * reopens the banner.
 */
(function () {
  'use strict';

  var KEY = 'hg_consent_v1';
  var MAX_AGE = 180 * 24 * 3600 * 1000;

  function read() {
    try {
      var data = JSON.parse(window.localStorage.getItem(KEY) || 'null');
      return data && Date.now() - data.ts < MAX_AGE ? data.choice : null;
    }
    catch (e) {
      return null;
    }
  }

  function save(choice) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify({choice: choice, ts: Date.now()}));
    }
    catch (e) {
      // Storage blocked: the banner will show again next visit.
    }
  }

  function apply(choice) {
    if (typeof window.gtag !== 'function') {
      return;
    }
    var v = choice === 'granted' ? 'granted' : 'denied';
    window.gtag('consent', 'update', {
      analytics_storage: v,
      ad_storage: v,
      ad_user_data: v,
      ad_personalization: v
    });
  }

  var banner = null;

  function hide() {
    if (banner) {
      banner.hidden = true;
    }
  }

  function show() {
    if (!banner) {
      banner = document.createElement('div');
      banner.className = 'hg-consent';
      banner.setAttribute('role', 'region');
      banner.setAttribute('aria-label', 'Cookie consent');
      banner.innerHTML =
        '<p class="hg-consent__text">We use cookies to understand how visitors use this site and to measure our ads. ' +
        'See our <a href="' + (window.drupalSettings && drupalSettings.path ? drupalSettings.path.baseUrl : '/') + 'privacy-policy">Privacy Policy</a>.</p>' +
        '<div class="hg-consent__actions">' +
        '<button type="button" class="hg-consent__btn hg-consent__btn--ghost" data-choice="denied">Decline</button>' +
        '<button type="button" class="hg-consent__btn" data-choice="granted">Accept</button>' +
        '</div>';
      banner.addEventListener('click', function (e) {
        var choice = e.target.getAttribute && e.target.getAttribute('data-choice');
        if (choice) {
          save(choice);
          apply(choice);
          hide();
        }
      });
      document.body.appendChild(banner);
    }
    banner.hidden = false;
  }

  var choice = read();
  if (choice) {
    apply(choice);
  }

  function init() {
    if (!choice) {
      show();
    }
    document.addEventListener('click', function (e) {
      var link = e.target.closest ? e.target.closest('a[href$="#cookie-settings"]') : null;
      if (link) {
        e.preventDefault();
        show();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  }
  else {
    init();
  }
})();
