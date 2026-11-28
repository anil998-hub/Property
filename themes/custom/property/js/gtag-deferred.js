/**
 * @file
 * Deferred copy of google_tag 2.0.9 js/gtag.js.
 *
 * Performance: identical to the module's file, except that the
 * googletagmanager.com/gtag/js script is injected after window "load" and an
 * idle period instead of immediately. All gtag() calls (consent defaults,
 * config, events) still run right away and queue in dataLayer. gtag.js
 * processes that queue when it arrives, so page views and events keep their
 * original timestamps. Only visitors who leave before the page finishes
 * loading are not counted.
 *
 * Swapped in by property_library_info_alter(). Re-check this file against
 * modules/contrib/google_tag/js/gtag.js whenever google_tag is updated.
 */
window.dataLayer = window.dataLayer || [];
function gtag() {
  dataLayer.push(arguments);
}
gtag('js', new Date());
// Drupal's global gtag ID. For more info: https://developers.google.com/tag-platform/devguides/gtag-integration
gtag('set', 'developer_id.dMDhkMT', true);

(function (drupalSettings) {
  if (!drupalSettings.gtag) {return;}
  const config = drupalSettings.gtag;

  if (config.consentMode === true) {
    gtag('consent', 'default', {
      ad_storage: 'denied',
      analytics_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      wait_for_update: 500,
    });
  }

  if (config.tagId.length !== 0) {
    const injectTag = function () {
      const script = document.createElement('script');
      script.async = true;
      script.src = `https://www.googletagmanager.com/gtag/js?id=${config.tagId}`;
      script.type = 'text/javascript';
      document.getElementsByTagName('head')[0].appendChild(script);
    };
    const whenIdle = function () {
      if ('requestIdleCallback' in window) {
        window.requestIdleCallback(injectTag, { timeout: 3000 });
      }
      else {
        window.setTimeout(injectTag, 1);
      }
    };
    if (document.readyState === 'complete') {
      whenIdle();
    }
    else {
      window.addEventListener('load', whenIdle, { once: true });
    }
  }

  const additionalConfigInfo = config.additionalConfigInfo || [];
  if (additionalConfigInfo.length === 0) {
    gtag('config', config.tagId);
  } else {
    gtag('config', config.tagId, additionalConfigInfo);
  }

  const otherIds = config.otherIds || [];
  otherIds.forEach((id) => gtag('config', id));

  const events = config.events || [];
  events.forEach((event) => gtag('event', event.name, event.data));
})(drupalSettings);
