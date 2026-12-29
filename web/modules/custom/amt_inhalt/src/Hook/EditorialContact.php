<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Hook;

use Drupal\amt_inhalt\Plugin\Mail\LocalContactMailbox;
use Drupal\Component\Utility\Crypt;
use Drupal\contact\Entity\ContactForm;
use Drupal\contact\MessageInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;

/** Rebuilds the text-only contact form at its original place in the imprint. */
final class EditorialContact implements TrustedCallbackInterface {

  public static function trustedCallbacks(): array {
    return ['build'];
  }

  public static function build(): array {
    $category = ContactForm::load('redaktion');
    if (!$category || !$category->access('view')) {
      return ['#cache' => ['contexts' => ['user.permissions'], 'max-age' => 0]];
    }
    $message = \Drupal::entityTypeManager()->getStorage('contact_message')->create(['contact_form' => $category->id()]);
    return \Drupal::service('entity.form_builder')->getForm($message);
  }

  #[Hook('form_contact_message_redaktion_form_alter')]
  public function alter(array &$form, FormStateInterface $form_state): void {
    if (!self::usesLocalMailbox('page_mail')) {
      $form['#access'] = FALSE;
      return;
    }
    $form['#action'] = Url::fromRoute('entity.contact_form.canonical', ['contact_form' => 'redaktion'])->toString();
    $form['#cache']['max-age'] = 0;
    $form['betrieb'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => 'Im lokalen Testbetrieb bleiben Nachrichten im lokalen Postfach.', '#weight' => -20];
    $form['mail']['#title'] = 'E-Mail';
    $form['message']['widget'][0]['value']['#title'] = 'Nachricht';
    $form['subject']['#access'] = FALSE;
    $form['#entity_builders'][] = [self::class, 'setSubject'];
    if (\Drupal::currentUser()->isAnonymous()) {
      $form['name'] = ['#type' => 'value', '#value' => 'Gast'];
    }
    $form['copy'] = ['#type' => 'value', '#value' => 0];
    // Anonymous GET forms are not stored in Drupal's form cache. Sign the
    // displayed question so the same operands can be verified on a later POST.
    $now = \Drupal::time()->getRequestTime();
    $input = $form_state->getUserInput();
    $token = $input['amt_aufgabe'] ?? '';
    $valid = is_string($token) && preg_match('/^([1-9])-([1-9])-(\d{10})\.([A-Za-z0-9_-]{43})$/D', $token, $parts)
      && (int) $parts[3] <= $now && (int) $parts[3] >= $now - 86400
      && hash_equals(self::signature(substr($token, 0, -44)), $parts[4]);
    $numbers = $valid ? [(int) $parts[1], (int) $parts[2]] : [random_int(1, 9), random_int(1, 9)];
    if (!$valid) {
      $question = implode('-', [...$numbers, $now]);
      $token = $question . '.' . self::signature($question);
    }
    $form['amt_aufgabe'] = ['#type' => 'hidden', '#value' => $token];
    $form_state->set('amt_kontakt_antwort', $valid ? array_sum($numbers) : NULL);
    $form['sicherheitsfrage'] = [
      '#type' => 'textfield', '#title' => 'Sicherheitsfrage',
      '#description' => sprintf('Wie viel ist %d + %d?', ...$numbers),
      '#required' => TRUE, '#size' => 5, '#maxlength' => 2, '#weight' => 10,
      '#element_validate' => [[self::class, 'validateAnswer']],
    ];
  }

  public static function setSubject(string $type, MessageInterface $message): void {
    $message->setSubject(\Drupal::state()->get('amt_inhalt.kontaktbetreff', 'Kontakt über die Website'));
  }

  private static function usesLocalMailbox(string $key): bool {
    return \Drupal::service('plugin.manager.mail')->getInstance([
      'module' => 'contact', 'key' => $key,
    ]) instanceof LocalContactMailbox;
  }

  #[Hook('mail_alter')]
  public function localDelivery(array &$message): void {
    if ($message['module'] !== 'contact' || ($message['params']['contact_form'] ?? NULL)?->id() !== 'redaktion') {
      return;
    }
    // A site installed without the local settings must not fall back to PHP mail.
    if (!self::usesLocalMailbox($message['key'])) {
      $message['send'] = FALSE;
    }
    if ($message['id'] === 'contact_page_mail') {
      $message['subject'] = $message['params']['contact_message']->getSubject();
    }
  }

  private static function signature(string $question): string {
    return Crypt::hmacBase64('redaktionskontakt:' . $question, Settings::getHashSalt());
  }

  public static function validateAnswer(array &$element, FormStateInterface $form_state): void {
    $answer = $form_state->get('amt_kontakt_antwort');
    if ($answer === NULL || trim((string) $element['#value']) !== (string) $answer) {
      $form_state->setError($element, 'Bitte prüfe die Antwort auf die Sicherheitsfrage.');
    }
  }

}
