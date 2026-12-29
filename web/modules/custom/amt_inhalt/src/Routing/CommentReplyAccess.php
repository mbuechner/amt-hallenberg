<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Routing;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;

final class CommentReplyAccess implements AccessInterface {

  public function __construct(private readonly EntityTypeManagerInterface $entities) {}

  public function access(AccountInterface $account, string $field_name, ?string $pid = NULL): AccessResultInterface {
    if (!$pid || $field_name !== 'field_seitenkommentare') {
      return AccessResult::allowed();
    }
    // The form renders the comment being answered. Use its normal view access,
    // which also checks the moderation status of the entire parent chain.
    $storage = $this->entities->getStorage('comment');
    $comment = $storage->load($pid);
    if (!$comment) {
      return AccessResult::forbidden()->addCacheTags($storage->getEntityType()->getListCacheTags());
    }
    return $comment->access('view', $account, TRUE);
  }

}
