<?php

declare(strict_types=1);

namespace Drupal\livecounter\Controller;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\livecounter\LiveCounter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Registers a viewer and returns the counters (replaces live_counter.php).
 */
class PingController implements ContainerInjectionInterface {

  public function __construct(
    protected LiveCounter $counter,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('livecounter.counter'),
      $container->get('config.factory'),
    );
  }

  /**
   * Handles a ping of an open page with the counter block.
   */
  public function ping(Request $request): JsonResponse {
    $response = new JsonResponse($this->counter->ping($this->getVisitorKey($request)));
    $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    return $response;
  }

  /**
   * Handles a report of the broadcast status block that it shows "on air".
   */
  public function live(): JsonResponse {
    $this->counter->markLive();
    $response = new JsonResponse(['live' => TRUE]);
    $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    return $response;
  }

  /**
   * Returns the key that tells this viewer apart from the others.
   *
   * In "ip" mode all viewers behind one address count as one, like the old
   * script did. In "browser" mode every browser sends its own random token,
   * so viewers behind one router are counted separately.
   */
  protected function getVisitorKey(Request $request): string {
    $ip = (string) $request->getClientIp();
    if ($this->configFactory->get('livecounter.settings')->get('visitor_mode') === 'browser') {
      $token = $request->request->get('token');
      if (is_string($token) && preg_match('/^[A-Za-z0-9_-]{16,64}$/', $token)) {
        return 'browser:' . $token;
      }
    }
    return 'ip:' . $ip;
  }

}
