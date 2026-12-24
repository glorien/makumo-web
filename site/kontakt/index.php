<?php
declare(strict_types=1);

// Contact form: mails the message to CONTACT_ADDRESS and stores nothing on the server.
// Sets no cookies. Spam protection: a hidden trap field and a minimum time to fill in the form.

require __DIR__ . '/smtp.php';

const CONTACT_ADDRESS   = 'kontakt@makumo.de'; // recipient; the mailbox must exist
const SENDER_ADDRESS    = 'formular@makumo.de'; // its mailbox sends the message, see smtp.php
const MIN_SECONDS       = 3;
const MAX_NAME_BYTES    = 200;
const MAX_MESSAGE_BYTES = 20000;

function field(string $name): string {
    $value = $_POST[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function send_message(string $name, string $email, string $message): bool {
    $name = $name === '' ? '(nicht angegeben)' : (string) preg_replace('/[\r\n]+/', ' ', $name);
    $body = "Name: $name\nE-Mail: $email\n\n$message\n";

    // The visitor's address goes into Reply-To only: as From it would fail SPF checks
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@makumo.de>',
        'From: makumo.de <' . SENDER_ADDRESS . '>',
        'To: ' . CONTACT_ADDRESS,
        'Reply-To: ' . $email,
        'Subject: =?UTF-8?B?' . base64_encode('Nachricht über makumo.de') . '?=',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    try {
        // Written by the deployment, not in the repository
        $config = @include __DIR__ . '/smtp-config.php';
        if (!is_array($config)) {
            throw new RuntimeException('smtp-config.php is missing');
        }
        smtp_send($config, SENDER_ADDRESS, CONTACT_ADDRESS,
            implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body)));
        return true;
    } catch (RuntimeException $e) {
        error_log('Contact form: ' . $e->getMessage());
        return false;
    }
}

header('Cache-Control: no-store');

$sent    = isset($_GET['gesendet']);
$name    = field('name');
$email   = field('email');
$message = field('nachricht');
$started = time();
$errors  = [];   // field => text
$failure = '';   // problem that is not about a single field

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = false;
    // Keep the first value, so correcting an error quickly does not look like a bot
    $started = (int) field('start');

    if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Bitte gib eine gültige E-Mail-Adresse ein, damit ich dir antworten kann.';
    }
    if ($message === '') {
        $errors['nachricht'] = 'Bitte schreib eine Nachricht.';
    } elseif (strlen($message) > MAX_MESSAGE_BYTES) {
        $errors['nachricht'] = 'Die Nachricht ist zu lang. Bitte kürze sie.';
    }
    if (strlen($name) > MAX_NAME_BYTES) {
        $errors['name'] = 'Der Name ist zu lang.';
    }

    if ($errors !== []) {
        http_response_code(422);
    } elseif (field('rueckfrage') !== '' || $started <= 0 || time() - $started < MIN_SECONDS) {
        // Say so instead of pretending success: a person caught by mistake must not lose the message
        http_response_code(422);
        $failure = 'Der Spamschutz hat die Nachricht aufgehalten. Bitte sende sie noch einmal ab oder schreib direkt an';
    } elseif (!send_message($name, $email, $message)) {
        http_response_code(500);
        $failure = 'Die Nachricht konnte nicht gesendet werden. Bitte schreib direkt an';
    } else {
        // Redirect, so reloading the page does not send the message again
        header('Location: /kontakt/?gesendet=1', true, 303);
        exit;
    }

    if ($started <= 0) {
        $started = time();
    }
}

// Attributes that connect a field with its error text
function error_attributes(array $errors, string $field): string {
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="fehler-' . $field . '"' : '';
}

