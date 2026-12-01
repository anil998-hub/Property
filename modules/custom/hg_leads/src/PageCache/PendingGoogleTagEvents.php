<?php

declare(strict_types=1);

namespace Drupal\hg_leads\PageCache;

use Drupal\Core\PageCache\RequestPolicyInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Bypasses the Dynamic Page Cache while GA4 events are waiting in the session.
 *
 * After a form submission, google_tag keeps the event (generate_lead,
 * submit_listing) in the session and prints it on the next page. Dynamic Page
 * Cache stores whole HTML responses, so a cache hit would show the page
 * without the event (lost conversion, and the event would fire later on the
 * wrong page). This policy makes that one page render fresh.
 */
final class PendingGoogleTagEvents implements RequestPolicyInterface {

  /**
   * {@inheritdoc}
   */
  public function check(Request $request) {
    if ($request->hasPreviousSession() && $request->getSession()->get('google_tag_events')) {
      return self::DENY;
    }
    return NULL;
  }

}
