/**
 * @file
 * Registers the viewer every few seconds and shows the counters.
 *
 * However many counter blocks the page has, it sends one request at a time.
 */
(function ($, Drupal, once) {
  'use strict';

  var TOKEN_KEY = 'livecounter.token';

  /**
   * Returns a random token that identifies this browser.
   *
   * The server uses it only when the module settings say to tell viewers
   * apart by browser.
   */
  function getToken() {
    var token = null;
    try {
      token = window.localStorage.getItem(TOKEN_KEY);
    }
    catch (e) {
      // Storage is disabled: a new token for every page is still better
      // than none.
    }
    if (!token || !/^[A-Za-z0-9_-]{16,64}$/.test(token)) {
      var bytes = new Uint8Array(16);
      (window.crypto || window.msCrypto).getRandomValues(bytes);
      token = $.map(bytes, function (b) {
        return ('0' + b.toString(16)).slice(-2);
      }).join('');
      try {
        window.localStorage.setItem(TOKEN_KEY, token);
      }
      catch (e) {
        // See above.
      }
    }
    return token;
  }

  /**
   * Replaces @total, @today, @today_max and @now in a format.
   */
  function format(text, counters) {
    return text.replace(/@(total|today_max|today|now)\b/g, function (match, key) {
      return String(parseInt(counters[key], 10) || 0);
    });
  }

  Drupal.behaviors.livecounterCounter = {
    attach: function (context) {
      var $new = $(once('livecounter-counter', '.livecounter-counter', context));
      if (!$new.length || Drupal.livecounterStarted) {
        return;
      }
      Drupal.livecounterStarted = true;

      var $first = $new.first();
      var url = $first.data('pingUrl');
      var interval = Math.max(5, parseInt($first.data('interval'), 10) || 20) * 1000;
      var token = getToken();

      function ping() {
        $.ajax({
          url: url,
          type: 'POST',
          data: {token: token},
          dataType: 'json',
          cache: false,
          timeout: 10000
        }).done(function (counters) {
          // Blocks added later by Ajax are updated too.
          $('.livecounter-counter').each(function () {
            var $counter = $(this);
            $counter.html(format(String($counter.data('format') || ''), counters));
          });
        });
      }

      ping();
      setInterval(ping, interval);
    }
  };
})(jQuery, Drupal, once);
