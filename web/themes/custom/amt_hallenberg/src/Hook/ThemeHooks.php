<?php

declare(strict_types=1);

namespace Drupal\amt_hallenberg\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

final class ThemeHooks {

  use StringTranslationTrait;

  /**
   * Builds the accessible main menu, including link and access cache metadata.
   */
  private function mainTree(): array {
    $cache = \Drupal::cache('memory');
    $build = $cache->get(__METHOD__)->data ?? NULL;
    if ($build === NULL) {
      $tree = \Drupal::menuTree();
      $active = \Drupal::service('menu.active_trail')->getActiveTrailIds('main');
      $parameters = (new MenuTreeParameters())->onlyEnabledLinks()->setActiveTrail($active);
      $items = $tree->transform($tree->load('main', $parameters), [
        ['callable' => 'menu.default_tree_manipulators:checkNodeAccess'],
        ['callable' => 'menu.default_tree_manipulators:checkAccess'],
        ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
      ]);
      $build = $tree->build($items);
      CacheableMetadata::createFromRenderArray($build)
        ->addCacheTags(['config:system.menu.main'])
        ->addCacheContexts(['route.menu_active_trails:main', 'languages:language_interface'])
        ->applyTo($build);
      $cache->set(__METHOD__, $build);
    }
    return $build;
  }

  /**
   * Implements hook_preprocess_menu__main().
   */
  #[Hook('preprocess_menu__main')]
  public function preprocessMenuMain(array &$variables): void {
    // Group links by the permanent menu entity IDs.
    $home = 'menu_link_content:7bb2aa0e-2c00-5894-a880-5bdd50c2644f';
    if (($variables['attributes']['data-block']['region'] ?? NULL) !== 'nav_main') {
      return;
    }
    // Distinguish the closed forum login from the current Drupal sign-in.
    $forum = 'menu_link_content:7005d95c-ff44-5cfe-89b2-6719b40f0f85';
    $legacy_login = 'menu_link_content:b6e7e833-4c98-509b-8092-aa76484bf68a';
    if ((string) ($variables['items'][$forum]['below'][$legacy_login]['title'] ?? '') === 'Login') {
      $variables['items'][$forum]['below'][$legacy_login]['title'] = $this->t('Früherer Forum-Login');
    }
    // The main block stops at level two. Include the accessible book below
    // its parent without expanding every other branch of the menu.
    $tree = $this->mainTree();
    CacheableMetadata::createFromRenderArray($variables)
      ->merge(CacheableMetadata::createFromRenderArray($tree))->applyTo($variables);
    $book = $this->bookLink($tree['#items'] ?? []);
    $history = 'menu_link_content:d02a2c66-17c8-5ac9-b289-c2d46a46cfb1';
    if ($book) {
      $parent = $book['original_link']->getParent();
      if (isset($variables['items'][$history]['below'][$parent])) {
        $book['title'] = $this->t('Köbrich-Chronik');
        $variables['items'][$history]['below'][$parent]['below'][$book['original_link']->getPluginId()] = $book;
      }
    }
    // Keep the four column headings stable when editors rename their pages.
    $section_ids = [
      $home,
      $history,
      'menu_link_content:adb1c5b4-4859-5fd4-85f3-853e3e9fcba0', // Ahnenforschung.
      'menu_link_content:b71bc326-112f-54c7-9431-da4509205481', // Fotogalerien.
    ];
    $sections = [];
    foreach ($section_ids as $id) {
      if (isset($variables['items'][$id])) {
        $sections[$id] = $variables['items'][$id];
      }
    }
    $other_pages = array_diff_key($variables['items'], $sections);
    if (!$sections) {
      // Fall back to the regular menu on installations without the migrated links.
      return;
    }
    if (isset($sections[$home])) {
      $sections[$home]['below'] += $other_pages;
    }
    else {
      $sections += $other_pages;
    }
    $variables['menu_sections'] = $sections;
  }

  /**
   * Takes a configured block out of a region without rendering it twice.
   */
  private function takeBlock(array &$region, string $id, string $plugin): array {
    foreach (Element::children($region) as $key) {
      $block = $region[$key];
      if ($key === $id || ($block['#plugin_id'] ?? NULL) === $plugin
        || (isset($block['#lazy_builder']) && \Drupal::entityTypeManager()->getStorage('block')->load($key)?->getPluginId() === $plugin)) {
        unset($region[$key]);
        return $block;
      }
    }
    return [];
  }

