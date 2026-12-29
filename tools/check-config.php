<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__) . '/vendor/autoload.php';

function checkConfigValues(array $values, string $file): void {
  foreach ($values as $key => $value) {
    if (is_array($value)) {
      checkConfigValues($value, $file);
      continue;
    }
    if ($value === NULL || $value === '' || $value === FALSE) {
      continue;
    }
    if (preg_match('/(^|[_.-])(password|passwd|secret|api[_-]?key|access[_-]?token|private[_-]?key|hash[_-]?salt|credentials?|client[_-]?secret)$/i', (string) $key)
      || (is_string($value) && preg_match('~://[^/\s]+:[^/\s]+@|-----BEGIN .*PRIVATE KEY|/(home|Users|var/www)/~i', $value))) {
      throw new RuntimeException("Vertraulichen Wert prüfen in $file bei $key");
    }
    if (is_string($value) && preg_match('/[\w.+%-]+@[\w.-]+\.[a-z]{2,}/i', $value)) {
      $allowed = match ($file) {
        'system.site.yml', 'update.settings.yml' => 'admin@example.com',
        'contact.form.redaktion.yml' => 'redaktion@example.invalid',
        default => NULL,
      };
      if ($value !== $allowed) {
        throw new RuntimeException("E-Mail-Adresse prüfen in $file");
      }
    }
  }
}

$dir = dirname(__DIR__) . '/config/sync';
foreach (['system.site', 'core.extension', 'system.theme'] as $name) {
  if (!is_file("$dir/$name.yml")) {
    throw new RuntimeException("Fehlende Konfiguration $name");
  }
}
$files = glob("$dir/*.yml");
foreach ($files as $file) {
  if (is_link($file) || !is_array($data = Yaml::parseFile($file))) {
    throw new RuntimeException("Ungültige Konfiguration $file");
  }
  checkConfigValues($data, basename($file));
}
printf("%d YAML-Dateien geprüft.\n", count($files));
