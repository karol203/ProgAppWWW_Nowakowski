<?php
declare(strict_types=1);

$czyHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $czyHttps
]);
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/cfg_auth.php';
require_once __DIR__ . '/contact.php';

$kodHttp = 200;
$bledy = [];
$tryb = 'prosba';
$tokenFormularza = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcja = $_POST['akcja'] ?? '';

    if ($akcja === 'ustaw_haslo') {
        $tryb = 'nowe_haslo';
        $rawToken = $_POST['token'] ?? '';
        $tokenFormularza = is_string($rawToken) ? trim($rawToken) : '';

        if (!weryfikujTokenCsrf()) {
            $kodHttp = 403;
            $bledy[] = 'Nieprawidłowy lub brakujący token bezpieczeństwa (CSRF).';
        } elseif (!preg_match('/^[a-f0-9]{64}$/', $tokenFormularza)) {
            $kodHttp = 400;
            $bledy[] = 'Link do zmiany hasła jest nieprawidłowy lub wygasł.';
        } else {
            $haslo1 = $_POST['haslo1'] ?? '';
            $haslo2 = $_POST['haslo2'] ?? '';

            if (!is_string($haslo1) || !is_string($haslo2)) {
                $kodHttp = 400;
                $bledy[] = 'Nieprawidłowy format hasła.';
            } elseif ($haslo1 !== $haslo2) {
                $kodHttp = 400;
                $bledy[] = 'Podane hasła nie są identyczne.';
            } elseif (strlen($haslo1) < 12 || strlen($haslo1) > 72) {
                $kodHttp = 400;
                $bledy[] = 'Nowe hasło musi mieć od 12 do 72 bajtów.';
            } else {
                $tokenHash = hash('sha256', $tokenFormularza);
                $nowyHash = password_hash($haslo1, PASSWORD_DEFAULT);

                $stmt = $pdoAuth->prepare(
                    'UPDATE admin_accounts
                     SET password_hash = :nowy_hash,
                         reset_token_hash = NULL,
                         reset_expires_at = NULL,
                         session_version = session_version + 1
                     WHERE reset_token_hash = :token_hash
                       AND reset_expires_at > UTC_TIMESTAMP()'
                );
                $stmt->execute([
                    ':nowy_hash' => $nowyHash,
                    ':token_hash' => $tokenHash
                ]);

                if ($stmt->rowCount() === 1) {
                    unset(
                        $_SESSION['admin_zalogowany'],
                        $_SESSION['admin_id'],
                        $_SESSION['admin_session_version'],
                        $_SESSION['csrf_admin']
                    );
                    $_SESSION['flash_sukces'] = 'Hasło zostało zmienione. Zaloguj się nowym hasłem.';
                    header('Location: admin/admin.php', true, 303);
                    exit;
                } else {
                    $kodHttp = 400;
                    $bledy[] = 'Link do zmiany hasła jest nieprawidłowy, został już użyty lub wygasł.';
                }
            }
        }
    } else {
        $wynikProsby = PrzypomnijHaslo($pdoAuth);
        if (!empty($wynikProsby['bledy'])) {
            $bledy = $wynikProsby['bledy'];
            $kodHttp = http_response_code();
            if ($kodHttp === 200) {
                $kodHttp = 400;
            }
        }
    }
} elseif (isset($_GET['token'])) {
    $tryb = 'nowe_haslo';
    $rawToken = $_GET['token'];

    if (!is_string($rawToken) || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
        $kodHttp = 400;
        $bledy[] = 'Link do zmiany hasła jest nieprawidłowy lub wygasł.';
    } else {
        $tokenHash = hash('sha256', $rawToken);
        $stmt = $pdoAuth->prepare(
            'SELECT id FROM admin_accounts
             WHERE reset_token_hash = :token_hash
               AND reset_expires_at > UTC_TIMESTAMP()
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);

        if ($stmt->fetch() === false) {
            $kodHttp = 400;
            $bledy[] = 'Link do zmiany hasła jest nieprawidłowy, został już użyty lub wygasł.';
        } else {
            $tokenFormularza = $rawToken;
        }
    }
}

$csrf = pobierzTokenCsrf();
$wyslano = (isset($_GET['wyslano']) && $_GET['wyslano'] === '1');
http_response_code($kodHttp);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset hasła administratora - v1.7</title>
    <link rel="stylesheet" href="css/style.css">
    <script src="js/main.js" defer></script>
</head>
<body>

    <header class="top-bar">
        <div class="top-lewa">
            <h1>Panel administracyjny CMS</h1>
            <p>Procedura odzyskiwania dostępu (wersja <strong>v1.7</strong>)</p>
        </div>
        <div class="top-prawa">
            <button type="button" id="theme-toggle">Tryb jasny</button>
        </div>
    </header>

    <main>
        <section class="karta">
            <h2>Reset hasła administratora</h2>

            <?php if ($wyslano) { ?>
                <p role="status" style="color: #2ecc71; font-weight: bold;">
                    Jeśli podany adres e-mail jest przypisany do konta administratora, wysłaliśmy na niego jednorazowy link do zmiany hasła (ważny 15 minut).
                </p>
            <?php } ?>

            <?php if (!empty($bledy)) { ?>
                <div role="alert" style="color: #ff4444; font-weight: bold;">
                    <ul>
                        <?php foreach ($bledy as $blad) { ?>
                            <li><?php echo htmlspecialchars($blad, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            <?php } ?>

            <?php if ($tryb === 'nowe_haslo' && $tokenFormularza !== '') { ?>
                <form action="reset_hasla.php" method="post" class="cms-form">
                    <input type="hidden" name="akcja" value="ustaw_haslo">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($tokenFormularza, ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="nowe-haslo-1">Nowe hasło (12–72 znaki):</label>
                    <input type="password" id="nowe-haslo-1" name="haslo1" required minlength="12" maxlength="72" autocomplete="new-password">

                    <label for="nowe-haslo-2">Powtórz nowe hasło:</label>
                    <input type="password" id="nowe-haslo-2" name="haslo2" required minlength="12" maxlength="72" autocomplete="new-password">

                    <button type="submit">Ustaw nowe hasło</button>
                </form>
            <?php } elseif ($tryb === 'prosba') { ?>
                <form action="reset_hasla.php" method="post" class="cms-form">
                    <input type="hidden" name="akcja" value="wyslij_link">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="reset-email">Adres e-mail przypisany do konta administratora:</label>
                    <input type="email" id="reset-email" name="email" required maxlength="254" autocomplete="email">

                    <button type="submit">Wyślij link resetujący</button>
                </form>
            <?php } ?>

            <p style="margin-top: 15px;">
                <a href="admin/admin.php">Wróć do logowania</a> | <a href="index.php">Wróć do sklepu</a>
            </p>
        </section>
    </main>

    <footer>
        <hr>
        <p>Panel CMS | Wersja projektu: <strong>v1.7</strong></p>
    </footer>

</body>
</html>