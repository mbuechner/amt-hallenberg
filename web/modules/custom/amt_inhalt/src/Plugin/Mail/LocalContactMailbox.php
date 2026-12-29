<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Plugin\Mail;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\Plugin\Mail\PhpMail;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Mime\Email;

/** Delivers plain text as separate .eml files in Drupal's private volume. */
#[Mail(id: 'amt_lokales_postfach', label: new TranslatableMarkup('Lokales Kontaktpostfach'))]
final class LocalContactMailbox extends PhpMail {

  public function mail(array $message): bool {
    $files = \Drupal::service('file_system');
    $folder = 'private://kontakt-postfach';
    if (!$files->prepareDirectory($folder, FileSystemInterface::CREATE_DIRECTORY)) {
      throw new \RuntimeException('Das lokale Kontaktpostfach ist nicht beschreibbar.');
    }
    $email = (new Email())->from('webseite@example.invalid')->to(...array_map('trim', explode(',', $message['to'])))
      ->subject($message['subject'])->text($message['body']);
    if (!empty($message['reply-to'])) {
      $email->replyTo($message['reply-to']);
    }
    $bytes = $email->toString();
    $dir = $files->realpath($folder);
    if (!$dir || !is_dir($dir) || !is_writable($dir)) {
      throw new \RuntimeException('Das lokale Kontaktpostfach ist nicht verfügbar.');
    }
    $temp = tempnam($dir, '.kontakt-');
    if (!$temp || dirname($temp) !== $dir) {
      throw new \RuntimeException('Das lokale Kontaktpostfach ist nicht verfügbar.');
    }
    try {
      if (file_put_contents($temp, $bytes) !== strlen($bytes)
        || !rename($temp, $dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(12)) . '.eml')) {
        throw new \RuntimeException('Die Nachricht konnte nicht lokal zugestellt werden.');
      }
    }
    finally {
      if (is_file($temp)) {
        unlink($temp);
      }
    }
    return TRUE;
  }

}
