<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Search;

use Drupal\comment\CommentingStatus;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;

/** The public text of one result, and the documents contributing to it. */
final class PublicSearchText {

  public array $passages = [];
  public array $documents = [];
  public array $dependencies = [];
  private array $seen = [];
  private AnonymousUserSession $guest;

  private const TEXT_FIELDS = [
    'body', 'field_text', 'field_titel', 'field_zusammenfassung', 'field_bildlegende',
    'field_quelle', 'field_alternativtext', 'field_titelzusatz', 'field_sammelwerk',
    'field_sammelwerk_zusatz', 'field_erscheinungsangabe', 'field_erscheinungsort',
    'field_verlag', 'field_isbn', 'field_seitenangabe', 'field_quellenangabe',
    'field_autor', 'field_vorname', 'field_nachname', 'field_nachrichtendatum', 'field_abrufdatum',
  ];
  private const REFERENCES = [
    'field_abschnitte', 'field_kinder', 'field_bild', 'field_bilder', 'field_dokumente',
    'field_urheber', 'field_literaturkategorie', 'field_schlagwoerter', 'field_tags', 'field_titelbild',
  ];

  public static function eligible(NodeInterface $node): bool {
    return in_array($node->bundle(), ['page', 'article', 'literaturnachweis'], TRUE)
      && $node->isPublished() && $node->access('view', new AnonymousUserSession())
      && !($node->hasField('field_suchausschluss') && $node->field_suchausschluss->value);
  }

  public static function collect(NodeInterface $node): self {
    $result = new self();
    $result->guest = new AnonymousUserSession();
    if (!self::eligible($node)) {
      return $result;
    }
    // Text filters and nested entity access hooks also see a real guest.
    $switcher = \Drupal::service('account_switcher');
    $switcher->switchTo($result->guest);
    try {
      $result->visit($node);
      if ($result->readable($node, 'field_seitenkommentare')
        && (int) $node->field_seitenkommentare->status !== CommentingStatus::Hidden->value) {
        $storage = \Drupal::entityTypeManager()->getStorage('comment');
        $ids = $storage->getQuery()->accessCheck(FALSE)->condition('entity_type', 'node')
          ->condition('entity_id', $node->id())->condition('field_name', 'field_seitenkommentare')
          ->condition('status', 1)->sort('thread')->execute();
        $visible = [];
        // Drupal appends "/" to thread keys. Strip it before ordering so that
        // "01" (parent) precedes "01.00" (child), just as in the thread view.
        $comments = $storage->loadMultiple($ids);
        uasort($comments, static fn ($a, $b) => strcmp(rtrim($a->getThread(), '/'), rtrim($b->getThread(), '/')));
        foreach ($comments as $comment) {
          if ($comment->hasParentComment() && !isset($visible[$comment->pid->target_id])) {
            continue;
          }
          if ($comment->access('view', $result->guest) && $result->readable($comment, 'comment_body')) {
            $visible[$comment->id()] = TRUE;
            $result->add((string) $comment->comment_body->processed);
            $result->add($comment->getAuthorName());
          }
        }
      }
    }
    finally {
      $switcher->switchBack();
    }
    return $result;
  }

  private function readable(ContentEntityInterface $entity, string $field): bool {
    return $entity->hasField($field) && !$entity->get($field)->isEmpty()
      && $entity->get($field)->access('view', $this->guest);
  }

  private function add(string $text): void {
    // Separate block-level cells/words even when the source has no whitespace.
    $text = preg_replace('~</?(?:p|br|div|li|tr|th|td|h[1-6])\b[^>]*>~i', ' ', $text);
    $plain = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($plain !== '') {
      $this->passages[] = $plain;
    }
  }