  /**
   * Finds the chronicle in the access-checked menu.
   */
  private function bookLink(array $items): ?array {
    foreach ($items as $id => $item) {
      if ($id === 'menu_link_content:e6a04a69-6038-5794-90a3-90e2a8c28f23') {
        return $item;
      }
      if ($item['below'] && ($book = $this->bookLink($item['below']))) {
        return $book;
      }
    }
    return NULL;
  }

  /**
   * Implements hook_preprocess_page().
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $route = \Drupal::routeMatch();
    $page = &$variables['page'];
    if (isset($page['nav_additional'])) {
      $variables['amt_account'] = $this->takeBlock($page['nav_additional'], 'amt_hallenberg_account_menu', 'system_menu_block:account');
    }
    $node = $route->getParameter('node');
    $menu = $this->mainTree();
    $book = $this->bookLink($menu['#items'] ?? []);
    $cache = CacheableMetadata::createFromRenderArray($variables)
      ->merge(CacheableMetadata::createFromRenderArray($menu));
    // The search view and the two editorial pages may be absent on a fresh site.
    $site = \Drupal::config('system.site');
    $variables['amt_site_name'] = $site->get('name');
    $cache->addCacheableDependency($site)
      ->addCacheTags(['config:views.view.typolight_suche', 'path_alias_list']);
    $links = [
      'search' => Url::fromRoute('view.typolight_suche.page_1'),
      'sitemap' => Url::fromUri('internal:/sitemap'),
      'imprint' => Url::fromUri('internal:/impressum'),
    ];
    foreach ($links as $key => $url) {
      if (!$url->isRouted()) {
        continue;
      }
      $access = $url->access(NULL, TRUE);
      $cache->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $variables['amt_links'][$key] = $url;
      }
    }
    $dir = 'public://koebrich/';
    $urls = \Drupal::service('file_url_generator');
    if ($book) {
      $variables['book_url'] = $book['url'];
      if ($route->getRouteName() === 'entity.node.canonical' && $node instanceof NodeInterface) {
        $variables['book_related'] = match ($node->uuid()) {
          '122296fc-e730-5711-a5c4-b9c315c36438' => 44,
          'e9626945-3be4-5a92-9852-55e46ddf2a7a',
          '342b12a9-97ab-564a-8e1b-18b625050ad8',
          '3b8ae2fd-6f78-5cf2-bc4b-e2da9bcf4d6e' => 1,
          default => NULL,
        };
      }
    }
    if ($route->getRouteName() === 'entity.node.canonical' && $node instanceof NodeInterface
      && $node->uuid() === '075a0857-055f-5102-bb8d-b1035f7387e4' && is_file($dir . 'inhalt.json')) {
      $cache->addCacheableDependency($node);
      foreach ($node->field_abschnitte->referencedEntities() as $part) {
        if ($part->bundle() !== 'downloadliste') {
          continue;
        }
        $doc = $part->field_dokumente->entity;
        $media = $doc?->field_medium->entity;
        $file = $media?->field_media_document->entity;
        if ($file?->getFileUri() !== $dir . 'koebrich-2026.pdf') {
          continue;
        }
        foreach ([$part, $doc, $media, $file] as $entity) {
          $access = $entity->access($entity === $file ? 'download' : 'view', NULL, TRUE);
          $cache->addCacheableDependency($entity)->addCacheableDependency($access);
          if (!$access->isAllowed()) {
            continue 2;
          }
        }
        $variables['book_pdf'] = $urls->generateString($file->getFileUri());
        $variables['book_map'] = $urls->generateString($dir . 'karte.jpg');
        $variables['book_index'] = $urls->generateString($dir . 'suche.json');
        $variables['book_toc'] = json_decode(file_get_contents($dir . 'inhalt.json'), TRUE, 512, JSON_THROW_ON_ERROR);
        $variables['amt_title_block'] = $this->takeBlock($page['content'], 'amt_hallenberg_page_title', 'page_title_block');
        break;
      }
    }
    $cache->applyTo($variables);
    if ($route->getRouteName() === 'entity.node.canonical' && $node instanceof NodeInterface
      && $node->uuid() === '6aacb102-d8c8-5d75-8227-300fab8b798d') {
      // The title sits beside the map inside the front page layout.
      $page['content']['#attributes']['class'][] = 'p-0';
      $this->takeBlock($page['content'], 'amt_hallenberg_page_title', 'page_title_block');
    }
  }

  /**
   * Links each reply to its parent, including across comment pager boundaries.
   */
  #[Hook('preprocess_comment__field_seitenkommentare__page')]
  public function preprocessCommentFieldSeitenkommentarePage(array &$variables): void {
    if ($parent = $variables['parent_comment']) {
      $link = Link::fromTextAndUrl($parent->getAuthorName(), $parent->permalink())->toRenderable();
      CacheableMetadata::createFromObject($parent)->addCacheableDependency($parent->getOwner())->applyTo($link);
      $variables['amt_parent_link'] = $link;
    }
  }

