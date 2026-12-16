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
 * Counts the viewer and shows the counters (replaces live_counter.js).
 */
#[Block(
  id: 'livecounter_counter',
  admin_label: new TranslatableMarkup('Viewer counter'),
  category: new TranslatableMarkup('Live counter'),
)]
class CounterBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'label_display' => FALSE,
      'format' => (string) $this->t('Total views: @total ❖ today: @today ❖ today max: @today_max ❖ now: @now'),
      'interval' => 20,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['format'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Text'),
      '#description' => $this->t('Placeholders: @total – all views, @today – views today, @today_max – maximum simultaneous viewers today, @now – watching now. HTML is allowed.'),
      '#default_value' => $this->configuration['format'],
      '#required' => TRUE,
      '#maxlength' => 1024,
    ];
    $form['interval'] = [
      '#type' => 'number',
      '#title' => $this->t('Update interval, seconds'),
      '#description' => $this->t('Must be several times shorter than the viewer timeout in the module settings.'),
      '#min' => 5,
      '#max' => 600,
      '#default_value' => $this->configuration['interval'],
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['format'] = trim((string) $form_state->getValue('format'));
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
        'class' => ['livecounter-counter'],
        'data-ping-url' => Url::fromRoute('livecounter.ping')->toString(),
        'data-interval' => (int) $this->configuration['interval'],
        'data-format' => Xss::filterAdmin($this->configuration['format']),
      ],
      '#value' => '&nbsp;',
      '#attached' => ['library' => ['livecounter/counter']],
    ];
  }

}