  private function visit(ContentEntityInterface $entity): void {
    $key = $entity->getEntityTypeId() . ':' . $entity->id();
    $this->dependencies[$key] = TRUE;
    if (isset($this->seen[$key]) || !$entity->access('view', $this->guest)
      || (method_exists($entity, 'isPublished') && !$entity->isPublished())) {
      return;
    }
    $this->seen[$key] = TRUE;
    if ($entity->getEntityTypeId() === 'taxonomy_term') {
      $this->add($entity->label());
      return;
    }
    if ($entity->getEntityTypeId() === 'media') {
      $this->add($entity->label());
      return;
    }
    if ($entity->bundle() === 'dokumentverwendung' || $entity->bundle() === 'bildverwendung') {
      // The label/caption is a placement property. Its file must be public too.
      if (!$this->readable($entity, 'field_medium') || !(($medium = $entity->field_medium->entity) instanceof \Drupal\media\MediaInterface)) {
        return;
      }
      $this->dependencies['media:' . $medium->id()] = TRUE;
      $pdf = $entity->bundle() === 'dokumentverwendung';
      $source = $pdf ? 'field_media_document' : 'field_media_image';
      if (!$medium->isPublished() || !$medium->access('view', $this->guest) || !$this->readable($medium, $source)) {
        return;
      }
      $file = $medium->get($source)->entity;
      if (!$file instanceof FileInterface) {
        return;
      }
      $this->dependencies['file:' . $file->id()] = TRUE;
      if (!str_starts_with($file->getFileUri(), 'public://') || !$file->access('download', $this->guest)) {
        return;
      }
      $this->add($medium->label());
      if ($pdf) {
        $label = $this->readable($entity, 'field_downloadtext') ? $entity->field_downloadtext->value : $file->getFilename();
        $this->add($label);
        $content = $file->getMimeType() === 'application/pdf' ? self::pdfText($file) : '';
        $this->documents[$file->id()] = ['uri' => $file->getFileUri(), 'label' => $label,
          'text' => $medium->label() . ' ' . $label . ' ' . $content];
        if ($content !== '') {
          $this->passages[] = $content;
        }
      }
    }
    foreach (self::TEXT_FIELDS as $field) {
      if ($this->readable($entity, $field)) {
        foreach ($entity->get($field) as $item) {
          $this->add((string) ($item->processed ?? $item->getValue()['value'] ?? ''));
        }
      }
    }
    foreach (['field_werkform', 'field_rolle'] as $field) {
      if ($this->readable($entity, $field)) {
        $item = $entity->get($field)->first();
        $value = $item->get('value')->getValue();
        $labels = $item instanceof \Drupal\Core\TypedData\OptionsProviderInterface ? $item->getPossibleOptions($this->guest) : [];
        $this->add((string) ($labels[$value] ?? $value));
      }
    }
    if ($this->readable($entity, 'field_quellen_url')) {
      foreach ($entity->get('field_quellen_url') as $link) {
        $values = $link->getValue();
        $this->add((string) (($values['title'] ?? '') ?: $values['uri']));
      }
    }
    if ($this->readable($entity, 'field_tabellendaten')) {
      foreach ($entity->field_tabellendaten->first()->getValue()['value'] as $row) {
        if (is_array($row)) {
          foreach ($row as $cell) {
            $this->add((string) $cell);
          }
        }
      }
    }
    foreach (self::REFERENCES as $field) {
      if ($this->readable($entity, $field)) {
        foreach ($entity->get($field)->referencedEntities() as $child) {
          $this->visit($child);
        }
      }
    }
  }

  /** Cache the text layer by original bytes. No scan is submitted to OCR. */
  public static function pdfText(FileInterface $file): string {
    $path = \Drupal::service('file_system')->realpath($file->getFileUri());
    if (!$path || !is_readable($path)) {
      throw new \RuntimeException('Das indizierbare PDF fehlt im Dateispeicher.');
    }
    $cid = 'amt_pdf_text:' . hash_file('sha256', $path);
    $cache = \Drupal::cache('data');
    if ($hit = $cache->get($cid)) {
      return $hit->data;
    }
    $extractor = \Drupal::service('plugin.manager.search_api_attachments.text_extractor')
      ->createInstance('pdftotext_extractor', ['pdftotext_path' => '/usr/bin/pdftotext']);
    $text = trim(preg_replace('/[\p{Z}\s]+/u', ' ', $extractor->extract($file)));
    $cache->set($cid, $text, Cache::PERMANENT, $file->getCacheTags());
    return $text;
  }

}
