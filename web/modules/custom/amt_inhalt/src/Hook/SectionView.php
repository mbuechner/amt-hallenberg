<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;

/** Renders editorial headings and the caption, label and link of each placement. */
final class SectionView {
  private const GUEST_SECTIONS = 'amt_inhalt.guest_sections';
  private const FUNCTION_DISPLAY_MAP = 'amt_inhalt.section_functions';

  public function __construct(
    private readonly FileUrlGeneratorInterface $urls,
    private readonly StateInterface $state,
    private readonly EntityTypeManagerInterface $entities,
  ) {}

  #[Hook('paragraph_access')]
  public function guestAccess(ParagraphInterface $paragraph, string $operation, AccountInterface $account): AccessResultInterface {
    if ($operation !== 'view') {
      return AccessResult::neutral();
    }
    // Historic guest-only copy is visible to visitors and to editorial accounts for review.
    $guestOnly = isset($this->state->get(self::GUEST_SECTIONS, [])[$paragraph->uuid()]);
    $result = AccessResult::forbiddenIf($guestOnly && $account->isAuthenticated() && !$account->hasPermission('access content overview'));
    if ($guestOnly) {
      $result->addCacheContexts(['user.roles:authenticated', 'user.permissions']);
    }
    return $result->addCacheTags([self::GUEST_SECTIONS]);
  }

  /** Give top-level paragraphs their place below the Drupal page title. */
  #[Hook('node_view')]
  public function pageHeading(array &$build, NodeInterface $node): void {
    if ($node->bundle() !== 'page' || $build['#view_mode'] !== 'full' || !isset($build['field_abschnitte'])) {
      return;
    }
    $sections = &$build['field_abschnitte'];
    foreach (Element::children($sections) as $position => $delta) {
      $section = $sections[$delta]['#paragraph'] ?? NULL;
      if (!$section || !$section->hasField('field_ebene') || $section->field_ebene->value !== 'h1'
        || !$section->hasField('field_titel') || $section->field_titel->isEmpty()) {
        continue;
      }
      $duplicate = $position === 0 && self::headingText($section->field_titel->value) === self::headingText($node->label());
      $heading = $duplicate ? 'omit' : 'h2';
      $sections[$delta]['#amt_section_heading'] = $heading;
      // The same paragraph can also be rendered on its own or in another position.
      if (isset($sections[$delta]['#cache']['keys'])) {
        $sections[$delta]['#cache']['keys'][] = 'amt_heading_' . $heading;
      }
    }
  }

  private static function headingText(string $title): string {
    $title = trim(preg_replace('/\s+/u', ' ', $title));
    return mb_strtolower(preg_replace('/[.!?…]+$/u', '', $title));
  }

  #[Hook('paragraph_view')]
  public function view(array &$build, ParagraphInterface $section): void {
    if ($section->bundle() === 'akkordeon' && isset($build['field_kinder'], $build['field_titel'])) {
      $build['akkordeon'] = [
        '#type' => 'details',
        '#title' => $section->get('field_titel')->value,
        'abschnitte' => $build['field_kinder'],
      ];
      unset($build['field_kinder'], $build['field_titel']);
    }

    if ($section->bundle() === 'funktion') {
      $this->buildFunction($build, $section);
    }
    if (($build['#amt_section_heading'] ?? NULL) === 'omit') {
      unset($build['field_titel']);
    }
    elseif (isset($build['field_titel'][0]) && $section->hasField('field_ebene')) {
      $level = $build['#amt_section_heading'] ?? $section->get('field_ebene')->value;
      if (in_array($level, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], TRUE)) {
        $build['field_titel'][0] = ['#type' => 'html_tag', '#tag' => $level,
          '#value' => Html::escape($section->get('field_titel')->value)];
      }
    }

    if ($section->bundle() === 'text' && isset($build['field_bild'], $build['field_text'])) {
      $use = $section->get('field_bild')->entity;
      if ($use instanceof ParagraphInterface && in_array($use->get('field_bildposition')->value, ['above', 'left', 'right'], TRUE)) {
        $build['field_bild']['#weight'] = $build['field_text']['#weight'] - 1;
      }
      if ($use) {
        CacheableMetadata::createFromRenderArray($build)->addCacheableDependency($use)->applyTo($build);
      }
    }

    if (!isset($build['field_medium'][0]) || !in_array($section->bundle(), ['bildverwendung', 'dokumentverwendung'], TRUE)) {
      return;
    }
    $medium = $section->get('field_medium')->entity;
    $image = $section->bundle() === 'bildverwendung';
    $sourceField = $image ? 'field_media_image' : 'field_media_document';
    if (!$medium instanceof \Drupal\media\MediaInterface || !$medium->hasField($sourceField)) {
      return;
    }
    $source = $medium->get($sourceField);
    $file = $source->entity;
    if (!$file instanceof \Drupal\file\FileInterface) {
      return;
    }
    $access = $medium->access('view', NULL, TRUE)
      ->andIf($source->access('view', NULL, TRUE))
      ->andIf($file->access('download', NULL, TRUE));
    CacheableMetadata::createFromRenderArray($build)->addCacheableDependency($access)
      ->addCacheableDependency($medium)->addCacheableDependency($file)->applyTo($build);
    if (!$access->isAllowed()) {
      return;
    }

