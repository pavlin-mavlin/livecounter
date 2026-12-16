/**
 * @file
 * Shows whether the broadcast is on air: requests the HLS playlist and treats
 * the answer 200 as "on air".
 */
(function ($, Drupal, once) {
  'use strict';

  // How often an open page repeats that it shows "on air", milliseconds.
  var REPORT_INTERVAL = 10 * 60 * 1000;

  Drupal.behaviors.livecounterStreamStatus = {
    attach: function (context) {
      $(once('livecounter-stream-status', '.livecounter-stream-status', context)).each(function () {
        var $status = $(this);
        var url = $status.data('streamUrl');
        var interval = Math.max(5, parseInt($status.data('interval'), 10) || 20) * 1000;
        var liveText = String($status.data('liveText') || '');
        var offlineText = String($status.data('offlineText') || '');
        var liveUrl = $status.data('liveUrl');
        var live = null;
        var reportedAt = 0;

        // Tells the server that "on air" is shown, so the day is kept in the
        // history. Repeats now and then: the page may stay open past midnight.
        function reportLive() {
          var now = Date.now();
          if (!liveUrl || now - reportedAt < REPORT_INTERVAL) {
            return;
          }
          reportedAt = now;
          $.ajax({url: liveUrl, type: 'POST', cache: false, timeout: 10000})
            .fail(function () {
              reportedAt = 0;
            });
        }

        function show(isLive) {
          if (isLive === live) {
            return;
          }
          live = isLive;
          $status
            .html(isLive ? liveText : offlineText)
            .toggleClass('is-live', isLive)
            .toggleClass('is-offline', !isLive);
          // Lets other scripts on the page react, e.g. to reload the player.
          $(document).trigger('livecounter:streamstatus', [isLive]);
        }

        function check() {
          $.ajax({
            url: url,
            type: 'GET',
            // Adds "_=<time>" to the URL, so no cache returns an old answer.
            cache: false,
            dataType: 'text',
            timeout: 10000
          })
            .done(function (data, textStatus, xhr) {
              show(xhr.status === 200);
              if (xhr.status === 200) {
                reportLive();
              }
            })
            .fail(function () {
              show(false);
            });
        }

        check();
        setInterval(check, interval);
      });
    }
  };
})(jQuery, Drupal, once);