  /**
   * Presents the page comment form both inline and on the dedicated reply route.
   */
  #[Hook('form_comment_seitenkommentar_form_alter')]
  public function formCommentSeitenkommentarFormAlter(array &$form, FormStateInterface $form_state): void {
    $object = $form_state->getFormObject();
    if (!$object instanceof \Drupal\Core\Entity\EntityFormInterface) {
      return;
    }
    $comment = $object->getEntity();
    if (!$comment instanceof \Drupal\comment\CommentInterface || !$comment->isNew()) {
      return;
    }
    $parent = $comment->getParentComment();
    $title_id = $form['#id'] . '-heading';
    $form['#attached']['library'][] = 'amt_hallenberg/comments';
    $form['#attributes']['class'][] = 'amt-comment-form';
    $form['#attributes']['aria-labelledby'] = $title_id;
    $form['amt_heading'] = [
      '#type' => 'html_tag', '#tag' => 'h2', '#weight' => -20,
      '#attributes' => ['class' => ['amt-comment-form__title'], 'id' => $title_id],
      '#value' => $parent ? $this->t('Antwort an @name', ['@name' => $parent->getAuthorName()]) : $this->t('Kommentar schreiben'),
    ];
    if ($parent) {
      $form['actions']['amt_parent'] = Link::fromTextAndUrl($this->t('Zurück zum Kommentar'), $parent->permalink())->toRenderable();
      $form['actions']['amt_parent']['#weight'] = 10;
      \Drupal::service('renderer')->addCacheableDependency($form, $parent);
      \Drupal::service('renderer')->addCacheableDependency($form, $parent->getOwner());
    }
    if (!\Drupal::currentUser()->isAnonymous()) {
      return;
    }
    $form['#attributes']['class'][] = 'amt-comment-form--guest';
    $form['amt_note'] = [
      '#type' => 'html_tag', '#tag' => 'p', '#weight' => -19,
      '#attributes' => ['class' => ['amt-comment-form__note']],
      '#value' => $this->t('Ihr Beitrag erscheint nach Freigabe. Ihre E-Mail-Adresse bleibt privat.'),
    ];
    // Drupal derives the subject from the comment text.
    $form['subject']['#access'] = FALSE;
    $form['actions']['preview']['#access'] = FALSE;
    $form['actions']['submit']['#value'] = $parent ? $this->t('Antwort einreichen') : $this->t('Kommentar einreichen');
    $form['author']['name']['#title'] = $this->t('Name (optional)');
    $form['author']['name']['#attributes']['autocomplete'] = 'name';
    $form['author']['mail']['#title'] = $this->t('E-Mail-Adresse');
    $form['author']['mail']['#required'] = TRUE;
    $form['author']['mail']['#attributes']['autocomplete'] = 'email';
    unset($form['author']['mail']['#description']);
    $form['author']['homepage']['#access'] = FALSE;
  }

