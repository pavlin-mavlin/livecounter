<?php

declare(strict_types=1);

namespace Drupal\livecounter\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\livecounter\LiveCounter;

/**
 * Hooks of the Live Counter module (Drupal 11.1 and newer).
 */
class LiveCounterHooks {

  public function __construct(
    protected LiveCounter $counter,
  ) {}

  /**
   * Implements hook_cron().
   *
   * Deletes the statistics of past days without a broadcast.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->counter->purgeDaysWithoutBroadcast();
  }

}
