<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): bool
{
    if (!isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])) {
        return false;
    }
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function sendSmtpMessage(string $subject, string $body, ?string $replyTo = null, ?string $recipientOverride = null): bool
{
    $mailConfig = require __DIR__ . '/cfg_mail.php';
    require_once __DIR__ . '/vendor/autoload.php';

    $mail = new PHPMailer(false);
    $mail->isSMTP();
    $mail->Host = $mailConfig['host'];
    $mail->Port = (int)$mailConfig['port'];
    $mail->SMTPAuth = !empty($mailConfig['username']);
    if ($mail->SMTPAuth) {
        $mail->Username = $mailConfig['username'];
        $mail->Password = $mailConfig['password'];
    }
    if (!empty($mailConfig['encryption'])) {
        $mail->SMTPSecure = $mailConfig['encryption'];
    }
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name'] ?? '');
    $mail->addAddress($recipientOverride ?? $mailConfig['to_email']);
    if ($replyTo !== null && $replyTo !== '') {
        $mail->addReplyTo($replyTo);
    }
    $mail->Subject = $subject;
    $mail->Body = $body;

    return $mail->send();
}

/**
 * Waliduje dane przeslane z formularza kontaktowego.
 *
 * @param mixed $rawEmail Surowy adres e-mail z formularza.
 * @param mixed $rawSubject Surowy temat wiadomosci.
 * @param mixed $rawMessage Surowa tresc wiadomosci.
 * @return array{ok: bool, data: array{email: string, subject: string, message: string}, errors: list<string>} Wynik walidacji z oczyszczonymi danymi lub lista bledow.
 */
function validateContactData(mixed $rawEmail, mixed $rawSubject, mixed $rawMessage): array
{
    $errors = [];

    if (!is_string($rawEmail) || !is_string($rawSubject) || !is_string($rawMessage)) {
        return [
            'ok' => false,
            'data' => ['email' => '', 'subject' => '', 'message' => ''],
            'errors' => ['Nieprawidlowy format danych formularza.']
        ];
    }

    $email = trim($rawEmail);
    $subject = trim($rawSubject);
    $message = trim($rawMessage);

    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Podaj poprawny adres e-mail.';
    }

    $subjectLength = mb_strlen($subject, 'UTF-8');
    if ($subjectLength < 3 || $subjectLength > 120) {
        $errors[] = 'Temat wiadomosci musi miec od 3 do 120 znakow.';
    }

    $messageLength = mb_strlen($message, 'UTF-8');
    if ($messageLength < 10 || $messageLength > 2000) {
        $errors[] = 'Tresc wiadomosci musi miec od 10 do 2000 znakow.';
    }

    return [
        'ok' => empty($errors),
        'data' => [
            'email' => $email,
            'subject' => $subject,
            'message' => $message
        ],
        'errors' => $errors
    ];
}