  /**
   * Implements hook_form_FORM_ID_alter() for the public search results form.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state): void {
    $view = $form_state->get('view');
    if ($view->id() === 'archiv_objekte') {
      $form['#attributes']['role'] = 'search';
      $form['#attributes']['aria-label'] = $this->t('Private Objektsuche');
      $form['suche']['#attributes']['enterkeyhint'] = 'search';
      $form['suche']['#size'] = 24;
      $form['suche']['#attributes']['placeholder'] = $this->t('Ort, Verlag, Jahr, Kennung');
      return;
    }
    if ($view->id() !== 'typolight_suche' || $view->current_display !== 'page_1'
      || !isset($form['keywords_wrapper']['keywords'])) {
      return;
    }
    $form['#attributes']['role'] = 'search';
    $form['#attributes']['aria-label'] = $this->t('Suche verfeinern');
    $form['#attributes']['class'][] = 'amt-result-search';
    $group = &$form['keywords_wrapper'];
    $group['keywords']['#title'] = $group['#title'] ?? $this->t('Suchbegriff');
    $group['keywords']['#title_display'] = 'before';
    $group['keywords']['#weight'] = -1;
    $group['keywords']['#attributes']['enterkeyhint'] = 'search';
    $group['keywords']['#attributes']['placeholder'] = $this->t('Name, Ort, Thema');
    $group['keywords']['#attributes']['data-amt-keywords'] = '';
    $group['#title'] = $this->t('Suchoptionen');
    if (isset($group['query_type']['#options'])) {
      $group['query_type']['#title'] = $this->t('Suchwörter verknüpfen');
      $labels = ['and' => $this->t('Alle Suchwörter'), 'or' => $this->t('Mindestens ein Suchwort')];
      $options = &$group['query_type']['#options'];
      $options = array_replace($options, array_intersect_key($labels, $options));
    }
  }

  /**
   * Implements hook_preprocess_block().
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = &$variables['content'];
    if ($variables['plugin_id'] !== 'system_breadcrumb_block' || !isset($content['#links'])
      || \Drupal::routeMatch()->getRouteName() !== 'entity.node.canonical') {
      return;
    }
    $menu = $this->mainTree();
    $cache = CacheableMetadata::createFromRenderArray($content)
      ->merge(CacheableMetadata::createFromRenderArray($menu))->addCacheContexts(['route']);
    $cache->applyTo($content);
    $current = \Drupal::service('menu.active_trail')->getActiveLink('main')?->getPluginId();
    $level = $menu['#items'] ?? [];
    $links = [Link::fromTextAndUrl($this->t('Startseite'), Url::fromRoute('<front>'))];
    while ($ancestors = array_filter($level, static fn(array $item): bool => $item['in_active_trail'])) {
      $item = reset($ancestors);
      if ($item['original_link']->getPluginId() === $current) {
        $content['#links'] = $links;
        break;
      }
      $links[] = Link::fromTextAndUrl($item['title'], $item['url']);
      $level = $item['below'];
    }
  }

  /**
   * Implements hook_preprocess_page_title().
   */
  #[Hook('preprocess_page_title')]
  public function preprocessPageTitle(array &$variables): void {
    $route = \Drupal::routeMatch();
    $node = $route->getParameter('node');
    if ($route->getRouteName() !== 'entity.node.canonical' || !$node instanceof NodeInterface) {
      return;
    }
    if ($node->bundle() === 'archiv_item' && preg_match('/^Objekt #\d+$/D', $node->label())) {
      $variables['title'] = implode(' · ', array_filter([
        $node->field_ar_typ->entity?->label(), $node->field_ar_ort->entity?->label(), $node->field_ar_kennung->value,
      ]));
      return;
    }
    // Alternate display titles apply only to the original editorial titles.
    // Renaming the node in Drupal always takes precedence.
    $titles = [
      '075a0857-055f-5102-bb8d-b1035f7387e4' => ['Chronik von Alexander Köbrich', $this->t('Geschichte von Steinbach- und Amt Hallenberg')],
      'a48ae698-8f11-5c88-b606-e9bfc442199f' => ['Gemeindevertreter', $this->t('Gemeindevertreter von Steinbach-Hallenberg')],
    ];
    $title = $titles[$node->uuid()] ?? NULL;
    if ($title && $node->label() === $title[0]) {
      $variables['title'] = $title[1];
      if ($node->uuid() === '075a0857-055f-5102-bb8d-b1035f7387e4') {
        $variables['amt_author'] = $this->t('Dr. Alexander Köbrich · 1894');
      }
    }
  }

