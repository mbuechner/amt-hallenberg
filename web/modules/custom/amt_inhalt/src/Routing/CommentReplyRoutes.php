<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

final class CommentReplyRoutes extends RouteSubscriberBase {

  protected function alterRoutes(RouteCollection $collection): void {
    $collection->get('comment.reply')?->setRequirement('_amt_comment_reply_view', 'TRUE');
  }

}