function error_text(array $errors, string $field): string {
    return isset($errors[$field])
        ? '<p class="form__error" id="fehler-' . $field . '">' . e($errors[$field]) . '</p>'
        : '';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $sent ? 'Nachricht gesendet' : ($errors !== [] || $failure !== '' ? 'Nicht gesendet – Kontakt' : 'Kontakt') ?> – makumo</title>
  <meta name="description" content="Schreib eine Nachricht an makumo.">
  <meta name="theme-color" content="#0d1117">
  <link rel="canonical" href="https://www.makumo.de/kontakt/">
  <link rel="icon" href="/assets/img/logo.svg" type="image/svg+xml">
  <link rel="preload" href="/assets/fonts/outfit-light.ttf" as="font" type="font/ttf" crossorigin>
  <link rel="preload" href="/assets/fonts/outfit-regular.ttf" as="font" type="font/ttf" crossorigin>
  <link rel="stylesheet" href="/assets/css/style.css?v=2">
</head>
<body>
  <a class="skip-link" href="#inhalt">Zum Inhalt springen</a>

  <header class="site-header">
    <div class="wrap">
      <a class="brand" href="/" aria-label="makumo Startseite"><img src="/assets/img/logo.svg" width="509" height="339" alt="">makumo</a>
      <nav class="site-nav" aria-label="Hauptnavigation">
        <ul>
          <li><a href="/railflow/">RailFlow</a></li>
          <li><a href="/hems/">HEMS</a></li>
        </ul>
      </nav>
    </div>
  </header>

  <main id="inhalt" class="wrap">
    <div class="legal">
      <a class="back-link" href="/"><span aria-hidden="true">←</span> Zur Startseite</a>
      <h1>Kontakt</h1>
<?php if ($sent): ?>
      <p class="notice notice--ok" role="status">Danke, deine Nachricht wurde gesendet. Die Antwort kommt per E-Mail.</p>
<?php else: ?>
<?php if ($failure !== ''): ?>
      <p class="notice" role="alert"><?= e($failure) ?> <a href="mailto:<?= CONTACT_ADDRESS ?>"><?= CONTACT_ADDRESS ?></a>.</p>
<?php elseif ($errors !== []): ?>
      <p class="notice" role="alert">Die Nachricht wurde noch nicht gesendet. Bitte prüfe die markierten Felder.</p>
<?php endif; ?>
      <form class="form" method="post" action="/kontakt/">
        <div class="form__field">
          <label for="name">Name (freiwillig)</label>
          <input id="name" name="name" type="text" autocomplete="name" maxlength="100" value="<?= e($name) ?>"<?= error_attributes($errors, 'name') ?>>
          <?= error_text($errors, 'name') ?>

        </div>
        <div class="form__field">
          <label for="email">E-Mail-Adresse</label>
          <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= e($email) ?>"<?= error_attributes($errors, 'email') ?>>
          <?= error_text($errors, 'email') ?>

        </div>
        <div class="form__field">
          <label for="nachricht">Nachricht</label>
          <textarea id="nachricht" name="nachricht" rows="8" maxlength="5000" required<?= error_attributes($errors, 'nachricht') ?>><?= e($message) ?></textarea>
          <?= error_text($errors, 'nachricht') ?>

        </div>
        <!-- Trap for bots, hidden from people and screen readers -->
        <div class="form__trap" aria-hidden="true">
          <label for="rueckfrage">Dieses Feld bitte leer lassen</label>
          <input id="rueckfrage" name="rueckfrage" type="text" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="start" value="<?= $started ?>">
        <p>Deine Angaben werden nur verwendet, um deine Nachricht zu beantworten. Mehr dazu in der <a href="/datenschutz/#kontakt">Datenschutzerklärung</a>.</p>
        <button class="button" type="submit">Nachricht senden</button>
      </form>
<?php endif; ?>
    </div>
  </main>

  <footer class="site-footer">
    <div class="wrap">
      <p>© 2026 makumo</p>
      <nav aria-label="Rechtliches">
        <ul>
          <li><a href="/impressum/">Impressum</a></li>
          <li><a href="/datenschutz/">Datenschutz</a></li>
        </ul>
      </nav>
    </div>
  </footer>
</body>
</html>
