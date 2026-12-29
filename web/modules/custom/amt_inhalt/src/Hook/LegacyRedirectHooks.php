<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\redirect\Entity\Redirect;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Resolves the historical front controller and TYPOlight's download parameter. */
final class LegacyRedirectHooks {

  #[Hook('redirect_response_alter')]
  public function alter(TrustedRedirectResponse $response, Redirect $redirect): void {
    $path = $redirect->redirect_source->path;
    if (!str_ends_with($path, '.html') && !str_starts_with($path, 'tl_files/')) {
      return;
    }

    $request = \Drupal::request();
    $query = $request->query->all();
    if (array_key_exists('file', $query)) {
      $expected = $redirect->redirect_source->query['file'] ?? NULL;
      // Redirect normally falls back to the page for unmatched query strings.
      // A file request is only valid for a published download on this page.
      if ($expected === NULL || $query['file'] !== $expected) {
        throw new NotFoundHttpException();
      }
      unset($query['file']);
    }

    $target = $redirect->getRedirectUrl();
    if ($target->isExternal()) {
      return;
    }
    if ($target->getOption('fragment') && isset($redirect->redirect_source->query['page'])) {
      // The long Drupal gallery positions the original first picture by anchor.
      unset($query['page']);
    }
    $sourcePath = preg_replace('~^index\.php/~', '', $redirect->redirect_source->path);
    if (preg_match('~^(?:mitglieder|forum)(?:/|\.html$)~', $sourcePath)) {
      // The public closure notices do not consume historical profile IDs or
      // member names entered in the old listing's search field.
      $query = [];
    }
    $target->setOption('query', (array) $target->getOption('query') + $query);
    $location = $target->setAbsolute(FALSE)->toString();
    $front = $request->getBasePath() . '/index.php/';
    if (str_starts_with($location, $front)) {
      $location = $request->getBasePath() . '/' . substr($location, strlen($front));
    }
    $response->setTrustedTargetUrl($location);
    $response->getCacheableMetadata()->addCacheContexts(['url.query_args']);
  }

  #[Hook('preprocess_paragraph')]
  public function galleryAnchor(array &$variables): void {
    $paragraph = $variables['paragraph'];
    if ($paragraph->bundle() === 'bildverwendung' && $paragraph->getParentEntity()?->bundle() === 'galerie') {
      $variables['attributes']['id'] = 'bild-' . $paragraph->uuid();
    }
  }

}
