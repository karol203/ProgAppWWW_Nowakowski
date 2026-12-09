<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/cfg_mail.php';

function pobierzTokenCsrf(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function weryfikujTokenCsrf(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $postToken = $_POST['csrf_token'] ?? '';
    $sessToken = $_SESSION['csrf_token'] ?? '';

    return is_string($postToken)
        && is_string($sessToken)
        && $sessToken !== ''
        && hash_equals($sessToken, $postToken);
}

function wyslijWiadomoscSmtp(string $odbiorca, string $tematNaglowek, string $trescTekstowa, ?string $replyTo = null): bool
{
    $mail = new PHPMailer(false);
    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $mail->Port = SMTP_PORT;
    $mail->SMTPAuth = false;
    $mail->SMTPAutoTLS = false;

    if (!$mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME)) {
        error_log('Błąd SMTP (setFrom): ' . $mail->ErrorInfo);
        return false;
    }

    if (!$mail->addAddress($odbiorca)) {
        error_log('Błąd SMTP (addAddress): ' . $mail->ErrorInfo);
        return false;
    }

    if ($replyTo !== null && $replyTo !== '' && !$mail->addReplyTo($replyTo)) {
        error_log('Błąd SMTP (addReplyTo): ' . $mail->ErrorInfo);
        return false;
    }

    $mail->isHTML(false);
    $mail->Subject = $tematNaglowek;
    $mail->Body = $trescTekstowa;

    if (!$mail->send()) {
        error_log('Błąd SMTP (send): ' . $mail->ErrorInfo);
        return false;
    }

    return true;
}

function WyslijMailKontakt(): array
{
    $wynik = [
        'bledy' => [],
        'dane' => [
            'email' => '',
            'temat' => '',
            'tresc' => '',
        ],
    ];

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return $wynik;
    }

    if (!weryfikujTokenCsrf()) {
        http_response_code(403);
        $wynik['bledy'][] = 'Nieprawidłowy lub brakujący token bezpieczeństwa (CSRF).';
        return $wynik;
    }

    $teraz = time();
    $ostatniKontakt = (int)($_SESSION['rate_limit_kontakt'] ?? 0);
    if ($ostatniKontakt > 0 && ($teraz - $ostatniKontakt) < 30) {
        $pozostalo = 30 - ($teraz - $ostatniKontakt);
        http_response_code(429);
        $wynik['bledy'][] = "Zbyt częste wysyłanie wiadomości. Odczekaj {$pozostalo} s.";
        return $wynik;
    }

    $rawEmail = $_POST['email'] ?? '';
    $rawTemat = $_POST['temat'] ?? '';
    $rawTresc = $_POST['tresc'] ?? '';

    if (is_array($rawEmail) || is_array($rawTemat) || is_array($rawTresc)) {
        http_response_code(400);
        $wynik['bledy'][] = 'Nieprawidłowy format danych formularza.';
        return $wynik;
    }

    $email = trim((string)$rawEmail);
    $temat = trim((string)$rawTemat);
    $tresc = trim((string)$rawTresc);

    $wynik['dane']['email'] = $email;
    $wynik['dane']['temat'] = $temat;
    $wynik['dane']['tresc'] = $tresc;

    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $wynik['bledy'][] = 'Podaj poprawny adres e-mail.';
    }

    $dlugoscTematu = mb_strlen($temat, 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        $wynik['bledy'][] = 'Temat musi zawierać od 3 do 120 znaków.';
    }

    $dlugoscTresci = mb_strlen($tresc, 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $wynik['bledy'][] = 'Treść wiadomości musi zawierać od 10 do 2000 znaków.';
    }

    if (!empty($wynik['bledy'])) {
        http_response_code(400);
        return $wynik;
    }

    $pelnaTresc = "Wiadomość z formularza kontaktowego:\n"
        . "Nadawca: {$email}\n"
        . "Temat klienta: {$temat}\n"
        . "----------------------------------------\n\n"
        . $tresc;

    $wyslano = wyslijWiadomoscSmtp(
        MAIL_CONTACT_TO,
        'Nowe zapytanie ze strony Kontakt',
        $pelnaTresc,
        $email
    );

    if (!$wyslano) {
        http_response_code(503);
        $wynik['bledy'][] = 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.';
        return $wynik;
    }

    $_SESSION['rate_limit_kontakt'] = time();

    header('Location: index.php?idp=kontakt&wyslano=1', true, 303);
    exit;
}

