<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Hook;

use Drupal\comment\CommentInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/** Historic comment permalinks, author attribution and moderated reply chains. */
final class LegacyCommentHooks {

  #[Hook('preprocess_comment')]
  public function preprocessComment(array &$variables): void {
    $comment = $variables['elements']['#comment'];
    if ($comment->bundle() !== 'seitenkommentar' || $comment->isNew()) {
      return;
    }
    $is_reply = $comment->hasParentComment();
    $anchor = \Drupal::state()->get('amt_inhalt.kommentare', [])[$comment->uuid()] ?? NULL;
    if (!$anchor) {
      return;
    }
    // The guest text format creates paragraphs from newlines. Translate old
    // paragraph and line-break tags only in the render array. Drupal's filters
    // still process the output, and comment_body retains the original HTML.
    if (($variables['content']['comment_body'][0]['#format'] ?? NULL) === 'restricted_html') {
      $body = $variables['content']['comment_body'][0]['#text'];
      if (preg_match('~<p\b|<br\s*/?>~i', $body)) {
        $body = str_replace(["\r\n", "\r", "\n"], ' ', $body);
        $body = preg_replace('~<br\s*/?>\h*~i', "\n", $body);
        $body = preg_replace('~</p>\h*~i', "\n\n", $body);
        $variables['content']['comment_body'][0]['#text'] = preg_replace('~<p\b[^>]*>~i', '', $body);
      }
    }
    // Historic comments had no subject. Keep the text excerpt for moderation.
    $variables['title'] = '';
    if ($is_reply) {
      // The old system attributed replies to an editor without dating them.
      $variables['submitted'] = new TranslatableMarkup('Antwort von @name', ['@name' => $comment->getAuthorName()]);
      $variables['created'] = $variables['changed'] = '';
    }
    else {
      // The surrounding <article> retains Drupal's native #comment-CID target.
      $variables['content_attributes']['id'] = 'c' . (int) $anchor;
    }
  }

  #[Hook('comment_access')]
  public function commentAccess(CommentInterface $comment, string $operation, AccountInterface $account): AccessResultInterface {
    $result = AccessResult::neutral();
    if ($operation !== 'view' || $comment->bundle() !== 'seitenkommentar' || !$comment->hasParentComment()) {
      return $result;
    }
    $result->cachePerPermissions()->addCacheableDependency($comment);
    if ($account->hasPermission('administer comments')) {
      return $result;
    }
    $seen = [];
    while ($comment->hasParentComment()) {
      $parent = $comment->getParentComment();
      if (!$parent || isset($seen[$parent->id()])) {
        return AccessResult::forbidden()->inheritCacheability($result);
      }
      $result->addCacheableDependency($parent);
      if (!$parent->isPublished()) {
        return AccessResult::forbidden()->inheritCacheability($result);
      }
      $seen[$parent->id()] = TRUE;
      $comment = $parent;
    }
    return $result;
  }

  #[Hook('query_comment_filter_alter')]
  public function filterThreads(AlterableInterface $query): void {
    if (!$query instanceof \Drupal\Core\Database\Query\SelectInterface || $query->getMetaData('field_name') !== 'field_seitenkommentare' || \Drupal::currentUser()->hasPermission('administer comments')) {
      return;
    }
    // Core's thread formatter loads published rows directly. Apply the same
    // ancestor check to its list and pager queries as to comment permalinks.
    $ancestors = \Drupal::database()->select('comment_field_data', 'ancestor');
    $ancestors->addExpression('1');
    $ancestors->condition('ancestor.status', 0)->condition('ancestor.default_langcode', 1)
      ->where('ancestor.entity_type = c.entity_type AND ancestor.entity_id = c.entity_id AND ancestor.field_name = c.field_name')
      ->where("c.thread LIKE CONCAT(SUBSTRING(ancestor.thread, 1, LENGTH(ancestor.thread) - 1), '.%')");
    $query->notExists($ancestors);
  }

}