  /**
   * Implements hook_preprocess_paragraph().
   */
  #[Hook('preprocess_paragraph')]
  public function preprocessParagraph(array &$variables): void {
    $section = $variables['paragraph'];
    $content = &$variables['content'];
    if ($section->uuid() === '3fdcbea4-f916-51a9-ac51-48a993fc6bf9'
      && $section->get('field_medium')->entity?->uuid() === '09bc1de5-7ff9-5a08-bf94-fe88a10da520') {
      $variables['amt_work_title'] = $this->t('Hallenburg');
    }
    // Each key refers to the source paragraph, independent of order or local ID.
    $editions = [
      'f565aa45-b785-5dad-a9e9-f1cc7ab88f8c' => [
        'source_title' => '„Geschichte von Steinbach- und Amt Hallenberg“',
        'heading' => $this->t('Ausgabe von 1894'),
        'source_facts' => ['240 Seiten umfassende', 'erschien 1894 im Selbstverlag'],
        'summary' => $this->t('240 Seiten. Im Selbstverlag erschienen.'),
        'details' => $this->t('Über Alexander Köbrich und die Ausgabe'),
      ],
      'f3b2973f-b843-5503-aced-fbf723331db0' => [
        'source_title' => '„Geschichte von Steinbach- und Amt Hallenberg, Reprint 2008“',
        'heading' => $this->t('Reprint 2008'),
        'source_facts' => ['Im Auftrag der Stadt Steinbach-Hallenberg', 'Den originalen 240 Seiten sind weitere 14 Seiten angehängt.'],
        'summary' => $this->t('Im Auftrag der Stadt Steinbach-Hallenberg. Die 240 Originalseiten sind um 14 Seiten ergänzt.'),
        'details' => $this->t('Zum Reprint und zu den Bezugsquellen'),
      ],
    ];
    $edition = $editions[$section->uuid()] ?? NULL;
    if ($edition) {
      $variables['attributes']['class'][] = 'amt-edition';
      if (isset($content['field_titel'][0]['#tag']) && $section->get('field_titel')->value === $edition['source_title']) {
        $content['field_titel'][0]['#value'] = $edition['heading'];
      }
      // Only show the short bibliographic note while the formatted source still
      // contains both facts. Edits otherwise display the full field immediately.
      $text = $content['field_text'][0]['#text'] ?? '';
      $access = $section->get('field_text')->access('view', NULL, TRUE);
      CacheableMetadata::createFromRenderArray($content)->addCacheableDependency($access)->applyTo($content);
      if ($access->isAllowed() && str_contains($text, $edition['source_facts'][0]) && str_contains($text, $edition['source_facts'][1])) {
        $full = $content['field_text'];
        $content['field_text'] = [
          '#type' => 'container', '#attributes' => ['class' => ['amt-edition-text']], '#weight' => $full['#weight'] ?? 0,
          'note' => ['#type' => 'html_tag', '#tag' => 'p', '#value' => $edition['summary']],
          'full' => ['#type' => 'details', '#title' => $edition['details'], 'field' => $full],
        ];
      }
    }
    if ($section->uuid() === 'bec9bdd3-f098-55fc-be32-0c8019b38563' && isset($content['akkordeon'])) {
      $content['akkordeon']['#open'] = TRUE;
    }
    if ($section->uuid() === '3fcea5cc-36d2-5b2e-91f7-bdf3dcee76f7') {
      $variables['attributes']['class'][] = 'amt-register-intro';
      $parent = $section->getParentEntity();
      if ($parent instanceof NodeInterface) {
        CacheableMetadata::createFromRenderArray($content)->addCacheableDependency($parent)->applyTo($content);
        if ($parent->uuid() === 'a48ae698-8f11-5c88-b606-e9bfc442199f'
          && $parent->label() === 'Gemeindevertreter' && $section->get('field_titel')->value === 'Gemeindevertreter von Steinbach-Hallenberg') {
          unset($content['field_titel']);
        }
      }
    }
    if ($section->bundle() === 'bildverwendung' && $section->get('field_grossansicht')->value
      && $section->get('field_linkziel')->isEmpty() && ($content['field_medium'][0]['#type'] ?? '') === 'link') {
      $content['field_medium'][0]['#options']['attributes']['data-amt-image'] = 'true';
      $content['#attached']['library'][] = 'amt_hallenberg/lightbox';
    }
  }

  /**
   * Implements hook_theme_suggestions_field_alter().
   */
  #[Hook('theme_suggestions_field_alter')]
  public function themeSuggestionsFieldAlter(array &$suggestions, array $variables): void {
    $field = $variables['element'];
    if ($field['#field_name'] === 'field_abschnitte' && $field['#view_mode'] === 'full'
      && $field['#object']->uuid() === '6aacb102-d8c8-5d75-8227-300fab8b798d') {
      $suggestions[] = 'field__startseite';
    }
  }

