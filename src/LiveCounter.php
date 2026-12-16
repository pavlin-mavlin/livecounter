<?php

declare(strict_types=1);

namespace Drupal\livecounter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Database\Query\Merge;
use Drupal\Core\Site\Settings;

/**
 * Counts broadcast viewers in the database.
 *
 * Every open page with the counter block sends a request ("ping") every few
 * seconds. A viewer whose last ping is older than the timeout has left. A ping
 * from a viewer that is not in the list of current viewers starts a new view,
 * the same way the old live_counter.php did.
 *
 * A day stays in the history only if at least one viewer saw "on air" that
 * day (see ::markLive()).
 */
class LiveCounter {

  public const VISITOR_TABLE = 'livecounter_visitor';

  public const DAILY_TABLE = 'livecounter_daily';

  public function __construct(
    protected Connection $database,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
  ) {}

  /**
   * Registers a request of a viewer and returns the current counters.
   *
   * @param string $visitor_key
   *   Something that identifies the viewer: IP address or browser token.
   *
   * @return int[]
   *   Keys: total, today, today_max, now.
   */
  public function ping(string $visitor_key): array {
    $now = $this->time->getCurrentTime();
    $day = $this->formatDay($now);
    $visitor_id = hash('sha256', $visitor_key . Settings::getHashSalt());

    $this->removeExpiredVisitors($now);

    // MySQL reports matched (not only changed) rows, so this is 1 for every
    // current viewer, even if the last ping was in the same second.
    $is_new = FALSE;
    $updated = $this->database->update(self::VISITOR_TABLE)
      ->fields(['last_seen' => $now])
      ->condition('visitor_id', $visitor_id)
      ->execute();
    if (!$updated) {
      try {
        $this->database->insert(self::VISITOR_TABLE)
          ->fields([
            'visitor_id' => $visitor_id,
            'first_seen' => $now,
            'last_seen' => $now,
          ])
          ->execute();
        $is_new = TRUE;
      }
      catch (IntegrityConstraintViolationException) {
        // A parallel request of the same viewer inserted the row first.
      }
    }

    $online = $this->countOnline();

    // The order of the expressions matters: MySQL evaluates SET clauses left
    // to right, so max_online_time must be compared with the old max_online.
    $status = $this->database->merge(self::DAILY_TABLE)
      ->key('day', $day)
      ->insertFields([
        'day' => $day,
        'views' => (int) $is_new,
        'max_online' => $online,
        'max_online_time' => $now,
      ])
      ->expression('views', 'views + :inc', [':inc' => (int) $is_new])
      ->expression('max_online_time', 'CASE WHEN max_online < :online1 THEN :time ELSE max_online_time END', [
        ':online1' => $online,
        ':time' => $now,
      ])
      ->expression('max_online', 'CASE WHEN max_online < :online2 THEN :online3 ELSE max_online END', [
        ':online2' => $online,
        ':online3' => $online,
      ])
      ->execute();

    // The first request of a day: the previous days are over.
    if ($status === Merge::STATUS_INSERT) {
      $this->purgeDaysWithoutBroadcast($now);
    }

    return $this->getCounters($now, $online);
  }

  /**
   * Records that a viewer saw "on air" today.
   *
   * Only days with such a record stay in the history. Today's statistics are
   * gathered anyway, because the broadcast may start later in the day.
   */
  public function markLive(): void {
    $now = $this->time->getCurrentTime();
    $this->database->merge(self::DAILY_TABLE)
      ->key('day', $this->formatDay($now))
      ->insertFields([
        'day' => $this->formatDay($now),
        'live_time' => $now,
      ])
      ->expression('live_time', 'CASE WHEN live_time = 0 THEN :time ELSE live_time END', [':time' => $now])
      ->execute();
  }

  /**
   * Deletes the statistics of past days when nobody saw "on air".
   *
   * @return int
   *   The number of deleted days.
   */
  public function purgeDaysWithoutBroadcast(?int $now = NULL): int {
    return (int) $this->database->delete(self::DAILY_TABLE)
      ->condition('day', $this->formatDay($now ?? $this->time->getCurrentTime()), '<')
      ->condition('live_time', 0)
      ->execute();
  }

  /**
   * Returns the current counters without registering a viewer.
   *
   * @return int[]
   *   Keys: total, today, today_max, now.
   */
  public function getCounters(?int $now = NULL, ?int $online = NULL): array {
    $now ??= $this->time->getCurrentTime();
    if ($online === NULL) {
      $this->removeExpiredVisitors($now);
      $online = $this->countOnline();
    }
    $today = $this->database->select(self::DAILY_TABLE, 'd')
      ->fields('d', ['views', 'max_online'])
      ->condition('day', $this->formatDay($now))
      ->execute()
      ->fetchAssoc() ?: ['views' => 0, 'max_online' => 0];

    return [
      'total' => $this->getTotal(),
      'today' => (int) $today['views'],
      'today_max' => (int) $today['max_online'],
      'now' => $online,
    ];
  }

  /**
   * Returns all views, including the ones counted before the module.
   *
   * Past days without a broadcast are not counted, even if cron has not yet
   * deleted them. Today is counted while the broadcast may still start.
   */
  public function getTotal(): int {
    $query = $this->database->select(self::DAILY_TABLE, 'd');
    $query->addExpression('SUM(views)', 'total');
    $query->condition($query->orConditionGroup()
      ->condition('live_time', 0, '>')
      ->condition('day', $this->formatDay($this->time->getCurrentTime())));
    $sum = (int) $query->execute()->fetchField();
    return $sum + (int) $this->configFactory->get('livecounter.settings')->get('total_offset');
  }

  /**
   * Formats a timestamp as a day in the site time zone (YYYY-MM-DD).
   */
  public function formatDay(int $timestamp): string {
    $timezone = $this->configFactory->get('system.date')->get('timezone.default') ?: date_default_timezone_get();
    return (new \DateTimeImmutable('@' . $timestamp))
      ->setTimezone(new \DateTimeZone($timezone))
      ->format('Y-m-d');
  }

  /**
   * Deletes viewers whose last ping is older than the timeout.
   */
  protected function removeExpiredVisitors(int $now): void {
    $timeout = (int) $this->configFactory->get('livecounter.settings')->get('timeout') ?: 120;
    $this->database->delete(self::VISITOR_TABLE)
      ->condition('last_seen', $now - $timeout, '<')
      ->execute();
  }

  /**
   * Counts the current viewers.
   */
  protected function countOnline(): int {
    return (int) $this->database->select(self::VISITOR_TABLE)
      ->countQuery()
      ->execute()
      ->fetchField();
  }

}