function PokazKontakt(array $wynik = []): string
{
    $csrf = pobierzTokenCsrf();
    $bledy = $wynik['bledy'] ?? [];
    $dane = $wynik['dane'] ?? ['email' => '', 'temat' => '', 'tresc' => ''];
    $wyslano = (isset($_GET['wyslano']) && $_GET['wyslano'] === '1');

    $html = '<section class="contact-section">';

    if ($wyslano) {
        $html .= '<div class="alert alert-success" role="status">Dziękujemy! Twoja wiadomość została wysłana.</div>';
    }

    if (!empty($bledy)) {
        $html .= '<div class="alert alert-error" role="alert"><ul>';
        foreach ($bledy as $blad) {
            $html .= '<li>' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        $html .= '</ul></div>';
    }

    $emailVal = htmlspecialchars($dane['email'], ENT_QUOTES, 'UTF-8');
    $tematVal = htmlspecialchars($dane['temat'], ENT_QUOTES, 'UTF-8');
    $trescVal = htmlspecialchars($dane['tresc'], ENT_QUOTES, 'UTF-8');
    $csrfVal  = htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8');

    $html .= <<<HTML
    <form method="post" action="index.php?idp=kontakt" class="contact-form" novalidate>
        <input type="hidden" name="csrf_token" value="{$csrfVal}">

        <div class="form-group">
            <label for="kontakt-email">Twój adres e-mail:</label>
            <input type="email" id="kontakt-email" name="email" value="{$emailVal}" required maxlength="254" class="form-control">
        </div>

        <div class="form-group">
            <label for="kontakt-temat">Temat wiadomości (3–120 znaków):</label>
            <input type="text" id="kontakt-temat" name="temat" value="{$tematVal}" required minlength="3" maxlength="120" class="form-control">
        </div>

        <div class="form-group">
            <label for="kontakt-tresc">Treść wiadomości (10–2000 znaków):</label>
            <textarea id="kontakt-tresc" name="tresc" rows="6" required minlength="10" maxlength="2000" class="form-control">{$trescVal}</textarea>
        </div>

        <button type="submit" class="btn btn-primary">Wyślij wiadomość</button>
    </form>
</section>
HTML;

    return $html;
}

function PrzypomnijHaslo(PDO $pdoAuth): array
{
    $wynik = ['bledy' => []];

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return $wynik;
    }

    if (!weryfikujTokenCsrf()) {
        http_response_code(403);
        $wynik['bledy'][] = 'Nieprawidłowy lub brakujący token bezpieczeństwa (CSRF).';
        return $wynik;
    }

    $rawEmail = $_POST['email'] ?? '';
    if (is_array($rawEmail)) {
        http_response_code(400);
        $wynik['bledy'][] = 'Nieprawidłowy format adresu e-mail.';
        return $wynik;
    }

    $email = trim((string)$rawEmail);
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        $wynik['bledy'][] = 'Podaj poprawny adres e-mail.';
        return $wynik;
    }

    $teraz = time();
    $ostatniReset = (int)($_SESSION['rate_limit_reset'] ?? 0);
    if ($ostatniReset > 0 && ($teraz - $ostatniReset) < 30) {
        $pozostalo = 30 - ($teraz - $ostatniReset);
        http_response_code(429);
        $wynik['bledy'][] = "Zbyt częste próby resetu hasła. Odczekaj {$pozostalo} s.";
        return $wynik;
    }

    $_SESSION['rate_limit_reset'] = $teraz;

    $stmt = $pdoAuth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $konto = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($konto) {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $upd = $pdoAuth->prepare(
            'UPDATE admin_accounts
             SET reset_token_hash = :hash,
                 reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
             WHERE id = :id'
        );
        $upd->execute([
            ':hash' => $tokenHash,
            ':id'   => (int)$konto['id'],
        ]);

        $linkResetu = rtrim(APP_BASE_URL, '/') . '/reset_hasla.php?token=' . urlencode($token);
        $wiadomosc = "Otrzymaliśmy prośbę o ustawienie nowego hasła do panelu administratora.\n\n"
            . "Aby ustawić nowe hasło, otwórz poniższy jednorazowy link (ważny 15 minut):\n"
            . $linkResetu . "\n\n"
            . "Jeśli to nie Ty wysłałeś prośbę, zignoruj tę wiadomość.";

        wyslijWiadomoscSmtp(
            $konto['email'],
            'Reset hasła do panelu administratora',
            $wiadomosc
        );
    }

    header('Location: reset_hasla.php?wyslano=1', true, 303);
    exit;
}