<?php
namespace Drupal\amt_archiv;


use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Private Routen und Bildstile vor der Auslieferung schützen. */
final class Schutz implements EventSubscriberInterface {
  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['guard', 290], RoutingEvents::ALTER => 'routes'];
  }

  public function routes(RouteBuildEvent $event): void {
    $event->getRouteCollection()->get('view.archiv_objekte.page_1')
      ?->setRequirement('_custom_access', Controller\LesesaalController::class . '::access');
  }

  public function guard(RequestEvent $event): void {
    if ((int) \Drupal::currentUser()->id() === 1) {
      return;
    }
    $path = $event->getRequest()->getPathInfo();
    if (!preg_match('~^/(?:archiv(?:/|$)|node/add/archiv_|system/files/(?:styles/[^/]+/private/)?archiv/|jsonapi/[^/]+/archiv_)~i',rawurldecode($path))) {
      return;
    }
    $response = new Response('Privater Arbeitsbereich',403);
    $response->headers->set('Cache-Control', 'private, no-store');
    $event->setResponse($response);
  }
}
