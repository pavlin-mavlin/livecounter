<?php

declare(strict_types=1);

namespace Drupal\livecounter\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Settings of the live counter.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'livecounter_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['livecounter.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('livecounter.settings');

    $form['timeout'] = [
      '#type' => 'number',
      '#title' => $this->t('Viewer timeout, seconds'),
      '#description' => $this->t('A viewer whose page sent no request for this time has left. The next request starts a new view. Keep it several times longer than the update interval of the counter block.'),
      '#min' => 30,
      '#max' => 3600,
      '#required' => TRUE,
      '#default_value' => $config->get('timeout'),
    ];
    $form['visitor_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('How to tell viewers apart'),
      '#options' => [
        'ip' => $this->t('By IP address. All viewers behind one router count as one viewer, as in the old script.'),
        'browser' => $this->t('By browser. Every browser gets a random token, so viewers behind one router are counted separately.'),
      ],
      '#required' => TRUE,
      '#default_value' => $config->get('visitor_mode'),
    ];
    $form['total_offset'] = [
      '#type' => 'number',
      '#title' => $this->t('Views before the module was installed'),
      '#description' => $this->t('Added to the total number of views. Enter here the "total" value of the old counter to continue its count.'),
      '#min' => 0,
      '#required' => TRUE,
      '#default_value' => $config->get('total_offset'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('livecounter.settings')
      ->set('timeout', (int) $form_state->getValue('timeout'))
      ->set('visitor_mode', $form_state->getValue('visitor_mode'))
      ->set('total_offset', (int) $form_state->getValue('total_offset'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
