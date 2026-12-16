<?php

declare(strict_types=1);

namespace Drupal\livecounter\Plugin\Block;

use Drupal\Component\Utility\Xss;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Shows whether the broadcast is on air (replaces stream_monitor.js).
 *
 * The browser requests the HLS playlist: the answer 200 means the broadcast
 * is on air, any other answer means it is not. When the block shows "on air",
 * it tells the server, so that the day stays in the history.
 */
#[Block(
  id: 'livecounter_stream_status',
  admin_label: new TranslatableMarkup('Broadcast status'),
  category: new TranslatableMarkup('Live counter'),
)]
class StreamStatusBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'label_display' => FALSE,
      'stream_url' => '/stream/hls/stream.m3u8',
      'interval' => 20,
      'live_text' => '<strong class="livecounter-live">' . $this->t('On air!') . '</strong>',
      'offline_text' => (string) $this->t('There is no broadcast now.'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['stream_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('HLS playlist URL'),
      '#description' => $this->t('For example /stream/hls/stream.m3u8 or https://example.com/stream/hls/stream.m3u8. A playlist on another domain must be served with CORS headers.'),
      '#default_value' => $this->configuration['stream_url'],
      '#required' => TRUE,
      '#maxlength' => 2048,
    ];
    $form['interval'] = [
      '#type' => 'number',
      '#title' => $this->t('Check interval, seconds'),
      '#min' => 5,
      '#max' => 3600,
      '#default_value' => $this->configuration['interval'],
      '#required' => TRUE,
    ];
    $form['live_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Text while on air'),
      '#description' => $this->t('HTML is allowed.'),
      '#default_value' => $this->configuration['live_text'],
      '#maxlength' => 1024,
    ];
    $form['offline_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Text when there is no broadcast'),
      '#description' => $this->t('HTML is allowed.'),
      '#default_value' => $this->configuration['offline_text'],
      '#maxlength' => 1024,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    foreach (['stream_url', 'live_text', 'offline_text'] as $key) {
      $this->configuration[$key] = trim((string) $form_state->getValue($key));
    }
    $this->configuration['interval'] = (int) $form_state->getValue('interval');
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['livecounter-stream-status'],
        'data-stream-url' => $this->configuration['stream_url'],
        'data-live-url' => Url::fromRoute('livecounter.live')->toString(),
        'data-interval' => (int) $this->configuration['interval'],
        'data-live-text' => Xss::filterAdmin($this->configuration['live_text']),
        'data-offline-text' => Xss::filterAdmin($this->configuration['offline_text']),
        'aria-live' => 'polite',
      ],
      '#value' => '&nbsp;',
      '#attached' => ['library' => ['livecounter/stream_status']],
    ];
  }

}
