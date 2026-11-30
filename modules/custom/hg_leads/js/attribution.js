/**
 * @file
 * Lead attribution and click tracking.
 *
 * 1. Remembers where a visitor came from (UTM tags, Google/Meta click IDs,
 *    external referrer) and the page they landed on. A new campaign or
 *    external visit replaces the stored one; direct visits keep it
 *    (last non-direct touch). Stored in localStorage for 90 days.
 * 2. Copies that data into the hidden fields of the lead webforms, so every
 *    enquiry email and submission shows its source.
 * 3. Sends GA4 events for call and WhatsApp clicks: click_call,
 *    click_whatsapp. (generate_lead is sent server-side by hg_leads.module.)
 */
(function (Drupal) {
  'use strict';

  var KEY = 'hg_attribution_v1';
  var MAX_AGE = 90 * 24 * 3600 * 1000;
  var PARAMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'];
  var SEARCH = /(^|\.)(google|bing|yahoo|duckduckgo|yandex|ecosia|baidu)\./;
  var SOCIAL = /(^|\.)(facebook|instagram|fb|l\.instagram|t|twitter|x|linkedin|youtube|whatsapp|wa)\.(com|co|me)$/;

  function read() {
    try {
      var data = JSON.parse(window.localStorage.getItem(KEY) || 'null');
      return data && Date.now() - data.ts < MAX_AGE ? data : null;
    }
    catch (e) {
      return null;
    }
  }

  function write(data) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify(data));
    }
    catch (e) {
      // Private mode or storage blocked: the current page still works.
    }
  }

  function clip(value, max) {
    return String(value || '').slice(0, max || 250);
  }

  function referrerHost() {
    try {
      var host = document.referrer ? new URL(document.referrer).hostname : '';
      return host && host !== window.location.hostname ? host.replace(/^www\./, '') : '';
    }
    catch (e) {
      return '';
    }
  }

  // Short "source / medium" summary, as GA4 would label it.
  function summary(d) {
    if (d.utm_source || d.utm_medium) {
      return (d.utm_source || '(not set)') + ' / ' + (d.utm_medium || '(not set)');
    }
    if (d.gclid) {
      return 'google / cpc';
    }
    if (d.fbclid) {
      return 'facebook / paid-or-social';
    }
    if (d.referrer) {
      if (SEARCH.test(d.referrer)) {
        return d.referrer.split('.').slice(-2, -1)[0] + ' / organic';
      }
      return d.referrer + ' / ' + (SOCIAL.test(d.referrer) ? 'social' : 'referral');
    }
    return '(direct) / (none)';
  }

  function capture() {
    var query = new URLSearchParams(window.location.search);
    var touch = {};
    var hasCampaign = false;
    PARAMS.forEach(function (p) {
      if (query.get(p)) {
        touch[p] = clip(query.get(p), 150);
        hasCampaign = true;
      }
    });
    var host = referrerHost();
    var stored = read();
    if (hasCampaign || host || !stored) {
      touch.referrer = host;
      touch.landing_page = clip(window.location.pathname + window.location.search);
      touch.ts = Date.now();
      touch.lead_source = summary(touch);
      write(touch);
      return touch;
    }
    return stored;
  }

  var current = capture();

  // Fill the hidden attribution fields of lead forms (also after AJAX rebuilds).
  Drupal.behaviors.hgLeadAttribution = {
    attach: function (context) {
      var root = context.querySelectorAll ? context : document;
      var fields = root.querySelectorAll('form.webform-submission-form input[type="hidden"]');
      Array.prototype.forEach.call(fields, function (input) {
        var name = input.name;
        if (name === 'page_url') {
          input.value = clip(window.location.pathname + window.location.search);
        }
        else if (name === 'lead_source' || name === 'landing_page' || name === 'referrer' || PARAMS.indexOf(name) !== -1) {
          input.value = clip(current[name] || '');
        }
      });
    }
  };

  // GA4 click events for the two main contact channels.
  document.addEventListener('click', function (event) {
    var link = event.target.closest ? event.target.closest('a[href]') : null;
    if (!link || typeof window.gtag !== 'function') {
      return;
    }
    var href = link.getAttribute('href') || '';
    var name = '';
    if (/^tel:/i.test(href)) {
      name = 'click_call';
    }
    else if (/^(https?:\/\/)?(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|chat\.whatsapp\.com)\b|^whatsapp:/i.test(href)) {
      name = 'click_whatsapp';
    }
    if (name) {
      window.gtag('event', name, {
        link_url: clip(href, 100),
        link_location: link.closest('footer') ? 'footer' : (link.closest('header') ? 'header' : 'content'),
        lead_source: current.lead_source || ''
      });
    }
  }, true);

})(Drupal);
