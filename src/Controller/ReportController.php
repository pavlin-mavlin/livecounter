<?php

declare(strict_types=1);

namespace Drupal\livecounter\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\TableSortExtender;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\livecounter\LiveCounter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the daily history of broadcast viewers.
 */
class ReportController extends ControllerBase {

  /**
   * Days per page.
   */
  protected const DAYS_PER_PAGE = 31;

  public function __construct(
    protected LiveCounter $counter,
    protected Connection $database,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('livecounter.counter'),
      $container->get('database'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Builds the report page.
   */
  public function report(): array {
    $counters = $this->counter->getCounters();

    $build['#cache']['max-age'] = 0;

    $build['summary'] = [
      '#theme' => 'item_list',
      '#items' => [
        $this->t('Total views: @count', ['@count' => $counters['total']]),
        $this->t('Views today: @count', ['@count' => $counters['today']]),
        $this->t('Maximum simultaneous viewers today: @count', ['@count' => $counters['today_max']]),
        $this->t('Watching now: @count', ['@count' => $counters['now']]),
      ],
    ];

    $header = [
      'day' => ['data' => $this->t('Date'), 'field' => 'day', 'sort' => 'desc'],
      'views' => ['data' => $this->t('Number of views'), 'field' => 'views'],
      'max_online' => ['data' => $this->t('Maximum simultaneous viewers'), 'field' => 'max_online'],
      'max_online_time' => ['data' => $this->t('Time of maximum')],
      'live_time' => ['data' => $this->t('Broadcast seen at')],
    ];

    $query = $this->database->select(LiveCounter::DAILY_TABLE, 'd')
      ->extend(PagerSelectExtender::class)
      ->extend(TableSortExtender::class);
    // Only days when somebody saw "on air". Today appears once that happens.
    $query->fields('d', ['day', 'views', 'max_online', 'max_online_time', 'live_time'])
      ->condition('live_time', 0, '>')
      ->limit(self::DAYS_PER_PAGE)
      ->orderByHeader($header);
    // A stable order when sorting by views or maximum.
    $query->orderBy('day', 'DESC');

    $rows = [];
    foreach ($query->execute() as $record) {
      $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $record->day, new \DateTimeZone('UTC'));
      $rows[] = [
        $date ? $this->dateFormatter->format($date->getTimestamp(), 'custom', 'd.m.Y, D', 'UTC') : $record->day,
        $record->views,
        $record->max_online,
        $record->max_online_time ? $this->dateFormatter->format((int) $record->max_online_time, 'custom', 'H:i') : '',
        $this->dateFormatter->format((int) $record->live_time, 'custom', 'H:i'),
      ];
    }

    $build['history'] = [
      '#type' => 'table',
      '#caption' => $this->t('History by day. Only days when at least one viewer saw "on air" are kept.'),
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No broadcasts have been seen yet.'),
    ];
    $build['pager'] = ['#type' => 'pager'];

    return $build;
  }

}