    $url = $this->urls->generate($file->getFileUri());
    if ($image) {
      $alt = $section->get('field_alternativtext')->value;
      if (($alt === NULL || $alt === '') && $section->getParentEntity()?->bundle() === 'galerie') {
        // ContentGallery used the source filename when the local metadata was blank.
        // Contao's File::filename removed a lowercase suffix, case-sensitively.
        $filename = $file->getFilename();
        $stem = basename($filename, '.' . strtolower(pathinfo($filename, PATHINFO_EXTENSION)));
        $alt = str_replace('_', ' ', preg_replace('/^[0-9]+_/', '', $stem));
      }
      $photo = ['#theme' => 'image', '#uri' => $file->getFileUri(),
        '#alt' => $alt !== NULL && $alt !== '' ? $alt : $source->alt,
        '#width' => $source->width, '#height' => $source->height,
        '#attributes' => ['loading' => 'lazy']];
      $link = $section->get('field_linkziel')->first();
      if ($link && !$link instanceof \Drupal\link\LinkItemInterface) {
        return;
      }
      $build['field_medium'][0] = ($link || $section->get('field_grossansicht')->value)
        ? ['#type' => 'link', '#url' => $link ? $link->getUrl() : $url, '#title' => $photo]
        : $photo;
      // The historical caption already includes its credit; keep the separate
      // editorial field while avoiding a second credit in the rendered output.
      if (isset($build['field_quelle'][0], $build['field_bildlegende'][0])) {
        $credit = $section->get('field_quelle')->value;
        if ($credit !== NULL && str_contains(html_entity_decode(strip_tags($section->get('field_bildlegende')->value)), $credit)) {
          unset($build['field_quelle']);
        }
      }
    }
    else {
      $label = $section->get('field_downloadtext')->value;
      $build['field_medium'][0] = ['#type' => 'link', '#url' => $url, '#title' => $label ?: $file->getFilename()];
      unset($build['field_downloadtext']);
    }
  }

  /** Show the historical local menu, or the agreed replacement for a closed feature. */
  private function buildFunction(array &$build, ParagraphInterface $section): void {
    $target = $section->get('field_funktionsziel')->value;
    $build['#cache']['tags'][] = self::FUNCTION_DISPLAY_MAP;
    $function = $this->state->get(self::FUNCTION_DISPLAY_MAP, [])[$target] ?? NULL;
    if (!$function) {
      return;
    }
    if (isset($function['pages'])) {
      $children = $function['children'] ?? [];
      $ids = $function['pages'];
      foreach ($children as $siblings) {
        $ids = array_merge($ids, $siblings);
      }
      $uuids = [];
      $pages = $this->state->get('amt_inhalt.seiten', []);
      foreach (array_unique($ids) as $id) {
        if (isset($pages[$id])) {
          $uuids[$pages[$id]] = $id;
        }
      }
      $cache = CacheableMetadata::createFromRenderArray($build)->addCacheTags(['node_list']);
      $nodes = [];
      if ($uuids) {
        foreach ($this->entities->getStorage('node')->loadByProperties(['uuid' => array_keys($uuids)]) as $node) {
          $access = $node->access('view', NULL, TRUE);
          $cache->addCacheableDependency($node)->addCacheableDependency($access);
          if ($node->isPublished() && $access->isAllowed()) {
            $nodes[$uuids[$node->uuid()]] = $node;
          }
        }
      }
      $build['seitenlinks'] = $this->navigation($function['pages'], $children, $nodes);
      $cache->applyTo($build);
      return;
    }

    if ($function['type'] === 'dlh_googlemaps') {
      $build['standort'] = [
        '#type' => 'inline_template',
        '#template' => '{% include "@amt_inhalt/stadtkarte.html.twig" %}',
        '#attached' => ['library' => ['amt_inhalt/stadtkarte']],
      ];
      return;
    }

    if ($function['type'] === 'form' && $target === 'tl_form:4') {
      $build['kontakt'] = ['#lazy_builder' => [EditorialContact::class . '::build', []], '#create_placeholder' => TRUE];
      return;
    }
    $notice = match ($function['type']) {
      'helpdesk' => 'Das Forum ist geschlossen. Die früheren Beiträge sind im privaten Archiv gesichert.',
      'memberlist', 'personalData', 'login', 'lostPassword' => 'Der historische Mitgliederbereich ist geschlossen.',
      'registration' => 'Die Registrierung ist geschlossen.',
      'form' => 'Der Besucher-Upload ist geschlossen.',
      'catalogreader', 'cataloglist' => 'Zurzeit sind keine Katalogeinträge zur Veröffentlichung freigegeben.',
      default => NULL,
    };
    if ($notice !== NULL) {
      $build['hinweis'] = ['#plain_text' => $notice];
    }
  }

  private function navigation(array $ids, array $children, array $nodes): array {
    $list = ['#theme' => 'item_list', '#items' => []];
    foreach ($ids as $id) {
      if (!isset($nodes[$id])) {
        continue;
      }
      $url = (string) $id === '7' ? Url::fromRoute('<front>') : $nodes[$id]->toUrl();
      $item = ['link' => ['#type' => 'link', '#title' => $nodes[$id]->label(), '#url' => $url]];
      if (!empty($children[$id])) {
        $item['unterseiten'] = $this->navigation($children[$id], $children, $nodes);
      }
      $list['#items'][] = $item;
    }
    return $list;
  }

}