  /**
   * Keeps the three main sections in place while editors reorder the teasers.
   */
  #[Hook('preprocess_field__startseite')]
  public function preprocessFieldStartseite(array &$variables): void {
    $variables['title'] = $variables['element']['#object']->label();
    foreach ($variables['items'] as $item) {
      $section = $item['content']['#paragraph'];
      $slot = match ($section->uuid()) {
        'ac8244f5-8585-415f-869c-6e005e308dfc' => 'intro',
        '5e80a437-1f0b-5954-bb8d-b6e3f7e3354e' => 'map',
        '6d412a46-d55a-5c70-a9f8-d6560434141d' => 'focus',
        default => NULL,
      };
      if ($slot) {
        $variables[$slot] = $item['content'];
      }
      else {
        $variables['teasers'][] = $item['content'];
      }
    }
  }

  /**
   * Implements hook_theme_suggestions_paragraph_alter().
   */
  #[Hook('theme_suggestions_paragraph_alter')]
  public function themeSuggestionsParagraphAlter(array &$suggestions, array $variables): void {
    if ($variables['elements']['#paragraph']->uuid() === '6d412a46-d55a-5c70-a9f8-d6560434141d') {
      $suggestions[] = 'paragraph__fokus';
    }
  }

  /**
   * Implements hook_preprocess_field().
   */
  #[Hook('preprocess_field')]
  public function preprocessField(array &$variables): void {
    if ($variables['field_name'] === 'field_abschnitte' && $variables['element']['#object']->uuid() === '075a0857-055f-5102-bb8d-b1035f7387e4') {
      $variables['attributes']['class'][] = 'amt-chronicle';
    }
    if ($variables['field_name'] === 'field_bilder' && $variables['element']['#object']->bundle() === 'galerie') {
      $variables['attributes']['class'][] = 'amt-gallery';
    }
    if ($variables['field_name'] !== 'field_tabellendaten'
      || $variables['element']['#object']->uuid() !== 'a37b289a-0562-569a-b1c9-a885d02d4028') {
      return;
    }
    foreach ($variables['items'] as &$item) {
      if (isset($item['content']['tablefield'])) {
        $this->registerTable($item['content']['tablefield']);
      }
    }
  }

  /**
   * Groups the five editorial fields without changing the table or its export.
   */
  private function registerTable(array &$table): void {
    $headings = array_map(static fn(array $cell): string => trim(str_replace("\u{FEFF}", '', strip_tags((string) $cell['data']))), $table['#header']);
    if (array_values($headings) !== ['Name', 'Vorname', 'Beruf', 'Position', 'Bemerkung']) {
      return;
    }
    foreach ($table['#rows'] as $row) {
      // Let TableField display a changed schema in full, including extra cells.
      if (array_keys($row) !== [0, 1, 2, 3, 4]) {
        return;
      }
    }
    $labels = [$this->t('Name'), $this->t('Amt'), $this->t('Beruf'), $this->t('Bemerkung')];
    $table['#attributes']['class'][] = 'amt-register';
    $table['#attributes']['role'] = 'table';
    $table['#header'] = array_map(static fn($label): array => ['data' => $label, 'scope' => 'col', 'role' => 'columnheader'], $labels);
    foreach ($table['#rows'] as &$row) {
      [$surname, $first, $job, $office, $note] = $row;
      $name = [
        'header' => TRUE, 'scope' => 'row', 'role' => 'rowheader',
        'data' => [
          '#type' => 'inline_template',
          '#template' => '{{ first }} {{ surname }}',
          '#context' => ['first' => $first['data'], 'surname' => $surname['data']],
        ],
      ];
      $cells = [$name];
      foreach ([$office, $job, $note] as $i => $cell) {
        $cells[] = [
          'role' => 'cell',
          'class' => trim((string) $cell['data']) === '' ? ['amt-empty'] : [],
          'data' => [
            '#type' => 'inline_template',
            '#template' => '<span class="amt-register-label" aria-hidden="true">{{ label }}</span><span>{{ value }}</span>',
            '#context' => ['label' => $labels[$i + 1], 'value' => $cell['data']],
          ],
        ];
      }
      $row = ['data' => $cells, 'role' => 'row'];
    }
  }

}
