<?php
namespace Drupal\amt_archiv\Controller;

use Drupal\amt_archiv\Lesesaal;
use Drupal\amt_archiv\Lesungen;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\Entity\Node;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class LesesaalController {
  private const HOME = '/archiv';

  public function access(AccountInterface $account) {
    return AccessResult::allowedIf((int) $account->id() === 1)->cachePerUser();
  }

  private function page(array $data): array {
    return [
      '#title' => $data['title'],
      '#type' => 'inline_template',
      '#template' => '{% include "@amt_archiv/lesesaal.html.twig" %}',
      '#context' => $data + ['home' => self::HOME],
      '#cache' => ['max-age' => 0, 'contexts' => ['user']],
    ];
  }

  public function works(): array {
    $storage=\Drupal::entityTypeManager()->getStorage('node');
    $kinds=['archiv_werk'=>'Werk','literaturnachweis'=>'Literaturnachweis','katalogpublikation'=>'Katalogpublikation'];
    $ids=$storage->getQuery()->accessCheck(FALSE)->condition('type',array_keys($kinds),'IN')->sort('title')->execute();
    $works=[];
    foreach ($storage->loadMultiple($ids) as $work) {
      if ($work->access('view')) {
        $works[]=['kind'=>$kinds[$work->bundle()],'title'=>$work->label(),'url'=>self::HOME.'/werk/'.$work->id()];
      }
    }
    return $this->page(['title'=>'Werke und Ausgaben','works'=>$works]);
  }

  public function work(string $nr): array {
    $source=Node::load($nr) ?? throw new NotFoundHttpException();
    return $this->page((new Lesesaal($source))->build());
  }

  public function readings(Request $request): array {
    return $this->page(Lesungen::index($request->query->get('stand','')));
  }

}