function PokazKontakt(array $values = [], array $errors = [], bool $sent = false): string
{
    $csrf = getCsrfToken();
    $email = htmlspecialchars($values['email'] ?? '', ENT_QUOTES, 'UTF-8');
    $subject = htmlspecialchars($values['subject'] ?? '', ENT_QUOTES, 'UTF-8');
    $message = htmlspecialchars($values['message'] ?? '', ENT_QUOTES, 'UTF-8');

    ob_start();

    if ($sent) {
        echo '<p role="status" style="color: #2ecc71; font-weight: bold;">Wiadomosc zostala wyslana. Dziekujemy za kontakt.</p>';
    }

    if (!empty($errors)) {
        echo '<ul role="alert" style="color: #ff4444; font-weight: bold;">';
        foreach ($errors as $error) {
            echo '<li>' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        echo '</ul>';
    }

    echo '<form action="index.php?idp=kontakt" method="post" class="contact-form">';
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') . '">';
    echo '<div class="form-group">';
    echo '<label for="contact-email">Twoj adres e-mail:</label>';
    echo '<input type="email" id="contact-email" name="email" value="' . $email . '" required maxlength="254" class="form-control">';
    echo '</div>';
    echo '<div class="form-group">';
    echo '<label for="contact-subject">Temat wiadomosci (3-120 znakow):</label>';
    echo '<input type="text" id="contact-subject" name="subject" value="' . $subject . '" required minlength="3" maxlength="120" class="form-control">';
    echo '</div>';
    echo '<div class="form-group">';
    echo '<label for="contact-message">Tresc wiadomosci (10-2000 znakow):</label>';
    echo '<textarea id="contact-message" name="message" rows="6" required minlength="10" maxlength="2000" class="form-control">' . $message . '</textarea>';
    echo '</div>';
    echo '<button type="submit">Wyslij wiadomosc</button>';
    echo '</form>';

    return ob_get_clean();
}

/**
 * Obsluguje zadanie POST formularza kontaktowego, sprawdza CSRF i limit czasu,
 * waliduje dane oraz wysyla wiadomosc przez SMTP.
 *
 * @return array{ok: bool, http_code: int, values: array{email: string, subject: string, message: string}, errors: list<string>} Wynik obslugi wraz z kodem HTTP. Skutkiem ubocznym sukcesu jest wyslanie maila i przekierowanie 303.
 */
function WyslijMailKontakt(): array
{
    $values = ['email' => '', 'subject' => '', 'message' => ''];

    if (!verifyCsrfToken()) {
        http_response_code(403);
        return [
            'ok' => false,
            'http_code' => 403,
            'values' => $values,
            'errors' => ['Nieprawidlowy lub brakujacy token bezpieczenstwa (CSRF).']
        ];
    }

    $lastSent = (int)($_SESSION['last_contact_sent'] ?? 0);
    if (time() - $lastSent < 30) {
        http_response_code(429);
        return [
            'ok' => false,
            'http_code' => 429,
            'values' => $values,
            'errors' => ['Zbyt czeste proby wysylki. Odczekaj 30 sekund i sprobuj ponownie.']
        ];
    }

    $validation = validateContactData(
        $_POST['email'] ?? null,
        $_POST['subject'] ?? null,
        $_POST['message'] ?? null
    );
    $values = $validation['data'];

    if (!$validation['ok']) {
        http_response_code(400);
        return [
            'ok' => false,
            'http_code' => 400,
            'values' => $values,
            'errors' => $validation['errors']
        ];
    }

    $sent = sendSmtpMessage($values['subject'], $values['message'], $values['email']);
    if (!$sent) {
        http_response_code(503);
        return [
            'ok' => false,
            'http_code' => 503,
            'values' => $values,
            'errors' => ['Usluga pocztowa jest chwilowo niedostepna. Sprobuj ponownie pozniej.']
        ];
    }

    $_SESSION['last_contact_sent'] = time();
    header('Location: index.php?idp=kontakt&wyslano=1', true, 303);
    exit;
}

function PrzypomnijHaslo(PDO $pdoAuth): array
{
    if (!verifyCsrfToken()) {
        http_response_code(403);
        return ['errors' => ['Nieprawidlowy lub brakujacy token bezpieczenstwa (CSRF).']];
    }

    $lastReset = (int)($_SESSION['last_reset_request'] ?? 0);
    if (time() - $lastReset < 30) {
        http_response_code(429);
        return ['errors' => ['Zbyt czeste proby resetu. Odczekaj 30 sekund.']];
    }

    $rawEmail = $_POST['email'] ?? null;
    if (!is_string($rawEmail)) {
        http_response_code(400);
        return ['errors' => ['Nieprawidlowy format adresu e-mail.']];
    }

    $email = trim($rawEmail);
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        return ['errors' => ['Podaj poprawny adres e-mail.']];
    }

    $_SESSION['last_reset_request'] = time();

    $stmt = $pdoAuth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $account = $stmt->fetch();

    if ($account !== false) {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 900);

        $updateStmt = $pdoAuth->prepare(
            'UPDATE admin_accounts
             SET reset_token_hash = :token_hash,
                 reset_expires_at = :expires_at
             WHERE id = :id'
        );
        $updateStmt->execute([
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
            ':id' => (int)$account['id']
        ]);

        $mailConfig = require __DIR__ . '/cfg_mail.php';
        $appUrl = rtrim($mailConfig['app_url'] ?? 'http://localhost/lab9', '/');
        $resetLink = $appUrl . '/reset_hasla.php?token=' . $token;
        $body = "Otrzymalismy prosbe o zmiane hasla do panelu CMS.\n\nLink do zmiany hasla (wazny 15 minut):\n" . $resetLink . "\n";

        sendSmtpMessage('Reset hasla do panelu CMS', $body, null, $account['email']);
    }

    header('Location: reset_hasla.php?wyslano=1', true, 303);
    exit;
}